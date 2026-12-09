<?php /** @var \App\Core\Auth $auth */ $current = $auth ?? null;
$panelScopeFooter = (!empty($current) && $current->check() && $current->hasRole('super_admin')) ? 'admin' : 'customer';
?>
<?php if (!empty($current) && $current->check()): ?>
  </main>
</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= asset('/js/app.js') ?>"></script>
<?php if ($panelScopeFooter === 'customer' && !empty($current) && $current->check()): ?>
<script src="<?= asset('/js/offline-pos.js') ?>"></script>
<script>
// Stage 8: app-shell service worker — installable + lets an already-visited
// page (most importantly /pos) keep loading while offline. Registered only
// for the pharmacy owner/staff panel; the admin panel has no offline needs.
if ('serviceWorker' in navigator) {
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('/sw.js').catch(function () { /* offline support just won't be available — never block the page over this */ });
  });
}
</script>
<?php endif; ?>
</body>
</html>
