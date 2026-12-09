<?php
namespace App\Core;

use PDO;

/**
 * Authentication & session state.
 * Knows who is logged in, their role, and which pharmacy they belong to.
 */
class Auth
{
    /** Failed attempts allowed (per email, and separately per IP) within the window below. */
    private const MAX_FAILED_ATTEMPTS = 8;
    private const THROTTLE_WINDOW_MINUTES = 15;

    /** Memoised result of check() for the life of this request — avoids re-querying on every requireRole()/requireArea() call. */
    private ?bool $checked = null;
    private bool $emailVerified = true;
    /** Memoised user() row for this request — the layout, requireArea() and canAccessArea() each ask for it. */
    private ?array $userRow = null;

    public function __construct(private PDO $db, private ?int $sessionLifetimeSeconds = null) {}

    /**
     * Attempt login. Returns the user row on success, null on failure.
     * Uses a single query then verifies the hash in PHP so timing
     * doesn't reveal whether the email exists. A suspended pharmacy's
     * owner/staff cannot log in even with a correct password (mirrors the
     * "This account is deactivated" style failure other apps use — reported
     * generically as invalid credentials so it doesn't leak account state
     * to someone probing without valid credentials).
     */
    public function attempt(string $email, string $password): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name, p.status AS pharmacy_status, p.deleted_at AS pharmacy_deleted_at
               FROM users u
               JOIN roles r ON r.id = u.role_id
               LEFT JOIN pharmacies p ON p.id = u.pharmacy_id
              WHERE u.email = :email AND u.status = "active"
              LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !Security::verifyPassword($password, $user['password_hash'])) {
            return null;
        }
        // A soft-deleted pharmacy blocks login the same way a suspended one
        // does — same generic failure, so neither state is distinguishable
        // from a wrong password to someone probing without valid credentials.
        if ($user['pharmacy_status'] === 'suspended' || $user['pharmacy_deleted_at'] !== null) {
            return null;
        }

        $this->establishSession($user);

        // Update last login (best-effort)
        $upd = $this->db->prepare('UPDATE users SET last_login_at = :now WHERE id = :id');
        $upd->execute(['now' => date('Y-m-d H:i:s'), 'id' => $user['id']]);

        return $user;
    }

    /**
     * Sets the session variables for a given user row — the exact same
     * logic attempt() has always used, extracted so other flows (like
     * automatic account activation right after a paid signup) can log a
     * user in without re-checking their password, which they just proved
     * moments ago by paying with a verified transaction.
     */
    public function establishSession(array $user): void
    {
        // Prevent session fixation (only if a session is actually active)
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $this->userRow = null;
        $_SESSION['user_id']      = (int) $user['id'];
        $_SESSION['role_slug']    = $user['role_slug'];
        $_SESSION['pharmacy_id']  = $user['pharmacy_id'] !== null ? (int) $user['pharmacy_id'] : null;
        $_SESSION['user_name']    = $user['name'];
        $_SESSION['logged_in_at'] = time();
        // session_token lets an owner force a staff re-login by rotating it
        $_SESSION['session_token'] = $user['session_token'] ?? null;
    }

    public function logout(): void
    {
        $this->userRow = null;
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            session_destroy();
        }
    }

    public function check(): bool
    {
        // Memoised: requireRole()/requireArea() and friends both call this
        // on every route; only the first call in a request needs to hit
        // the DB, since $_SESSION can't change mid-request from elsewhere.
        if ($this->checked !== null) return $this->checked;

        if (empty($_SESSION['user_id'])) return $this->checked = false;

        // Absolute session lifetime, if configured — independent of the
        // session_token check below (so it applies even to sessions that
        // never had a token, e.g. an owner who's never changed their
        // password since account creation).
        if ($this->sessionLifetimeSeconds !== null && !empty($_SESSION['logged_in_at'])
            && (time() - (int)$_SESSION['logged_in_at']) > $this->sessionLifetimeSeconds) {
            $this->logout();
            return $this->checked = false;
        }

        // Always re-validate against the DB (not only when a session_token
        // was recorded) — this is what makes both staff/owner deactivation
        // AND pharmacy suspension/deletion take effect on the very next
        // request, even for older sessions created before a session_token
        // existed.
        $stmt = $this->db->prepare(
            'SELECT u.session_token, u.status, u.email_verified_at, p.status AS pharmacy_status, p.deleted_at AS pharmacy_deleted_at
               FROM users u LEFT JOIN pharmacies p ON p.id = u.pharmacy_id
              WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $row = $stmt->fetch();
        if (!$row || $row['status'] !== 'active' || $row['pharmacy_status'] === 'suspended' || $row['pharmacy_deleted_at'] !== null) {
            $this->logout();
            return $this->checked = false;
        }
        $this->emailVerified = !empty($row['email_verified_at']);
        // If a session_token was recorded, it must still match the DB.
        // Rotating the token (password reset / staff deactivation) forces
        // a re-login for that one session without affecting anyone else's.
        if (array_key_exists('session_token', $_SESSION) && $_SESSION['session_token'] !== null
            && $row['session_token'] !== $_SESSION['session_token']) {
            $this->logout();
            return $this->checked = false;
        }
        return $this->checked = true;
    }

    public function user(): ?array
    {
        if (!$this->check()) return null;
        if ($this->userRow !== null && (int)$this->userRow['id'] === (int)$_SESSION['user_id']) return $this->userRow;
        $stmt = $this->db->prepare(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $_SESSION['user_id']]);
        return $this->userRow = ($stmt->fetch() ?: null);
    }

    public function roleSlug(): ?string
    {
        return $_SESSION['role_slug'] ?? null;
    }

    public function pharmacyId(): ?int
    {
        return $_SESSION['pharmacy_id'] ?? null;
    }

    public function hasRole(string ...$slugs): bool
    {
        return in_array($this->roleSlug(), $slugs, true);
    }

    /**
     * True if this session's email is verified, or the account is exempt
     * (super_admin). Only meaningful after check()/user() has run this
     * request (they populate this from the same DB row check() already
     * fetches — no extra query). Backing for AccessControl::requireLogin()
     * so a logged-in-but-unverified account can't just navigate straight
     * past the OTP-verification gate to use the app.
     */
    public function emailVerified(): bool
    {
        return $this->hasRole('super_admin') || $this->emailVerified;
    }

    /**
     * True if either this email or this IP has hit the failed-attempt
     * limit within the throttle window — the caller should refuse to
     * even check the password and show a "try again later" message.
     * Checking both keys stops one attacker spraying many emails from one
     * IP, and stops distributed attempts against one target account.
     */
    public function tooManyFailedAttempts(string $email, string $ip): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts
              WHERE (email = :email OR ip_address = :ip)
                AND created_at >= :since'
        );
        $stmt->execute([
            'email' => $email,
            'ip'    => $ip,
            'since' => date('Y-m-d H:i:s', time() - self::THROTTLE_WINDOW_MINUTES * 60),
        ]);
        return (int)$stmt->fetchColumn() >= self::MAX_FAILED_ATTEMPTS;
    }

    /** Record one failed login attempt (called only after a wrong email/password). */
    public function recordFailedAttempt(string $email, string $ip): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (email, ip_address, created_at) VALUES (:email, :ip, :now)'
        );
        $stmt->execute(['email' => $email, 'ip' => $ip, 'now' => date('Y-m-d H:i:s')]);
    }
}
