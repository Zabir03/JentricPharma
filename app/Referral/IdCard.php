<?php
namespace App\Referral;

use App\Core\Crypto;
use App\Core\QrCode;
use App\Core\SimplePdf;

/**
 * Printable ID card (A4 sheet with the card front and back at credit-card size, 85.6 x 54 mm, with cut marks).
 * Shows only: name, photo, role, admin ID, region, issue/validity dates and a QR code linking to the public
 * verification page. Never PAN, Aadhaar, bank details, date of birth, phone or address.
 *
 * The QR carries /verify-partner/{code}?s={sig}; sig = HMAC(code|card_issued_at), so re-issuing a card
 * (new card_issued_at) invalidates every older printed QR, and admin codes can't be enumerated on the verify page.
 */
final class IdCard
{
    public static function signature(array $p): string
    {
        return Crypto::sign('card|' . $p['admin_code'] . '|' . $p['card_issued_at'], 16);
    }

    public static function verifyUrl(string $baseUrl, array $p): string
    {
        return rtrim($baseUrl, '/') . '/verify-partner/' . rawurlencode($p['admin_code']) . '?s=' . self::signature($p);
    }

    /** Card state for display: active | suspended | inactive | expired. */
    public static function state(array $p): string
    {
        if ($p['status'] === 'suspended') return 'suspended';
        if ($p['status'] !== 'approved') return 'inactive';
        if (!$p['card_valid_until'] || strtotime($p['card_valid_until'] . ' 23:59:59') < time()) return 'expired';
        return 'active';
    }

    /** The partner photo as JPEG bytes (PNG converted when GD is present), or null. Resized and EXIF-free when GD exists. */
    public static function photoJpeg(array $p): ?string
    {
        if (empty($p['photo_file'])) return null;
        $path = Partners::KYC_DIR . '/' . basename($p['photo_file']);
        if (!is_file($path)) return null;
        $raw = (string)file_get_contents($path);
        if (function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($raw);
            if ($im) {
                $w = imagesx($im); $h = imagesy($im);
                $scale = min(1, 480 / max($w, $h));
                $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
                $out = imagecreatetruecolor($nw, $nh);
                imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten PNG transparency on white
                imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                ob_start(); imagejpeg($out, null, 85); $jpg = (string)ob_get_clean();
                imagedestroy($im); imagedestroy($out);
                return $jpg !== '' ? $jpg : null;
            }
        }
        return ($p['photo_mime'] ?? '') === 'image/jpeg' ? $raw : null;
    }

    public static function render(array $p, string $appName, string $baseUrl, string $supportLine = ''): string
    {
        $pdf = new SimplePdf('A4');
        $mm = 72 / 25.4;
        $cw = 85.6 * $mm; $ch = 54 * $mm;
        $x = ($pdf->width() - $cw) / 2;
        $yFront = 120; $yBack = $yFront + $ch + 60;

        $teal = SimplePdf::hexColor('#0f766e'); $tealDark = SimplePdf::hexColor('#0a4f49');
        $ink = SimplePdf::hexColor('#13221f'); $muted = SimplePdf::hexColor('#5c6b68');
        $border = SimplePdf::hexColor('#c9d8d5'); $white = [1.0, 1.0, 1.0]; $tint = SimplePdf::hexColor('#eaf5f3');

        $pdf->text(40, 50, $appName . ' — Administrator ID card', 13, 'F2', $ink);
        $pdf->text(40, 68, 'Print at 100% (no "fit to page"), cut along the marks and laminate. Front and back are shown below.', 8.5, 'F1', $muted);
        $pdf->text(40, 80, 'This card can be verified at any time by scanning the QR code on the back.', 8.5, 'F1', $muted);

        foreach ([$yFront, $yBack] as $cy) {
            // outline + cut marks
            $pdf->roundedRect($x - 0.6, $cy - 0.6, $cw + 1.2, $ch + 1.2, 9, $border);
            $pdf->roundedRect($x, $cy, $cw, $ch, 8.5, $white);
            foreach ([[$x, $cy], [$x + $cw, $cy], [$x, $cy + $ch], [$x + $cw, $cy + $ch]] as [$mx, $my]) {
                $pdf->line($mx - 18, $my, $mx - 6, $my, 0.4, $muted);
                $pdf->line($mx + 6, $my, $mx + 18, $my, 0.4, $muted);
                $pdf->line($mx, $my - 18, $mx, $my - 6, 0.4, $muted);
                $pdf->line($mx, $my + 6, $mx, $my + 18, 0.4, $muted);
            }
        }
        $pdf->text($x, $yFront - 10, 'FRONT', 7, 'F2', $muted);
        $pdf->text($x, $yBack - 10, 'BACK', 7, 'F2', $muted);

        // ---------- front ----------
        $pdf->roundedRect($x, $yFront, $cw, 30, 8.5, $teal);
        $pdf->rect($x, $yFront + 20, $cw, 10, $teal);
        $pdf->text($x + 10, $yFront + 19, $appName, 11, 'F2', $white);
        $pdf->textRight($x + $cw - 10, $yFront + 19, strtoupper(Partners::TIERS[$p['tier']] ?? 'Administrator'), 6.6, 'F2', $white);

        $px = $x + 10; $py = $yFront + 38; $pw = 54; $ph = 68;
        $pdf->rect($px - 1, $py - 1, $pw + 2, $ph + 2, $border);
        $jpg = self::photoJpeg($p);
        if (!$jpg || !$pdf->jpeg($jpg, $px, $py, $pw, $ph)) {
            $pdf->rect($px, $py, $pw, $ph, $tint);
            $pdf->textCenter($px + $pw / 2, $py + $ph / 2 + 2, 'PHOTO', 7, 'F2', $muted);
        }
        $tx = $px + $pw + 12; $tw = $x + $cw - 10;
        $name = (string)$p['full_name'];
        $size = 10.5;
        while ($size > 7 && $pdf->textWidth($name, $size, 'F2') > $tw - $tx) $size -= 0.5;
        $pdf->text($tx, $py + 10, $name, $size, 'F2', $ink);
        $pdf->text($tx, $py + 24, 'Admin ID', 6, 'F1', $muted);
        $pdf->text($tx, $py + 33, (string)$p['admin_code'], 8.5, 'F2', $tealDark);
        $region = $p['tier'] === 'co' ? 'All India' : trim(($p['district_name'] ? $p['district_name'] . ', ' : '') . ($p['state_name'] ?? ''));
        $pdf->text($tx, $py + 45, 'Region', 6, 'F1', $muted);
        $rs = 7.5;
        while ($rs > 5.5 && $pdf->textWidth($region, $rs) > $tw - $tx) $rs -= 0.5;
        $pdf->text($tx, $py + 54, $region, $rs, 'F1', $ink);
        $pdf->text($tx, $py + 66, 'Valid ' . date('d M Y', strtotime((string)$p['card_issued_at'])) . ' to ' . date('d M Y', strtotime((string)$p['card_valid_until'])), 6.3, 'F1', $muted);

        // ---------- back ----------
        $url = self::verifyUrl($baseUrl, $p);
        $m = QrCode::matrix($url);
        $n = count($m);
        $qs = 100; $mod = $qs / ($n + 8);
        $qx = $x + 12; $qy = $yBack + ($ch - $qs) / 2;
        $pdf->rect($qx, $qy, $qs, $qs, $white);
        foreach ($m as $r => $row) {
            $run = -1;
            foreach ($row as $c => $dark) {
                if ($dark && $run < 0) $run = $c;
                if ((!$dark || $c === $n - 1) && $run >= 0) {
                    $end = $dark ? $c + 1 : $c;
                    $pdf->rect($qx + (4 + $run) * $mod, $qy + (4 + $r) * $mod, ($end - $run) * $mod + 0.05, $mod + 0.05, [0.0, 0.0, 0.0]);
                    $run = -1;
                }
            }
        }
        $bx = $qx + $qs + 10; $by = $yBack + 22;
        $pdf->text($bx, $by, 'Scan to verify this card', 8, 'F2', $ink);
        $lines = [
            'The QR opens the official ' . $appName,
            'verification page, which shows whether',
            'this administrator is currently active.',
            '',
            'This card does not authorise anyone to',
            'collect money in cash on our behalf.',
        ];
        foreach ($lines as $i => $l) $pdf->text($bx, $by + 13 + $i * 9, $l, 6.4, 'F1', $muted);
        if ($supportLine !== '') $pdf->text($bx, $yBack + $ch - 14, $supportLine, 6.2, 'F1', $tealDark);

        $pdf->text(40, $yBack + $ch + 40, 'If this card is lost, contact the platform team so it can be re-issued; the QR code on the old card then', 7.5, 'F1', $muted);
        $pdf->text(40, $yBack + $ch + 50, 'stops verifying. Admin IDs are never re-used.', 7.5, 'F1', $muted);
        return $pdf->output();
    }
}
