</main>
<footer class="footer">© <?= date('Y') ?> <?= APP_NAME ?> · Swipe right on your next job or your next hire</footer>
<?php if (!empty($ready)): ?>
<nav class="tabbar" aria-label="Quick navigation">
  <a href="swipe.php" class="<?= $current === 'swipe.php' ? 'active' : '' ?>"<?= $current === 'swipe.php' ? ' aria-current="page"' : '' ?>>
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2z"/></svg><span>Swipe</span></a>
  <a href="matches.php" class="<?= in_array($current, ['matches.php', 'chat.php']) ? 'active' : '' ?>">
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.7 7.1L3.5 20.5l1.4-4.9A8 8 0 1 1 21 12z"/></svg><span>Matches</span><?php if (!empty($unread)): ?><b class="tab-badge"><?= (int)$unread ?></b><?php endif; ?></a>
  <a href="profile.php" class="<?= in_array($current, ['profile.php', 'edit_profile.php']) ? 'active' : '' ?>">
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/></svg><span>Profile</span></a>
</nav>
<?php endif; ?>
<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<?php if (!empty($pageScripts)) foreach ($pageScripts as $s): ?>
<script src="<?= e($s) ?>"></script>
<?php endforeach; ?>
<script src="assets/js/app.js?v=3d3"></script>
<script src="assets/js/fx3d.js?v=3d3"></script>
</body>
</html>
