<?php
require_once __DIR__ . '/includes/bootstrap.php';
$me = require_login();
if (!$me['role']) redirect('onboarding.php');

$isSeeker = $me['role'] === 'seeker';
$table = $isSeeker ? 'seeker_profiles' : 'employer_profiles';
ensure_geo_columns();
$s = db()->prepare("SELECT * FROM $table WHERE user_id = ?");
$s->execute([$me['id']]);
$p = $s->fetch() ?: [];

// Profile not finished yet: send them to the setup form
if (!$me['onboarded'] || !$p) redirect('edit_profile.php');

$pageTitle = 'My profile';
$backUrl = 'swipe.php';
$hasPin = isset($p['lat'], $p['lng']) && $p['lat'] !== '' && $p['lng'] !== '';
$pageStyles  = ['https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css'];
$pageScripts = ['https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js', 'assets/js/viewmap.js'];

// ---- Data for the profile "page" (what other people see) ----
    $cnt = function (string $sql) use ($me): int {
        $q = db()->prepare($sql); $q->execute([$me['id']]); return (int)$q->fetchColumn();
    };
    $statMatches  = $isSeeker ? $cnt('SELECT COUNT(*) FROM matches WHERE seeker_id = ?') : $cnt('SELECT COUNT(*) FROM matches WHERE employer_id = ?');
    $statSent     = $cnt("SELECT COUNT(*) FROM swipes WHERE swiper_id = ? AND direction = 'like'");
    $statReceived = $cnt("SELECT COUNT(*) FROM swipes WHERE target_id = ? AND direction = 'like'");

    $viewTitle = $isSeeker ? $me['name'] : $p['company_name'];
    $viewPhoto = $isSeeker ? ($p['photo'] ?? null) : ($p['logo'] ?? null);
    $viewLine  = $isSeeker ? ($p['headline'] ?: $p['qualification']) : $p['position'];
    $viewText  = $isSeeker ? (string)($p['bio'] ?? '') : (string)$p['job_detail'];
    $typeLabel = EMPLOYMENT_TYPES[$p['employment_type']] ?? '';
    $years     = rtrim(rtrim(number_format((float)($p['experience_years'] ?? 0), 1), '0'), '.');

    // Round "highlights" under the bio, like Instagram story highlights
    if ($isSeeker) {
        $highlights = [
            ['🎓', $p['qualification']],
            ['💼', $years . ($years === '1' ? ' yr' : ' yrs')],
            ['💰', money($p['expected_salary'])],
            ['🕒', $typeLabel],
            ['🌍', $p['nationality']],
        ];
    } else {
        $highlights = [
            ['🏭', $p['industry']],
            ['💼', $p['position']],
            ['💰', money($p['salary'])],
            ['🕒', $typeLabel],
        ];
    }

require __DIR__ . '/includes/header.php';
?>
<div class="insta">
  <header class="insta-head">
    <a class="insta-avatar" href="edit_profile.php" aria-label="Change profile picture" title="Change picture">
      <span class="ring"><?= avatar($viewTitle, $viewPhoto, 'avatar-xl') ?></span>
    </a>
    <div class="insta-info">
      <div class="insta-top">
        <h2 class="insta-name"><?= e($viewTitle) ?></h2>
        <a class="btn btn-ghost btn-small" href="edit_profile.php">Edit profile</a>
      </div>
      <ul class="insta-stats">
        <li><strong><?= $statMatches ?></strong> matches</li>
        <li><strong><?= $statSent ?></strong> liked</li>
        <li><strong><?= $statReceived ?></strong> likes you</li>
      </ul>
      <div class="insta-bio wide-only">
        <strong><?= e($viewLine) ?></strong>
        <span class="muted"><?= $isSeeker ? 'Job seeker' : 'Employer' ?> · 📍 <?= e($p['location']) ?></span>
      </div>
    </div>
  </header>

  <div class="insta-bio narrow-only">
    <strong><?= e($viewLine) ?></strong>
    <span class="muted"><?= $isSeeker ? 'Job seeker' : 'Employer' ?> · 📍 <?= e($p['location']) ?></span>
  </div>
  <?php if ($viewText !== ''): ?><p class="insta-text"><?= e($viewText) ?></p><?php endif; ?>

  <div class="highlights">
    <?php foreach ($highlights as [$icon, $label]): if ($label === '' || $label === null) continue; ?>
      <div class="hl"><span class="hl-circle"><?= $icon ?></span><span class="hl-label"><?= e($label) ?></span></div>
    <?php endforeach; ?>
  </div>

  <h3 class="insta-section">Details</h3>
  <section id="panel-about" class="insta-panel">
    <?php if ($isSeeker): ?>
      <div class="chips-view">
        <?php foreach (split_list($p['industries']) as $ind): ?><span class="tag"><?= e($ind) ?></span><?php endforeach; ?>
      </div>
      <div class="facts">
        <div class="fact"><span>Age</span><strong><?= (int)$p['age'] ?></strong></div>
        <div class="fact"><span>Wants</span><strong><?= e($typeLabel) ?></strong></div>
        <div class="fact"><span>Expected salary</span><strong><?= e(money($p['expected_salary'])) ?> / month</strong></div>
        <?php if (!empty($p['cv'])): ?>
          <div class="fact"><span>CV</span><strong><a href="<?= e(file_url($p['cv'])) ?>" target="_blank" rel="noopener">Open CV</a></strong></div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="chips-view"><span class="tag"><?= e($p['industry']) ?></span><span class="tag"><?= e($typeLabel) ?></span></div>
      <div class="facts">
        <div class="fact"><span>Hiring for</span><strong><?= e($p['position']) ?></strong></div>
        <div class="fact"><span>Salary offered</span><strong><?= e(money($p['salary'])) ?> / month</strong></div>
        <div class="fact"><span>Location</span><strong><?= e($p['location']) ?></strong></div>
      </div>
    <?php endif; ?>
  </section>
  <h3 class="insta-section">Location</h3>
  <section class="insta-panel">
    <p><strong>📍 <?= e($p['location']) ?></strong></p>
    <?php if ($hasPin): $la = (float)$p['lat']; $ln = (float)$p['lng']; ?>
      <div class="loc-map view-map" id="view-map" data-lat="<?= $la ?>" data-lng="<?= $ln ?>" aria-label="Map of <?= e($p['location']) ?>"></div>
      <p class="small loc-help">
        <a href="https://www.openstreetmap.org/?mlat=<?= $la ?>&amp;mlon=<?= $ln ?>#map=16/<?= $la ?>/<?= $ln ?>" target="_blank" rel="noopener">Open in OpenStreetMap</a> ·
        <a href="https://www.google.com/maps?q=<?= $la ?>,<?= $ln ?>" target="_blank" rel="noopener">Open in Google Maps</a>
      </p>
    <?php else: ?>
      <p class="muted small">No exact spot saved yet. <a href="edit_profile.php">Pin it on the map</a> so people see the real location and distance.</p>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
