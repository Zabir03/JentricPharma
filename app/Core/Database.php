<?php
namespace App\Core;

use PDO;
use PDOException;

/**
 * Thin PDO wrapper. Single shared connection per request.
 * Same query code works on MySQL (production) and SQLite (testing).
 */
class Database
{
    private static ?PDO $pdo = null;

    public static function connect(array $cfg): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        try {
            if ($cfg['driver'] === 'sqlite') {
                $dsn = 'sqlite:' . $cfg['sqlite_path'];
                self::$pdo = new PDO($dsn);
                self::$pdo->exec('PRAGMA foreign_keys = ON;');
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    $cfg['host'], $cfg['port'], $cfg['database'], $cfg['charset']
                );
                // PDO::ATTR_PERSISTENT (opt-in via cfg['persistent']) lets
                // PHP-FPM reuse one real MySQL connection per worker across
                // requests instead of reconnecting every time — the closest
                // thing to connection pooling available without an external
                // pooler in front. PDO::ATTR_TIMEOUT bounds how long a
                // connection attempt can hang. Both default to today's
                // exact behavior (no persistence, 5s timeout) unless
                // configured otherwise.
                $options = [
                    PDO::ATTR_PERSISTENT => !empty($cfg['persistent']),
                    PDO::ATTR_TIMEOUT    => $cfg['timeout'] ?? 5,
                ];
                self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
                // One clock for the whole app. Most timestamps are written by PHP in the app's time zone (config
                // app.timezone, India by default), but columns that default to CURRENT_TIMESTAMP and SQL NOW() use the
                // database server's own clock — about 3 hours behind India on the production host. That made a paid
                // signup look 3 hours older than it was (so a commission rule saved in the meantime did not apply to it)
                // and broke "wait a minute" cooldowns. Run the session at PHP's current UTC offset instead (an offset, not
                // a zone name, so it works without MySQL's time-zone tables).
                try {
                    self::$pdo->exec("SET time_zone = '" . (new \DateTime())->format('P') . "'");
                } catch (\Throwable $e) {
                    error_log('Could not align the database time zone: ' . $e->getMessage());
                }
            }

            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

            return self::$pdo;
        } catch (PDOException $e) {
            // Never leak credentials/DSN to the user
            http_response_code(500);
            // error_log() alone goes to PHP's server-level log, which on
            // shared hosting (e.g. InfinityFree) isn't reachable from the
            // control panel's file manager — leaving the on-screen "Check
            // storage/logs" instruction with nothing to actually check.
            // Also write to a file inside the app's own storage/logs/ (same
            // directory Mailer already writes mail.log to) so that
            // instruction is literally true and the real PDO message
            // (credentials aren't in it — PDOException::getMessage() never
            // includes the password) is one FTP/file-manager click away.
            $logLine = '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . PHP_EOL;
            @file_put_contents(__DIR__ . '/../../storage/logs/db-errors.log', $logLine, FILE_APPEND);
            error_log('DB connection failed: ' . $e->getMessage());
            die('Database connection error. Check storage/logs and your config.');
        }
    }

    /** For tests that need a fresh connection. */
    public static function reset(): void
    {
        self::$pdo = null;
    }
}
