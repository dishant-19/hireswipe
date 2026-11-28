<?php
require_once __DIR__ . '/bootstrap.php';
$me = current_user();
$unread = 0;
if ($me && $me['role'] && $me['onboarded']) {
    $q = db()->prepare(
        'SELECT COUNT(*) FROM messages m JOIN matches mt ON mt.id = m.match_id
         WHERE (mt.seeker_id = ? OR mt.employer_id = ?) AND m.sender_id <> ? AND m.is_read = 0'
    );
    $q->execute([$me['id'], $me['id'], $me['id']]);
    $unread = (int)$q->fetchColumn();
}
// Picture for the top-right profile menu (job seeker photo or company logo)
$navPhoto = null;
if ($me && $me['role']) {
    $pq = db()->prepare($me['role'] === 'seeker'
        ? 'SELECT photo FROM seeker_profiles WHERE user_id = ?'
        : 'SELECT logo FROM employer_profiles WHERE user_id = ?');
    $pq->execute([$me['id']]);
    $navPhoto = $pq->fetchColumn() ?: null;
}
$pageTitle = $pageTitle ?? APP_NAME;
$current = basename($_SERVER['SCRIPT_NAME']);
$backUrl = $backUrl ?? null;          // pages set this to show a Back button
$ready = $me && $me['role'] && $me['onboarded'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#7c3aed">
<meta name="color-scheme" content="light dark">
<script>
/* Runs before the page is painted so there is no light/dark flash */
(function () {
  var t = null;
  try { t = localStorage.getItem('hs-theme'); } catch (e) {}
  if (t !== 'dark' && t !== 'light') t = (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=3d2">
<link rel="stylesheet" href="assets/css/fx3d.css?v=3d3">
<?php foreach (($pageStyles ?? []) as $st): ?>
<link rel="stylesheet" href="<?= e($st) ?>">
<?php endforeach; ?>
</head>
<body class="<?= e(trim(($bodyClass ?? '') . ($ready ? ' has-tabbar' : ''))) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="topbar">
  <div class="topbar-left">
    <?php if ($backUrl): ?>
      <a class="back-btn" href="<?= e($backUrl) ?>" data-back aria-label="Go back" title="Back"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></a>
    <?php endif; ?>
    <a class="logo" href="<?= $ready ? 'swipe.php' : ($me ? 'onboarding.php' : 'index.php') ?>"><span class="logo-mark" aria-hidden="true">♥</span> <?= APP_NAME ?></a>
  </div>
  <nav aria-label="Main">
  <?php if ($ready): ?>
    <a href="swipe.php" class="nav-link <?= $current === 'swipe.php' ? 'active' : '' ?>"<?= $current === 'swipe.php' ? ' aria-current="page"' : '' ?>>Swipe</a>
    <a href="matches.php" class="nav-link <?= in_array($current, ['matches.php', 'chat.php']) ? 'active' : '' ?>">Matches<?php if ($unread): ?> <span class="badge"><?= $unread ?></span><?php endif; ?></a>
  <?php endif; ?>
    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Switch between light and dark mode" title="Light / dark mode">
      <svg class="ic-sun" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M18.7 5.3l-1.6 1.6M6.9 17.1l-1.6 1.6"/></svg>
      <svg class="ic-moon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.2A8.6 8.6 0 0 1 9.8 3.5a8.6 8.6 0 1 0 10.7 10.7z"/></svg>
    </button>
  <?php if ($me): ?>
    <details class="user-menu">
      <summary aria-label="Account menu" title="<?= e($me['name']) ?>">
        <?= avatar($me['name'], $navPhoto, 'avatar-nav') ?>
      </summary>
      <div class="menu">
        <div class="menu-head">
          <strong><?= e($me['name']) ?></strong>
          <span class="muted small"><?= e($me['email']) ?></span>
        </div>
        <?php if ($me['role'] && $me['onboarded']): ?>
          <a href="profile.php" class="<?= $current === 'profile.php' ? 'active' : '' ?>">My profile</a>
        <?php endif; ?>
        <form method="post" action="logout.php" data-logout><?= csrf_field() ?><button type="submit">Log out</button></form>
      </div>
    </details>
  <?php else: ?>
    <a href="login.php" class="nav-link<?= $current === 'login.php' ? ' active' : '' ?>">Log in</a>
    <a href="register.php" class="btn btn-small">Sign up</a>
  <?php endif; ?>
  </nav>
</header>
<main class="container" id="main">
<?php foreach (flash() as [$type, $msg]): ?>
  <div class="alert alert-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><?= e($msg) ?></div>
<?php endforeach; ?>
