<?php use App\Core\Security; use App\Models\StaffManager;
$title='Staff — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e(Security::csrfToken()).'">';
?>

<?php
  $u = $usage ?? ['allowed'=>true, 'current'=>0, 'limit'=>null];
  $atLimit = !$u['allowed'];
  $near90 = $u['limit'] !== null && $u['limit'] > 0 && ($u['current'] / $u['limit']) >= 0.9;
?>
<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div><h1 class="h4 mb-1">Staff</h1>
  <p class="text-secondary mb-0">Manage your pharmacy team and their access</p></div>
  <?php if ($atLimit): ?>
    <a href="/subscription" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-up-circle me-1"></i>Upgrade to add more staff</a>
  <?php else: ?>
    <a href="/staff/form" class="btn btn-primary btn-sm"><i class="bi bi-person-plus me-1"></i>Add staff</a>
  <?php endif; ?>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3" style="max-width:360px">
  <div class="small text-secondary"><?= !empty($plan['name']) ? Security::e($plan['name']).' — Staff' : 'Staff' ?></div>
  <div class="fw-semibold <?= $atLimit?'text-danger':($near90?'text-warning':'') ?>">
    <?= (int)$u['current'] ?> / <?= $u['limit'] !== null ? (int)$u['limit'] : '∞' ?> used
  </div>
  <?php if ($u['limit'] !== null): ?>
    <div class="progress" style="height:5px">
      <div class="progress-bar <?= $atLimit?'bg-danger':($near90?'bg-warning':'bg-primary') ?>"
           style="width:<?= (int)min(100, round($u['current'] / max(1,$u['limit']) * 100)) ?>%"></div>
    </div>
  <?php endif; ?>
  <?php if ($atLimit): ?>
    <div class="small text-danger mt-1">Staff limit reached. Upgrade your plan to add more.</div>
  <?php endif; ?>
</div>

<div class="card-soft p-0 mt-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Name</th><th>Email</th><th>Access</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
        $perms = StaffManager::permissionsOf($r);
      ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($r['name']) ?>
            <?php if (!empty($r['phone'])): ?><div class="small text-secondary"><?= Security::e($r['phone']) ?></div><?php endif; ?>
          </td>
          <td class="small"><?= Security::e($r['email']) ?>
            <?php if (empty($r['email_verified_at'])): ?><span class="badge text-bg-warning ms-1" title="Must verify with a code at first sign-in">Email not verified</span><?php endif; ?></td>
          <td>
            <?php if ($perms): foreach ($perms as $p): ?>
              <span class="badge badge-active me-1"><?= Security::e(StaffManager::AREAS[$p] ?? $p) ?></span>
            <?php endforeach; else: ?>
              <span class="small text-secondary">No areas granted</span>
            <?php endif; ?>
          </td>
          <td><span class="badge <?= $r['status']==='active'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($r['status'])) ?></span></td>
          <td class="text-end" style="white-space:nowrap">
            <a href="/staff/form?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <!-- reset password -->
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Reset password"
                    onclick="document.getElementById('pw<?= (int)$r['id'] ?>').classList.toggle('d-none')"><i class="bi bi-key"></i></button>
            <!-- status toggle -->
            <form method="post" action="/staff/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="status" value="<?= $r['status']==='active'?'disabled':'active' ?>">
              <button class="btn btn-sm <?= $r['status']==='active'?'btn-outline-danger':'btn-outline-success' ?>"
                      title="<?= $r['status']==='active'?'Deactivate':'Activate' ?>">
                <i class="bi bi-<?= $r['status']==='active'?'pause-circle':'play-circle' ?>"></i>
              </button>
            </form>
            <!-- delete -->
            <form method="post" action="/staff/delete" class="d-inline" onsubmit="return confirm('Remove this staff member permanently?')">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <!-- inline reset-password row -->
        <tr id="pw<?= (int)$r['id'] ?>" class="d-none">
          <td colspan="5" class="bg-light">
            <form method="post" action="/staff/reset-password" class="d-flex gap-2 align-items-center flex-wrap">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <span class="small text-secondary">New password for <?= Security::e($r['name']) ?>:</span>
              <input name="password" type="text" minlength="8" class="form-control form-control-sm" style="width:220px" placeholder="min 8 characters" required>
              <button class="btn btn-sm btn-primary">Reset & force re-login</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No staff yet. <a href="/staff/form">Add your first team member</a>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
