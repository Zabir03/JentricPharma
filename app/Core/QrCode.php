<?php
namespace App\Core;

use RuntimeException;

/**
 * Minimal, dependency-free QR Code encoder (ISO/IEC 18004): byte mode,
 * error-correction level M, versions 1–10 (up to 213 bytes) — enough for a
 * verification URL. Used for the partner ID card (PDF) and on screen (SVG).
 *
 * Follows the reference structure of Project Nayuki's QR generator (MIT):
 * Reed–Solomon over GF(2^8) with polynomial 0x11D, standard function
 * patterns, zig-zag data placement, the eight masks scored with the four
 * standard penalty rules, and BCH-coded format/version information.
 * tests/test_referral_unit.php decodes generated symbols with an independent
 * decoder (jsQR) to prove they scan.
 */
final class QrCode
{
    /** version => [ec codewords per block, [[blocks, data codewords per block], ...]] for level M */
    private const BLOCKS_M = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];
    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    private int $size;
    /** @var bool[][] [row][col] */
    private array $mod = [];
    /** @var bool[][] */
    private array $fn = [];

    private function __construct(private int $version) { $this->size = 17 + 4 * $version; }

    /** Encode text (UTF-8 bytes) and return the module matrix: bool[row][col], true = dark. */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $n = count($bytes);
        $version = 0;
        foreach (self::BLOCKS_M as $v => [$ec, $groups]) {
            $dataCw = 0;
            foreach ($groups as [$b, $d]) $dataCw += $b * $d;
            $countBits = $v <= 9 ? 8 : 16;
            if (4 + $countBits + 8 * $n <= $dataCw * 8) { $version = $v; break; }
        }
        if ($version === 0) throw new RuntimeException('Text too long for this QR encoder.');
        $q = new self($version);
        $q->drawFunctionPatterns();
        $q->drawCodewords($q->interleave($q->encodeData($bytes)));
        // choose the mask with the lowest penalty
        $best = 0; $bestScore = PHP_INT_MAX; $base = $q->mod;
        for ($m = 0; $m < 8; $m++) {
            $q->mod = $base; $q->applyMask($m); $q->drawFormatBits($m);
            $s = $q->penalty();
            if ($s < $bestScore) { $bestScore = $s; $best = $m; }
        }
        $q->mod = $base; $q->applyMask($best); $q->drawFormatBits($best);
        return $q->mod;
    }

    /** Standalone SVG (crisp at any size), quiet zone of 4 modules. */
    public static function svg(string $text, int $px = 4): string
    {
        $m = self::matrix($text);
        $n = count($m); $dim = ($n + 8);
        $path = '';
        foreach ($m as $y => $row) foreach ($row as $x => $dark) if ($dark) $path .= 'M' . ($x + 4) . ',' . ($y + 4) . 'h1v1h-1z';
        $w = $dim * $px;
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $w . '" viewBox="0 0 ' . $dim . ' ' . $dim
             . '" shape-rendering="crispEdges" role="img" aria-label="QR code"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
    }

    // ---------------------------------------------------------------- encoding
    private function encodeData(array $bytes): array
    {
        [$ec, $groups] = self::BLOCKS_M[$this->version];
        $dataCw = 0;
        foreach ($groups as [$b, $d]) $dataCw += $b * $d;
        $bits = [];
        $push = function (int $val, int $len) use (&$bits) { for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
        $push(0b0100, 4);
        $push(count($bytes), $this->version <= 9 ? 8 : 16);
        foreach ($bytes as $b) $push($b, 8);
        $cap = $dataCw * 8;
        $push(0, min(4, $cap - count($bits)));
        while (count($bits) % 8 !== 0) $bits[] = 0;
        $out = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $v = 0;
            for ($j = 0; $j < 8; $j++) $v = ($v << 1) | $bits[$i + $j];
            $out[] = $v;
        }
        for ($pad = 0xEC; count($out) < $dataCw; $pad ^= 0xEC ^ 0x11) $out[] = $pad;
        return $out;
    }

    private function interleave(array $data): array
    {
        [$ecLen, $groups] = self::BLOCKS_M[$this->version];
        $div = self::rsDivisor($ecLen);
        $blocks = []; $pos = 0;
        foreach ($groups as [$count, $len]) {
            for ($i = 0; $i < $count; $i++) {
                $d = array_slice($data, $pos, $len); $pos += $len;
                $blocks[] = [$d, self::rsRemainder($d, $div)];
            }
        }
        $out = [];
        $maxLen = max(array_map(fn($b) => count($b[0]), $blocks));
        for ($i = 0; $i < $maxLen; $i++) foreach ($blocks as $b) if ($i < count($b[0])) $out[] = $b[0][$i];
        for ($i = 0; $i < $ecLen; $i++) foreach ($blocks as $b) $out[] = $b[1][$i];
        return $out;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function rsDivisor(int $degree): array
    {
        $r = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::gfMul($r[$j], $root);
                if ($j + 1 < $degree) $r[$j] ^= $r[$j + 1];
            }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }

    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $factor = $b ^ $r[0];
            array_shift($r); $r[] = 0;
            foreach ($div as $i => $c) $r[$i] ^= self::gfMul($c, $factor);
        }
        return $r;
    }

    // ---------------------------------------------------------------- drawing
    private function set(int $x, int $y, bool $dark): void { $this->mod[$y][$x] = $dark; $this->fn[$y][$x] = true; }

    private function drawFunctionPatterns(): void
    {
        $n = $this->size;
        $this->mod = array_fill(0, $n, array_fill(0, $n, false));
        $this->fn = array_fill(0, $n, array_fill(0, $n, false));
        for ($i = 0; $i < $n; $i++) { $this->set(6, $i, $i % 2 === 0); $this->set($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
                $d = max(abs($dx), abs($dy));
                $this->set($x, $y, $d !== 2 && $d !== 4);
            }
        }
        $al = self::ALIGN[$this->version]; $k = count($al);
        for ($i = 0; $i < $k; $i++) for ($j = 0; $j < $k; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $k - 1) || ($i === $k - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) {
                $this->set($al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
        $this->drawFormatBits(0); // reserve
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($this->version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3; $b = intdiv($i, 3);
                $this->set($a, $b, $bit); $this->set($b, $a, $bit);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $n = $this->size;
        $data = (0 << 3) | $mask; // level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = fn(int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $this->set(8, $i, $g($i));
        $this->set(8, 7, $g(6)); $this->set(8, 8, $g(7)); $this->set(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $this->set(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $this->set($n - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $this->set(8, $n - 15 + $i, $g($i));
        $this->set(8, $n - 8, true);
    }

    private function drawCodewords(array $cw): void
    {
        $n = $this->size; $i = 0; $total = count($cw) * 8;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $up = (($right + 1) & 2) === 0;
                    $y = $up ? $n - 1 - $vert : $vert;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($cw[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $m): void
    {
        $n = $this->size;
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            if ($this->fn[$y][$x]) continue;
            $inv = match ($m) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
            };
            if ($inv) $this->mod[$y][$x] = !$this->mod[$y][$x];
        }
    }

    private function penalty(): int
    {
        $n = $this->size; $m = $this->mod; $score = 0; $dark = 0;
        // rule 1 (runs of 5+) and rule 3 (1:1:3:1:1 finder-like) on rows and columns
        $lines = [];
        for ($i = 0; $i < $n; $i++) { $lines[] = $m[$i]; $col = []; for ($j = 0; $j < $n; $j++) $col[] = $m[$j][$i]; $lines[] = $col; }
        foreach ($lines as $line) {
            $run = 1;
            for ($j = 1; $j <= $n; $j++) {
                if ($j < $n && $line[$j] === $line[$j - 1]) { $run++; continue; }
                if ($run >= 5) $score += 3 + ($run - 5);
                $run = 1;
            }
            $s = implode('', array_map(fn($b) => $b ? '1' : '0', $line));
            $score += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
        }
        // rule 2: 2x2 blocks
        for ($y = 0; $y < $n - 1; $y++) for ($x = 0; $x < $n - 1; $x++) {
            $c = $m[$y][$x];
            if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $score += 3;
        }
        // rule 4: dark proportion
        foreach ($m as $row) foreach ($row as $c) if ($c) $dark++;
        $total = $n * $n;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        return $score + max(0, $k) * 10;
    }
}
