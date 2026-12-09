<?php
use App\Core\Security;
use App\Referral\Web;
$title = 'Review flags'; $tab = 'flags'; require __DIR__ . '/_nav.php';
?>
<ul class="nav nav-tabs small mt-3"><?php foreach (['open', 'resolved', 'dismissed'] as $s): ?><li class="nav-item"><a class="nav-link<?= $status === $s ? ' active' : '' ?>" href="?status=<?= $s ?>"><?= ucfirst($s) ?></a></li><?php endforeach; ?></ul>
<div class="card-soft p-0 border-top-0"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>When</th><th>Kind</th><th>Severity</th><th>Details</th><th>Links</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $f): ?>
      <tr>
        <td class="small text-secondary"><?= Security::e($f['created_at']) ?></td>
        <td class="small"><code><?= Security::e($f['kind']) ?></code></td>
        <td><span class="badge bg-<?= $f['severity'] === 'high' ? 'danger' : ($f['severity'] === 'warn' ? 'warning text-dark' : 'secondary') ?>"><?= Security::e($f['severity']) ?></span></td>
        <td class="small" style="max-width:420px"><?= Security::e($f['details']) ?><?= $f['resolution_note'] ? '<br><span class="text-secondary">Outcome: ' . Security::e($f['resolution_note']) . '</span>' : '' ?></td>
        <td class="small"><?php if ($f['partner_id']): ?><a href="/admin/referrals/partner?id=<?= (int)$f['partner_id'] ?>"><?= Security::e($f['admin_code'] ?? ('#' . $f['partner_id'])) ?></a><br><?php endif; ?>
          <?php if ($f['payment_ref']): ?><a href="/admin/referrals/ledger?ref=<?= rawurlencode($f['payment_ref']) ?>"><?= Security::e($f['payment_ref']) ?></a><br><?php endif; ?>
          <?= $f['pharmacy_id'] ? 'Pharmacy #' . (int)$f['pharmacy_id'] : '' ?></td>
        <td><?php if ($f['status'] === 'open'): ?>
          <form method="post" action="/admin/referrals/flags/resolve" class="d-flex gap-1"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="flag_id" value="<?= (int)$f['id'] ?>">
            <input name="note" class="form-control form-control-sm" style="width:160px" placeholder="Outcome" required>
            <button name="status" value="resolved" class="btn btn-sm btn-outline-success">Resolve</button><button name="status" value="dismissed" class="btn btn-sm btn-outline-secondary">Dismiss</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-secondary py-4">Nothing here.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
