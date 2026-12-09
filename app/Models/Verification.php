<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\Mailer;

/**
 * Email verification service.
 *
 * Security properties:
 *  - OTP is random (6 digits) and the stored value is HASHED, so a DB
 *    leak never exposes a usable code.
 *  - Codes expire (default 15 min) and have a max attempt count, so they
 *    can't be brute-forced.
 *  - Issuing a new code invalidates older un-consumed ones for that user.
 *  - verify() uses hash_equals (constant-time) to avoid timing attacks.
 *  - A cooldown prevents rapid re-send spamming.
 */
class Verification
{
    private const CODE_TTL    = 900;  // 15 minutes
    private const RESEND_COOLDOWN = 60; // seconds between sends
    private const MAX_ATTEMPTS = 5;
    private const MAX_PER_DAY = 8;    // codes per account per 24 h (caps email flooding and total guesses)

    public function __construct(private PDO $db, private Mailer $mailer) {}

    /** True if the user's email is already verified. */
    public function isVerified(int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT email_verified_at FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        return !empty($stmt->fetchColumn());
    }

    /**
     * Issue and send a fresh verification code.
     * @throws RuntimeException on cooldown or send failure
     */
    public function issue(int $userId, string $email, string $appName = 'JentricPharma'): void
    {
        // cooldown: refuse if a code was issued very recently
        // (per destination: after a mistyped address is corrected, the first code to the NEW address is not delayed;
        // the daily cap below still limits the total per account)
        $recent = $this->db->prepare(
            "SELECT created_at FROM verifications
              WHERE user_id = :uid AND purpose = 'verify_email' AND consumed_at IS NULL AND destination = :dest
              ORDER BY id DESC LIMIT 1"
        );
        $recent->execute(['uid' => $userId, 'dest' => $email]);
        $last = $recent->fetchColumn();
        if ($last && (time() - strtotime($last)) < self::RESEND_COOLDOWN) {
            $wait = self::RESEND_COOLDOWN - (time() - strtotime($last));
            throw new RuntimeException("Please wait {$wait}s before requesting another code.");
        }
        $day = $this->db->prepare("SELECT COUNT(*) FROM verifications WHERE user_id = :uid AND purpose = 'verify_email' AND created_at >= :since");
        $day->execute(['uid' => $userId, 'since' => date('Y-m-d H:i:s', time() - 86400)]);
        if ((int)$day->fetchColumn() >= self::MAX_PER_DAY) {
            throw new RuntimeException('Too many codes were requested today. Please try again tomorrow.');
        }

        // invalidate previous un-consumed codes
        $this->db->prepare(
            "UPDATE verifications SET consumed_at = :now
              WHERE user_id = :uid AND purpose = 'verify_email' AND consumed_at IS NULL"
        )->execute(['now' => date('Y-m-d H:i:s'), 'uid' => $userId]);

        // generate a 6-digit code, store only its hash
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = password_hash($code, PASSWORD_BCRYPT);
        $expires = date('Y-m-d H:i:s', time() + self::CODE_TTL);

        $this->db->prepare(
            "INSERT INTO verifications
               (user_id, channel, destination, token_hash, purpose, max_attempts, expires_at)
             VALUES (:uid, 'email', :dest, :hash, 'verify_email', :max, :exp)"
        )->execute([
            'uid' => $userId, 'dest' => $email, 'hash' => $hash,
            'max' => self::MAX_ATTEMPTS, 'exp' => $expires,
        ]);

        $body = "Your $appName verification code is: $code\n\n"
              . "It expires in 15 minutes. If you didn't request this, ignore this email.";
        if (!$this->mailer->send($email, "$appName email verification", $body)) {
            throw new RuntimeException('Could not send the verification email. Try again later.');
        }
    }

    /**
     * Check a submitted code. Returns true and marks the user verified on
     * success; throws with a reason on failure.
     */
    public function verify(int $userId, string $code): bool
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM verifications
              WHERE user_id = :uid AND purpose = 'verify_email' AND consumed_at IS NULL
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('No active verification code. Request a new one.');
        }
        if (strtotime($row['expires_at']) < time()) {
            throw new RuntimeException('Code expired. Request a new one.');
        }
        if ((int)$row['attempts'] >= (int)$row['max_attempts']) {
            throw new RuntimeException('Too many attempts. Request a new code.');
        }

        // A code only proves the address it was sent to. If the account's address was corrected after this code was
        // issued, the old code must not verify the new address.
        $cur = $this->db->prepare('SELECT email FROM users WHERE id = :id');
        $cur->execute(['id' => $userId]);
        if (strcasecmp((string)$cur->fetchColumn(), (string)$row['destination']) !== 0) {
            throw new RuntimeException('This code was sent to a different email address. Request a new one.');
        }

        // count this attempt atomically, so parallel submissions cannot get more than max_attempts guesses
        $inc = $this->db->prepare('UPDATE verifications SET attempts = attempts + 1 WHERE id = :id AND attempts < max_attempts');
        $inc->execute(['id' => $row['id']]);
        if ($inc->rowCount() !== 1) {
            throw new RuntimeException('Too many attempts. Request a new code.');
        }

        $code = trim($code);
        if (!password_verify($code, $row['token_hash'])) {
            $left = (int)$row['max_attempts'] - ((int)$row['attempts'] + 1);
            throw new RuntimeException('Incorrect code.' . ($left > 0 ? " $left attempts left." : ' No attempts left.'));
        }

        // success: consume the code + mark the user verified
        $now = date('Y-m-d H:i:s');
        $this->db->prepare('UPDATE verifications SET consumed_at = :now WHERE id = :id')
                 ->execute(['now' => $now, 'id' => $row['id']]);
        // only stamp the account if it still has the address the code was sent to (closes a change-then-verify race)
        $this->db->prepare('UPDATE users SET email_verified_at = :now WHERE id = :uid AND email = :dest AND email_verified_at IS NULL')
                 ->execute(['now' => $now, 'uid' => $userId, 'dest' => $row['destination']]);
        return true;
    }
}
