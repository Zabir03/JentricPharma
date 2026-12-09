<?php
use App\Core\Security;
use App\Referral\Web;
$title = 'Bank details'; $active = 'bank'; require __DIR__ . '/_top.php';
?>
<div class="page-head">
  <h1 class="h4 mb-1">Bank details</h1>
  <p class="text-secondary mb-0">Payouts go only to a bank account in your own name that the platform team has verified. The account number is stored encrypted and only its last 4 digits are shown.</p>
</div>
<?php if ($bank): ?>
  <div class="card-soft p-3 mt-3" style="max-width:560px">
    <div class="d-flex justify-content-between"><span class="small text-secondary">Current account</span><?= Web::statusBadge($bank['status']) ?></div>
    <div class="fw-semibold mt-1"><?= Security::e($bank['holder_name']) ?></div>
    <div class="small"><?= Security::e(($bank['bank_name'] ? $bank['bank_name'] . ' · ' : '') . $bank['ifsc'] . ' · ****' . $bank['account_last4']) ?></div>
    <?php if ($bank['review_note']): ?><div class="small text-danger mt-1"><?= Security::e($bank['review_note']) ?></div><?php endif; ?>
  </div>
<?php endif; ?>
<div class="card-soft p-3 mt-3" style="max-width:560px">
  <h2 class="h6"><?= $bank ? 'Replace bank details' : 'Add bank details' ?></h2>
  <?php if ($bank): ?><p class="small text-secondary">Saving new details sends them for verification again; payouts wait until they are verified.</p><?php endif; ?>
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
  <form method="post" action="/partner/bank" class="row g-2" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-12"><label class="form-label small" for="b_holder">Account holder name (as on passbook)</label><input name="holder_name" id="b_holder" class="form-control" required maxlength="150" value="<?= Security::e($me['full_name']) ?>"></div>
    <div class="col-sm-6"><label class="form-label small" for="b_acct">Account number</label><input name="account_number" id="b_acct" class="form-control" required inputmode="numeric" pattern="\d{9,18}" maxlength="18"></div>
    <div class="col-sm-6"><label class="form-label small" for="b_acct2">Repeat account number</label><input name="account_number_confirm" id="b_acct2" class="form-control" required inputmode="numeric" pattern="\d{9,18}" maxlength="18"></div>
    <div class="col-sm-6"><label class="form-label small" for="b_ifsc">IFSC</label><input name="ifsc" id="b_ifsc" class="form-control" required maxlength="11" pattern="[A-Za-z]{4}0[A-Za-z0-9]{6}" style="text-transform:uppercase"></div>
    <div class="col-sm-6"><label class="form-label small" for="b_bank">Bank name <span class="text-secondary">(optional)</span></label><input name="bank_name" id="b_bank" class="form-control" maxlength="100"></div>
    <div class="col-sm-6"><label class="form-label small" for="b_pw">Your password</label><input type="password" name="password" id="b_pw" class="form-control" required autocomplete="current-password"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm">Save for verification</button></div>
  </form>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
