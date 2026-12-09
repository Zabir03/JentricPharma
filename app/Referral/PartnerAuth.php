<?php
namespace App\Referral;

use PDO;
use App\Core\Security;

/**
 * Login for the partner portal — completely separate from the pharmacy/staff/super-admin login:
 * its own table, its own session key ($_SESSION['partner']), its own throttle bucket. A partner session
 * can never satisfy Auth::check() and a pharmacy session can never satisfy PartnerAuth::current().
 */
final class PartnerAuth
{
    private const MAX_FAILED = 8;          // per account in the window
    private const MAX_FAILED_PER_IP = 30;  // across all partner accounts from one IP (credential stuffing)
    private const WINDOW_MIN = 15;
    private ?array $row = null;
    private bool $loaded = false;

    public function __construct(private PDO $db, private int $lifetimeSeconds = 7200) {}

    public function throttled(string $email, string $ip): bool
    {
        $w = self::WINDOW_MIN * 60;
        return RateLimit::count($this->db, 'plogin:' . strtolower($email), null, $w) >= self::MAX_FAILED
            || RateLimit::countIpPrefix($this->db, 'plogin:', $ip, $w) >= self::MAX_FAILED_PER_IP;
    }

    private function fail(string $email, string $ip): void
    {
        RateLimit::record($this->db, 'plogin:' . strtolower($email), $ip);
    }

    /**
     * Returns ['ok'=>true,'partner'=>row] or ['ok'=>false,'message'=>...]. A wrong password and an unknown email give the
     * same message. Correct password + not-approved status gives a status message (the person has proved who they are).
     */
    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        if ($this->throttled($email, $ip)) return ['ok' => false, 'message' => 'Too many failed attempts. Please wait 15 minutes and try again.'];
        $st = $this->db->prepare('SELECT * FROM partners WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        // unknown email: verify against a real dummy hash so the response time doesn't reveal which emails exist
        $hash = $p['password_hash'] ?? '$2y$12$1E2l6kL.LPAYQzWRXCkPB.zBSqKtMtl.MTJsiwzeYzKYh5UNWP7Bm';
        if (!$p || !Security::verifyPassword($password, $hash)) {
            $this->fail($email, $ip);
            return ['ok' => false, 'message' => 'Incorrect email or password.'];
        }
        if ($p['status'] !== 'approved') {
            $msg = match ($p['status']) {
                'pending' => 'Your application (' . $p['application_ref'] . ') is still being reviewed. You can sign in once it is approved.',
                'suspended' => 'This account is suspended. Please contact the platform team.',
                'rejected' => 'This application was not approved.',
                default => 'This account is no longer active.',
            };
            return ['ok' => false, 'message' => $msg];
        }
        // Mandatory email verification: the password is right, but an address that was never verified (an account
        // created before the check existed, or created directly by the platform owner) gets NO session until the
        // person enters a code sent to it. The caller starts that step; nothing here signs them in.
        if (empty($p['email_verified_at'])) {
            return ['ok' => false, 'verify' => true, 'partner' => $p, 'message' => 'Confirm your email address to finish signing in.'];
        }
        $this->establish($p);
        return ['ok' => true, 'partner' => $p];
    }

    /** Start the partner session for an approved partner whose email is verified. */
    public function establish(array $p): void
    {
        if ($p['status'] !== 'approved' || empty($p['email_verified_at'])) throw new \LogicException('Partner cannot be signed in.');
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        $_SESSION['partner'] = ['id' => (int)$p['id'], 'v' => (int)$p['session_version'], 'at' => time()];
        $this->db->prepare('UPDATE partners SET last_login_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $p['id']]);
        $this->row = $p; $this->loaded = true;
    }

    /**
     * Marks the partner's CURRENT address verified (after a one-time code to that address was accepted). The WHERE
     * includes the address, so a code sent before an admin correction can never verify a different address.
     */
    public function markEmailVerified(int $id, string $email): bool
    {
        $st = $this->db->prepare('UPDATE partners SET email_verified_at = ? WHERE id = ? AND email = ? AND email_verified_at IS NULL');
        $st->execute([date('Y-m-d H:i:s'), $id, strtolower(trim($email))]);
        return $st->rowCount() === 1;
    }

    /** The logged-in, still-approved partner — re-validated against the database on every request. */
    public function current(): ?array
    {
        if ($this->loaded) return $this->row;
        $this->loaded = true;
        $s = $_SESSION['partner'] ?? null;
        if (!is_array($s) || empty($s['id'])) return $this->row = null;
        if (time() - (int)($s['at'] ?? 0) > $this->lifetimeSeconds) { $this->logout(); return $this->row = null; }
        $st = $this->db->prepare('SELECT p.*, s.name AS state_name, s.code AS state_code, d.name AS district_name FROM partners p
                                    LEFT JOIN geo_states s ON s.id = p.state_id LEFT JOIN geo_districts d ON d.id = p.district_id WHERE p.id = ?');
        $st->execute([(int)$s['id']]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        // an unverified address never keeps a session (this also signs out sessions that existed before verification
        // became mandatory, so those partners verify at their next sign-in)
        if (!$p || $p['status'] !== 'approved' || (int)$p['session_version'] !== (int)$s['v'] || empty($p['email_verified_at'])) { $this->logout(); return $this->row = null; }
        return $this->row = $p;
    }

    public function logout(): void
    {
        unset($_SESSION['partner']);
        $this->row = null;
    }

    public function verifyPassword(array $p, string $password): bool
    {
        $st = $this->db->prepare('SELECT password_hash FROM partners WHERE id = ?');
        $st->execute([(int)$p['id']]);
        return Security::verifyPassword($password, (string)$st->fetchColumn());
    }

    public function changePassword(array $p, string $current, string $new, string $confirm, array $sec): void
    {
        if (!$this->verifyPassword($p, $current)) throw new ReferralException('Your current password is incorrect.');
        if (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) throw new ReferralException('Choose a password of at least 10 characters with letters and numbers.');
        if ($new !== $confirm) throw new ReferralException('The two passwords do not match.');
        $this->db->prepare('UPDATE partners SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')->execute([Security::hashPassword($new, $sec), $p['id']]);
        $st = $this->db->prepare('SELECT session_version FROM partners WHERE id = ?');
        $st->execute([$p['id']]);
        $_SESSION['partner']['v'] = (int)$st->fetchColumn(); // keep THIS session, sign out every other one
    }

    // ---- self-service password reset by emailed 6-digit code (hash stored, 15 min, 5 attempts) ----
    public function issueResetCode(string $email): ?array
    {
        $st = $this->db->prepare("SELECT id, email, full_name, reset_expires_at FROM partners WHERE email = ? AND status = 'approved'");
        $st->execute([strtolower(trim($email))]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) return null;
        if ($p['reset_expires_at'] && strtotime($p['reset_expires_at']) - 840 > time()) return null; // 60 s cooldown
        // at most 5 codes per account per day: each code allows 5 guesses, so this caps guessing at 25 a day per account
        // whatever IP addresses an attacker uses (the per-IP limit alone can be sidestepped by changing IP)
        if (RateLimit::count($this->db, 'preset:' . $p['id'], null, 86400) >= 5) return null;
        RateLimit::record($this->db, 'preset:' . $p['id'], '');
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->db->prepare('UPDATE partners SET reset_code_hash = ?, reset_expires_at = ?, reset_attempts = 0 WHERE id = ?')
            ->execute([password_hash($code, PASSWORD_BCRYPT), date('Y-m-d H:i:s', time() + 900), $p['id']]);
        return ['partner' => $p, 'code' => $code];
    }

    public function resetWithCode(string $email, string $code, string $new, string $confirm, array $sec): void
    {
        $st = $this->db->prepare("SELECT id, reset_code_hash, reset_expires_at, reset_attempts FROM partners WHERE email = ? AND status = 'approved'");
        $st->execute([strtolower(trim($email))]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        $generic = 'That code is invalid or has expired. Request a new one.';
        if (!$p || !$p['reset_code_hash'] || strtotime((string)$p['reset_expires_at']) < time() || (int)$p['reset_attempts'] >= 5) throw new ReferralException($generic);
        if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $p['reset_code_hash'])) {
            $this->db->prepare('UPDATE partners SET reset_attempts = reset_attempts + 1 WHERE id = ?')->execute([$p['id']]);
            throw new ReferralException($generic);
        }
        if (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) throw new ReferralException('Choose a password of at least 10 characters with letters and numbers.');
        if ($new !== $confirm) throw new ReferralException('The two passwords do not match.');
        $this->db->prepare('UPDATE partners SET password_hash = ?, reset_code_hash = NULL, reset_expires_at = NULL, reset_attempts = 0, session_version = session_version + 1 WHERE id = ?')
            ->execute([Security::hashPassword($new, $sec), $p['id']]);
    }
}
