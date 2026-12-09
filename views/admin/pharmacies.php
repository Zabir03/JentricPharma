<?php use App\Core\Security; use App\Models\PlatformAdmin; $title='Pharmacies — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e(Security::csrfToken()).'">';
$retentionDays = (int)($retentionDays ?? 30);
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div><h1 class="h4 mb-1">Pharmacies<?= $showDeleted ? ' — Deleted' : '' ?></h1>
  <p class="text-secondary mb-0"><?= $showDeleted
      ? 'Deleted pharmacies keep all their data and can be restored for ' . $retentionDays . ' days. After that they become eligible for permanent deletion, which erases their business data and cannot be undone.'
      : 'All tenants on the platform' ?></p></div>
  <div class="d-flex gap-2">
    <?php if ($showDeleted): ?>
      <a href="/admin/pharmacies" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to active</a>
    <?php else: ?>
      <a href="/admin/pharmacies?deleted=1" class="btn btn-outline-secondary btn-sm"><i class="bi bi-trash me-1"></i>Deleted</a>
      <a href="/admin/pharmacies/form" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add pharmacy</a>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<?php if (!empty($creds)): ?>
  <div class="alert alert-success mt-2">
    <div class="fw-semibold mb-2"><i class="bi bi-check-circle me-1"></i>Pharmacy created with owner login</div>
    <div class="small mb-2">
      <?= $creds['emailed']
        ? 'These credentials were emailed to the owner. '
        : '<span class="text-danger fw-semibold">Email could not be sent</span> — share these manually. ' ?>
      Shown once for security:
    </div>
    <table class="table table-sm mb-2" style="max-width:420px">
      <tr><td class="text-secondary">Pharmacy</td><td><?= Security::e($creds['pharmacy']) ?> (<?= Security::e($creds['code']) ?>)</td></tr>
      <tr><td class="text-secondary">Login email</td><td><code><?= Security::e($creds['email']) ?></code></td></tr>
      <tr><td class="text-secondary">Password</td><td><code><?= Security::e($creds['password']) ?></code></td></tr>
    </table>
    <div class="small text-secondary">The owner should log in and change this password. They'll be asked to verify their email.</div>
  </div>
<?php endif; ?>

<form method="get" action="/admin/pharmacies" class="mt-3 mb-3">
  <?php if ($showDeleted): ?><input type="hidden" name="deleted" value="1"><?php endif; ?>
  <div class="input-group input-group-sm" style="max-width:360px">
    <span class="input-group-text"><i class="bi bi-search"></i></span>
    <input name="q" value="<?= Security::e($search) ?>" class="form-control" placeholder="Search name or code">
    <button class="btn btn-outline-secondary">Search</button>
  </div>
</form>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Code</th><th>Name</th><th>Status</th><th>Plan</th><th>Subscription</th><th>Certificate</th><th class="text-end">Users</th><th class="text-end">Medicines</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
        $isPurged = !empty($r['purged_at']);
        $elig = !empty($r['deleted_at']) ? PlatformAdmin::purgeEligibility($r, $retentionDays) : null; ?>
        <tr>
          <td><code><?= Security::e($r['pharmacy_code']) ?></code></td>
          <td>
            <div class="fw-semibold"><?= Security::e($r['name']) ?></div>
            <?php if ($isPurged): ?>
              <div class="small text-secondary">Business data permanently erased. Subscription, payment and audit records kept.</div>
            <?php else: ?>
            <?php if (!empty($r['owner_name'])): ?><div class="small text-secondary"><?= Security::e($r['owner_name']) ?></div><?php endif; ?>
            <div class="small text-secondary"><i class="bi bi-telephone me-1"></i><?= !empty($r['phone']) ? Security::e($r['phone']) : '<span class="text-danger">No phone on file</span>' ?></div>
            <div class="small text-secondary"><i class="bi bi-envelope me-1"></i><?= !empty($r['email']) ? Security::e($r['email']) : '<span class="text-danger">No email on file</span>' ?></div>
            <div class="small text-secondary"><i class="bi bi-card-text me-1"></i>Reg. No: <?= !empty($r['registration_number']) ? Security::e($r['registration_number']) : '<span class="text-danger">Not on file</span>' ?></div>
            <div class="small text-secondary"><i class="bi bi-pencil-square me-1"></i>Profile edits: <?= (int)($r['profile_edits_used'] ?? 0) ?>/<?= (int)($r['profile_edit_limit'] ?? 2) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($isPurged): ?>
              <span class="badge badge-suspended">Permanently deleted</span>
              <div class="small text-secondary text-nowrap"><?= Security::e(date('d M Y, H:i', strtotime($r['purged_at']))) ?></div>
              <?php if (!empty($r['purged_by_name'])): ?><div class="small text-secondary">by <?= Security::e($r['purged_by_name']) ?></div><?php endif; ?>
            <?php elseif (!empty($r['deleted_at'])): ?>
              <span class="badge badge-suspended">Deleted</span>
              <div class="small text-secondary text-nowrap"><?= Security::e(date('d M Y, H:i', strtotime($r['deleted_at']))) ?></div>
              <?php if (!empty($r['deleted_by_name'])): ?><div class="small text-secondary">by <?= Security::e($r['deleted_by_name']) ?></div><?php endif; ?>
              <?php if (!empty($r['delete_reason'])): ?><div class="small text-secondary" style="max-width:220px;overflow-wrap:anywhere">Reason: <?= Security::e($r['delete_reason']) ?></div><?php endif; ?>
              <?php if ($elig['eligible']): ?>
                <div class="small text-danger fw-semibold">Eligible for permanent deletion</div>
              <?php else: ?>
                <div class="small text-secondary" title="Eligible from <?= Security::e(date('d M Y, H:i', strtotime($elig['eligible_at']))) ?>"><?= (int)$elig['days_left'] ?> day<?= (int)$elig['days_left'] === 1 ? '' : 's' ?> of retention left</div>
              <?php endif; ?>
            <?php else: ?>
              <span class="badge <?= $r['status']==='active'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($r['status'])) ?></span>
            <?php endif; ?>
          </td>
          <td class="small">
            <?= !empty($r['plan_name']) ? Security::e($r['plan_name']) : '<span class="text-secondary">None</span>' ?>
          </td>
          <td class="small">
            <?php if (!empty($r['sub_status'])): ?>
              <span class="badge <?= $r['sub_status']==='active'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($r['sub_status'])) ?></span>
              <?php if (!empty($r['sub_ends_on'])): ?><span class="text-secondary">till <?= Security::e($r['sub_ends_on']) ?></span><?php endif; ?>
            <?php else: ?><span class="text-secondary">None</span><?php endif; ?>
          </td>
          <td class="small">
            <?php if (!empty($r['reg_cert_stored_name'])): ?>
              <span class="badge badge-active"><i class="bi bi-check-circle me-1"></i>Uploaded</span>
              <a href="/admin/pharmacy-certificate/file?pharmacy_id=<?= (int)$r['id'] ?>" target="_blank" class="ms-1 small" title="View / download"><i class="bi bi-eye"></i></a>
            <?php else: ?>
              <span class="badge badge-suspended">Pending</span>
            <?php endif; ?>
          </td>
          <td class="text-end"><?= (int)$r['user_count'] ?></td>
          <td class="text-end"><?= number_format((int)($r['medicine_count'] ?? 0)) ?></td>
          <td class="text-end" style="white-space:nowrap">
            <?php if ($isPurged): ?>
              <a href="/admin/subscriptions?pharmacy=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="View kept subscription records (read-only)"><i class="bi bi-receipt"></i></a>
            <?php elseif (!empty($r['deleted_at'])): ?>
              <a href="/admin/subscriptions?pharmacy=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="View records (read-only)"><i class="bi bi-receipt"></i></a>
              <form method="post" action="/admin/pharmacies/restore" class="d-inline"
                    onsubmit="return confirm('Restore <?= Security::e(addslashes($r['name'])) ?>? Its users will be able to log in again.')">
                <?= $csrfField ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-success"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
              </form>
              <?php if ($elig['eligible']): ?>
                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete permanently"
                        onclick="document.getElementById('purge<?= (int)$r['id'] ?>').classList.toggle('d-none')"><i class="bi bi-trash3-fill me-1"></i>Delete permanently</button>
              <?php endif; ?>
            <?php else: ?>
              <a href="/admin/subscriptions?pharmacy=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Subscriptions"><i class="bi bi-receipt"></i></a>
              <a href="/admin/pharmacies/form?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
              <button type="button" class="btn btn-sm btn-outline-secondary" title="Reset owner password"
                      onclick="document.getElementById('rpw<?= (int)$r['id'] ?>').classList.toggle('d-none')"><i class="bi bi-key"></i></button>
              <?php if ((int)($r['profile_edits_used'] ?? 0) > 0): ?>
                <form method="post" action="/admin/pharmacies/reset-profile-edits" class="d-inline"
                      onsubmit="return confirm('Reset profile edit count for <?= Security::e(addslashes($r['name'])) ?>? They will be able to edit their profile again.')">
                  <?= $csrfField ?>
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn btn-sm btn-outline-secondary" title="Reset profile edit count"><i class="bi bi-arrow-counterclockwise"></i></button>
                </form>
              <?php endif; ?>
              <form method="post" action="/admin/pharmacies/status" class="d-inline"
                    onsubmit="return confirm('<?= $r['status']==='active'?'Suspend':'Activate' ?> this pharmacy?')">
                <?= $csrfField ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="status" value="<?= $r['status']==='active'?'suspended':'active' ?>">
                <?php if ($r['status']==='active'): ?>
                  <button class="btn btn-sm btn-outline-danger" title="Suspend"><i class="bi bi-pause-circle"></i></button>
                <?php else: ?>
                  <button class="btn btn-sm btn-outline-success" title="Activate"><i class="bi bi-play-circle"></i></button>
                <?php endif; ?>
              </form>
              <button type="button" class="btn btn-sm btn-outline-danger" title="Delete pharmacy"
                      onclick="document.getElementById('del<?= (int)$r['id'] ?>').classList.toggle('d-none')"><i class="bi bi-trash"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php if (empty($r['deleted_at'])): ?>
        <tr id="del<?= (int)$r['id'] ?>" class="d-none">
          <td colspan="9" style="background:#fdecea">
            <form method="post" action="/admin/pharmacies/delete" class="d-flex gap-2 align-items-center flex-wrap"
                  onsubmit="return confirm('Delete <?= Security::e(addslashes($r['name'])) ?>? Its data is kept and this can be undone from the Deleted list — but its users will be logged out and unable to log back in until restored.');">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <span class="small text-danger fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i>Reversible for <?= $retentionDays ?> days, but blocks all of this pharmacy's logins until restored. Type the pharmacy name <code><?= Security::e($r['name']) ?></code> to confirm:</span>
              <input name="confirm_name" class="form-control form-control-sm" style="width:220px" placeholder="Type the exact name" autocomplete="off" required>
              <input name="reason" class="form-control form-control-sm" style="width:240px" maxlength="255" placeholder="Reason (optional, e.g. unused since 2025)" autocomplete="off">
              <button class="btn btn-sm btn-danger">Delete</button>
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('del<?= (int)$r['id'] ?>').classList.add('d-none')">Cancel</button>
            </form>
          </td>
        </tr>
        <tr id="rpw<?= (int)$r['id'] ?>" class="d-none">
          <td colspan="9" class="bg-light">
            <form method="post" action="/admin/reset-owner" class="d-flex gap-2 align-items-center flex-wrap"
                  onsubmit="return confirm('Reset the owner password for <?= Security::e($r['name']) ?>?')">
              <?= $csrfField ?>
              <input type="hidden" name="pharmacy_id" value="<?= (int)$r['id'] ?>">
              <span class="small text-secondary">New owner password for <?= Security::e($r['name']) ?>:</span>
              <input name="password" type="text" class="form-control form-control-sm" style="width:220px" placeholder="leave blank to auto-generate">
              <button class="btn btn-sm btn-primary">Reset &amp; show</button>
            </form>
          </td>
        </tr>
        <?php elseif (!$isPurged && $elig['eligible']): ?>
        <tr id="purge<?= (int)$r['id'] ?>" class="d-none">
          <td colspan="9" style="background:#fdecea">
            <form method="post" action="/admin/pharmacies/purge" class="d-flex gap-2 align-items-center flex-wrap"
                  onsubmit="return confirm('PERMANENTLY delete <?= Security::e(addslashes($r['name'])) ?>?\n\nIts sales, purchases, stock, medicines, customers, suppliers, prescriptions, uploaded files and user logins are erased. This cannot be undone.');">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <span class="small text-danger fw-semibold"><i class="bi bi-exclamation-octagon me-1"></i>Cannot be undone. Erases this pharmacy's business data, uploaded files and logins; keeps its subscription, payment and audit records. Type <code><?= Security::e($r['name']) ?></code> to confirm:</span>
              <input name="confirm_name" class="form-control form-control-sm" style="width:220px" placeholder="Type the exact name" autocomplete="off" required>
              <label class="small d-flex align-items-center gap-1 mb-0"><input type="checkbox" name="acknowledge" value="1" required> I understand this cannot be undone</label>
              <button class="btn btn-sm btn-danger">Delete permanently</button>
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('purge<?= (int)$r['id'] ?>').classList.add('d-none')">Cancel</button>
            </form>
          </td>
        </tr>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" class="text-center text-secondary py-4"><?= $showDeleted ? 'No deleted pharmacies.' : 'No pharmacies yet. <a href="/admin/pharmacies/form">Add one</a>.' ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (($pages ?? 1) > 1): ?>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <span class="text-secondary small">Page <?= (int)$page ?> of <?= (int)$pages ?> (<?= number_format((int)$total) ?> matching)</span>
    <div class="d-flex gap-2">
      <?php if ($page > 1): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/pharmacies?q=<?= urlencode($search) ?>&<?= $showDeleted ? 'deleted=1&' : '' ?>page=<?= $page - 1 ?>">Previous</a>
      <?php endif; ?>
      <?php if ($page < $pages): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/pharmacies?q=<?= urlencode($search) ?>&<?= $showDeleted ? 'deleted=1&' : '' ?>page=<?= $page + 1 ?>">Next</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
