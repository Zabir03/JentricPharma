<?php if (!empty($me)): ?>
  </main>
</div>
<?php endif; ?>
<script>
// phones: label every cell of a .table-stack table with its column header (shown by app.css as "label: value" cards)
document.querySelectorAll('table.table-stack').forEach(function (t) {
  var h = [].map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
  t.querySelectorAll('tbody tr').forEach(function (tr) {
    [].forEach.call(tr.children, function (td, i) { if (!td.hasAttribute('data-label') && !td.hasAttribute('colspan')) td.setAttribute('data-label', h[i] || ''); });
  });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="<?= asset('/js/app.js') ?>" defer></script>
</body>
</html>
