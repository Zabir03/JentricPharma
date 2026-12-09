<?php
/**
 * JentricPharma — Pricing page (STANDALONE). See public/landing.php for
 * the shared-file contract; this page follows the exact same pattern.
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';
require __DIR__ . '/../views/marketing/_faqs.php';
use App\Core\PlanPricing;

$currentPage = 'pricing';
$pageTitle = $appName . ' Pricing | Pharmacy Management Software Plans & Costs';
$pageDescription = 'Compare ' . $appName . ' pharmacy software plans and pricing — monthly or yearly billing, medicine capacity, users, invoices, and features. Plans start at ' . PlanPricing::money((float)$planMonthlyPrice) . '/month.';
$pageKeywords = 'pharmacy software pricing, pharmacy management software cost, pharmacy billing software price, medical store software plans India, pharmacy POS software pricing';
$canonicalPath = '/pricing';
$includeSoftwareSchema = false;
$includeFaqSchema = true;
?>
<!doctype html>
<html lang="en">
<head>
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-5342575041320402"
     crossorigin="anonymous"></script>
<?php require __DIR__ . '/../views/marketing/_headmeta.php'; ?>
</head>
<body>

<?php require __DIR__ . '/../views/marketing/_nav.php'; ?>

<main>

<!-- PRICING -->
<section id="pricing">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-tag" aria-hidden="true"></i> Subscription plans</span>
      <h1>Simple Pharmacy Software Pricing Plans</h1>
      <p>Choose a plan sized to your pharmacy and set up your medical store with practical tools for billing, inventory, stock, and daily operations.</p>
    </div>

    <?php if (!empty($tierPlans)):
      // Per-plan pricing for both cycles, from the ONE shared calculation
      // checkout charges by (App\Core\PlanPricing: original price, the
      // admin-set discount if active, payable price, savings, percent).
      //
      // "Save up to X%" headline for the Yearly toggle button = the best
      // yearly saving any card shows: that plan's yearly discount % when one
      // is active, otherwise yearly vs 12 x monthly (payable prices) — with no
      // discounts set this is exactly the previous calculation.
      $anyYearly = false; $maxSavingsPct = 0;
      foreach ($tierPlans as $i => $tp) {
        $tierPlans[$i]['_mo'] = PlanPricing::forCycle($tp, 'monthly');
        $tierPlans[$i]['_yr'] = PlanPricing::forCycle($tp, 'yearly');
        $tierPlans[$i]['_vsMonthlyAmt'] = 0; $tierPlans[$i]['_vsMonthlyPct'] = 0;
        if ($tp['code'] === 'demo' || $tp['price_monthly'] === null || $tp['price_yearly'] === null) continue;
        $yf = (float)$tierPlans[$i]['_mo']['payable'] * 12;
        if ($yf <= 0) continue;
        $anyYearly = true;
        $tierPlans[$i]['_vsMonthlyAmt'] = max(0, $yf - (float)$tierPlans[$i]['_yr']['payable']);
        $tierPlans[$i]['_vsMonthlyPct'] = (int)round(($tierPlans[$i]['_vsMonthlyAmt'] / $yf) * 100);
        $pct = $tierPlans[$i]['_yr']['discount_active'] ? (int)floor($tierPlans[$i]['_yr']['percent']) : $tierPlans[$i]['_vsMonthlyPct'];
        if ($pct > $maxSavingsPct) $maxSavingsPct = $pct;
      }
    ?>

    <?php if ($anyYearly): ?>
    <div class="billing-toggle-wrap reveal">
      <div class="billing-toggle" id="billingSwitch">
        <button type="button" class="bill-opt" data-billing="monthly" aria-selected="true">Monthly</button>
        <button type="button" class="bill-opt" data-billing="yearly" aria-selected="false">
          Yearly
          <?php if ($maxSavingsPct > 0): ?><span class="bill-save-badge">Save up to <?= $maxSavingsPct ?>%</span><?php endif; ?>
        </button>
      </div>
    </div>
    <?php endif; ?>

    <div class="price-grid price-grid-4" id="pricingGrid" data-billing="monthly">
      <?php foreach ($tierPlans as $tp):
        $isDemo = $tp['code'] === 'demo';
        $planWa = plan_wa($waNumber, $appName, $tp['name']);
        $hasYearly = !$isDemo && $tp['price_monthly'] !== null && $tp['price_yearly'] !== null;
        $mo = $tp['_mo']; $yr = $tp['_yr'];
        // Yearly-vs-monthly pill (payable prices); replaced on this card by the
        // yearly discount line when a yearly discount is active.
        $yearlySavingsAmt = $tp['_vsMonthlyAmt'];
        $yearlySavingsPct = $tp['_vsMonthlyPct'];
        // "~~₹400/month~~ ₹150/month" + "Save 62.5% — You save ₹250 per month."
        $priceHtml = function (array $pp) use ($h): string {
            $unit = PlanPricing::unit($pp['cycle']);
            if (!$pp['discount_active']) {
                return '&#8377;' . number_format((float)$pp['original']) . '<small>/' . $unit . '</small>';
            }
            return '<s class="pr-was">' . $h(PlanPricing::money($pp['original'])) . '<small>/' . $unit . '</small></s> '
                 . $h(PlanPricing::money($pp['payable'])) . '<small>/' . $unit . '</small>';
        };
        $dealHtml = function (array $pp, string $cls) use ($h): string {
            if (!$pp['discount_active']) return '';
            return '<div class="plan-deal ' . $cls . '"><i class="bi bi-tag-fill"></i> Save ' . $h(PlanPricing::percentLabel($pp['percent']))
                 . ' — You save ' . $h(PlanPricing::money($pp['savings'])) . ' per ' . PlanPricing::unit($pp['cycle']) . '.</div>';
        };
        $highlights = [
          $fmtCap($tp['medicine_limit']) . ' medicines included',
          $fmtCap($tp['user_limit']) . ' user' . ((int)($tp['user_limit'] ?? 2) === 1 ? '' : 's'),
          ($tp['invoice_monthly_limit'] !== null ? $fmtCap($tp['invoice_monthly_limit']) . ' invoices/month' : 'Unlimited invoices'),
          !empty($tp['support_level']) ? $h($tp['support_level']) : 'Email & WhatsApp support',
        ];
      ?>
        <div class="plan reveal<?= $tp['code'] === 'medium' ? ' popular' : '' ?>">
          <h3><?= $h($tp['name']) ?></h3>
          <div class="note"><?= $h($tp['description'] ?: '') ?></div>
          <div class="pr">
            <?php if ($isDemo): ?>
              &#8377;0<small>/ <?= !empty($tp['duration_days']) ? (int)$tp['duration_days'] . '-day' : '' ?> trial</small>
            <?php elseif ($tp['price_monthly'] !== null): ?>
              <span class="mo-only"><?= $priceHtml($mo) ?></span>
              <?php if ($hasYearly): ?>
                <span class="yr-only"><?= $priceHtml($yr) ?></span>
              <?php else: ?>
                <span class="yr-only"><?= $priceHtml($mo) ?></span>
              <?php endif; ?>
            <?php else: ?>
              <span style="font-size:1.4rem">Contact us</span>
            <?php endif; ?>
          </div>
          <?php if (!$isDemo && $tp['price_monthly'] !== null): ?>
            <?= $dealHtml($mo, 'deal-mo') ?>
            <?= $hasYearly ? $dealHtml($yr, 'deal-yr') : $dealHtml($mo, 'deal-yr') ?>
          <?php endif; ?>
          <?php if ($hasYearly && !$yr['discount_active'] && $yearlySavingsAmt > 0): ?>
            <div class="plan-save"><i class="bi bi-piggy-bank"></i> Save &#8377;<?= number_format($yearlySavingsAmt) ?>/year<?= $yearlySavingsPct > 0 ? ' (' . $yearlySavingsPct . '%)' : '' ?></div>
          <?php endif; ?>
          <ul>
            <?php foreach ($highlights as $li): ?>
              <li><i class="bi bi-check-circle-fill"></i><span><?= $li ?></span></li>
            <?php endforeach; ?>
          </ul>
          <?php if ($isDemo): ?>
            <a class="btn btn-ghost" href="/signup?tier=demo"><i class="bi bi-play-circle"></i> Start Demo</a>
          <?php else: ?>
            <a class="btn btn-primary mo-only" href="/signup?tier=<?= $h($tp['code']) ?>&plan=monthly"><i class="bi bi-rocket-takeoff"></i> Choose <?= $h($tp['name']) ?></a>
            <?php if ($hasYearly): ?>
              <a class="btn btn-primary yr-only" href="/signup?tier=<?= $h($tp['code']) ?>&plan=yearly"><i class="bi bi-rocket-takeoff"></i> Choose <?= $h($tp['name']) ?></a>
            <?php else: ?>
              <a class="btn btn-primary yr-only" href="/signup?tier=<?= $h($tp['code']) ?>&plan=monthly"><i class="bi bi-rocket-takeoff"></i> Choose <?= $h($tp['name']) ?></a>
            <?php endif; ?>
            <a href="<?= $h($planWa) ?>" target="_blank" rel="noopener" style="display:block;text-align:center;margin-top:.6rem;font-size:.85rem;color:var(--muted)">
              <i class="bi bi-whatsapp"></i> or talk to us first on WhatsApp
            </a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if (!empty($tierAddons)): ?>
      <p style="text-align:center;color:var(--muted);margin-top:28px;font-size:.95rem">
        Outgrowing your medicine capacity but not ready to upgrade? Ask about extra capacity packs
        (e.g. <?php $first = $tierAddons[0]; ?>"<?= $h($first['name']) ?>" for &#8377;<?= number_format((float)$first['price']) ?>) —
        <a href="/contact" style="color:var(--teal);font-weight:600">talk to us</a>.
      </p>
    <?php endif; ?>

    <!-- Feature comparison — built only from features that genuinely exist in the platform today -->
    <div class="compare-wrap reveal">
      <table class="compare-table">
        <thead>
          <tr>
            <th class="f-col">Feature</th>
            <?php foreach ($tierPlans as $tp): ?><th><?= $h($tp['name']) ?></th><?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php
          $always = [
            'Pharmacy Management' => ['Pharmacy profile & settings', 'User management', 'Roles & staff permissions'],
            'Medicine & Inventory' => ['Medicine management', 'Medicine CSV import', 'Batch management', 'Expiry tracking & alerts', 'Stock management', 'Low-stock alerts', 'Barcode scan & generate'],
            'Billing & Sales' => ['POS billing', 'GST/tax calculation', 'PDF invoices', 'Line-item discounts', 'WhatsApp invoice sharing'],
            'Purchases & Suppliers' => ['Supplier management', 'Purchase management', 'Purchase invoices'],
            'Customers' => ['Customer management', 'Customer purchase history', 'Prescription storage'],
            'Reports & Analytics' => ['Sales & daily/monthly reports', 'Profit & loss report'],
          ];
          $notAvailable = [
            'Billing & Sales' => ['Returns / refunds'],
            'Purchases & Suppliers' => ['Purchase returns'],
            'Export & Data' => ['Bulk PDF export'],
          ];
          $gated = ['Billing & Sales' => ['Offline billing (auto-sync)' => 'offline', 'Thermal receipts (58mm / 80mm)' => 'invoice_thermal', 'A4 invoice (print & PDF)' => 'invoice_a4',
                                     'Distributor (B2B) invoices' => 'distributor_mode', 'Free qty, credit terms & ship-to on invoices' => 'distributor_advanced'],
                    'Reports & Analytics' => ['Advanced reports' => 'advanced_reports', 'Advanced analytics' => 'analytics', 'Dedicated GST/tax report' => 'tax_report'],
                    'Medicine & Inventory' => ['Custom Barcode Generator' => 'barcode_custom'],
                    'Export & Data' => ['CSV export' => 'export', 'Tax report PDF download' => 'tax_pdf', 'Tax report CSV / Excel download' => 'tax_export'],
                    'Pharmacy Management' => ['Distributor business mode' => 'distributor_mode']];
          $groups = ['Pharmacy Management','Medicine & Inventory','Billing & Sales','Purchases & Suppliers','Customers','Reports & Analytics','Export & Data','Support'];
          foreach ($groups as $group):
          ?>
            <tr class="grp"><td colspan="<?= 1 + count($tierPlans) ?>"><?= $h($group) ?></td></tr>
            <?php if ($group === 'Medicine & Inventory'): ?>
              <tr>
                <td class="f-col">Medicine capacity</td>
                <?php foreach ($tierPlans as $tp): ?><td class="num"><?= $fmtCap($tp['medicine_limit']) ?></td><?php endforeach; ?>
              </tr>
            <?php endif; ?>
            <?php foreach (($always[$group] ?? []) as $f): ?>
              <tr><td class="f-col"><?= $h($f) ?></td><?php foreach ($tierPlans as $tp): ?><td class="yes"><i class="bi bi-check-lg"></i></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            <?php foreach (($gated[$group] ?? []) as $label => $key): ?>
              <tr>
                <td class="f-col"><?= $h($label) ?></td>
                <?php foreach ($tierPlans as $tp): $on = !empty($featOf($tp)[$key]); ?>
                  <td class="<?= $on ? 'yes' : 'lock' ?>"><?php if ($on): ?><i class="bi bi-check-lg"></i><?php elseif ($key === 'barcode_custom'): ?>Not Available<?php else: ?><i class="bi bi-lock"></i><?php endif; ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
            <?php if ($group === 'Export & Data' && !empty($tierAddons)): ?>
              <tr>
                <td class="f-col">Extra medicine capacity add-on</td>
                <?php foreach ($tierPlans as $tp): ?>
                  <td class="<?= $tp['code']==='demo' ? 'dash' : 'addon' ?>"><?= $tp['code']==='demo' ? '—' : '+ Add-on' ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endif; ?>
            <?php foreach (($notAvailable[$group] ?? []) as $f): ?>
              <tr><td class="f-col"><?= $h($f) ?></td><?php foreach ($tierPlans as $tp): ?><td class="dash">—</td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            <?php if ($group === 'Support'): ?>
              <tr>
                <td class="f-col">Support level</td>
                <?php foreach ($tierPlans as $tp): ?><td class="small"><?= $h($tp['support_level'] ?: 'Email & WhatsApp') ?></td><?php endforeach; ?>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php else: /* ---- fallback: DB unreachable, or no plans configured yet — today's static cards ---- */ ?>
    <div class="price-grid">
      <?php
      $plans = [
        ['Monthly','&#8377;' . number_format($planMonthlyPrice),'/month','Best for trying it out',['Single pharmacy','POS billing &amp; GST invoices','Inventory &amp; expiry alerts','Barcode scanning','Email &amp; WhatsApp support'], false],
        ['Yearly','&#8377;' . number_format($planYearlyPrice),'/yearly','Most chosen by small shops',['Everything in Monthly','Staff accounts &amp; permissions','Sales history &amp; reports','Prescription storage','Priority support'], true],
      ];
      foreach ($plans as $pl):
        $planWa = plan_wa($waNumber, $appName, $pl[0]); ?>
        <div class="plan reveal<?= $pl[5] ? ' popular' : '' ?>">
          <h3><?= $pl[0] ?></h3>
          <div class="note"><?= $pl[3] ?></div>
          <div class="pr"><?= $pl[1] ?><small><?= $pl[2] ?></small></div>
          <ul>
            <?php foreach ($pl[4] as $li): ?>
              <li><i class="bi bi-check-circle-fill"></i><span><?= $li ?></span></li>
            <?php endforeach; ?>
          </ul>
          <a class="btn btn-primary" href="/signup?plan=<?= $h(strtolower($pl[0])) ?>"><i class="bi bi-rocket-takeoff"></i> Choose <?= $pl[0] ?></a>
          <a href="<?= $h($planWa) ?>" target="_blank" rel="noopener" style="display:block;text-align:center;margin-top:.6rem;font-size:.85rem;color:var(--muted)">
            <i class="bi bi-whatsapp"></i> or talk to us first on WhatsApp
          </a>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <p style="text-align:center;color:var(--muted);margin-top:24px;font-size:.92rem">
      Not sure which plan fits? <a href="/contact" style="color:var(--teal);font-weight:600">Talk to us</a> — we'll recommend one.
    </p>
  </div>
</section>

<!-- FAQ -->
<section id="faq" class="alt">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-question-circle" aria-hidden="true"></i> Common questions</span>
      <h2>Frequently Asked Questions</h2>
      <p>Everything pharmacy owners usually ask before switching to <?= $h($appName) ?>.</p>
    </div>
    <div class="faq-list reveal">
      <?php foreach ($faqs as $i => $f): ?>
        <details class="faq-item"<?= $i === 0 ? ' open' : '' ?>>
          <summary><?= $h($f[0]) ?><i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
          <p><?= $h($f[1]) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
    <p style="text-align:center;color:var(--muted);margin-top:24px;font-size:.92rem">
      Still have questions? <a href="/contact" style="color:var(--teal);font-weight:600">Contact our team</a> or chat with the assistant in the corner of this page.
    </p>
  </div>
</section>

<!-- REFUND POLICY -->
<section id="refund">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-arrow-counterclockwise"></i> Refund policy</span>
      <h2>Our Refund Policy</h2>
      <p>Simple and transparent — here's exactly what to expect.</p>
    </div>
    <div class="reveal" style="max-width:760px;margin:0 auto;background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:32px 36px;box-shadow:var(--shadow)">
      <ul style="list-style:none;padding:0;margin:0">
        <li style="display:flex;gap:.8rem;padding:.7rem 0;border-bottom:1px solid var(--line)">
          <i class="bi bi-check-circle-fill" style="color:var(--teal);margin-top:.2rem"></i>
          <span><b><?= $refundDays ?>-day refund window.</b> If you're not satisfied, contact us within <?= $refundDays ?> days of your first payment for a full refund, no questions asked.</span>
        </li>
        <li style="display:flex;gap:.8rem;padding:.7rem 0;border-bottom:1px solid var(--line)">
          <i class="bi bi-check-circle-fill" style="color:var(--teal);margin-top:.2rem"></i>
          <span><b>Technical issues.</b> If a technical problem on our end stops you from using <?= $h($appName) ?>, contact support and we'll fix it or issue a refund.</span>
        </li>
        <li style="display:flex;gap:.8rem;padding:.7rem 0;border-bottom:1px solid var(--line)">
          <i class="bi bi-check-circle-fill" style="color:var(--teal);margin-top:.2rem"></i>
          <span><b>After <?= $refundDays ?> days.</b> Subscriptions are billed for the plan period you chose (monthly or yearly) and are non-refundable once that window has passed, but you can cancel any time to stop future renewals.</span>
        </li>
        <li style="display:flex;gap:.8rem;padding:.7rem 0">
          <i class="bi bi-check-circle-fill" style="color:var(--teal);margin-top:.2rem"></i>
          <span><b>How to request a refund.</b> Email <a href="mailto:<?= $h($email) ?>" style="color:var(--teal);font-weight:600"><?= $h($email) ?></a> with your pharmacy name and payment details, and we'll respond within 2 business days.</span>
        </li>
      </ul>
    </div>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<script src="<?= ml_asset('/js/marketing.js') ?>" defer></script>
<?php require __DIR__ . '/../views/marketing/_chatwidget.php'; ?>
</body>
</html>
