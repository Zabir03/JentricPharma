<?php
use App\Core\Security;
$title = 'Settings'; $tab = 'settings'; require __DIR__ . '/_nav.php';
$S = $R->settings;
$v = fn(string $k) => Security::e($S->get($k));
?>
<div class="card-soft p-3 mt-3" style="max-width:820px">
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
  <form method="post" action="/admin/referrals/settings" class="row g-3">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="s[referral.enabled]" value="1" id="s_en" <?= $S->bool('referral.enabled') ? 'checked' : '' ?>>
      <label class="form-check-label" for="s_en">Programme on (new applications, referral links and new commissions)</label></div>
      <div class="form-text">Switching off stops new attributions, applications and commissions. Existing balances, payouts and the partner portal keep working.</div></div>

    <h2 class="h6 mb-0">Capacity</h2>
    <div class="col-sm-4"><label class="form-label small">Max Co-Super Admins</label><input name="s[referral.limit.co_max]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.limit.co_max') ?>"></div>
    <div class="col-sm-4"><label class="form-label small">State Admins per state</label><input name="s[referral.limit.state_per_state]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.limit.state_per_state') ?>"></div>
    <div class="col-sm-4"><label class="form-label small">District Admins per district</label><input name="s[referral.limit.district_per_district]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.limit.district_per_district') ?>"></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="s[referral.limit.count_pending]" value="1" id="s_cp" <?= $S->bool('referral.limit.count_pending') ? 'checked' : '' ?>><label class="form-check-label small" for="s_cp">Pending applications take a seat (recommended — stops over-booking)</label></div></div>

    <h2 class="h6 mb-0">Commissions</h2>
    <div class="col-sm-4"><label class="form-label small">Attribution window (days)</label><input name="s[referral.attribution_days]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.attribution_days') ?>"></div>
    <div class="col-sm-4"><label class="form-label small">Holding period (days)</label><input name="s[referral.holding_days]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.holding_days') ?>"><div class="form-text">Keep this longer than the refund window.</div></div>
    <div class="col-sm-4"><label class="form-label small">Commission base</label><select name="s[referral.commission_base]" class="form-select form-select-sm"><option value="gross" <?= $S->get('referral.commission_base') === 'gross' ? 'selected' : '' ?>>Amount paid (incl. GST)</option><option value="net_of_gst" <?= $S->get('referral.commission_base') === 'net_of_gst' ? 'selected' : '' ?>>Amount paid, net of GST</option></select></div>
    <div class="col-sm-4"><label class="form-label small">Max total commission (% of base)</label><input name="s[referral.max_total_percent]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.max_total_percent') ?>"></div>
    <div class="col-sm-4"><label class="form-label small">Minimum payout (₹)</label><input name="s[referral.min_payout_rupees]" class="form-control form-control-sm" inputmode="decimal" value="<?= number_format($S->int('referral.min_payout_paise') / 100, 2, '.', '') ?>"></div>

    <h2 class="h6 mb-0">IDs, cards and abuse limits</h2>
    <div class="col-sm-3"><label class="form-label small">Co-Super ID prefix</label><input name="s[referral.id_prefix.co]" class="form-control form-control-sm" maxlength="6" value="<?= $v('referral.id_prefix.co') ?>"></div>
    <div class="col-sm-3"><label class="form-label small">State ID prefix</label><input name="s[referral.id_prefix.state]" class="form-control form-control-sm" maxlength="6" value="<?= $v('referral.id_prefix.state') ?>"></div>
    <div class="col-sm-3"><label class="form-label small">District ID prefix</label><input name="s[referral.id_prefix.district]" class="form-control form-control-sm" maxlength="6" value="<?= $v('referral.id_prefix.district') ?>"></div>
    <div class="col-sm-3"><label class="form-label small">Card validity (months)</label><input name="s[referral.card_valid_months]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.card_valid_months') ?>"></div>
    <div class="col-sm-4"><label class="form-label small">Applications per IP per hour</label><input name="s[referral.apply_per_ip_per_hour]" class="form-control form-control-sm" inputmode="numeric" value="<?= $v('referral.apply_per_ip_per_hour') ?>"></div>
    <div class="col-12 small text-secondary">Prefixes apply to IDs issued from now on; existing IDs never change.</div>
    <div class="col-12"><button class="btn btn-primary btn-sm">Save settings</button></div>
  </form>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
