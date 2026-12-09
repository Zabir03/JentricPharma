<?php
namespace App\Core;

/**
 * Server-verified arithmetic CAPTCHA for the public sign-up form.
 *
 * - Challenges are generated here and stored ONLY in the server-side PHP
 *   session ($_SESSION['_captcha']), keyed by an unpredictable 128-bit id.
 *   The browser only ever receives the id and the question text — never the
 *   answer (no hidden field, no cookie, no API response carries it).
 * - Single use: verify() always deletes the challenge it looks at, whether
 *   the answer was right or wrong, so each question allows exactly one
 *   guess. A malformed answer also consumes it. Only an EMPTY answer is
 *   rejected without consuming (nothing is learned from it).
 * - Expiry: TTL_SECONDS after issue. Expired entries are pruned on every
 *   issue()/verify(), and at most MAX_PER_SESSION live challenges are kept
 *   (oldest dropped first), so the session never grows unbounded.
 * - refresh($oldId) invalidates the old challenge before issuing a new one.
 *
 * No database, no external service, no dependency: one session read/write
 * per call, so it adds effectively nothing to request time.
 */
final class MathCaptcha
{
    public const TTL_SECONDS = 900;      // 15 minutes — long enough to fill in the form
    public const MAX_PER_SESSION = 5;    // a few open tabs at most
    private const KEY = '_captcha';

    public const OK = 'ok';
    public const MISSING = 'missing';    // no id or no answer given
    public const EXPIRED = 'expired';    // unknown / tampered / already used / timed out
    public const WRONG = 'wrong';        // wrong or malformed answer

    /** User-facing message for each failure status. */
    public static function message(string $status): string
    {
        return match ($status) {
            self::MISSING => 'Please solve the security question.',
            self::EXPIRED => 'Your security question has expired. Please generate a new one.',
            default => 'Incorrect answer. Please try again.',
        };
    }

    /**
     * Create a new challenge in the session.
     * @return array{id:string, question:string} — safe to send to the browser.
     */
    public static function issue(?int $now = null): array
    {
        $now ??= time();
        self::prune($now);
        [$question, $answer] = self::makeQuestion();
        $id = bin2hex(random_bytes(16));
        $_SESSION[self::KEY][$id] = ['a' => (string)$answer, 'e' => $now + self::TTL_SECONDS];
        while (count($_SESSION[self::KEY]) > self::MAX_PER_SESSION) {
            array_shift($_SESSION[self::KEY]); // insertion order = oldest first
        }
        return ['id' => $id, 'question' => $question];
    }

    /** Invalidate $oldId (if it belongs to this session) and issue a new challenge. */
    public static function refresh(?string $oldId, ?int $now = null): array
    {
        if (is_string($oldId) && self::validId($oldId)) {
            unset($_SESSION[self::KEY][$oldId]);
        }
        return self::issue($now);
    }

    /**
     * Check an answer. Returns one of OK / MISSING / EXPIRED / WRONG.
     * Consumes the challenge (single use) unless the answer was empty.
     */
    public static function verify($id, $answer, ?int $now = null): string
    {
        $now ??= time();
        self::prune($now);
        // An array/object "answer" is malformed (consumed below), not missing.
        $malformed = $answer !== null && !is_scalar($answer);
        $answer = is_scalar($answer) ? trim((string)$answer) : '';
        if (!is_string($id) || $id === '' || ($answer === '' && !$malformed)) {
            return self::MISSING;
        }
        if (!self::validId($id) || !isset($_SESSION[self::KEY][$id])) {
            return self::EXPIRED;
        }
        $entry = $_SESSION[self::KEY][$id];
        unset($_SESSION[self::KEY][$id]); // single use, right or wrong
        if ((int)$entry['e'] < $now) {
            return self::EXPIRED;
        }
        // Answers are small non-negative integers; anything else is wrong (but still consumed).
        if ($malformed || !preg_match('/^\d{1,4}$/', $answer)) {
            return self::WRONG;
        }
        return hash_equals($entry['a'], (string)(int)$answer) ? self::OK : self::WRONG;
    }

    /**
     * A random everyday-sized question: two or three numbers, + and/or −,
     * every intermediate and final result between 0 and 30.
     * @return array{0:string, 1:int} [question text, answer]
     */
    public static function makeQuestion(): array
    {
        $count = random_int(2, 3);
        $total = random_int(2, 20);
        $parts = [(string)$total];
        for ($i = 1; $i < $count; $i++) {
            $canSubtract = $total >= 2;
            $canAdd = $total <= 29;
            if ($canSubtract && (!$canAdd || random_int(0, 1) === 1)) {
                $n = random_int(1, min(9, $total - 1));
                $total -= $n;
                $parts[] = '- ' . $n;
            } else {
                $n = random_int(1, min(9, 30 - $total));
                $total += $n;
                $parts[] = '+ ' . $n;
            }
        }
        return [implode(' ', $parts) . ' = ?', $total];
    }

    private static function validId(string $id): bool
    {
        return (bool)preg_match('/^[a-f0-9]{32}$/', $id);
    }

    private static function prune(int $now): void
    {
        if (!isset($_SESSION[self::KEY]) || !is_array($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = [];
            return;
        }
        foreach ($_SESSION[self::KEY] as $k => $entry) {
            if (!is_array($entry) || (int)($entry['e'] ?? 0) < $now) {
                unset($_SESSION[self::KEY][$k]);
            }
        }
    }
}
