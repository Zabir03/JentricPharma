<?php use App\Core\Security; $title='Support — JentricPharma';
require __DIR__ . '/../layouts/header.php';
function badgeClass($s){ return $s==='open'?'badge-suspended':($s==='answered'?'badge-active':'badge-closed'); }
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div><h1 class="h4 mb-1">Support</h1>
  <p class="text-secondary mb-0"><?= $isAdmin ? 'Tickets from all pharmacies' : 'Get help from the platform team' ?></p></div>
  <?php if (!$isAdmin): ?>
    <a href="/support/new" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>New ticket</a>
  <?php endif; ?>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="d-flex gap-1 mt-3 mb-3 flex-wrap">
  <?php foreach (['' => 'All', 'open'=>'Open', 'answered'=>'Answered', 'closed'=>'Closed'] as $k=>$label): ?>
    <a href="/support<?= $k?'?status='.$k:'' ?>" class="btn btn-sm <?= ($filter??'')===$k?'btn-primary':'btn-outline-secondary' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr>
        <th>Subject</th>
        <?php if ($isAdmin): ?><th>Pharmacy</th><?php endif; ?>
        <th>Status</th><th>Priority</th><th>Updated</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <a href="/support/view?id=<?= (int)$r['id'] ?>" class="fw-semibold text-decoration-none"><?= Security::e($r['subject']) ?></a>
            <div class="small text-secondary"><?= (int)$r['message_count'] ?> message<?= $r['message_count']==1?'':'s' ?></div>
          </td>
          <?php if ($isAdmin): ?>
            <td class="small"><?= Security::e($r['pharmacy_name']) ?><br><span class="text-secondary"><?= Security::e($r['pharmacy_code']) ?></span></td>
          <?php endif; ?>
          <td><span class="badge <?= badgeClass($r['status']) ?>"><?= Security::e(ucfirst($r['status'])) ?></span></td>
          <td><span class="small <?= $r['priority']==='high'?'text-danger fw-semibold':'text-secondary' ?>"><?= Security::e(ucfirst($r['priority'])) ?></span></td>
          <td class="small text-secondary"><?= Security::e(date('d M, H:i', strtotime($r['updated_at']))) ?></td>
          <td class="text-end">
            <a href="/support/view?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots"></i></a>
            <form method="post" action="/support/delete" class="d-inline"
                  onsubmit="return confirm('Delete this ticket and all its messages? This cannot be undone.');">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="<?= $isAdmin?6:5 ?>" class="text-center text-secondary py-4">
          <?= $isAdmin ? 'No tickets yet.' : 'No tickets yet. <a href="/support/new">Open one</a> if you need help.' ?>
        </td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
