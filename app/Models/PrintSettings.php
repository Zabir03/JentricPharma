<?php
namespace App\Models;

use PDO;
use RuntimeException;

/**
 * A pharmacy's saved printing configuration — "configure once, use automatically".
 *
 * What a web app can and cannot do (kept honest here so nothing pretends otherwise):
 *  - It CAN decide which invoice layout/paper size to render (A4, 80 mm, 58 mm, or the
 *    standard invoice on A4 paper) and remember that decision per pharmacy.
 *  - It CANNOT silently pick a physical printer or read its paper size: the browser and the
 *    operating system own that. `printer_label` is therefore the owner's own name for the
 *    printer (informational; may be filled from a USB-printer probe in the settings page).
 *
 * The operator chooses between two things only: an A4 invoice, or a thermal receipt (58 / 80 mm). Internally:
 *   'a4'  the full A4 layout     (needs the invoice.a4 entitlement, or a distributor invoice)
 *   '80'  80 mm thermal receipt  (needs invoice.thermal)
 *   '58'  58 mm thermal receipt  (needs invoice.thermal)
 *   'std' the standard invoice page (/pos/receipt) on A4 paper — what "A4 invoice" means on a plan without the full
 *         A4 layout. It is never a separate choice: the plan decides. (The stored value 'standard', from before
 *         the duplicate option was removed, is read as 'a4'.)
 *
 * Automatic mode: retail -> thermal, distributor -> A4, and a plan without the wanted layout
 * steps down to the best it has (so a Demo pharmacy, which has neither, gets 'std' = A4 paper).
 */
class PrintSettings
{
    public const FORMATS = ['thermal', 'a4', 'standard'];
    public const PAPERS = ['80', '58'];

    public function __construct(private PDO $db) {}

    /** The removed third choice 'standard' means what the operator always got from "A4": an A4 invoice. */
    private static function fold(string $format): string
    {
        return $format === 'standard' ? 'a4' : $format;
    }

    /** Stored settings, or the defaults (with configured=false) when the owner never saved any. */
    public function get(int $pharmacyId): array
    {
        $st = $this->db->prepare('SELECT * FROM pharmacy_print_settings WHERE pharmacy_id = :p LIMIT 1');
        $st->execute(['p' => $pharmacyId]);
        $r = $st->fetch();
        if (!$r) {
            return [
                'mode' => 'auto', 'thermal_paper' => '80', 'retail_format' => 'thermal', 'distributor_format' => 'a4',
                'printer_label' => '', 'auto_print' => false, 'configured' => false,
            ];
        }
        return [
            'mode' => $r['mode'], 'thermal_paper' => $r['thermal_paper'],
            'retail_format' => self::fold($r['retail_format']), 'distributor_format' => self::fold($r['distributor_format']),
            'printer_label' => (string)($r['printer_label'] ?? ''), 'auto_print' => (bool)$r['auto_print'],
            'configured' => $r['configured_at'] !== null,
        ];
    }

    /** Validate and save. Every value is whitelisted; nothing free-form except the (length-capped) label. */
    public function save(int $pharmacyId, array $in, ?int $userId = null): array
    {
        $mode = ($in['mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
        $paper = (string)($in['thermal_paper'] ?? '80');
        if (!in_array($paper, self::PAPERS, true)) throw new RuntimeException('Paper size must be 80 mm or 58 mm.');
        $retail = (string)($in['retail_format'] ?? 'thermal');
        $dist = (string)($in['distributor_format'] ?? 'a4');
        if (!in_array($retail, self::FORMATS, true) || !in_array($dist, self::FORMATS, true)) {
            throw new RuntimeException('Unknown invoice format.');
        }
        $retail = self::fold($retail); $dist = self::fold($dist);
        $label = mb_substr(trim(strip_tags((string)($in['printer_label'] ?? ''))), 0, 120);
        $auto = !empty($in['auto_print']) ? 1 : 0;

        $this->db->prepare(
            'INSERT INTO pharmacy_print_settings
               (pharmacy_id, mode, thermal_paper, retail_format, distributor_format, printer_label, auto_print, configured_at, updated_by)
             VALUES (:p, :m, :tp, :rf, :df, :pl, :ap, NOW(), :u)
             ON DUPLICATE KEY UPDATE mode = VALUES(mode), thermal_paper = VALUES(thermal_paper),
               retail_format = VALUES(retail_format), distributor_format = VALUES(distributor_format),
               printer_label = VALUES(printer_label), auto_print = VALUES(auto_print),
               configured_at = NOW(), updated_by = VALUES(updated_by)'
        )->execute([
            'p' => $pharmacyId, 'm' => $mode, 'tp' => $paper, 'rf' => $retail, 'df' => $dist,
            'pl' => $label !== '' ? $label : null, 'ap' => $auto, 'u' => $userId,
        ]);
        return $this->get($pharmacyId);
    }

    /**
     * The format to print a bill of $billingType in, given the saved settings and what the plan
     * allows ($caps = PlanLimits::billingCapabilities). Never returns a format the plan can't use.
     *
     * @return array{format:string,paper:string,source:string} format is 'a4'|'80'|'58'|'std'
     */
    public static function resolve(array $settings, string $billingType, array $caps): array
    {
        $isDist = $billingType === 'distributor';
        $manual = ($settings['mode'] ?? 'auto') === 'manual';
        $wanted = $manual
            ? ($isDist ? ($settings['distributor_format'] ?? 'a4') : ($settings['retail_format'] ?? 'thermal'))
            : ($isDist ? 'a4' : 'thermal');
        $paper = in_array($settings['thermal_paper'] ?? '80', self::PAPERS, true) ? $settings['thermal_paper'] : '80';

        // a distributor invoice always has the A4 layout (it is part of distributor billing)
        $canA4 = $isDist || !empty($caps['a4']);
        $canThermal = !empty($caps['thermal']);

        $chain = match (self::fold((string)$wanted)) {
            'thermal'  => ['thermal', 'a4', 'standard'],   // (a plan with no thermal steps down to A4)
            default    => ['a4', 'standard'],              // ("standard" = the plan's own A4-paper invoice page)
        };
        foreach ($chain as $f) {
            if ($f === 'thermal' && $canThermal) return ['format' => $paper, 'paper' => $paper, 'source' => $manual ? 'manual' : 'auto'];
            if ($f === 'a4' && $canA4) return ['format' => 'a4', 'paper' => $paper, 'source' => $manual ? 'manual' : 'auto'];
            if ($f === 'standard') return ['format' => 'std', 'paper' => $paper, 'source' => $manual ? 'manual' : 'auto'];
        }
        return ['format' => 'std', 'paper' => $paper, 'source' => 'auto']; // unreachable: 'standard' always matches
    }

    /** Both billing types resolved — what the browser receives (it never decides entitlements itself). */
    public static function resolveAll(array $settings, array $caps): array
    {
        return [
            'retail' => self::resolve($settings, 'retail', $caps),
            'distributor' => self::resolve($settings, 'distributor', $caps),
        ];
    }
}
