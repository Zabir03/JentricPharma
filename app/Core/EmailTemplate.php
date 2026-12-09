<?php

namespace App\Core;

/**
 * Renders a plain-PHP email template file to an HTML string — the email
 * equivalent of public/index.php's view() helper, which can't be reused
 * directly here because view() echoes straight to the HTTP response and
 * this needs the markup back as a string to hand to Mailer::send().
 *
 * Templates live under views/emails/*.php, are plain PHP+HTML (no engine),
 * and must escape every dynamic value themselves via Security::e() exactly
 * like every other view in this codebase.
 */
final class EmailTemplate
{
    public static function render(string $name, array $data = []): string
    {
        $path = __DIR__ . '/../../views/emails/' . $name . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException("Email template not found: $name");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string)ob_get_clean();
    }
}
