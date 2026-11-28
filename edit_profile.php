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
$firstTime = !$me['onboarded'];

$errors = [];
$in = $p;                         // values shown in the form

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = clean($_POST['name'] ?? '');
    $loc  = clean($_POST['location'] ?? '');
    $type = $_POST['employment_type'] ?? '';
    $in = $_POST + $p;
    $in['name'] = $name;

    if (!valid_person_name($name))                       $errors[] = 'Please enter a valid name (letters only, 2 to 100 characters).';
    if (!valid_label($loc, 2, 120))                      $errors[] = 'Please enter your location (2 to 120 characters).';
    // Exact map pin (optional). It is cleared in the browser when the place is typed by hand.
    $geo = null;
    $latRaw = trim((string)($_POST['lat'] ?? '')); $lngRaw = trim((string)($_POST['lng'] ?? ''));
    if ($latRaw !== '' || $lngRaw !== '') {
        if (is_numeric($latRaw) && is_numeric($lngRaw) && abs((float)$latRaw) <= 90 && abs((float)$lngRaw) <= 180) $geo = [round((float)$latRaw, 6), round((float)$lngRaw, 6)];
        else $errors[] = 'The map position is not valid. Please pick your location again.';
    }
    if (!isset(EMPLOYMENT_TYPES[$type]))                 $errors[] = 'Please choose an employment type.';

    if ($isSeeker) {
        $ageRaw = trim((string)($_POST['age'] ?? ''));
        $age   = ctype_digit($ageRaw) ? (int)$ageRaw : 0;
        $nat   = clean($_POST['nationality'] ?? '');
        $qual  = clean($_POST['qualification'] ?? '');
        $exp   = trim((string)($_POST['experience_years'] ?? ''));
        $sal   = trim((string)($_POST['expected_salary'] ?? ''));
        $postedInds = array_filter((array)($_POST['industries'] ?? []), 'is_string');
        $inds  = array_values(array_intersect(INDUSTRIES, $postedInds));
        $head  = clean($_POST['headline'] ?? '');
        $bio   = trim(preg_replace('/\R{3,}/u', "\n\n", (string)($_POST['bio'] ?? '')));

        if ($age < 16 || $age > 80)                    $errors[] = 'Age must be a whole number between 16 and 80.';
        if (!valid_person_name($nat, 80))              $errors[] = 'Please enter your nationality (letters only).';
        if (!valid_label($qual, 2, 150))               $errors[] = 'Please enter your highest qualification (2 to 150 characters).';
        if (!is_numeric($exp) || (float)$exp < 0 || (float)$exp > 60 || fmod((float)$exp * 2, 1) != 0)
                                                       $errors[] = 'Experience must be between 0 and 60 years (in steps of 0.5).';
        if (!ctype_digit($sal) || (int)$sal < 1000 || (int)$sal > 10000000) $errors[] = 'Expected monthly salary must be a whole number between ' . CURRENCY . '1,000 and ' . CURRENCY . '10,000,000.';
        if (!$inds)                                    $errors[] = 'Choose at least one industry.';
        if (count($inds) !== count(array_unique($postedInds))) $errors[] = 'One of the industries you chose is not valid.';
        if ($head !== '' && !valid_label($head, 2, 150)) $errors[] = 'Headline must be 2 to 150 characters.';
        if (mb_strlen($bio) > 1000)                    $errors[] = 'About you is too long (1000 characters max).';
        if (preg_match('/[<>]/', $bio))                $errors[] = 'About you cannot contain < or > symbols.';

        // Check files first, save them only when everything else is fine
        $photoChk = check_upload('photo', ['jpg', 'jpeg', 'png', 'webp'], MAX_UPLOAD_MB * 1048576, $errors, 'Profile picture');
        $cvChk    = check_upload('cv', ['pdf', 'doc', 'docx'], MAX_UPLOAD_MB * 1048576, $errors, 'CV');
        if (!$photoChk && !($p['photo'] ?? null) && !$errors) $errors[] = 'Please upload a profile picture.';
        if (!$cvChk && !($p['cv'] ?? null) && !$errors)       $errors[] = 'Please upload your CV.';

        if (!$errors) {
            $photo = store_upload($photoChk, $errors, 'Profile picture');
            $cv    = store_upload($cvChk, $errors, 'CV');
        }
        if (!$errors) {
            $photo = $photo ?: ($p['photo'] ?? null);
            $cv    = $cv    ?: ($p['cv'] ?? null);
            db()->prepare(
                'INSERT INTO seeker_profiles (user_id, age, location, nationality, qualification, experience_years, expected_salary, employment_type, industries, headline, bio, photo, cv)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE age=VALUES(age), location=VALUES(location), nationality=VALUES(nationality),
                   qualification=VALUES(qualification), experience_years=VALUES(experience_years), expected_salary=VALUES(expected_salary),
                   employment_type=VALUES(employment_type), industries=VALUES(industries), headline=VALUES(headline), bio=VALUES(bio),
                   photo=VALUES(photo), cv=VALUES(cv)'
            )->execute([$me['id'], $age, $loc, $nat, $qual, $exp, (int)$sal, $type, implode(',', $inds), $head ?: null, $bio ?: null, $photo, $cv]);
        }
    } else {
        $company = clean($_POST['company_name'] ?? '');
        $industry = (string)($_POST['industry'] ?? '');
        $position = clean($_POST['position'] ?? '');
        $sal  = trim((string)($_POST['salary'] ?? ''));
        $detail = trim(preg_replace('/\R{3,}/u', "\n\n", (string)($_POST['job_detail'] ?? '')));

        if (!valid_label($company, 2, 150))                $errors[] = 'Please enter your company name (2 to 150 characters).';
        if (!in_array($industry, INDUSTRIES, true))        $errors[] = 'Please choose an industry.';
        if (!valid_label($position, 2, 150))               $errors[] = 'Please enter the position you are hiring for (2 to 150 characters).';
        if (!ctype_digit($sal) || (int)$sal < 1000 || (int)$sal > 10000000) $errors[] = 'Monthly salary must be a whole number between ' . CURRENCY . '1,000 and ' . CURRENCY . '10,000,000.';
        if (mb_strlen($detail) < 20 || mb_strlen($detail) > 2000) $errors[] = 'Job details must be 20 to 2000 characters.';
        if (preg_match('/[<>]/', $detail))                 $errors[] = 'Job details cannot contain < or > symbols.';

        $logoChk = check_upload('logo', ['jpg', 'jpeg', 'png', 'webp'], MAX_UPLOAD_MB * 1048576, $errors, 'Company logo');
        if (!$logoChk && !($p['logo'] ?? null) && !$errors) $errors[] = 'Please upload your company logo.';

        $logo = null;
        if (!$errors) $logo = store_upload($logoChk, $errors, 'Company logo');
        if (!$errors) {
            $logo = $logo ?: ($p['logo'] ?? null);
            db()->prepare(
                'INSERT INTO employer_profiles (user_id, company_name, location, industry, position, employment_type, salary, job_detail, logo)
                 VALUES (?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE company_name=VALUES(company_name), location=VALUES(location), industry=VALUES(industry),
                   position=VALUES(position), employment_type=VALUES(employment_type), salary=VALUES(salary),
                   job_detail=VALUES(job_detail), logo=VALUES(logo)'
            )->execute([$me['id'], $company, $loc, $industry, $position, $type, (int)$sal, $detail, $logo]);
        }
    }

    if (!$errors) {
        try {
            db()->prepare("UPDATE $table SET lat = ?, lng = ? WHERE user_id = ?")->execute([$geo[0] ?? null, $geo[1] ?? null, $me['id']]);
        } catch (Throwable $ex) { error_log('HireSwipe: could not save map pin: ' . $ex->getMessage()); }
    }
    if (!$errors) {
        db()->prepare('UPDATE users SET name = ?, onboarded = 1 WHERE id = ?')->execute([$name, $me['id']]);
        flash('success', $firstTime ? 'Your profile is ready. Start swiping!' : 'Profile updated.');
        if ($firstTime) redirect_replace('swipe.php');
        redirect('profile.php');
    }
}

$val = fn(string $k, $d = '') => e($in[$k] ?? $d);
$selInds = split_list($in['industries'] ?? '');
if (isset($_POST['industries'])) $selInds = (array)$_POST['industries'];

$pageTitle = $firstTime ? 'Set up your profile' : 'Edit profile';
$backUrl = $firstTime ? null : 'profile.php';
// Leaflet (free OpenStreetMap map library) + our location picker
$pageStyles  = ['https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css'];
$pageScripts = ['https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js', 'assets/js/location.js'];

require __DIR__ . '/includes/header.php';
?>
<div class="card form-card wide">
  <h2><?= $firstTime ? 'Tell us about ' . ($isSeeker ? 'yourself' : 'your company') : 'Edit profile' ?></h2>
  <?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>

  <?php if ($firstTime): ?><div class="progress" aria-hidden="true"><span style="width:66%"></span></div><p class="muted small">Step 2 of 3 · Your profile</p><?php endif; ?>
  <form method="post" enctype="multipart/form-data" novalidate data-validate data-dirty-guard>
    <?= csrf_field() ?>
    <label>Your name
      <input type="text" name="name" maxlength="100" value="<?= e($in['name'] ?? $me['name']) ?>" required autocomplete="name" data-kind="name" data-label="your name">
    </label>

<?php if ($isSeeker): ?>
    <label>Headline <small>(optional, e.g. "Junior PHP developer")</small>
      <input type="text" name="headline" maxlength="150" value="<?= $val('headline') ?>" data-counter minlength="2">
    </label>
    <div class="grid2">
      <label>Age
        <input type="number" name="age" min="16" max="80" step="1" inputmode="numeric" value="<?= $val('age') ?>" required data-int data-label="your age">
      </label>
      <label>Nationality
        <input type="text" name="nationality" maxlength="80" value="<?= $val('nationality') ?>" required data-kind="name" data-label="your nationality" autocomplete="country-name">
      </label>
    </div>
    <?php require __DIR__ . '/includes/location_field.php'; ?>
    <label>Highest qualification
      <input type="text" name="qualification" maxlength="150" value="<?= $val('qualification') ?>" required minlength="2" data-label="your qualification">
    </label>
    <div class="grid2">
      <label>Experience (years)
        <input type="number" name="experience_years" min="0" max="60" step="0.5" inputmode="decimal" value="<?= $val('experience_years', '0') ?>" required data-label="your experience">
      </label>
      <label>Expected salary per month (<?= CURRENCY ?>)
        <input type="number" name="expected_salary" min="1000" max="10000000" step="500" inputmode="numeric" value="<?= $val('expected_salary') ?>" required data-int data-label="your expected salary">
      </label>
    </div>
    <label>Employment type you want
      <select name="employment_type" required data-label="an employment type">
        <option value="">Choose…</option>
        <?php foreach (EMPLOYMENT_TYPES as $k => $l): ?>
          <option value="<?= $k ?>" <?= ($in['employment_type'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <fieldset data-min-checked="1" data-label="at least one industry">
      <legend>Industries you like</legend>
      <div class="chips">
        <?php foreach (INDUSTRIES as $ind): ?>
          <label class="chip"><input type="checkbox" name="industries[]" value="<?= e($ind) ?>" <?= in_array($ind, $selInds, true) ? 'checked' : '' ?>><span><?= e($ind) ?></span></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <label>About you <small>(optional)</small>
      <textarea name="bio" rows="4" maxlength="1000" data-counter><?= $val('bio') ?></textarea>
    </label>
    <div class="grid2">
      <label>Profile picture <small>(JPG, PNG or WebP, up to <?= MAX_UPLOAD_MB ?> MB)</small>
        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-max-mb="<?= MAX_UPLOAD_MB ?>" data-ext="jpg,jpeg,png,webp" data-label="a profile picture"<?= empty($p['photo']) ? ' required' : '' ?>>
        <?php if (!empty($p['photo'])): ?><span class="current"><?= avatar($me['name'], $p['photo'], 'avatar-sm') ?> Current picture saved</span><?php endif; ?>
      </label>
      <label>CV <small>(PDF, DOC or DOCX, up to <?= MAX_UPLOAD_MB ?> MB)</small>
        <input type="file" name="cv" accept=".pdf,.doc,.docx" data-max-mb="<?= MAX_UPLOAD_MB ?>" data-ext="pdf,doc,docx" data-label="your CV"<?= empty($p['cv']) ? ' required' : '' ?>>
        <?php if (!empty($p['cv'])): ?><span class="current">✔ CV saved · <a href="<?= e(file_url($p['cv'])) ?>" target="_blank" rel="noopener">view</a></span><?php endif; ?>
      </label>
    </div>

<?php else: ?>
    <label>Company name
      <input type="text" name="company_name" maxlength="150" value="<?= $val('company_name') ?>" required minlength="2" data-label="your company name" autocomplete="organization">
    </label>
    <?php require __DIR__ . '/includes/location_field.php'; ?>
    <label>Industry
      <select name="industry" required data-label="an industry">
        <option value="">Choose…</option>
        <?php foreach (INDUSTRIES as $ind): ?>
          <option <?= ($in['industry'] ?? '') === $ind ? 'selected' : '' ?>><?= e($ind) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Position you are hiring for
      <input type="text" name="position" maxlength="150" value="<?= $val('position') ?>" required minlength="2" data-label="the position">
    </label>
    <div class="grid2">
      <label>Employment type
        <select name="employment_type" required data-label="an employment type">
          <option value="">Choose…</option>
          <?php foreach (EMPLOYMENT_TYPES as $k => $l): ?>
            <option value="<?= $k ?>" <?= ($in['employment_type'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Salary offered per month (<?= CURRENCY ?>)
        <input type="number" name="salary" min="1000" max="10000000" step="500" inputmode="numeric" value="<?= $val('salary') ?>" required data-int data-label="the salary">
      </label>
    </div>
    <label>Job details <small>(20 to 2000 characters)</small>
      <textarea name="job_detail" rows="6" maxlength="2000" minlength="20" required data-counter data-label="the job details"><?= $val('job_detail') ?></textarea>
    </label>
    <label>Company logo <small>(JPG, PNG or WebP, up to <?= MAX_UPLOAD_MB ?> MB)</small>
      <input type="file" name="logo" accept="image/jpeg,image/png,image/webp" data-max-mb="<?= MAX_UPLOAD_MB ?>" data-ext="jpg,jpeg,png,webp" data-label="a company logo"<?= empty($p['logo']) ? ' required' : '' ?>>
      <?php if (!empty($p['logo'])): ?><span class="current"><?= avatar($in['company_name'] ?? $me['name'], $p['logo'], 'avatar-sm') ?> Current logo saved</span><?php endif; ?>
    </label>
<?php endif; ?>

    <button class="btn btn-block"><?= $firstTime ? 'Save and start swiping' : 'Save changes' ?></button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>