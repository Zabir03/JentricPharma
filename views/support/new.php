<?php use App\Core\Security; $title='New ticket — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/support" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Support</a>
  <h1 class="h4 mt-1 mb-0">New support ticket</h1>
  <p class="text-secondary mb-0 small">Describe the problem — the platform team will reply here.</p>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/support/create" class="card-soft mt-3" style="max-width:620px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <div class="row g-3">
    <div class="col-12 col-md-8">
      <label class="form-label small">Subject *</label>
      <input name="subject" class="form-control" required placeholder="e.g. POS billing shows blank page">
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label small">Priority</label>
      <select name="priority" class="form-select">
        <option value="low">Low</option>
        <option value="normal" selected>Normal</option>
        <option value="high">High</option>
      </select>
    </div>
    <div class="col-12">
      <label class="form-label small">Describe the problem *</label>
      <textarea name="body" class="form-control" rows="5" required placeholder="What happened? What were you doing when it happened? Any error message you saw?"></textarea>
    </div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary"><i class="bi bi-send me-1"></i>Send ticket</button>
    <a href="/support" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
