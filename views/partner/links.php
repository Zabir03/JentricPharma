<?php
use App\Core\Security;
use App\Referral\{Links, Web};
$title = 'Links'; $active = 'links'; require __DIR__ . '/_top.php';
$isCustomer = $kind === 'customer';
?>
<div class="page-head">
  <h1 class="h4 mb-1"><?= $isCustomer ? 'Your customer referral link' : 'Invitation links' ?></h1>
  <p class="text-secondary mb-0"><?= $isCustomer
    ? 'Share this link with pharmacies. When a new pharmacy opens it and signs up within the attribution window, it is recorded as your customer. Existing customers are never attributed.'
    : ($kind === 'invite_state' ? 'Send a link to someone you want to invite as a State Administrator. Their application goes to the platform team for approval.'
      : 'Send a link to someone you want to invite as a District Administrator in ' . Security::e($me['state_name']) . '. Their application goes to the platform team for approval.') ?></p>
</div>

<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0 table-stack">
    <thead><tr><th>Label</th><th>Link</th><th class="text-end">Opens</th><th class="text-end">Uses</th><th>Expires</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): $url = $linkUrl($l); ?>
      <tr>
        <td class="small"><?= Security::e($l['label'] ?: '—') ?></td>
        <td class="td-full" style="min-width:240px"><div class="input-group input-group-sm">
          <input class="form-control font-monospace small" value="<?= Security::e($url) ?>" readonly aria-label="Link" onclick="this.select()">
          <button class="btn btn-outline-secondary" type="button" data-copy="<?= Security::e($url) ?>" aria-label="Copy link"><i class="bi bi-clipboard"></i> <span class="d-sm-none">Copy</span></button>
        </div></td>
        <td class="text-end small"><?= (int)$l['clicks'] ?></td>
        <td class="text-end small"><?= (int)$l['uses'] ?><?= $l['max_uses'] !== null ? ' / ' . (int)$l['max_uses'] : '' ?></td>
        <td class="small"><?= $l['expires_at'] ? Security::e(date('d M Y', strtotime($l['expires_at']))) : '—' ?></td>
        <td><?= Web::statusBadge($l['revoked_at'] ? 'void' : (($l['expires_at'] && strtotime($l['expires_at']) < time()) ? 'expired' : 'active')) ?></td>
        <td><?php if (!$l['revoked_at']): ?>
          <form method="post" action="/partner/links/revoke" onsubmit="return confirm('Revoke this link? Anyone holding it will no longer be able to use it.');">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-sm btn-outline-danger">Revoke</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">No links yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>

<div class="card-soft p-3 mt-3" style="max-width:640px">
  <h2 class="h6">Create a new link</h2>
  <form method="post" action="/partner/links/create" class="row g-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-12"><label class="form-label small" for="l_label">Label (for your reference)</label><input name="label" id="l_label" class="form-control" maxlength="100" placeholder="<?= $isCustomer ? 'e.g. WhatsApp group' : 'e.g. For Ravi Kumar' ?>"></div>
    <div class="col-6"><label class="form-label small" for="l_max">Maximum uses <span class="text-secondary">(optional)</span></label><input type="number" name="max_uses" id="l_max" min="1" max="1000" class="form-control" <?= $isCustomer ? '' : 'value="1"' ?>></div>
    <div class="col-6"><label class="form-label small" for="l_exp">Expires on <span class="text-secondary">(optional)</span></label><input type="date" name="expires_on" id="l_exp" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" class="form-control"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm">Create link</button></div>
  </form>
</div>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-copy]'); if (!b) return;
  var text = b.getAttribute('data-copy');
  function done(ok) { b.innerHTML = ok ? '<i class="bi bi-check2"></i> Copied' : 'Select and copy'; setTimeout(function () { b.innerHTML = '<i class="bi bi-clipboard"></i> <span class="d-sm-none">Copy</span>'; }, 2000); }
  function legacy() { // older phones and plain-http pages have no async clipboard: copy from the visible field instead
    var f = b.parentNode.querySelector('input'); f.focus(); f.select(); f.setSelectionRange(0, text.length);
    var ok = false; try { ok = document.execCommand('copy'); } catch (x) {} done(ok);
  }
  if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(function () { done(true); }, legacy); else legacy();
});
</script>
<?php require __DIR__ . '/_bottom.php'; ?>
