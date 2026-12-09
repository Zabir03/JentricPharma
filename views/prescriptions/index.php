<?php use App\Core\Security; $title='Prescriptions — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e(Security::csrfToken()).'">';
function fsize($b){ $b=(int)$b; if($b<1024)return $b.' B'; if($b<1048576)return round($b/1024).' KB'; return round($b/1048576,1).' MB'; }
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div><h1 class="h4 mb-1">Prescriptions</h1>
  <p class="text-secondary mb-0">Uploaded prescriptions & linked sales</p></div>
  <a href="/prescriptions/upload" class="btn btn-primary btn-sm"><i class="bi bi-upload me-1"></i>Upload</a>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft p-0 mt-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>File</th><th>Patient</th><th>Doctor</th><th>Linked invoice</th><th>Uploaded</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
        $isPdf = ($r['mime_type'] ?? '')==='application/pdf';
      ?>
        <tr>
          <td>
            <a href="/prescriptions/file?id=<?= (int)$r['id'] ?>" target="_blank" class="text-decoration-none">
              <i class="bi <?= $isPdf?'bi-file-pdf':'bi-file-image' ?> me-1"></i>
              <?= Security::e($r['original_name'] ?? 'file') ?>
            </a>
            <div class="small text-secondary"><?= fsize($r['file_size']) ?></div>
          </td>
          <td class="small"><?= Security::e($r['patient_name'] ?? '—') ?></td>
          <td class="small"><?= Security::e($r['doctor_name'] ?? '—') ?></td>
          <td class="small">
            <?php if (!empty($r['invoice_no'])): ?>
              <a href="/pos/receipt?id=<?= (int)$r['sale_id'] ?>"><code><?= Security::e($r['invoice_no']) ?></code></a>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="small text-secondary"><?= Security::e(date('d M Y, H:i', strtotime($r['created_at']))) ?></td>
          <td class="text-end">
            <a href="/prescriptions/file?id=<?= (int)$r['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
            <form method="post" action="/prescriptions/delete" class="d-inline" onsubmit="return confirm('Delete this prescription file permanently?')">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-4">No prescriptions yet. <a href="/prescriptions/upload">Upload one</a>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
