<?php use App\Core\Security; require __DIR__ . '/_top.php'; ?>
<?php if (empty($me)): ?><div class="auth-card"><?php else: ?><div class="card-soft p-4" style="max-width:640px"><?php endif; ?>
  <h1 class="h5 mb-2"><?= Security::e($heading ?? '') ?></h1>
  <p class="text-secondary mb-3"<?= !empty($notice) ? ' data-ref-notice="' . Security::e($notice) . '"' : '' ?>><?= Security::e($body ?? '') ?></p>
  <?php if (!empty($actions)): ?><div class="d-flex flex-wrap gap-2"><?php foreach ($actions as [$href, $label, $primary]): ?>
    <a class="btn btn-sm <?= $primary ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= Security::e($href) ?>"><?= Security::e($label) ?></a><?php endforeach; ?></div>
  <?php else: ?>
  <a class="btn btn-outline-secondary btn-sm" href="<?= empty($me) ? '/partner/login' : '/partner/dashboard' ?>"><?= empty($me) ? 'Go to sign in' : 'Back to dashboard' ?></a>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
