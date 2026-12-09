<?php
use App\Core\Security;
use App\Referral\{Commissions, Links, Money, Partners, Web};
$title = $p['full_name']; $tab = 'partners'; require __DIR__ . '/_nav.php';
$id = (int)$p['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . Security::e($csrf) . '"><input type="hidden" name="id" value="' . $id . '">';
$region = $p['tier'] === 'co' ? 'All India' : trim(($p['district_name'] ? $p['district_name'] . ', ' : '') . $p['state_name']);
$full = $capUsed >= $capLimit;
$P = $R->partners();
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-3">
  <div>
    <h2 class="h5 mb-1"><?= Security::e($p['full_name']) ?> <?= Web::statusBadge($p['status']) ?></h2>
    <div class="small text-secondary"><?= Security::e(Partners::TIERS[$p['tier']]) ?> · <?= Security::e($region) ?> · <code><?= Security::e($p['admin_code'] ?? $p['application_ref']) ?></code>
      <?php if ($p['parent_id']): ?> · under <a href="/admin/referrals/partner?id=<?= (int)$p['parent_id'] ?>"><?= Security::e($p['parent_name']) ?></a><?php endif; ?></div>
  </div>
  <?php if ($p['admin_code'] && $p['card_issued_at']): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/referrals/partner/card?id=<?= $id ?>"><i class="bi bi-person-badge me-1"></i>ID card PDF</a><?php endif; ?>
</div>

<?php if ($tempPassword): ?>
  <div class="alert alert-warning small mt-3"><strong>Temporary password (shown once):</strong> <code class="user-select-all"><?= Security::e($tempPassword) ?></code><br>Give it to <?= Security::e($p['full_name']) ?> over a trusted channel and ask them to change it after signing in at <?= Security::e($portal) ?>/partner/login.</div>
<?php endif; ?>

<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card-soft p-3 h-100">
    <h3 class="h6">Details</h3>
    <dl class="row small mb-0 text-break">
      <dt class="col-5 text-secondary fw-normal">Email / mobile</dt><dd class="col-7"><?= Security::e($p['email']) ?> <?= !empty($p['email_verified_at']) ? '<span class="badge text-bg-success">Verified</span>' : '<span class="badge text-bg-warning">Not verified</span>' ?><br><?= Security::e($p['phone']) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Date of birth</dt><dd class="col-7"><?= Security::e($p['dob'] ?? '—') ?></dd>
      <dt class="col-5 text-secondary fw-normal">Address</dt><dd class="col-7"><?= nl2br(Security::e($p['address'] ?? '—')) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Qualification</dt><dd class="col-7"><?= Security::e($p['qualification'] ?? '—') ?></dd>
      <dt class="col-5 text-secondary fw-normal">Experience</dt><dd class="col-7"><?= nl2br(Security::e($p['experience'] ?? '—')) ?></dd>
      <dt class="col-5 text-secondary fw-normal">PAN</dt><dd class="col-7"><?= $p['pan_last4'] ? '******' . Security::e($p['pan_last4']) : '—' ?>
        <?php if ($p['pan_enc']): ?><form method="post" action="/admin/referrals/partner/pan" class="d-inline"><?= $csrfField ?><button class="btn btn-link btn-sm p-0 ms-2">Reveal (logged)</button></form><?php endif; ?></dd>
      <dt class="col-5 text-secondary fw-normal">Applied</dt><dd class="col-7"><?= Security::e($p['created_at']) ?> <span class="text-secondary">· consent <?= Security::e($p['declaration_at'] ?? '—') ?> from <?= Security::e($p['consent_ip'] ?? '—') ?></span></dd>
      <?php if ($p['approved_at']): ?><dt class="col-5 text-secondary fw-normal">Approved</dt><dd class="col-7"><?= Security::e($p['approved_at']) ?><?= $p['capacity_override'] ? '<br><span class="text-danger">Capacity override: ' . Security::e($p['capacity_override']) . '</span>' : '' ?></dd><?php endif; ?>
      <?php if ($p['status_note']): ?><dt class="col-5 text-secondary fw-normal">Status note</dt><dd class="col-7"><?= Security::e($p['status_note']) ?></dd><?php endif; ?>
      <dt class="col-5 text-secondary fw-normal">Seats (<?= $p['tier'] === 'co' ? 'national' : ($p['tier'] === 'state' ? 'this state' : 'this district') ?>)</dt><dd class="col-7 <?= $full ? 'text-danger' : '' ?>"><?= (int)$capUsed ?> others of <?= (int)$capLimit ?></dd>
    </dl>
    <details class="mt-2">
      <summary class="small">Correct contact details</summary>
      <form method="post" action="/admin/referrals/partner/details" class="row g-2 mt-1"><?= $csrfField ?>
        <div class="col-sm-6"><label class="form-label small" for="e_name">Full name</label><input name="full_name" id="e_name" class="form-control form-control-sm" required maxlength="150" value="<?= Security::e($p['full_name']) ?>"></div>
        <div class="col-sm-6"><label class="form-label small" for="e_email">Email (sign-in)</label><input type="email" name="email" id="e_email" class="form-control form-control-sm<?= !empty($p['email_verified_at']) ? ' bg-body-tertiary' : '' ?>" required maxlength="150" value="<?= Security::e($p['email']) ?>"<?= !empty($p['email_verified_at']) ? ' readonly aria-describedby="e_email_lock"' : '' ?>>
          <?php if (!empty($p['email_verified_at'])): ?><div class="form-text" id="e_email_lock"><i class="bi bi-lock-fill me-1"></i>Verified on <?= Security::e(date('j M Y', strtotime($p['email_verified_at']))) ?> — permanent, cannot be changed.</div>
          <?php else: ?><div class="form-text">Not verified yet — can still be corrected. It locks when they confirm it with a code (when applying, or at their first sign-in).</div><?php endif; ?></div>
        <div class="col-sm-6"><label class="form-label small" for="e_phone">Mobile</label><input name="phone" id="e_phone" class="form-control form-control-sm" required value="<?= Security::e($p['phone']) ?>"></div>
        <div class="col-sm-6"><label class="form-label small" for="e_qual">Qualification</label><input name="qualification" id="e_qual" class="form-control form-control-sm" required maxlength="150" value="<?= Security::e($p['qualification'] ?? '') ?>"></div>
        <div class="col-12"><label class="form-label small" for="e_addr">Address</label><input name="address" id="e_addr" class="form-control form-control-sm" required maxlength="500" value="<?= Security::e($p['address'] ?? '') ?>"></div>
        <div class="col-12"><button class="btn btn-sm btn-outline-primary">Save details</button> <span class="small text-secondary">Changing an unverified email signs them out everywhere; a verified email cannot be changed. Every change is recorded in the audit log.</span></div>
      </form>
    </details>
  </div></div>

  <div class="col-lg-6"><div class="card-soft p-3 h-100">
    <h3 class="h6">KYC <?= Web::statusBadge($p['kyc_status']) ?></h3>
    <p class="small mb-2">Photo: <?= $p['photo_file'] ? '<a target="_blank" rel="noopener" href="/admin/referrals/partner/kyc-file?id=' . $id . '&k=photo">view</a>' : 'missing' ?> ·
      Document (<?= Security::e(Partners::ID_DOC_TYPES[$p['id_doc_type']] ?? '—') ?>): <?= $p['id_doc_file'] ? '<a target="_blank" rel="noopener" href="/admin/referrals/partner/kyc-file?id=' . $id . '&k=id_doc">view</a>' : 'missing' ?>
      <span class="text-secondary">(every view is logged)</span></p>
    <?php if ($p['kyc_note']): ?><p class="small text-secondary">Last note: <?= Security::e($p['kyc_note']) ?></p><?php endif; ?>
    <form method="post" action="/admin/referrals/partner/kyc" class="row g-2"><?= $csrfField ?>
      <div class="col-sm-5"><select name="kyc_status" class="form-select form-select-sm"><?php foreach (['under_review' => 'Under review', 'approved' => 'Approve', 'reverify' => 'Ask to re-submit', 'rejected' => 'Reject'] as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-7"><input name="note" class="form-control form-control-sm" maxlength="500" placeholder="Note to the applicant (required unless approving)"></div>
      <div class="col-12"><button class="btn btn-sm btn-outline-primary">Save KYC decision</button></div>
    </form>
  </div></div>
</div>

<div class="card-soft p-3 mt-3">
  <h3 class="h6">Account actions</h3>
  <div class="d-flex flex-wrap gap-3 align-items-start">
    <?php if ($p['status'] === 'pending'): ?>
      <form method="post" action="/admin/referrals/partner/approve" class="d-flex gap-2 align-items-start" onsubmit="return confirm('Approve this application and issue an administrator ID?');"><?= $csrfField ?>
        <?php if ($full): ?><input name="override_reason" class="form-control form-control-sm" style="width:260px" required placeholder="All seats are taken — reason to override"><?php endif; ?>
        <button class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i>Approve</button></form>
    <?php endif; ?>
    <?php foreach (['reject' => ['pending'], 'suspend' => ['approved'], 'reactivate' => ['suspended'], 'deactivate' => ['approved', 'suspended', 'pending']] as $act => $from): if (!in_array($p['status'], $from, true)) continue; ?>
      <form method="post" action="/admin/referrals/partner/status" class="d-flex gap-2" onsubmit="return confirm('<?= ucfirst($act) ?> this account?');"><?= $csrfField ?>
        <input type="hidden" name="action" value="<?= $act ?>">
        <?php if ($act !== 'reactivate'): ?><input name="note" class="form-control form-control-sm" style="width:200px" required maxlength="500" placeholder="Reason"><?php endif; ?>
        <button class="btn btn-sm <?= $act === 'reactivate' ? 'btn-outline-success' : 'btn-outline-danger' ?>"><?= ucfirst($act) ?></button></form>
    <?php endforeach; ?>
    <form method="post" action="/admin/referrals/partner/reset-password" onsubmit="return confirm('Issue a temporary password? Their current sessions are signed out.');"><?= $csrfField ?><button class="btn btn-sm btn-outline-secondary">Reset password</button></form>
    <?php if ($p['status'] === 'approved'): ?><form method="post" action="/admin/referrals/partner/card-reissue" onsubmit="return confirm('Re-issue the ID card? QR codes on older printed cards will stop verifying.');"><?= $csrfField ?><button class="btn btn-sm btn-outline-secondary">Re-issue ID card</button></form><?php endif; ?>
  </div>
</div>

<?php if ($p['tier'] === 'co'): $perms = $P->permissions($p); ?>
<div class="card-soft p-3 mt-3">
  <h3 class="h6">Permissions</h3>
  <form method="post" action="/admin/referrals/partner/permissions"><?= $csrfField ?>
    <?php foreach (Partners::CO_PERMISSIONS as $k => $l): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="perms[]" value="<?= $k ?>" id="perm_<?= $k ?>" <?= in_array($k, $perms, true) ? 'checked' : '' ?>><label class="form-check-label small" for="perm_<?= $k ?>"><?= Security::e($l) ?></label></div>
    <?php endforeach; ?>
    <p class="small text-secondary mt-1 mb-2">A Co-Super Admin can never change rules, limits, approvals, payments or other people's permissions, whatever is ticked here.</p>
    <button class="btn btn-sm btn-outline-primary">Save permissions</button>
  </form>
</div>
<?php elseif (in_array($p['status'], ['pending', 'approved', 'suspended'], true)): ?>
<div class="card-soft p-3 mt-3">
  <h3 class="h6">Change region<?= $p['tier'] === 'district' ? ' or State Administrator' : '' ?></h3>
  <form method="post" action="/admin/referrals/partner/reassign" class="row g-2"><?= $csrfField ?>
    <div class="col-md-3"><label class="form-label small" for="r_state">State / UT</label>
      <select name="state_id" id="r_state" class="form-select form-select-sm" required><?php foreach ($states as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$p['state_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= Security::e($s['name']) ?></option><?php endforeach; ?></select></div>
    <?php if ($p['tier'] === 'district'): ?>
      <div class="col-md-3"><label class="form-label small" for="r_district">District</label>
        <select name="district_id" id="r_district" class="form-select form-select-sm" required><?php foreach ($districts as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$p['district_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= Security::e($d['name']) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <div class="col-md-3"><label class="form-label small" for="r_parent">Reports to (<?= $p['tier'] === 'district' ? 'State Administrator' : 'Co-Super Admin' ?>)</label>
      <select name="parent_id" id="r_parent" class="form-select form-select-sm" required><?php foreach ($parents as $pa): if ($p['tier'] === 'district' && (int)$pa['state_id'] !== (int)$p['state_id']) continue; ?><option value="<?= (int)$pa['id'] ?>" <?= (int)$p['parent_id'] === (int)$pa['id'] ? 'selected' : '' ?>><?= Security::e($pa['full_name'] . ' (' . $pa['admin_code'] . ')') ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><div id="r_msg" class="small" role="status" aria-live="polite"></div></div>
    <div class="col-md-3"><input name="reason" class="form-control form-control-sm" required maxlength="500" placeholder="Reason (recorded)"></div>
    <div class="col-md-6"><input name="override_reason" class="form-control form-control-sm" maxlength="255" placeholder="Capacity override reason (only if the new region is full)"></div>
    <div class="col-12"><button class="btn btn-sm btn-outline-primary">Move</button> <span class="small text-secondary">Existing customers and past commissions stay as they are.</span></div>
  </form>
</div>
<?php endif; ?>

<div class="card-soft p-3 mt-3">
  <div class="d-flex flex-wrap justify-content-between gap-2"><h3 class="h6">Wallet</h3><a class="small" href="/admin/referrals/transactions?mode=all&amp;partner_id=<?= (int)$p['id'] ?>">Referral purchases credited to this administrator</a></div>
  <?php if (!empty($wallet['test_net'])): ?><p class="small text-secondary mb-2">Plus <?= Money::fmt((int)$wallet['test_net']) ?> from Razorpay test-mode purchases (labelled "Test", never paid out).</p><?php endif; ?>
  <div class="d-flex flex-wrap gap-4 small">
    <?php foreach (['Withdrawable' => $wallet['withdrawable'], 'Held' => $wallet['held'], 'In payout' => $wallet['in_payout'], 'Paid' => $wallet['paid'], 'Earned' => $wallet['earned'], 'Reversed' => -$wallet['reversed'], 'Adjustments' => $wallet['adjustments']] as $l => $v): ?>
      <div><div class="text-secondary"><?= $l ?></div><div class="fw-semibold <?= $v < 0 ? 'text-danger' : '' ?>"><?= Money::fmt((int)$v) ?></div></div>
    <?php endforeach; ?>
  </div>
  <form method="post" action="/admin/referrals/partner/adjust" class="row g-2 mt-2" onsubmit="return confirm('Record this adjustment? It cannot be edited or deleted later.');"><?= $csrfField ?><input type="hidden" name="_once" value="<?= Web::onceToken() ?>">
    <div class="col-sm-2"><select name="direction" class="form-select form-select-sm"><option value="credit">Credit +</option><option value="debit">Debit −</option></select></div>
    <div class="col-sm-2"><input name="amount" class="form-control form-control-sm" inputmode="decimal" placeholder="₹ amount" required></div>
    <div class="col-sm-6"><input name="reason" class="form-control form-control-sm" required minlength="5" maxlength="480" placeholder="Reason (recorded in the ledger and audit log)"></div>
    <div class="col-sm-2"><button class="btn btn-sm btn-outline-primary w-100">Adjust</button></div>
  </form>
  <?php if ($bank): ?><p class="small mt-2 mb-0">Bank: <?= Security::e($bank['holder_name'] . ' · ' . $bank['ifsc'] . ' · ****' . $bank['account_last4']) ?> <?= Web::statusBadge($bank['status']) ?></p><?php endif; ?>
</div>

<div class="card-soft p-0 mt-3">
  <h3 class="h6 p-3 pb-0">Ledger</h3>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>#</th><th>Date</th><th>Type</th><th>Payment</th><th>Customer</th><th>Detail</th><th class="text-end">Amount</th><th>Release</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($ledger['rows'] as $e): ?>
      <tr><td class="small"><?= (int)$e['id'] ?></td><td class="small text-secondary"><?= Security::e($e['created_at']) ?></td><td class="small text-capitalize"><?= Security::e($e['entry_type']) ?></td>
        <td class="small"><?php if ($e['payment_ref']): ?><a href="/admin/referrals/ledger?ref=<?= rawurlencode($e['payment_ref']) ?>"><code><?= Security::e($e['payment_ref']) ?></code></a><?php endif; ?></td>
        <td class="small"><?= Security::e($e['pharmacy_name'] ?? '') ?></td>
        <td class="small"><?= Security::e(trim(($e['plan_name'] ?? '') . ' ' . ($e['txn_type'] ? Commissions::TXN[$e['txn_type']] : '') . ' ' . ($e['entry_type'] !== 'commission' ? $e['reason'] : ''))) ?></td>
        <td class="text-end small fw-semibold <?= $e['amount_paise'] < 0 ? 'text-danger' : '' ?>"><?= Money::fmt((int)$e['amount_paise']) ?></td>
        <td class="small"><?= Security::e(substr($e['release_at'], 0, 10)) ?></td>
        <td><?php if ($e['entry_type'] === 'commission'): ?>
          <form method="post" action="/admin/referrals/ledger/reverse" class="d-flex gap-1" onsubmit="return confirm('Reverse what is left of this commission?');">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="entry_id" value="<?= (int)$e['id'] ?>"><input type="hidden" name="_back" value="/admin/referrals/partner?id=<?= $id ?>">
            <input name="reason" class="form-control form-control-sm" style="width:130px" placeholder="Reason" required><button class="btn btn-sm btn-outline-danger">Reverse</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$ledger['rows']): ?><tr><td colspan="9" class="text-center text-secondary py-3">No ledger entries.</td></tr><?php endif; ?>
    </tbody></table></div>
  <?php $lp = max(1, (int)ceil($ledger['total'] / $ledger['per'])); if ($lp > 1): ?><div class="p-2 small">Page <?= $ledger['page'] ?> of <?= $lp ?>
    <?php if ($ledger['page'] > 1): ?><a class="ms-2" href="?id=<?= $id ?>&page=<?= $ledger['page'] - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($ledger['page'] < $lp): ?><a class="ms-2" href="?id=<?= $id ?>&page=<?= $ledger['page'] + 1 ?>">Next</a><?php endif; ?></div><?php endif; ?>
</div>

<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card-soft p-0 h-100">
    <h3 class="h6 p-3 pb-0">Payouts</h3>
    <table class="table table-sm mb-0"><tbody>
      <?php foreach ($payouts as $o): ?><tr><td class="small">#<?= (int)$o['id'] ?></td><td class="small"><?= Security::e(substr($o['requested_at'], 0, 10)) ?></td><td class="small text-end"><?= Money::fmt((int)$o['amount_paise']) ?></td><td><?= Web::statusBadge($o['status']) ?></td><td class="small"><?= Security::e($o['utr'] ?? '') ?></td></tr><?php endforeach; ?>
      <?php if (!$payouts): ?><tr><td class="text-secondary small p-3">None.</td></tr><?php endif; ?>
    </tbody></table>
  </div></div>
  <div class="col-lg-6"><div class="card-soft p-0 h-100">
    <h3 class="h6 p-3 pb-0">Links</h3>
    <table class="table table-sm mb-0"><tbody>
      <?php foreach ($links as $l): ?><tr><td class="small"><?= Security::e(Links::KINDS[$l['kind']]) ?><br><span class="text-secondary"><?= Security::e($l['label'] ?? '') ?></span></td><td class="small"><?= (int)$l['clicks'] ?> opens · <?= (int)$l['uses'] ?> uses</td>
        <td><?= $l['revoked_at'] ? Web::statusBadge('void') : '<form method="post" action="/admin/referrals/links/revoke"><input type="hidden" name="_csrf" value="' . Security::e($csrf) . '"><input type="hidden" name="link_id" value="' . (int)$l['id'] . '"><input type="hidden" name="_back" value="/admin/referrals/partner?id=' . $id . '"><button class="btn btn-sm btn-outline-danger">Revoke</button></form>' ?></td></tr><?php endforeach; ?>
      <?php if (!$links): ?><tr><td class="text-secondary small p-3">None.</td></tr><?php endif; ?>
    </tbody></table>
  </div></div>
</div>

<?php if ($children): ?>
<div class="card-soft p-0 mt-3"><h3 class="h6 p-3 pb-0">Network</h3>
  <table class="table table-sm mb-0"><tbody><?php foreach ($children as $c): ?><tr><td class="small"><a href="/admin/referrals/partner?id=<?= (int)$c['id'] ?>"><?= Security::e($c['full_name']) ?></a></td><td class="small"><code><?= Security::e($c['admin_code'] ?? '') ?></code></td><td class="small"><?= Security::e(trim(($c['district_name'] ? $c['district_name'] . ', ' : '') . $c['state_name'])) ?></td><td><?= Web::statusBadge($c['status']) ?></td></tr><?php endforeach; ?></tbody></table>
</div>
<?php endif; ?>
<?php if ($customers): ?>
<div class="card-soft p-0 mt-3"><h3 class="h6 p-3 pb-0">Referred pharmacies</h3>
  <table class="table table-sm mb-0"><tbody><?php foreach ($customers as $c): ?><tr><td class="small">#<?= (int)$c['pharmacy_id'] ?> <?= Security::e($c['pharmacy_name']) ?></td><td class="small"><?= Security::e($c['plan_name'] ?? '') ?></td><td class="small"><?= $c['source'] === 'code' ? 'code' : 'link' ?></td><td class="small"><?= Security::e(substr($c['created_at'], 0, 10)) ?></td><td><?= Web::statusBadge($c['status']) ?></td><td class="small text-end"><?= Money::fmt((int)$c['earned_paise']) ?></td></tr><?php endforeach; ?></tbody></table>
</div>
<?php endif; ?>
<?php if ($history): ?>
<div class="card-soft p-0 mt-3"><h3 class="h6 p-3 pb-0">Region history</h3>
  <table class="table table-sm mb-0"><tbody><?php foreach ($history as $h): ?><tr><td class="small"><?= Security::e($h['created_at']) ?></td><td class="small"><?= Security::e($h['from_label']) ?> → <?= Security::e($h['to_label']) ?></td><td class="small"><?= Security::e($h['reason']) ?></td></tr><?php endforeach; ?></tbody></table>
</div>
<?php endif; ?>
<?php if ($p['tier'] !== 'co' && in_array($p['status'], ['pending', 'approved', 'suspended'], true)): require __DIR__ . '/_region_script.php'; ?>
<script>
refRegion({
  state: document.getElementById('r_state'), district: document.getElementById('r_district'), msg: document.getElementById('r_msg'),
  <?php if ($p['tier'] === 'district'): ?>parent: document.getElementById('r_parent'), selectedParent: <?= json_encode((string)$p['parent_id']) ?>, selectedDistrict: <?= json_encode((string)$p['district_id']) ?>,
  parents: <?= json_encode(array_map(fn($a) => ['id' => (int)$a['id'], 'name' => $a['full_name'] . ' (' . $a['admin_code'] . ')', 'state' => (int)$a['state_id']], $parents), JSON_HEX_TAG | JSON_HEX_AMP) ?><?php endif; ?>
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
