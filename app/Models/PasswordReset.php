<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\Security;
use App\Core\Mailer;

/**
 * Password reset / change logic, shared by three flows:
 *   1. Super Admin resets a pharmacy owner's password.
 *   2. A user changes their own password (needs current password).
 *   3. Forgot-password: email a 6-digit OTP, then set a new password.
 *
 * All paths rotate the user's session_token so any existing logins are
 * invalidated (force re-login with the new password).
 */
class PasswordReset
{
    private const OTP_TTL = 900;        // 15 minutes
    private const MAX_ATTEMPTS = 5;
    private const RESEND_COOLDOWN = 60; // seconds

    public function __construct(
        private PDO $db,
        private array $securityConfig,
        private ?Mailer $mailer = null
    ) {}

    // ---- shared: write a new password + rotate session ----

    private function applyNewPassword(int $userId, string $newPassword): void
    {
        if (strlen($newPassword) < 8) {
            throw new RuntimeException('Password must be at least 8 characters.');
        }
        $hash = Security::hashPassword($newPassword, $this->securityConfig);
        $newToken = bin2hex(random_bytes(16));
        $this->db->prepare(
            'UPDATE users SET password_hash = :h, session_token = :t WHERE id = :id'
        )->execute(['h' => $hash, 't' => $newToken, 'id' => $userId]);
    }

    // ---- 1. Super Admin resets an owner's password ----

    /**
     * Reset the password of a pharmacy OWNER (role pharmacy_owner). Returns
     * the user row so the caller can show/email the new password.
     */
    public function adminResetOwner(int $userId, string $newPassword): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.*, r.slug AS role_slug FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id LIMIT 1"
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
        if (!$user) {
            throw new RuntimeException('User not found.');
        }
        if ($user['role_slug'] !== 'pharmacy_owner') {
            throw new RuntimeException('This account is not a pharmacy owner.');
        }
        $this->applyNewPassword($userId, $newPassword);
        return $user;
    }

    /** Find an owner by pharmacy (for the admin reset UI). */
    public function ownerOfPharmacy(int $pharmacyId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT u.* FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.pharmacy_id = :pid AND r.slug = 'pharmacy_owner'
              ORDER BY u.id ASC LIMIT 1"
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    // ---- 2. User changes their own password ----

    public function changeOwn(int $userId, string $currentPassword, string $newPassword): void
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('User not found.');
        }
        if (!Security::verifyPassword($currentPassword, $row['password_hash'])) {
            throw new RuntimeException('Your current password is incorrect.');
        }
        if ($currentPassword === $newPassword) {
            throw new RuntimeException('New password must be different from the current one.');
        }
        $this->applyNewPassword($userId, $newPassword);
    }

    // ---- 3. Forgot password (OTP by email) ----

    /**
     * Issue a reset OTP to the email if an account exists. To avoid leaking
     * which emails are registered, callers should show the same message
     * whether or not the account exists; this returns true if sent.
     */
    public function requestReset(string $email): bool
    {
        $stmt = $this->db->prepare('SELECT id, name FROM users WHERE email = :e AND status = "active" LIMIT 1');
        $stmt->execute(['e' => $email]);
        $user = $stmt->fetch();
        if (!$user) {
            return false; // caller still shows a neutral message
        }
        $userId = (int)$user['id'];

        // cooldown
        $recent = $this->db->prepare(
            "SELECT created_at FROM verifications
              WHERE user_id = :uid AND purpose = 'reset_password' AND consumed_at IS NULL
              ORDER BY id DESC LIMIT 1"
        );
        $recent->execute(['uid' => $userId]);
        $last = $recent->fetchColumn();
        if ($last && (time() - strtotime($last)) < self::RESEND_COOLDOWN) {
            throw new RuntimeException('Please wait a minute before requesting another code.');
        }
        // daily cap: every new code brings MAX_ATTEMPTS fresh guesses, so without a cap someone could request a code a minute
        // and make ~7,000 guesses a day at a 6-digit code. 5 codes a day keeps it to 25 guesses. Over the cap the caller shows
        // the same neutral "if the account exists, a code was sent" message, so this reveals nothing.
        $today = $this->db->prepare(
            "SELECT COUNT(*) FROM verifications WHERE user_id = :uid AND purpose = 'reset_password' AND created_at >= :since"
        );
        $today->execute(['uid' => $userId, 'since' => date('Y-m-d H:i:s', time() - 86400)]);
        if ((int)$today->fetchColumn() >= 5) {
            return false;
        }

        // invalidate older reset codes
        $this->db->prepare(
            "UPDATE verifications SET consumed_at = :now
              WHERE user_id = :uid AND purpose = 'reset_password' AND consumed_at IS NULL"
        )->execute(['now' => date('Y-m-d H:i:s'), 'uid' => $userId]);

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = password_hash($code, PASSWORD_BCRYPT);
        $expires = date('Y-m-d H:i:s', time() + self::OTP_TTL);
        $this->db->prepare(
            "INSERT INTO verifications
               (user_id, channel, destination, token_hash, purpose, max_attempts, expires_at)
             VALUES (:uid, 'email', :dest, :hash, 'reset_password', :max, :exp)"
        )->execute(['uid' => $userId, 'dest' => $email, 'hash' => $hash,
                    'max' => self::MAX_ATTEMPTS, 'exp' => $expires]);

        if ($this->mailer) {
            $body = "Your JentricPharma password reset code is: $code\n\n"
                  . "It expires in 15 minutes. If you didn't request this, you can ignore this email.";
            $this->mailer->send($email, 'JentricPharma password reset code', $body);
        }
        return true;
    }

    /** Verify the reset OTP and set the new password. */
    public function confirmReset(string $email, string $code, string $newPassword): void
    {
        $stmt = $this->db->prepare(
            "SELECT v.*, u.id AS uid FROM verifications v
               JOIN users u ON u.id = v.user_id
              WHERE u.email = :e AND v.purpose = 'reset_password' AND v.consumed_at IS NULL
              ORDER BY v.id DESC LIMIT 1"
        );
        $stmt->execute(['e' => $email]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('No active reset request. Please request a new code.');
        }
        if (strtotime($row['expires_at']) < time()) {
            throw new RuntimeException('Code expired. Please request a new one.');
        }
        if ((int)$row['attempts'] >= (int)$row['max_attempts']) {
            throw new RuntimeException('Too many attempts. Please request a new code.');
        }
        $this->db->prepare('UPDATE verifications SET attempts = attempts + 1 WHERE id = :id')
                 ->execute(['id' => $row['id']]);

        if (!password_verify(trim($code), $row['token_hash'])) {
            $left = (int)$row['max_attempts'] - ((int)$row['attempts'] + 1);
            throw new RuntimeException('Incorrect code.' . ($left > 0 ? " $left attempts left." : ''));
        }

        // valid -> set password, consume code
        $this->applyNewPassword((int)$row['uid'], $newPassword);
        $this->db->prepare('UPDATE verifications SET consumed_at = :now WHERE id = :id')
                 ->execute(['now' => date('Y-m-d H:i:s'), 'id' => $row['id']]);
    }
}
