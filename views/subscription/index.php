<?php use App\Core\Security; $title='Subscription — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$emailSubject = rawurlencode('Subscription enquiry — ' . ($pharmacy['name'] ?? ''));
$emailBody = rawurlencode("Hello,\n\nI'd like to discuss my subscription for " . ($pharmacy['name'] ?? '') . " (" . ($pharmacy['pharmacy_code'] ?? '') . ").\n\nTopic: (plans / renewal / upgrade)\n\nThank you.");
$mailto = 'mailto:' . $supEmail . '?subject=' . $emailSubject . '&body=' . $emailBody;
function dleft($end){ if(!$end) return null; $d=(strtotime($end)-strtotime(date('Y-m-d')))/86400; return (int)floor($d); }
$daysLeft = $sub ? dleft($sub['ends_on'] ?? null) : null;
$mc = $medicineCapacity ?? ['base'=>null,'addon'=>0,'total'=>null,'used'=>0,'remaining'=>null,'pct'=>null];
$waAddon = fn($pkgName) => \App\Core\WhatsApp::link($waNum, "Hi, I'd like to buy the \"$pkgName\" extra medicine capacity add-on for " . ($pharmacy['name'] ?? '') . ".");
$waUpgradeTo = fn($planName) => \App\Core\WhatsApp::link($waNum, "Hi, I'd like to UPGRADE to the \"$planName\" plan for " . ($pharmacy['name'] ?? '') . ".");
// Higher-tier plans than the one currently assigned, active only, in
// sort_order (ascending). Empty when there's no capacity plan assigned yet
// or the current plan is already the top tier.
$higherPlans = [];
if (!empty($capacityPlan) && !empty($allPlans)) {
    foreach ($allPlans as $p) {
        if ((int)$p['sort_order'] > (int)$capacityPlan['sort_order']) $higherPlans[] = $p;
    }
}
?>

<div class="page-head">
  <h1 class="h4 mb-1">Subscription</h1>
  <p class="text-secondary mb-0">Your plan, billing, and support contact</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2" style="max-width:640px"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<!-- Current plan — ONE identity (the capacity tier), with billing status as
     a sub-section, not a second competing "plan" card. Always reflects
     pharmacies.plan_id fresh on every request (PlanLimits' cache is bumped
     the instant an upgrade/renewal/admin change happens), so this never
     shows a stale plan after payment, refresh, or re-login. -->
<?php if (!empty($capacityPlan)): $cp = $capacityPlan; $cu = $capacityUsage ?? []; $ds = $demoState ?? ['expired'=>false,'days_left'=>null]; ?>
<div class="card-soft mt-3" style="max-width:640px">
  <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-1">
    <div>
      <h2 class="h6 mb-1">Current plan — <?= Security::e($cp['name']) ?></h2>
      <?php if (!empty($cp['description'])): ?><p class="text-secondary small mb-0"><?= Security::e($cp['description']) ?></p><?php endif; ?>
    </div>
    <?php if ($sub): ?>
      <span class="badge <?= $sub['status']==='active'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($sub['status'])) ?></span>
    <?php endif; ?>
  </div>

  <?php if ($sub): ?>
    <div class="row g-3 mt-1">
      <div class="col-6 col-md-4">
        <div class="small text-secondary">Billing cycle</div>
        <div class="fw-semibold text-capitalize"><?= Security::e($sub['plan']) ?></div>
      </div>
      <div class="col-6 col-md-4">
        <div class="small text-secondary">Valid till</div>
        <div class="fw-semibold"><?= Security::e($sub['ends_on'] ?? '—') ?></div>
      </div>
      <div class="col-6 col-md-4">
        <div class="small text-secondary">Time remaining</div>
        <div class="fw-semibold <?= ($daysLeft!==null && $daysLeft<=7)?'text-danger':'' ?>">
          <?php if (!empty($sub['ends_on'])): ?>
            <span data-countdown-end="<?= (int)strtotime($sub['ends_on'] . ' 23:59:59') ?>"><?= $daysLeft!==null ? ($daysLeft . ' day' . ($daysLeft===1?'':'s') . ' remaining') : '—' ?></span>
          <?php else: ?>—<?php endif; ?>
        </div>
      </div>
    </div>
    <?php if ($daysLeft!==null && $daysLeft<=7): ?>
      <div class="alert alert-warning py-2 small mt-3 mb-0">Your subscription expires soon. Renew below, or contact support.</div>
    <?php endif; ?>
  <?php elseif (empty($cp['duration_days'])): ?>
    <p class="text-secondary small mt-2 mb-0">
      This plan is active (assigned by the platform team) — see plan usage below. There's no separate billing
      cycle on record for this pharmacy yet; use "Buy or renew online" below, or contact support, if you'd like
      this tracked with a billing cycle.
    </p>
  <?php endif; ?>

  <hr class="my-3">

  <div class="row g-3">
    <?php
      $bars = [
        'Users' => [$cu['users'] ?? 0, $cp['user_limit']],
        'Invoices (this month)' => [$cu['invoices'] ?? 0, $cp['invoice_monthly_limit']],
        'Exports (this month)' => [$cu['exports'] ?? 0, $cp['export_monthly_limit']],
      ];
      $anyNear90 = $mc['pct'] !== null && $mc['pct'] >= 90;
      $anyAtLimit = $mc['remaining'] === 0;
    ?>
    <div class="col-12 col-md-6">
      <div class="small text-secondary">Medicines</div>
      <div class="fw-semibold <?= $anyAtLimit?'text-danger':($anyNear90?'text-warning':'') ?>">
        <?= (int)$mc['used'] ?> / <?= $mc['total'] !== null ? (int)$mc['total'] : '∞' ?>
        <?php if ($mc['addon'] > 0): ?><span class="small text-secondary fw-normal">(base <?= (int)$mc['base'] ?> + extra <?= (int)$mc['addon'] ?>)</span><?php endif; ?>
      </div>
      <?php if ($mc['total'] !== null): ?>
        <div class="progress" style="height:5px"><div class="progress-bar <?= $anyAtLimit?'bg-danger':($anyNear90?'bg-warning':'bg-primary') ?>" style="width:<?= (int)$mc['pct'] ?>%"></div></div>
      <?php endif; ?>
    </div>
    <?php foreach ($bars as $label => [$current, $limit]):
        $limitLabel = $limit === null ? '∞' : (int)$limit;
        $pct = ($limit && $limit > 0) ? min(100, round($current / $limit * 100)) : 0;
        $near = $limit !== null && $current >= $limit;
    ?>
      <div class="col-6 col-md-3">
        <div class="small text-secondary"><?= Security::e($label) ?></div>
        <div class="fw-semibold <?= $near?'text-danger':'' ?>"><?= (int)$current ?> / <?= $limitLabel ?></div>
        <?php if ($limit !== null): ?>
          <div class="progress" style="height:5px"><div class="progress-bar <?= $near?'bg-danger':'bg-primary' ?>" style="width:<?= $pct ?>%"></div></div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($anyAtLimit || $anyNear90): ?>
    <div class="alert <?= $anyAtLimit?'alert-danger':'alert-warning' ?> py-2 small mt-3 mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2">
      <span>
        <?php if ($anyAtLimit): ?>
          Your medicine capacity has been reached. Add extra capacity or upgrade your plan to continue adding medicines.
        <?php else: ?>
          You've used <?= (int)$mc['pct'] ?>% of your medicine capacity.
        <?php endif; ?>
      </span>
      <span class="d-flex gap-2">
        <a href="#extra-capacity" class="btn btn-sm btn-outline-dark">Add Extra Capacity</a>
        <a href="<?= !empty($higherPlans) ? '#higher-plans' : Security::e($waUpgrade) ?>" <?= !empty($higherPlans) ? '' : 'target="_blank"' ?> class="btn btn-sm btn-dark">Upgrade Plan</a>
      </span>
    </div>
  <?php endif; ?>
  <?php if ($ds['days_left'] !== null): ?>
    <div class="alert <?= $ds['expired']?'alert-danger':'alert-warning' ?> py-2 small mt-3 mb-0">
      <?php if ($ds['expired']): ?>
        Your demo has expired. Adding or changing data is paused.
      <?php else: ?>
        Demo expires in <strong><?= (int)$ds['days_left'] ?></strong> day<?= $ds['days_left']===1?'':'s' ?>.
      <?php endif; ?>
      Upgrade your plan to continue using the full platform — see options below.
    </div>
  <?php endif; ?>
</div>
<?php else: ?>
<!-- No capacity tier assigned at all (legacy/unrestricted pharmacy) -->
<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-2">Current plan</h2>
  <?php if ($sub): ?>
    <div class="row g-3">
      <div class="col-6 col-md-4"><div class="small text-secondary">Billing cycle</div><div class="fw-semibold text-capitalize"><?= Security::e($sub['plan']) ?></div></div>
      <div class="col-6 col-md-4"><div class="small text-secondary">Valid till</div><div class="fw-semibold"><?= Security::e($sub['ends_on'] ?? '—') ?></div></div>
      <div class="col-6 col-md-4"><div class="small text-secondary">Time remaining</div><div class="fw-semibold <?= ($daysLeft!==null && $daysLeft<=7)?'text-danger':'' ?>">
        <?php if (!empty($sub['ends_on'])): ?>
          <span data-countdown-end="<?= (int)strtotime($sub['ends_on'] . ' 23:59:59') ?>"><?= $daysLeft!==null ? ($daysLeft . ' day' . ($daysLeft===1?'':'s') . ' remaining') : '—' ?></span>
        <?php else: ?>—<?php endif; ?>
      </div></div>
    </div>
    <?php if ($daysLeft!==null && $daysLeft<=7): ?>
      <div class="alert alert-warning py-2 small mt-3 mb-0">Your subscription expires soon. Renew below, or contact support.</div>
    <?php endif; ?>
  <?php else: ?>
    <p class="text-secondary mb-0">No active subscription on record. Buy a plan below, or contact support to get started.</p>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- Extra medicine capacity — fail-closed to THIS pharmacy's own plan
     (addonPackages already only contains packages explicitly assigned to
     this tier; a package the admin hasn't assigned to any plan yet never
     appears here for anyone — see /admin/addons). -->
<div class="card-soft mt-3" id="extra-capacity" style="max-width:640px">
  <h2 class="h6 mb-1">Extra medicine capacity</h2>
  <p class="text-secondary small mb-3">Stay on your current plan and add more medicine capacity, instead of upgrading. Capacity is usable immediately after payment.</p>
  <?php if (!empty($myAddons)): ?>
    <div class="mb-3">
      <div class="small fw-semibold mb-1">Already active</div>
      <?php foreach ($myAddons as $a): ?>
        <div class="small text-secondary">+<?= (int)$a['extra_medicines'] ?> medicines<?= !empty($a['package_name']) ? ' — '.Security::e($a['package_name']) : '' ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($addonPackages)): ?>
    <div class="row g-3">
      <?php foreach ($addonPackages as $pkg): ?>
        <div class="col-12 col-md-6">
          <div class="border rounded-3 p-3 h-100 d-flex flex-column">
            <div class="fw-semibold mb-1">+<?= (int)$pkg['extra_medicines'] ?> medicines</div>
            <div class="h6 mb-2">₹<?= number_format((float)$pkg['price'], 2) ?></div>
            <?php if (!empty($razorpayConfigured)): ?>
              <button type="button" class="btn btn-primary btn-sm mt-auto pay-btn"
                      data-kind="addon" data-addon-id="<?= (int)$pkg['id'] ?>">
                <i class="bi bi-credit-card me-1"></i>Pay &amp; activate
              </button>
            <?php else: ?>
              <a href="<?= Security::e($waAddon($pkg['name'])) ?>" target="_blank" class="btn btn-outline-success btn-sm mt-auto">
                <i class="bi bi-whatsapp me-1"></i>Request via WhatsApp
              </a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div id="addonPayStatus" class="small mt-3"></div>
  <?php else: ?>
    <p class="text-secondary small mb-0">No add-on packages are available for your plan right now. Contact support to discuss extra capacity.</p>
  <?php endif; ?>
</div>

<?php if (!empty($higherPlans)): ?>
<!-- Upgrade to a higher plan -->
<div class="card-soft mt-3" id="higher-plans" style="max-width:640px">
  <h2 class="h6 mb-1">Upgrade to a higher plan</h2>
  <p class="text-secondary small mb-3">Move to a bigger capacity tier instead of buying add-ons piecemeal. Your new plan activates immediately after payment.</p>
  <div class="row g-3">
    <?php foreach ($higherPlans as $hp): ?>
      <div class="col-12 col-md-6">
        <div class="border rounded-3 p-3 h-100 d-flex flex-column">
          <div class="fw-semibold mb-1"><?= Security::e($hp['name']) ?></div>
          <div class="small text-secondary mb-2">
            <?= $hp['medicine_limit'] !== null ? number_format((int)$hp['medicine_limit']) . ' medicines' : 'Unlimited medicines' ?>
          </div>
          <?php
            // Same PlanPricing calculation /subscription/checkout charges by:
            // payable price (after any active discount), original struck through.
            $hpMo = \App\Core\PlanPricing::forCycle($hp, 'monthly');
            $hpYr = \App\Core\PlanPricing::forCycle($hp, 'yearly');
            $hpMoOk = \App\Core\PlanPricing::chargeable($hpMo['payable']) !== null;
            $hpYrOk = \App\Core\PlanPricing::chargeable($hpYr['payable']) !== null;
          ?>
          <?php if (!empty($razorpayConfigured) && ($hpMoOk || $hpYrOk)): ?>
            <div class="d-flex flex-column gap-2 mt-auto">
              <?php if ($hpMoOk): ?>
                <button type="button" class="btn btn-primary btn-sm pay-btn"
                        data-kind="subscription" data-plan="monthly" data-target-plan-id="<?= (int)$hp['id'] ?>">
                  <i class="bi bi-credit-card me-1"></i><?php if ($hpMo['discount_active']): ?><s class="opacity-75">₹<?= number_format($hpMo['original'], 2) ?></s> <?php endif; ?>₹<?= number_format((float)$hpMo['payable'], 2) ?>/mo — Pay &amp; upgrade
                </button>
                <?php if ($hpMo['discount_active']): ?><div class="small text-success">Save <?= Security::e(\App\Core\PlanPricing::percentLabel($hpMo['percent'])) ?> — you save <?= Security::e(\App\Core\PlanPricing::money($hpMo['savings'])) ?> per month</div><?php endif; ?>
              <?php endif; ?>
              <?php if ($hpYrOk): ?>
                <button type="button" class="btn btn-outline-primary btn-sm pay-btn"
                        data-kind="subscription" data-plan="yearly" data-target-plan-id="<?= (int)$hp['id'] ?>">
                  <i class="bi bi-credit-card me-1"></i><?php if ($hpYr['discount_active']): ?><s class="opacity-75">₹<?= number_format($hpYr['original'], 2) ?></s> <?php endif; ?>₹<?= number_format((float)$hpYr['payable'], 2) ?>/yr — Pay &amp; upgrade
                </button>
                <?php if ($hpYr['discount_active']): ?><div class="small text-success">Save <?= Security::e(\App\Core\PlanPricing::percentLabel($hpYr['percent'])) ?> — you save <?= Security::e(\App\Core\PlanPricing::money($hpYr['savings'])) ?> per year</div><?php endif; ?>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <a href="<?= Security::e($waUpgradeTo($hp['name'])) ?>" target="_blank" class="btn btn-outline-success btn-sm mt-auto">
              <i class="bi bi-whatsapp me-1"></i>Ask about upgrading
            </a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div id="upgradePayStatus" class="small mt-3"></div>
</div>
<?php endif; ?>

<!-- Buy or renew online at your CURRENT tier -->
<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-1">Buy or renew online</h2>
  <p class="text-secondary small mb-3">Pay securely by card, UPI, or netbanking — your subscription activates automatically, no waiting for support.</p>

  <?php if (empty($razorpayConfigured)): ?>
    <div class="alert alert-secondary py-2 small mb-0">
      Online payment isn't set up yet. Please use WhatsApp or email below to arrange your subscription.
    </div>
  <?php elseif (empty($plans) && !empty($capacityPlan)): ?>
    <div class="alert alert-secondary py-2 small mb-0">
      Your current plan (<?= Security::e($capacityPlan['name']) ?>) can't be paid for online.
      <?= !empty($higherPlans) ? 'Choose a paid plan above to upgrade, or contact support.' : 'Please contact support to renew or change your plan.' ?>
    </div>
  <?php elseif (empty($plans)): ?>
    <div class="alert alert-warning py-2 small mb-0">
      Your account doesn't have a plan tier assigned yet, so there's nothing to price online. Please contact support to select one.
    </div>
  <?php else: ?>
    <div id="paySection">
      <div class="row g-3">
        <?php foreach (($plans ?? []) as $planKey => $planPrice):
          // $planPrice is the server's chargeable amount (resolveCheckoutAmount);
          // show the original struck through when the tier's discount produced it.
          $rp = !empty($capacityPlan) ? \App\Core\PlanPricing::forCycle($capacityPlan, $planKey) : null;
          $rpDiscounted = $rp && $rp['discount_active'] && abs($rp['payable'] - (float)$planPrice) < 0.005; ?>
          <div class="col-12 col-md-6">
            <div class="border rounded-3 p-3 h-100 d-flex flex-column">
              <div class="fw-semibold text-capitalize mb-1"><?= Security::e($planKey) ?></div>
              <div class="h5 mb-2"><?php if ($rpDiscounted): ?><s class="text-secondary fw-normal fs-6">₹<?= number_format($rp['original'], 2) ?></s> <?php endif; ?>₹<?= number_format((float)$planPrice, 2) ?>
                <span class="small text-secondary fw-normal">/ <?= $planKey==='yearly' ? 'year' : 'month' ?></span>
              </div>
              <?php if ($rpDiscounted): ?>
                <div class="small text-success mb-2">Save <?= Security::e(\App\Core\PlanPricing::percentLabel($rp['percent'])) ?> — you save <?= Security::e(\App\Core\PlanPricing::money($rp['savings'])) ?> per <?= $planKey==='yearly' ? 'year' : 'month' ?></div>
              <?php endif; ?>
              <button type="button" class="btn btn-primary btn-sm mt-auto pay-btn"
                      data-kind="subscription" data-plan="<?= Security::e($planKey) ?>">
                <i class="bi bi-credit-card me-1"></i>Pay &amp; activate
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div id="payStatus" class="small mt-3"></div>
    </div>
  <?php endif; ?>
</div>

<?php if (!empty($paymentHistory)): ?>
<!-- Payment history — additive, read-only, plus Stage 5 refund requests -->
<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-1">Payment history</h2>
  <p class="text-secondary small mb-3">Payments can be requested for refund within <?= (int)($refundWindowDays ?? 7) ?> days of payment. Requesting a refund does not guarantee approval.</p>
  <div class="table-responsive">
    <table class="table table-sm mb-0">
      <thead><tr><th>Date</th><th>Plan</th><th class="text-end">Amount</th><th>Status</th><th></th><th>Refund</th></tr></thead>
      <tbody>
        <?php foreach ($paymentHistory as $p):
          $rinfo = $refundInfo[$p['id']] ?? ['eligibility' => ['eligible' => false, 'reason' => null], 'latest' => null];
          $latestRefund = $rinfo['latest'];
          $refundBadge = ['requested' => 'bg-secondary', 'approved' => 'bg-info text-dark', 'processed' => 'badge-active', 'rejected' => 'badge-suspended', 'failed' => 'badge-suspended'];
        ?>
        <tr>
          <td class="small"><?= Security::e($p['created_at']) ?></td>
          <td class="text-capitalize small"><?= Security::e($p['plan']) ?></td>
          <td class="text-end small">₹<?= number_format((float)$p['amount'],2) ?></td>
          <td class="small">
            <?php if ($p['status']==='paid'): ?><span class="badge badge-active">Paid</span>
            <?php elseif ($p['status']==='failed'): ?><span class="badge badge-suspended">Failed</span>
            <?php else: ?><span class="badge bg-secondary">Pending</span><?php endif; ?>
          </td>
          <td class="small">
            <?php if ($p['status']==='paid' && in_array($p['plan'], ['monthly','yearly'], true)): ?>
              <a href="/subscription/receipt?id=<?= (int)$p['id'] ?>" target="_blank" class="text-decoration-none"><i class="bi bi-file-earmark-pdf me-1"></i>Receipt</a>
            <?php endif; ?>
          </td>
          <td class="small">
            <?php if ($latestRefund): ?>
              <span class="badge <?= $refundBadge[$latestRefund['status']] ?? 'bg-secondary' ?>" title="<?= Security::e($latestRefund['admin_note'] ?? '') ?>">
                <?= Security::e(ucfirst($latestRefund['status'])) ?>
              </span>
              <?php if (!empty($rinfo['eligibility']['eligible'])): ?>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="document.getElementById('refundForm<?= (int)$p['id'] ?>').classList.toggle('d-none')">Request again</button>
              <?php endif; ?>
            <?php elseif (!empty($rinfo['eligibility']['eligible'])): ?>
              <button type="button" class="btn btn-sm btn-outline-danger" onclick="document.getElementById('refundForm<?= (int)$p['id'] ?>').classList.toggle('d-none')">Request refund</button>
              <div class="small text-secondary mt-1"><?= (int)($rinfo['eligibility']['days_left'] ?? 0) ?> day(s) left in window</div>
            <?php elseif ($p['status'] === 'paid' && in_array($p['plan'], ['monthly','yearly'], true)): ?>
              <span class="small text-secondary" title="<?= Security::e($rinfo['eligibility']['reason'] ?? '') ?>">Not eligible</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php if (!empty($rinfo['eligibility']['eligible'])): ?>
        <tr id="refundForm<?= (int)$p['id'] ?>" class="d-none">
          <td colspan="6" class="bg-light">
            <form method="post" action="/subscription/refund/request" class="d-flex gap-2 align-items-start flex-wrap"
                  onsubmit="return confirm('Submit a refund request for this payment? Our team will review it.');">
              <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
              <input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>">
              <textarea name="reason" class="form-control form-control-sm" rows="2" style="max-width:320px" placeholder="Reason (optional)"></textarea>
              <button class="btn btn-sm btn-danger">Submit request</button>
            </form>
          </td>
        </tr>
        <?php endif; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Contact support -->
<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-1">Need help with your subscription?</h2>
  <p class="text-secondary small">Reach the platform team about plans, renewals, or upgrades.</p>

  <div class="mb-3">
    <div class="small fw-semibold mb-2">WhatsApp</div>
    <div class="d-flex gap-2 flex-wrap">
      <a href="<?= Security::e($waPlans) ?>" target="_blank" class="btn btn-sm btn-success"><i class="bi bi-whatsapp me-1"></i>Ask about plans</a>
      <a href="<?= Security::e($waRenew) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-repeat me-1"></i>Renew</a>
      <a href="<?= Security::e($waUpgrade) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-up-circle me-1"></i>Upgrade</a>
    </div>
  </div>

  <div>
    <div class="small fw-semibold mb-2">Email</div>
    <a href="<?= Security::e($mailto) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-envelope me-1"></i><?= Security::e($supEmail) ?></a>
  </div>
</div>

<?php if (!empty($razorpayConfigured)): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function(){
  var csrf = <?= json_encode($csrf) ?>;
  function statusBoxFor(btn){
    var kind = btn.getAttribute('data-kind') || 'subscription';
    if (kind === 'addon') return document.getElementById('addonPayStatus');
    if (btn.hasAttribute('data-target-plan-id')) return document.getElementById('upgradePayStatus');
    return document.getElementById('payStatus');
  }
  function setStatus(el, msg, isError){
    if (!el) return;
    el.textContent = msg;
    el.className = 'small mt-3 ' + (isError ? 'text-danger' : 'text-secondary');
  }
  document.querySelectorAll('.pay-btn').forEach(function(btn){
    btn.addEventListener('click', function(){
      var kind = btn.getAttribute('data-kind') || 'subscription';
      var statusBox = statusBoxFor(btn);
      btn.disabled = true;
      var originalHtml = btn.innerHTML;
      btn.innerHTML = 'Starting…';
      setStatus(statusBox, '');

      var checkoutUrl, verifyUrl, checkoutBody;
      if (kind === 'addon') {
        checkoutUrl = '/subscription/addon/checkout';
        verifyUrl = '/subscription/addon/verify';
        checkoutBody = {addon_id: btn.getAttribute('data-addon-id'), _csrf: csrf};
      } else {
        checkoutUrl = '/subscription/checkout';
        verifyUrl = '/subscription/verify';
        checkoutBody = {plan: btn.getAttribute('data-plan'), _csrf: csrf};
        if (btn.hasAttribute('data-target-plan-id')) {
          checkoutBody.target_plan_id = btn.getAttribute('data-target-plan-id');
        }
      }

      fetch(checkoutUrl, {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify(checkoutBody)
      })
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (!data.success) {
          setStatus(statusBox, data.message || 'Could not start payment.', true);
          btn.disabled = false; btn.innerHTML = originalHtml;
          return;
        }
        var options = {
          key: data.key_id,
          amount: data.amount,
          currency: data.currency,
          name: data.name,
          description: data.description,
          order_id: data.order_id,
          prefill: {
            name: data.prefill_name || '',
            email: data.prefill_email || '',
            contact: data.prefill_contact || ''
          },
          theme: { color: '#0f766e' },
          handler: function(response){
            setStatus(statusBox, 'Confirming your payment…');
            fetch(verifyUrl, {
              method: 'POST',
              headers: {'Content-Type':'application/json'},
              body: JSON.stringify({
                razorpay_order_id: response.razorpay_order_id,
                razorpay_payment_id: response.razorpay_payment_id,
                razorpay_signature: response.razorpay_signature,
                _csrf: csrf
              })
            })
            .then(function(r){ return r.json(); })
            .then(function(v){
              if (v.success) {
                setStatus(statusBox, 'Payment confirmed — reloading…');
                window.location.href = '/subscription';
              } else {
                setStatus(statusBox, v.message || 'Payment could not be confirmed. If money was deducted, contact support.', true);
                btn.disabled = false; btn.innerHTML = originalHtml;
              }
            })
            .catch(function(){
              setStatus(statusBox, 'Network error confirming payment. If money was deducted, contact support.', true);
              btn.disabled = false; btn.innerHTML = originalHtml;
            });
          },
          modal: {
            ondismiss: function(){
              // user closed the Razorpay window without paying — nothing charged, safe to retry
              setStatus(statusBox, 'Payment window closed. No charge was made.');
              btn.disabled = false; btn.innerHTML = originalHtml;
            }
          }
        };
        var rzp = new Razorpay(options);
        rzp.on('payment.failed', function(resp){
          setStatus(statusBox, 'Payment failed: ' + (resp.error && resp.error.description ? resp.error.description : 'please try again.'), true);
          btn.disabled = false; btn.innerHTML = originalHtml;
        });
        rzp.open();
        btn.disabled = false; btn.innerHTML = originalHtml;
      })
      .catch(function(){
        setStatus(statusBox, 'Network error starting payment. Please try again.', true);
        btn.disabled = false; btn.innerHTML = originalHtml;
      });
    });
  });
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
