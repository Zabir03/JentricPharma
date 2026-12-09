<?php
namespace App\Core;

/**
 * "Rupees Twelve Thousand Three Hundred Forty Five and Fifty Paise Only" —
 * Indian numbering (thousand / lakh / crore). Works on the SAME rounded
 * 2-decimal figure that is printed as the grand total, converting via
 * integer paise so the words can never disagree with the digits.
 */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function rupees(float $amount): string
    {
        $paiseTotal = (int)round(abs($amount) * 100);
        $rupees = intdiv($paiseTotal, 100);
        $paise = $paiseTotal % 100;

        $words = 'Rupees ' . ($rupees === 0 ? 'Zero' : self::indian($rupees));
        if ($paise > 0) {
            $words .= ' and ' . self::below100($paise) . ' Paise';
        }
        return ($amount < 0 ? 'Minus ' : '') . $words . ' Only';
    }

    private static function indian(int $n): string
    {
        $parts = [];
        $crore = intdiv($n, 10000000); $n %= 10000000;
        $lakh = intdiv($n, 100000);    $n %= 100000;
        $thousand = intdiv($n, 1000);  $n %= 1000;
        $hundred = intdiv($n, 100);    $rest = $n % 100;

        // Crores can exceed 99 (e.g. 1,00,00,00,000) — recurse rather than cap.
        if ($crore > 0)    $parts[] = self::indian($crore) . ' Crore';
        if ($lakh > 0)     $parts[] = self::below100($lakh) . ' Lakh';
        if ($thousand > 0) $parts[] = self::below100($thousand) . ' Thousand';
        if ($hundred > 0)  $parts[] = self::ONES[$hundred] . ' Hundred';
        if ($rest > 0)     $parts[] = self::below100($rest);
        return implode(' ', $parts);
    }

    private static function below100(int $n): string
    {
        if ($n < 20) return self::ONES[$n];
        return self::TENS[intdiv($n, 10)] . ($n % 10 ? ' ' . self::ONES[$n % 10] : '');
    }
}
