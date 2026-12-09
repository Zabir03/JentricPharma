<?php
namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Proves that a person controls an email address BEFORE an account exists for it:
 *   - pharmacy_signup  the self-signup form (paid plans and the free Demo)
 *   - partner_apply    a State/District/Co-Super Admin application through an invitation link
 *   - partner_login    a partner's sign-in when their address was never verified (accounts created before this
 *                      check existed, or created directly by the platform owner)
 * Accounts that already have a login use App\Models\Verification (users.email_verified_at) instead.
 *
 * Security properties:
 *   - 6-digit code from random_int(); only its bcrypt hash is stored. The code is never logged, never returned in a
 *     response and never written anywhere except the email body.
 *   - Expires after 10 minutes; 5 guesses per code, counted with an atomic UPDATE so parallel requests cannot exceed it.
 *   - Requesting a new code retires this session's older unverified codes (no reuse of an old code).
 *   - 60-second resend cooldown and at most 8 codes per address per purpose per day (caps email flooding and
 *     guessing whatever the IP); at most 20 codes per IP address per hour.
 *   - Bound to the browser session by a random token kept in $_SESSION (only its SHA-256 is stored), so a code
 *     verified in one browser cannot be used to register from another.
 *   - A verified proof is valid for 60 minutes and only for the exact (normalised) address that was verified.
 */
final class EmailOtp
{
    public const PURPOSES = ['pharmacy_signup', 'partner_apply', 'partner_login'];
    private const CODE_TTL = 600;
    private const COOLDOWN = 60;
    private const MAX_PER_EMAIL_DAY = 8;
    private const MAX_PER_IP_HOUR = 20;
    private const MAX_ATTEMPTS = 5;
    public const PROOF_TTL = 3600;

    public function __construct(private PDO $db, private Mailer $mailer, private string $appName = 'JentricPharma') {}

    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function isValidEmail(string $email): bool
    {
        return strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function assertPurpose(string $purpose): void
    {
        if (!in_array($purpose, self::PURPOSES, true)) throw new \InvalidArgumentException('Unknown verification purpose.');
    }

    private function sessionHash(string $purpose, bool $create): ?string
    {
        $t = $_SESSION['_eotp'][$purpose] ?? null;
        if (!is_string($t) || strlen($t) !== 64) {
            if (!$create) return null;
            $t = bin2hex(random_bytes(32));
            $_SESSION['_eotp'][$purpose] = $t;
        }
        return hash('sha256', $t);
    }

    /**
     * Generate, store (hashed) and email a new code. Throws RuntimeException with a message that is safe to show.
     */
    public function send(string $purpose, string $email, string $ip): void
    {
        $this->assertPurpose($purpose);
        $email = self::normalize($email);
        if (!self::isValidEmail($email)) throw new RuntimeException('Enter a valid email address.');
        $now = time();

        $st = $this->db->prepare('SELECT COUNT(*) FROM email_otps WHERE ip = ? AND created_at >= ?');
        $st->execute([mb_substr($ip, 0, 45), date('Y-m-d H:i:s', $now - 3600)]);
        if ((int)$st->fetchColumn() >= self::MAX_PER_IP_HOUR) {
            throw new RuntimeException('Too many verification emails were requested from this connection. Please try again in an hour.');
        }
        $st = $this->db->prepare('SELECT COUNT(*) AS n, MAX(created_at) AS last FROM email_otps WHERE email = ? AND purpose = ? AND created_at >= ?');
        $st->execute([$email, $purpose, date('Y-m-d H:i:s', $now - 86400)]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'last' => null];
        if ((int)$r['n'] >= self::MAX_PER_EMAIL_DAY) {
            throw new RuntimeException('Too many codes were requested for this email address today. Please try again tomorrow.');
        }
        if ($r['last'] && ($now - strtotime((string)$r['last'])) < self::COOLDOWN) {
            $wait = self::COOLDOWN - ($now - strtotime((string)$r['last']));
            throw new RuntimeException("Please wait {$wait} seconds before requesting another code.");
        }

        $sh = $this->sessionHash($purpose, true);
        $stamp = date('Y-m-d H:i:s', $now);
        $this->db->prepare('UPDATE email_otps SET consumed_at = ? WHERE session_hash = ? AND purpose = ? AND verified_at IS NULL AND consumed_at IS NULL')
            ->execute([$stamp, $sh, $purpose]);

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->db->prepare('INSERT INTO email_otps (purpose, email, code_hash, session_hash, max_attempts, expires_at, ip, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$purpose, $email, password_hash($code, PASSWORD_BCRYPT), $sh, self::MAX_ATTEMPTS,
                date('Y-m-d H:i:s', $now + self::CODE_TTL), mb_substr($ip, 0, 45), $stamp]);
        $id = (int)$this->db->lastInsertId();

        $body = "Your {$this->appName} email verification code is: {$code}\n\n"
              . "Enter it on the page where you asked for it. It expires in 10 minutes and can be used once.\n\n"
              . "If you did not ask for this code, you can ignore this email. Never share this code with anyone; "
              . "{$this->appName} staff will never ask for it.";
        if (!$this->mailer->send($email, "{$this->appName} email verification code", $body)) {
            // nothing was delivered, so this attempt must not count against the person's limits
            $this->db->prepare('DELETE FROM email_otps WHERE id = ?')->execute([$id]);
            throw new RuntimeException('We could not send the email. Check the address and try again in a moment.');
        }
    }

    /**
     * Check a code for this session + address. Returns normally on success (idempotent once verified);
     * throws RuntimeException with a safe message otherwise.
     */
    public function verify(string $purpose, string $email, string $code): void
    {
        $this->assertPurpose($purpose);
        $email = self::normalize($email);
        $sh = $this->sessionHash($purpose, false);
        if ($sh === null) throw new RuntimeException('Request a verification code first.');

        $st = $this->db->prepare('SELECT * FROM email_otps WHERE session_hash = ? AND purpose = ? AND email = ? AND consumed_at IS NULL ORDER BY id DESC LIMIT 1');
        $st->execute([$sh, $purpose, $email]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('There is no active code for this email address. Request a new one.');
        if ($row['verified_at'] !== null) return;
        if (strtotime((string)$row['expires_at']) < time()) throw new RuntimeException('This code has expired. Request a new one.');

        // count the guess atomically: a parallel burst of requests cannot get more than max_attempts guesses
        $upd = $this->db->prepare('UPDATE email_otps SET attempts = attempts + 1 WHERE id = ? AND attempts < max_attempts AND verified_at IS NULL');
        $upd->execute([$row['id']]);
        if ($upd->rowCount() !== 1) throw new RuntimeException('Too many incorrect attempts. Request a new code.');

        $code = preg_replace('/\D+/', '', $code);
        if (strlen($code) !== 6 || !password_verify($code, (string)$row['code_hash'])) {
            $left = (int)$row['max_attempts'] - ((int)$row['attempts'] + 1);
            throw new RuntimeException('Incorrect code. ' . ($left > 0 ? $left . ' attempt' . ($left === 1 ? '' : 's') . ' left.' : 'Request a new code.'));
        }
        $this->db->prepare('UPDATE email_otps SET verified_at = ? WHERE id = ? AND verified_at IS NULL')
            ->execute([date('Y-m-d H:i:s'), $row['id']]);
    }

    /** The verified-at time if THIS session verified exactly this address within the proof window, else null. */
    public function proof(string $purpose, string $email): ?string
    {
        $this->assertPurpose($purpose);
        $sh = $this->sessionHash($purpose, false);
        if ($sh === null) return null;
        $st = $this->db->prepare('SELECT verified_at FROM email_otps
                                   WHERE session_hash = ? AND purpose = ? AND email = ? AND verified_at IS NOT NULL
                                     AND consumed_at IS NULL AND verified_at >= ?
                                   ORDER BY id DESC LIMIT 1');
        $st->execute([$sh, $purpose, self::normalize($email), date('Y-m-d H:i:s', time() - self::PROOF_TTL)]);
        $v = $st->fetchColumn();
        return $v !== false ? (string)$v : null;
    }

    /** Use up this session's proof for the address (after the account has been created). */
    public function consume(string $purpose, string $email): void
    {
        $this->assertPurpose($purpose);
        $sh = $this->sessionHash($purpose, false);
        if ($sh !== null) {
            $this->db->prepare('UPDATE email_otps SET consumed_at = ? WHERE session_hash = ? AND purpose = ? AND email = ? AND consumed_at IS NULL')
                ->execute([date('Y-m-d H:i:s'), $sh, $purpose, self::normalize($email)]);
        }
        unset($_SESSION['_eotp'][$purpose]);
    }
}
