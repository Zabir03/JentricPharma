<?php use App\Core\Security; use App\Models\AuditLog; $title = 'Audit Log — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$f = $filters;
$rows = $result['rows'];
$qs = fn(array $extra) => http_build_query(array_filter(array_merge($f, $extra), fn($v) => $v !== '' && $v !== null));
$hasFilter = (bool)array_filter($f, fn($v) => $v !== '');
?>

<div class="page-head">
  <h1 class="h4 mb-1">Audit Log</h1>
  <p class="text-secondary mb-0">Sign-ins, account and permission changes, and administrative actions across the platform — newest first. Read-only: entries cannot be edited or deleted.</p>
</div>

<form method="get" action="/admin/audit-logs" class="card-soft mt-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="alFrom">From</label>
      <input id="alFrom" type="date" name="from" value="<?= Security::e($f['from']) ?>" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="alTo">To</label>
      <input id="alTo" type="date" name="to" value="<?= Security::e($f['to']) ?>" class="form-control form-control-sm"></div>
    <div class="col-12 col-md-3"><label class="form-label small mb-1" for="alUser">User</label>
      <input id="alUser" name="user" value="<?= Security::e($f['user']) ?>" class="form-control form-control-sm" placeholder="Email, name or user id"></div>
    <div class="col-12 col-md-3"><label class="form-label small mb-1" for="alPh">Pharmacy</label>
      <input id="alPh" name="pharmacy" value="<?= Security::e($f['pharmacy']) ?>" class="form-control form-control-sm" placeholder="Name, code or id"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="alRole">Role</label>
      <select id="alRole" name="role" class="form-select form-select-sm"><option value="">Any role</option>
        <?php foreach (AuditLog::ROLES as $k => $lbl): ?><option value="<?= $k ?>" <?= $f['role'] === $k ? 'selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="alAction">Event</label>
      <select id="alAction" name="action" class="form-select form-select-sm"><option value="">Any event</option>
        <?php foreach ($actions as $a): ?><option value="<?= Security::e($a) ?>" <?= $f['action'] === $a ? 'selected' : '' ?>><?= Security::e($a) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="alStatus">Outcome</label>
      <select id="alStatus" name="status" class="form-select form-select-sm"><option value="">Any outcome</option>
        <?php foreach (AuditLog::STATUSES as $k => $lbl): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="alTt">Target</label>
      <select id="alTt" name="target_type" class="form-select form-select-sm"><option value="">Any target</option>
        <?php foreach (AuditLog::TARGET_TYPES as $k => $lbl): ?><option value="<?= $k ?>" <?= $f['target_type'] === $k ? 'selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-1"><label class="form-label small mb-1" for="alTid">Target id</label>
      <input id="alTid" name="target_id" value="<?= Security::e($f['target_id']) ?>" class="form-control form-control-sm" inputmode="numeric" pattern="\d*"></div>
    <div class="col-12 col-md-auto d-flex gap-2">
      <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Filter</button>
      <?php if ($hasFilter): ?><a href="/admin/audit-logs" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 table-sm">
      <thead><tr><th>#</th><th>When</th><th>Actor</th><th>Event</th><th>Target</th><th>Pharmacy</th><th>Details</th><th>IP / device</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
        $actor = $r['user_name'] !== null ? $r['user_name'] : ($r['user_label'] ?? null);
        $role = $r['user_role'] ?? null; ?>
        <tr<?= ($r['status'] ?? 'success') === 'failure' ? ' class="table-warning"' : '' ?>>
          <td class="small text-secondary"><?= (int)$r['id'] ?></td>
          <td class="small text-nowrap"><?= Security::e(date('d M Y, H:i:s', strtotime($r['created_at']))) ?></td>
          <td class="small">
            <?php if ($actor !== null && $actor !== ''): ?><div class="fw-semibold"><?= Security::e($actor) ?></div><?php endif; ?>
            <?php if (!empty($r['user_email'])): ?><div class="text-secondary"><?= Security::e($r['user_email']) ?></div>
            <?php elseif (!empty($r['user_id'])): ?><div class="text-secondary">User #<?= (int)$r['user_id'] ?> (no longer exists)</div>
            <?php elseif ($actor === null || $actor === ''): ?><span class="text-secondary">—</span><?php endif; ?>
            <?php if ($role): ?><span class="badge bg-secondary-subtle text-secondary-emphasis"><?= Security::e(AuditLog::ROLES[$role] ?? $role) ?></span><?php endif; ?>
          </td>
          <td class="small">
            <code><?= Security::e($r['action']) ?></code>
            <?php if (($r['status'] ?? 'success') === 'failure'): ?><span class="badge badge-suspended ms-1">Failed</span><?php endif; ?>
          </td>
          <td class="small text-nowrap">
            <?php if (!empty($r['target_type'])): ?>
              <?= Security::e(AuditLog::TARGET_TYPES[$r['target_type']] ?? $r['target_type']) ?> #<?= (int)$r['target_id'] ?>
              <?php if (!empty($r['target_pharmacy_name'])): ?><div class="text-secondary"><?= Security::e($r['target_pharmacy_name']) ?></div><?php endif; ?>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="small">
            <?php if (!empty($r['pharmacy_id'])): ?>
              <?= $r['pharmacy_name'] !== null ? Security::e($r['pharmacy_name']) : 'Pharmacy #' . (int)$r['pharmacy_id'] ?>
              <?php if (!empty($r['pharmacy_code'])): ?><div class="text-secondary"><code><?= Security::e($r['pharmacy_code']) ?></code></div><?php endif; ?>
            <?php else: ?><span class="text-secondary">Platform</span><?php endif; ?>
          </td>
          <td class="small" style="min-width:220px;max-width:420px;overflow-wrap:anywhere"><?= $r['details'] !== null && $r['details'] !== '' ? Security::e($r['details']) : '<span class="text-secondary">—</span>' ?></td>
          <td class="small text-secondary">
            <?= Security::e($r['ip_address'] ?? '—') ?>
            <?php if (!empty($r['user_agent'])): ?><div class="text-truncate" style="max-width:180px" title="<?= Security::e($r['user_agent']) ?>"><?= Security::e($r['user_agent']) ?></div><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="text-center text-secondary py-4"><?= $hasFilter ? 'No audit entries match these filters.' : 'No audit entries yet.' ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($result['newer'] !== null || $result['older'] !== null): ?>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <span class="text-secondary small">Showing <?= count($rows) ?> entries</span>
    <div class="d-flex gap-2">
      <?php if ($result['newer'] !== null): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/audit-logs?<?= Security::e($qs(['after' => $result['newer']])) ?>"><i class="bi bi-chevron-left me-1"></i>Newer</a><?php endif; ?>
      <?php if ($result['older'] !== null): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/audit-logs?<?= Security::e($qs(['before' => $result['older']])) ?>">Older<i class="bi bi-chevron-right ms-1"></i></a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<p class="small text-secondary mt-2 mb-0">Role, target, outcome and device are recorded for entries made after the audit-log upgrade; older entries show what was recorded at the time. Passwords, codes and tokens are never logged.</p>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
