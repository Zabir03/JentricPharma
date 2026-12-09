<?php use App\Core\Security; $title='Subscriptions — '.Security::e($pharmacy['name']);
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
?>

<div class="page-head">
  <a href="/admin/pharmacies" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Pharmacies</a>
  <h1 class="h4 mt-1 mb-0">Subscriptions — <?= Security::e($pharmacy['name']) ?></h1>
  <p class="text-secondary mb-0 small">
    <code><?= Security::e($pharmacy['pharmacy_code']) ?></code>
    <span class="ms-2"><i class="bi bi-telephone me-1"></i><?= !empty($pharmacy['phone']) ? Security::e($pharmacy['phone']) : 'No phone on file' ?></span>
    <span class="ms-2"><i class="bi bi-card-text me-1"></i>Reg. No: <?= !empty($pharmacy['registration_number']) ? Security::e($pharmacy['registration_number']) : 'Not on file' ?></span>
  </p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<!-- Capacity plan (Demo/Small/Medium/Professional) -->
<?php
  $curPlan = $planInfo['plan'] ?? null;
  $usage = $planInfo['usage'] ?? ['medicines'=>0,'users'=>0,'invoices'=>0,'exports'=>0];
  $demo = $planInfo['demo'] ?? ['expired'=>false,'days_left'=>null];
  $bar = function($label, $current, $limit) {
      $limitLabel = $limit === null ? '∞' : (int)$limit;
      $pct = ($limit && $limit > 0) ? min(100, round($current / $limit * 100)) : 0;
      $barColor = $limit !== null && $current >= $limit ? 'bg-danger' : 'bg-primary';
      echo '<div class="col-6 col-md-3">';
      echo '<div class="small text-secondary">' . htmlspecialchars($label) . '</div>';
      echo '<div class="fw-semibold">' . (int)$current . ' / ' . $limitLabel . '</div>';
      if ($limit !== null) {
          echo '<div class="progress" style="height:5px"><div class="progress-bar ' . $barColor . '" style="width:' . $pct . '%"></div></div>';
      }
      echo '</div>';
  };
?>
<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-speedometer2 me-1"></i>Capacity plan</p>
  <div class="row g-3 align-items-end mb-3">
    <div class="col-6 col-md-3">
      <div class="small text-secondary">Current tier</div>
      <div class="fw-semibold"><?= $curPlan ? Security::e($curPlan['name']) : 'None (unrestricted)' ?></div>
    </div>
    <?php if (!empty($curPlan['duration_days'])): ?>
      <div class="col-6 col-md-3">
        <div class="small text-secondary">Trial status</div>
        <div class="fw-semibold <?= $demo['expired'] ? 'text-danger' : '' ?>">
          <?= $demo['expired'] ? 'Expired' : (($demo['days_left'] ?? '—') . ' day(s) left') ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
  <div class="row g-3">
    <?php
      $mc = $medicineCapacity ?? ['total'=>$curPlan['medicine_limit'] ?? null, 'used'=>$usage['medicines']];
      $bar('Medicines (base + extra)', $mc['used'], $mc['total']);
      $bar('Users', $usage['users'], $curPlan['user_limit'] ?? null);
      $bar('Invoices (this month)', $usage['invoices'], $curPlan['invoice_monthly_limit'] ?? null);
      $bar('Exports (this month)', $usage['exports'], $curPlan['export_monthly_limit'] ?? null);
    ?>
  </div>
  <?php if (!empty($medicineCapacity) && $medicineCapacity['addon'] > 0): ?>
    <p class="small text-secondary mt-2 mb-0">Medicine capacity: base <?= $medicineCapacity['base'] !== null ? (int)$medicineCapacity['base'] : '∞' ?> + extra <?= (int)$medicineCapacity['addon'] ?> = total <?= $medicineCapacity['total'] !== null ? (int)$medicineCapacity['total'] : '∞' ?>.</p>
  <?php endif; ?>

  <hr class="my-3">
  <form method="post" action="/admin/plans/assign" class="d-flex flex-wrap gap-2 align-items-center mb-2">
    <?= $csrfField ?>
    <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
    <select name="plan_id" class="form-select form-select-sm" style="width:auto">
      <option value="">— select plan —</option>
      <?php foreach ($plans as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (!empty($curPlan) && $curPlan['id']==$p['id']) ? 'selected' : '' ?>><?= Security::e($p['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-primary">Assign / change plan</button>
  </form>
  <?php if (!empty($curPlan)): ?>
    <div class="d-flex flex-wrap gap-2">
      <?php if (!empty($curPlan['duration_days'])): ?>
        <form method="post" action="/admin/plans/assign" class="d-inline-flex gap-1 align-items-center">
          <?= $csrfField ?>
          <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
          <input type="hidden" name="action" value="extend_demo">
          <input type="number" name="days" value="7" min="1" class="form-control form-control-sm" style="width:80px">
          <button class="btn btn-sm btn-outline-secondary">Extend trial (days)</button>
        </form>
      <?php endif; ?>
      <form method="post" action="/admin/plans/assign" class="d-inline"
            onsubmit="return confirm('Remove this pharmacy\'s plan? It will become unrestricted (legacy behavior).')">
        <?= $csrfField ?>
        <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
        <input type="hidden" name="action" value="unassign">
        <button class="btn btn-sm btn-outline-danger">Remove plan (unrestrict)</button>
      </form>
    </div>
  <?php endif; ?>
  <p class="small text-secondary mt-2 mb-0">Limits and features are configured platform-wide in <a href="/admin/plans">Capacity Plans</a>.</p>
</div>

<!-- Extra medicine capacity add-ons -->
<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-plus-square me-1"></i>Extra medicine capacity</p>
  <form method="post" action="/admin/addons/grant" class="row g-2 align-items-end mb-3">
    <?= $csrfField ?>
    <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
    <div class="col-12 col-md-4">
      <label class="form-label small">Package <span class="text-secondary">(or leave blank for a custom amount)</span></label>
      <select name="addon_id" class="form-select form-select-sm">
        <option value="">— custom amount —</option>
        <?php foreach (($addonPackages ?? []) as $pkg): ?>
          <option value="<?= (int)$pkg['id'] ?>"><?= Security::e($pkg['name']) ?> (₹<?= number_format((float)$pkg['price'],2) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small">Extra medicines <span class="text-secondary">(if custom)</span></label>
      <input type="number" name="extra_medicines" min="1" class="form-control form-control-sm">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small">Price paid ₹</label>
      <input type="number" name="price_paid" step="0.01" min="0" class="form-control form-control-sm">
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label small">Notes</label>
      <input type="text" name="notes" class="form-control form-control-sm" placeholder="optional">
    </div>
    <div class="col-12 col-md-1">
      <button class="btn btn-sm btn-primary w-100">Grant</button>
    </div>
  </form>
  <?php if (!empty($myAddons)): ?>
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>Package</th><th>Extra</th><th>Price paid</th><th>Notes</th><th>Granted</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($myAddons as $a): ?>
          <tr>
            <td><?= Security::e($a['package_name'] ?? 'Custom') ?></td>
            <td>+<?= (int)$a['extra_medicines'] ?></td>
            <td><?= $a['price_paid'] !== null ? '₹'.number_format((float)$a['price_paid'],2) : '—' ?></td>
            <td class="small text-secondary"><?= Security::e($a['notes'] ?? '') ?></td>
            <td class="small text-secondary"><?= Security::e($a['created_at']) ?></td>
            <td>
              <form method="post" action="/admin/addons/revoke" class="d-inline" onsubmit="return confirm('Revoke this extra capacity grant?')">
                <?= $csrfField ?>
                <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Revoke</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="small text-secondary mb-0">No extra capacity granted yet.</p>
  <?php endif; ?>
</div>

<!-- Create new subscription -->
<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-plus-circle me-1"></i>New subscription</p>
  <form method="post" action="/admin/subscriptions/create">
    <?= $csrfField ?>
    <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
    <div class="row g-3">
      <div class="col-6 col-md-3">
        <label class="form-label small">Plan</label>
        <select name="plan" class="form-select form-select-sm">
          <option value="monthly">Monthly</option>
          <option value="quarterly">Quarterly</option>
          <option value="yearly">Yearly</option>
        </select>
      </div>
      <div class="col-6 col-md-3"><label class="form-label small">Start date</label>
        <input name="starts_on" type="date" value="<?= date('Y-m-d') ?>" class="form-control form-control-sm"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Setup ₹</label>
        <input name="setup_cost" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Maint. ₹</label>
        <input name="maintenance_cost" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Amount ₹</label>
        <input name="amount" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm"></div>
    </div>
    <p class="small text-secondary mt-2 mb-2">End date is set automatically from the plan (monthly = +1 month, etc.).</p>
    <button class="btn btn-sm btn-primary">Create subscription</button>
  </form>
</div>

<!-- Payment history / receipts -->
<?php if (!empty($payments)): ?>
<h2 class="h6 mt-4 mb-2">Payment history</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Date</th><th>Plan</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td class="small text-secondary"><?= Security::e($p['created_at']) ?></td>
          <td class="text-capitalize small"><?= Security::e($p['plan']) ?></td>
          <td class="text-end small">₹<?= number_format((float)$p['amount'],2) ?></td>
          <td class="small">
            <?php if ($p['status']==='paid'): ?><span class="badge badge-active">Paid</span>
            <?php elseif ($p['status']==='failed'): ?><span class="badge badge-suspended">Failed</span>
            <?php else: ?><span class="badge bg-secondary">Pending</span><?php endif; ?>
          </td>
          <td class="small">
            <?php if ($p['status']==='paid' && in_array($p['plan'], ['monthly','yearly'], true)): ?>
              <a href="/admin/subscriptions/receipt?payment_id=<?= (int)$p['id'] ?>" target="_blank" class="text-decoration-none"><i class="bi bi-file-earmark-pdf me-1"></i>Receipt</a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Existing subscriptions -->
<h2 class="h6 mt-4 mb-2">History</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Plan</th><th>Period</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($subs as $i => $s): ?>
        <tr>
          <td class="text-capitalize"><?= Security::e($s['plan']) ?><?= $i===0?' <span class="badge badge-active">current</span>':'' ?></td>
          <td class="small text-secondary"><?= Security::e($s['starts_on']) ?> → <?= Security::e($s['ends_on']) ?></td>
          <td class="small">₹<?= number_format((float)$s['amount'],2) ?>
            <div class="text-secondary" style="font-size:.7rem">setup ₹<?= number_format((float)$s['setup_cost'],0) ?> · maint ₹<?= number_format((float)$s['maintenance_cost'],0) ?></div>
          </td>
          <td><span class="badge <?= $s['status']==='active'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($s['status'])) ?></span></td>
          <td style="white-space:nowrap">
            <!-- extend -->
            <form method="post" action="/admin/subscriptions/extend" class="d-inline-flex gap-1 align-items-center">
              <?= $csrfField ?>
              <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
              <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
              <select name="by" class="form-select form-select-sm" style="width:auto">
                <option value="30d">+30d</option>
                <option value="1m">+1m</option>
                <option value="3m">+3m</option>
                <option value="6m">+6m</option>
                <option value="1y">+1y</option>
              </select>
              <button class="btn btn-sm btn-outline-secondary" title="Extend">Extend</button>
            </form>
            <!-- status -->
            <?php $next = $s['status']==='active' ? 'suspended' : 'active'; ?>
            <form method="post" action="/admin/subscriptions/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="pharmacy_id" value="<?= (int)$pharmacy['id'] ?>">
              <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
              <input type="hidden" name="status" value="<?= $next ?>">
              <button class="btn btn-sm <?= $s['status']==='active'?'btn-outline-danger':'btn-outline-success' ?>">
                <?= $s['status']==='active'?'Suspend':'Activate' ?>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($subs)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No subscriptions yet. Create one above.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
