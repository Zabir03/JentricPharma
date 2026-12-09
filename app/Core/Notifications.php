<?php
namespace App\Core;

use PDO;
use App\Models\Medicine;
use App\Models\Inventory;
use App\Models\SupportTicket;

/**
 * Builds the header notification list for the current user.
 *
 * No new tables — it derives notifications on the fly from existing data:
 *   - Pharmacy owner / staff: low stock + medicines expiring soon
 *   - Super admin: new/open support tickets
 *
 * Returns ['count' => int, 'items' => [ ['icon','text','url'], ... ]].
 * Lightweight by design (counts + a short preview list).
 */
class Notifications
{
    public function __construct(private PDO $db) {}

    public function for(string $role, ?int $pharmacyId): array
    {
        if ($role === 'super_admin') {
            return $this->forSuperAdmin();
        }
        // pharmacy_owner and staff share the pharmacy view
        if ($pharmacyId) {
            return $this->forPharmacy($pharmacyId);
        }
        return ['count' => 0, 'items' => []];
    }

    private function forSuperAdmin(): array
    {
        $items = [];
        $open = (new SupportTicket($this->db))->openCount();
        if ($open > 0) {
            $items[] = [
                'icon' => 'bi-headset',
                'text' => $open . ' open support ticket' . ($open === 1 ? '' : 's'),
                'url'  => '/support',
            ];
        }
        return ['count' => $open, 'items' => $items];
    }

    private function forPharmacy(int $pharmacyId): array
    {
        $items = [];
        $count = 0;

        // Low stock
        $low = (new Medicine($this->db))->lowStock($pharmacyId);
        $lowN = count($low);
        if ($lowN > 0) {
            $count += $lowN;
            $names = array_slice(array_map(fn($m) => $m['name'], $low), 0, 3);
            $extra = $lowN > 3 ? ' +' . ($lowN - 3) . ' more' : '';
            $items[] = [
                'icon' => 'bi-box-seam',
                'text' => $lowN . ' low on stock: ' . implode(', ', $names) . $extra,
                'url'  => '/alerts',
            ];
        }

        // Expiring soon (within 90 days, not yet expired)
        $today = date('Y-m-d');
        $until = date('Y-m-d', strtotime('+90 days'));
        $expiring = (new Inventory($this->db))->expiringBetween($pharmacyId, $today, $until);
        $expN = count($expiring);
        if ($expN > 0) {
            $count += $expN;
            $items[] = [
                'icon' => 'bi-clock-history',
                'text' => $expN . ' batch' . ($expN === 1 ? '' : 'es') . ' expiring within 90 days',
                'url'  => '/alerts',
            ];
        }

        return ['count' => $count, 'items' => $items];
    }
}
