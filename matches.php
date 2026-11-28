<?php
require_once __DIR__ . '/includes/bootstrap.php';
$me = require_ready();
$isSeeker = $me['role'] === 'seeker';
$pdo = db();
$uid = (int)$me['id'];

/** Title, subtitle and picture of the person on the other side. */
function other_profile(PDO $pdo, bool $seekerViewing, int $id): ?array {
    if ($seekerViewing) {
        $s = $pdo->prepare('SELECT company_name AS title, position AS subtitle, logo AS image FROM employer_profiles WHERE user_id = ?');
    } else {
        $s = $pdo->prepare('SELECT u.name AS title, COALESCE(sp.headline, sp.qualification) AS subtitle, sp.photo AS image
                            FROM seeker_profiles sp JOIN users u ON u.id = sp.user_id WHERE sp.user_id = ?');
    }
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

// Like back / pass on someone who liked you (works without JavaScript)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $target = (int)($_POST['target'] ?? 0);
    $do = (string)($_POST['do'] ?? '');
    // Delete from the "You liked" list
    if ($do === 'unlike' || $do === 'unmatch') {
        $sid = $isSeeker ? $uid : $target; $eid = $isSeeker ? $target : $uid;
        $mq = $pdo->prepare('SELECT id FROM matches WHERE seeker_id = ? AND employer_id = ?');
        $mq->execute([$sid, $eid]);
        $mid = (int)$mq->fetchColumn();
        if ($do === 'unlike' && !$mid) {
            $pdo->prepare("DELETE FROM swipes WHERE swiper_id = ? AND target_id = ? AND direction = 'like'")->execute([$uid, $target]);
            flash('success', 'Like removed. You will see this profile again while swiping.');
        } elseif ($do === 'unmatch' && $mid) {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO swipes (swiper_id, target_id, direction) VALUES (?, ?, 'pass') ON DUPLICATE KEY UPDATE direction = 'pass', created_at = CURRENT_TIMESTAMP")->execute([$uid, $target]);
            $pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$mid]);
            $pdo->commit();
            flash('success', 'Match deleted.');
        } else {
            flash('error', 'Nothing to delete.');
        }
        redirect('matches.php?tab=liked');
    }
    $liked = $pdo->prepare("SELECT 1 FROM swipes WHERE swiper_id = ? AND target_id = ? AND direction = 'like'");
    $liked->execute([$target, $uid]);
    $decided = $pdo->prepare('SELECT 1 FROM swipes WHERE swiper_id = ? AND target_id = ?');
    $decided->execute([$uid, $target]);
    if (!$liked->fetchColumn() || $decided->fetchColumn() || !in_array($do, ['like', 'pass'], true)) {
        flash('error', 'That profile is no longer waiting for your answer.');
    } else {
        $pdo->prepare('INSERT INTO swipes (swiper_id, target_id, direction) VALUES (?, ?, ?)')->execute([$uid, $target, $do]);
        if ($do === 'like') {
            $sid = $isSeeker ? $uid : $target; $eid = $isSeeker ? $target : $uid;
            $pdo->prepare('INSERT IGNORE INTO matches (seeker_id, employer_id) VALUES (?, ?)')->execute([$sid, $eid]);
            $m = $pdo->prepare('SELECT id FROM matches WHERE seeker_id = ? AND employer_id = ?');
            $m->execute([$sid, $eid]);
            flash('success', "It's a match! Say hello.");
            redirect('chat.php?match=' . (int)$m->fetchColumn());
        }
        flash('success', 'Passed.');
    }
    redirect('matches.php?tab=likedyou');
}

// ---- Matches (with last message and unread count) ----
if ($isSeeker) {
    $sql = "SELECT mt.id AS match_id, mt.created_at AS matched_at, u.id AS other_id,
                   ep.company_name AS title, ep.position AS subtitle, ep.logo AS image
            FROM matches mt JOIN users u ON u.id = mt.employer_id JOIN employer_profiles ep ON ep.user_id = u.id
            WHERE mt.seeker_id = ?";
} else {
    $sql = "SELECT mt.id AS match_id, mt.created_at AS matched_at, u.id AS other_id,
                   u.name AS title, COALESCE(sp.headline, sp.qualification) AS subtitle, sp.photo AS image
            FROM matches mt JOIN users u ON u.id = mt.seeker_id JOIN seeker_profiles sp ON sp.user_id = u.id
            WHERE mt.employer_id = ?";
}
$q = $pdo->prepare($sql);
$q->execute([$uid]);
$list = $q->fetchAll();

$last = $pdo->prepare('SELECT body, sender_id, created_at FROM messages WHERE match_id = ? ORDER BY id DESC LIMIT 1');
$unreadQ = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE match_id = ? AND sender_id <> ? AND is_read = 0');
foreach ($list as &$m) {
    $last->execute([$m['match_id']]);
    $m['last'] = $last->fetch() ?: null;
    $unreadQ->execute([$m['match_id'], $uid]);
    $m['unread'] = (int)$unreadQ->fetchColumn();
    $m['sort'] = $m['last']['created_at'] ?? $m['matched_at'];
}
unset($m);
usort($list, fn($a, $b) => strcmp($b['sort'], $a['sort']));
$matchOf = array_column($list, 'match_id', 'other_id');

// ---- Both sides of the likes ----
// 1) People I liked
$q = $pdo->prepare("SELECT target_id AS other_id FROM swipes WHERE swiper_id = ? AND direction = 'like' ORDER BY created_at DESC LIMIT 100");
$q->execute([$uid]);
$iLiked = [];
foreach ($q->fetchAll() as $r) {
    $p = other_profile($pdo, $isSeeker, (int)$r['other_id']);
    if ($p) $iLiked[] = $p + ['other_id' => (int)$r['other_id']];
}
// 2) People who liked me (not counting ones I already passed on)
$q = $pdo->prepare("SELECT s.swiper_id AS other_id FROM swipes s
                    WHERE s.target_id = ? AND s.direction = 'like'
                      AND NOT EXISTS (SELECT 1 FROM swipes x WHERE x.swiper_id = ? AND x.target_id = s.swiper_id AND x.direction = 'pass')
                    ORDER BY s.created_at DESC LIMIT 100");
$q->execute([$uid, $uid]);
$likedMe = [];
foreach ($q->fetchAll() as $r) {
    $p = other_profile($pdo, $isSeeker, (int)$r['other_id']);
    if ($p) $likedMe[] = $p + ['other_id' => (int)$r['other_id']];
}

$tab = in_array($_GET['tab'] ?? '', ['liked', 'likedyou'], true) ? $_GET['tab'] : 'matches';
$pageTitle = 'Matches';
$backUrl = 'swipe.php';
require __DIR__ . '/includes/header.php';
?>
<h2>Matches &amp; likes</h2>
<nav class="tabs" aria-label="Matches and likes">
  <a class="tab<?= $tab === 'matches' ? ' active' : '' ?>" href="matches.php">Matches<small><?= count($list) ?></small></a>
  <a class="tab<?= $tab === 'liked' ? ' active' : '' ?>" href="matches.php?tab=liked">You liked<small><?= count($iLiked) ?></small></a>
  <a class="tab<?= $tab === 'likedyou' ? ' active' : '' ?>" href="matches.php?tab=likedyou">Liked you<small><?= count($likedMe) ?></small></a>
</nav>

<?php if ($tab === 'matches'): ?>
  <?php if (!$list): ?>
  <div class="card empty">
    <div class="empty-emoji">💌</div>
    <h3>No matches yet</h3>
    <p class="muted">When you and someone like each other, they'll show up here so you can chat.</p>
    <p><a class="btn" href="swipe.php">Start swiping</a></p>
  </div>
  <?php else: ?>
  <div class="match-list">
  <?php foreach ($list as $m): ?>
    <a class="match-item card tilt" href="chat.php?match=<?= (int)$m['match_id'] ?>">
      <?= avatar($m['title'], $m['image']) ?>
      <div class="match-info">
        <strong><?= e($m['title']) ?></strong>
        <span class="muted small"><?= e($m['subtitle']) ?></span>
        <span class="preview">
          <?php if ($m['last']): ?>
            <?= $m['last']['sender_id'] == $uid ? 'You: ' : '' ?><?= e(mb_strimwidth($m['last']['body'], 0, 70, '…')) ?>
          <?php else: ?>
            <em>You matched! Say hello 👋</em>
          <?php endif; ?>
        </span>
      </div>
      <?php if ($m['unread']): ?><span class="badge"><?= $m['unread'] ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php elseif ($tab === 'liked'): ?>
  <?php if (!$iLiked): ?>
  <div class="card empty">
    <div class="empty-emoji">♥</div>
    <h3>You haven't liked anyone yet</h3>
    <p class="muted">Swipe right on a profile and it will be listed here.</p>
    <p><a class="btn" href="swipe.php">Start swiping</a></p>
  </div>
  <?php else: ?>
  <div class="match-list">
  <?php foreach ($iLiked as $p): $mid = $matchOf[$p['other_id']] ?? null; ?>
    <div class="match-item card tilt">
      <?= avatar($p['title'], $p['image']) ?>
      <div class="match-info">
        <strong><?= e($p['title']) ?></strong>
        <span class="muted small"><?= e($p['subtitle']) ?></span>
        <?php if ($mid): ?><span class="pill pill-ok">Matched</span><?php else: ?><span class="pill">Waiting for them to like you back</span><?php endif; ?>
      </div>
      <div class="match-actions">
        <?php if ($mid): ?>
          <a class="btn btn-small" href="chat.php?match=<?= (int)$mid ?>">Chat</a>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('<?= $mid ? 'Delete this match and its chat? This cannot be undone.' : 'Remove your like for this profile?' ?>');">
          <?= csrf_field() ?><input type="hidden" name="target" value="<?= (int)$p['other_id'] ?>"><input type="hidden" name="do" value="<?= $mid ? 'unmatch' : 'unlike' ?>">
          <button class="btn btn-small btn-ghost"><?= $mid ? 'Delete match' : 'Remove like' ?></button>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php else: ?>
  <?php if (!$likedMe): ?>
  <div class="card empty">
    <div class="empty-emoji">👀</div>
    <h3>No new likes yet</h3>
    <p class="muted">People who like your profile will be listed here.</p>
  </div>
  <?php else: ?>
  <div class="match-list">
  <?php foreach ($likedMe as $p): $mid = $matchOf[$p['other_id']] ?? null; $tag = $mid ? 'a' : 'div'; ?>
    <<?= $tag ?> class="match-item card tilt"<?= $mid ? ' href="chat.php?match=' . (int)$mid . '"' : '' ?>>
      <?= avatar($p['title'], $p['image']) ?>
      <div class="match-info">
        <strong><?= e($p['title']) ?></strong>
        <span class="muted small"><?= e($p['subtitle']) ?></span>
        <?php if ($mid): ?><span class="pill pill-ok">Matched · open chat</span><?php else: ?><span class="pill">Liked you</span><?php endif; ?>
      </div>
      <?php if (!$mid): ?>
      <div class="match-actions">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="target" value="<?= (int)$p['other_id'] ?>"><input type="hidden" name="do" value="pass"><button class="btn btn-small btn-ghost">Pass</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="target" value="<?= (int)$p['other_id'] ?>"><input type="hidden" name="do" value="like"><button class="btn btn-small">Like back</button></form>
      </div>
      <?php endif; ?>
    </<?= $tag ?>>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
