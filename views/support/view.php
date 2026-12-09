<?php use App\Core\Security; $title='Ticket — '.Security::e($ticket['subject']);
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
function badgeClass2($s){ return $s==='open'?'badge-suspended':($s==='answered'?'badge-active':'badge-closed'); }
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-start">
  <div>
    <a href="/support" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Support</a>
    <h1 class="h4 mt-1 mb-0"><?= Security::e($ticket['subject']) ?></h1>
    <p class="text-secondary mb-0 small">
      <span class="badge <?= badgeClass2($ticket['status']) ?>"><?= Security::e(ucfirst($ticket['status'])) ?></span>
      <?php if ($ticket['priority']==='high'): ?><span class="badge badge-suspended">High priority</span><?php endif; ?>
      <?php if ($isAdmin): ?> · <?= Security::e($ticket['pharmacy_name']) ?> (<?= Security::e($ticket['pharmacy_code']) ?>)<?php endif; ?>
    </p>
  </div>
  <!-- close / reopen -->
  <form method="post" action="/support/status">
    <?= $csrfField ?>
    <input type="hidden" name="id" value="<?= (int)$ticket['id'] ?>">
    <?php if ($ticket['status']!=='closed'): ?>
      <input type="hidden" name="status" value="closed">
      <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2-circle me-1"></i>Close ticket</button>
    <?php else: ?>
      <input type="hidden" name="status" value="open">
      <button class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-counterclockwise me-1"></i>Reopen</button>
    <?php endif; ?>
  </form>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<!-- conversation thread -->
<div class="mt-3" style="max-width:720px">
  <?php foreach ($ticket['messages'] as $m):
    $fromAdmin = $m['sender_role']==='super_admin';
  ?>
    <div class="d-flex mb-3 <?= $fromAdmin?'justify-content-start':'justify-content-end' ?>">
      <div class="msg-bubble <?= $fromAdmin?'msg-admin':'msg-pharmacy' ?>">
        <div class="small fw-semibold mb-1">
          <?= $fromAdmin ? '<i class="bi bi-headset me-1"></i>Support team' : Security::e($m['sender_name'] ?? 'You') ?>
        </div>
        <div style="white-space:pre-wrap"><?= Security::e($m['body']) ?></div>
        <div class="msg-time"><?= Security::e(date('d M Y, H:i', strtotime($m['created_at']))) ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- reply box -->
<?php if ($ticket['status']!=='closed'): ?>
<form method="post" action="/support/reply" class="card-soft mt-2" style="max-width:720px">
  <?= $csrfField ?>
  <input type="hidden" name="id" value="<?= (int)$ticket['id'] ?>">
  <label class="form-label small"><?= $isAdmin ? 'Reply to pharmacy' : 'Add a reply' ?></label>
  <textarea name="body" class="form-control" rows="3" required placeholder="Type your message…"></textarea>
  <button class="btn btn-primary btn-sm mt-2"><i class="bi bi-send me-1"></i>Send reply</button>
</form>
<?php else: ?>
  <p class="text-secondary small" style="max-width:720px">This ticket is closed. Reopen it to continue the conversation.</p>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
