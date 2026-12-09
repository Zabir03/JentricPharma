<?php
namespace App\Core;

/**
 * Mailer — a pluggable email sender.
 *
 * The app codes against the Mailer interface, never a specific provider.
 * Ship with LogMailer (writes emails to a file) so the whole verification
 * flow works in development/testing with NO mail account. To go live, drop
 * in a real implementation (SMTP, SendGrid, SES) — only send() changes.
 */
interface Mailer
{
    /**
     * @param array{filename:string,mime:string,content:string}|null $attachment
     *        Optional single attachment (e.g. a PDF receipt). Omitted/null
     *        keeps every existing caller's behavior exactly as it was —
     *        this parameter is additive only.
     * @param bool $isHtml Send $body as text/html instead of text/plain.
     *        Defaults to false so every existing caller (OTP, password
     *        reset, the original plain-text cron reminders) is completely
     *        unaffected — this parameter is additive only.
     * @return bool true if accepted for delivery
     */
    public function send(string $to, string $subject, string $body, ?array $attachment = null, bool $isHtml = false): bool;
}

/**
 * Shared factory: pick SmtpMailer vs LogMailer from config['mail'], the same
 * logic public/index.php's makeMailer() already used inline. Centralised
 * here so both the web app and CLI scripts (e.g. cron/reminders.php, which
 * has no access to public/index.php's local function) build a mailer the
 * same way, with SMTP misconfiguration always falling back to the log
 * instead of fatally breaking the caller.
 */
final class MailerFactory
{
    public static function make(array $mailConfig, string $appEnv = 'local'): Mailer
    {
        if (($mailConfig['driver'] ?? 'log') === 'smtp' && !empty($mailConfig['host'])) {
            return new SmtpMailer($mailConfig);
        }
        // In production a missing mail host must fail visibly ("could not send the email") instead of quietly writing
        // verification and password-reset codes into a log file on the server.
        if ($appEnv === 'production') return new UnconfiguredMailer();
        return new LogMailer(__DIR__ . '/../../storage/logs/mail.log');
    }
}

/** Production fallback when no mail host is configured: never stores message bodies, always reports failure. */
final class UnconfiguredMailer implements Mailer
{
    public function send(string $to, string $subject, string $body, ?array $attachment = null, bool $isHtml = false): bool
    {
        error_log('Mail not sent: MAIL_HOST is not configured (subject: ' . mb_substr($subject, 0, 80) . ')');
        return false;
    }
}

/**
 * LogMailer — writes each email to storage/logs/mail.log instead of
 * sending it. Perfect for local dev: you can read the OTP from the log.
 */
class LogMailer implements Mailer
{
    public function __construct(private string $logFile) {}

    public function send(string $to, string $subject, string $body, ?array $attachment = null, bool $isHtml = false): bool
    {
        $entry = sprintf(
            "----- %s -----\nTo: %s\nSubject: %s\nContent-Type: %s\n\n%s\n\n",
            date('Y-m-d H:i:s'), $to, $subject, $isHtml ? 'text/html' : 'text/plain', $body
        );
        if ($attachment !== null) {
            $entry .= sprintf(
                "[attachment: %s, %s, %d bytes]\n\n",
                $attachment['filename'] ?? 'attachment',
                $attachment['mime'] ?? 'application/octet-stream',
                strlen($attachment['content'] ?? '')
            );
        }
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        return file_put_contents($this->logFile, $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}

/**
 * SmtpMailer — STUB showing where a real provider plugs in.
 * Implement send() with your SMTP library / API of choice. Until then it
 * throws, so you don't silently think mail is going out when it isn't.
 */
/**
 * SmtpMailer — a dependency-free SMTP client (raw sockets).
 *
 * No PHPMailer / composer needed, so it runs on minimal hosts. Supports
 * STARTTLS (port 587) and implicit TLS (port 465) with LOGIN auth, which
 * covers the common free providers (Brevo/SendinBlue, Gmail, Mailgun SMTP).
 *
 * Config keys: host, port, username, password, from_email, from_name,
 *              encryption ('tls' for 587 STARTTLS, 'ssl' for 465), timeout.
 */
class SmtpMailer implements Mailer
{
    public function __construct(private array $config) {}

    public function send(string $to, string $subject, string $body, ?array $attachment = null, bool $isHtml = false): bool
    {
        $host = trim($this->config['host'] ?? '');
        $port = (int)($this->config['port'] ?? 587);
        $user = trim($this->config['username'] ?? '');
        // Provider "app passwords" (e.g. Gmail's) are shown/copy-pasted as
        // four space-separated groups (e.g. "abcd efgh ijkl mnop") purely
        // for readability — the real credential has no spaces, and SMTP
        // AUTH rejects it verbatim as an invalid password. Strip all
        // whitespace, not just leading/trailing, so a pasted-with-spaces
        // app password still authenticates.
        $pass = preg_replace('/\s+/', '', $this->config['password'] ?? '');
        $fromEmail = $this->config['from_email'] ?? $user;
        $fromName = $this->config['from_name'] ?? 'JentricPharma';
        $enc = $this->config['encryption'] ?? 'tls';
        $timeout = (int)($this->config['timeout'] ?? 15);

        if ($host === '' || $user === '' || $pass === '') {
            error_log('SmtpMailer: SMTP is not configured (host/username/password missing).');
            return false;
        }

        // For port 465 use implicit TLS from the start.
        $transport = ($enc === 'ssl' || $port === 465) ? "ssl://$host" : $host;
        $errno = 0; $errstr = '';
        $fp = @stream_socket_client("$transport:$port", $errno, $errstr, $timeout);
        if (!$fp) {
            error_log("SmtpMailer: SMTP connect failed: $errstr ($errno)");
            return false;
        }
        stream_set_timeout($fp, $timeout);

        $read = function () use ($fp) {
            $data = '';
            while ($line = fgets($fp, 515)) {
                $data .= $line;
                // a space in the 4th char means the final line of the reply
                if (isset($line[3]) && $line[3] === ' ') break;
            }
            return $data;
        };
        $cmd = function ($c) use ($fp, $read) {
            fwrite($fp, $c . "\r\n");
            return $read();
        };
        $expect = function ($resp, $code) use ($fp) {
            if (strpos($resp, (string)$code) !== 0) {
                fclose($fp);
                throw new \RuntimeException("SMTP error: expected $code, got: " . trim($resp));
            }
        };

        try {
            $expect($read(), 220);
            $ehloHost = $this->config['ehlo'] ?? 'localhost';
            $resp = $cmd("EHLO $ehloHost");
            $expect($resp, 250);

            // STARTTLS upgrade for port 587
            if ($enc === 'tls' && $port !== 465) {
                $expect($cmd('STARTTLS'), 220);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    fclose($fp);
                    throw new \RuntimeException('STARTTLS negotiation failed.');
                }
                $expect($cmd("EHLO $ehloHost"), 250);
            }

            // AUTH LOGIN
            $expect($cmd('AUTH LOGIN'), 334);
            $expect($cmd(base64_encode($user)), 334);
            $expect($cmd(base64_encode($pass)), 235);

            // envelope
            $expect($cmd("MAIL FROM:<$fromEmail>"), 250);
            $expect($cmd("RCPT TO:<$to>"), 250);
            $expect($cmd('DATA'), 354);

            // headers + body, dot-stuffed
            $headers  = "From: " . $this->encodeHeader($fromName) . " <$fromEmail>\r\n";
            $headers .= "To: <$to>\r\n";
            $headers .= "Subject: " . $this->encodeHeader($subject) . "\r\n";
            $headers .= "MIME-Version: 1.0\r\n";

            $hasAttachment = $attachment !== null && !empty($attachment['content']);
            if ($hasAttachment) {
                // Unchanged plain-text path stays exactly as it was below;
                // this branch only runs when a caller explicitly opts in by
                // passing an attachment (currently: the subscription receipt
                // email), so every existing send() call is unaffected.
                $boundary = 'b' . bin2hex(random_bytes(16));
                $headers .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n";
                $headers .= "Date: " . date('r') . "\r\n";
                $mimeBody = $this->buildMultipartBody($boundary, $body, $attachment, $isHtml);
                $data = $headers . "\r\n" . $this->dotStuff($mimeBody) . "\r\n.";
            } else {
                $headers .= 'Content-Type: ' . ($isHtml ? 'text/html' : 'text/plain') . "; charset=UTF-8\r\n";
                $headers .= "Content-Transfer-Encoding: 8bit\r\n";
                $headers .= "Date: " . date('r') . "\r\n";
                $data = $headers . "\r\n" . $this->dotStuff($body) . "\r\n.";
            }
            $expect($cmd($data), 250);
            $cmd('QUIT');
            fclose($fp);
            return true;
        } catch (\Throwable $e) {
            if (is_resource($fp)) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); }
            // Log the technical detail (protocol reply, auth failure, etc.)
            // server-side, but never let it escape send() — every caller
            // in the app (Verification::issue(), PasswordReset, cron
            // reminders, ...) relies on the Mailer interface's documented
            // bool contract, not on catching send()'s exceptions. Throwing
            // here previously let raw SMTP errors either bubble up
            // uncaught or leak verbatim into user-facing flash messages.
            error_log('SmtpMailer send failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Build a multipart/mixed body: a text/plain part (the same $body a
     * plain email would have sent) plus one base64-encoded attachment part.
     * @param array{filename:string,mime:string,content:string} $attachment
     */
    private function buildMultipartBody(string $boundary, string $body, array $attachment, bool $isHtml = false): string
    {
        $filename = $attachment['filename'] ?? 'attachment';
        $mime = $attachment['mime'] ?? 'application/octet-stream';
        $encoded = chunk_split(base64_encode($attachment['content']));

        $textPart = "--$boundary\r\n"
            . 'Content-Type: ' . ($isHtml ? 'text/html' : 'text/plain') . "; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $body . "\r\n";

        $filePart = "--$boundary\r\n"
            . "Content-Type: $mime; name=\"$filename\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"$filename\"\r\n\r\n"
            . $encoded . "\r\n";

        return $textPart . $filePart . "--$boundary--";
    }

    /** RFC2047 encode a header value if it has non-ASCII chars. */
    private function encodeHeader(string $s): string
    {
        if (preg_match('/[^\x20-\x7E]/', $s)) {
            return '=?UTF-8?B?' . base64_encode($s) . '?=';
        }
        return $s;
    }

    /** Dot-stuff lines beginning with '.' per SMTP, normalise newlines to CRLF. */
    private function dotStuff(string $body): string
    {
        $body = str_replace(["\r\n", "\r", "\n"], "\n", $body);
        $lines = explode("\n", $body);
        foreach ($lines as &$line) {
            if (isset($line[0]) && $line[0] === '.') $line = '.' . $line;
        }
        return implode("\r\n", $lines);
    }
}
