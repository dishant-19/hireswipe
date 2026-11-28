<?php
require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Never let the browser keep a copy of a page: pressing Back after logging out
// must not show private pages from the cache.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

const EMPLOYMENT_TYPES = [
    'full_time'  => 'Full time',
    'part_time'  => 'Part time',
    'contract'   => 'Contract',
    'internship' => 'Internship',
    'freelance'  => 'Freelance',
];

const INDUSTRIES = [
    'IT & Software', 'Design & Creative', 'Marketing & Sales', 'Education',
    'Healthcare', 'Finance & Banking', 'Food & Beverage', 'Logistics',
    'Manufacturing', 'Retail', 'Hospitality', 'Other',
];

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=localhost;dbname=hireswipe;charset=utf8mb4',
            'root', '',
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): void { header('Location: ' . $url); exit; }
/**
 * Redirect that REPLACES the current history entry (used after log in, sign up and log out).
 * Without it, pressing Back after logging in returns to the login form, which bounces
 * straight back to the app, so the Back button seems stuck.
 */
function redirect_replace(string $url): void {
    $u = e($url);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="color-scheme" content="light dark"><meta http-equiv="refresh" content="1;url=' . $u . '"><title>Redirecting…</title></head>'
       . '<body style="font-family:system-ui,sans-serif;text-align:center;padding:3rem 1rem"><p>Taking you there… <a href="' . $u . '">Continue</a></p>'
       . '<script>location.replace(' . json_encode($url) . ');</script></body></html>';
    exit;
}

/* ---------- CSRF protection ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$t)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

/* ---------- Flash messages ---------- */
function flash(?string $type = null, ?string $msg = null) {
    if ($type !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Current user ---------- */
function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $s = db()->prepare('SELECT * FROM users WHERE id = ?');
            $s->execute([$_SESSION['uid']]);
            $u = $s->fetch() ?: null;
        }
    }
    return $u;
}
function login_user(int $id): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    return $u;
}
/** Logged in AND finished onboarding. */
function require_ready(): array {
    $u = require_login();
    if (!$u['role'] || !$u['onboarded']) redirect('onboarding.php');
    return $u;
}

/* ---------- Validation helpers ---------- */
/** Trim, remove control characters and collapse repeated spaces. */
function clean(?string $s): string {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$s) ?? '';
    return trim(preg_replace('/[ \t]{2,}/u', ' ', $s) ?? '');
}
function normalize_mobile(string $m): string {
    return preg_replace('/[\s\-().]/', '', $m);
}
function valid_mobile(string $m): bool { return (bool)preg_match('/^\+?[0-9]{10,15}$/', $m); }
/** Letters (any language), spaces, dots, apostrophes and hyphens. 2 to $max characters. */
function valid_person_name(string $n, int $max = 100): bool {
    $len = mb_strlen($n);
    return $len >= 2 && $len <= $max && preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'’-]*$/u", $n);
}
/** Letters, digits and common punctuation for free-text titles (company, position, qualification). */
function valid_label(string $v, int $min, int $max): bool {
    $len = mb_strlen($v);
    return $len >= $min && $len <= $max && preg_match('/[\\p{L}\\p{N}]/u', $v) && !preg_match('/[<>]/', $v);
}
function password_errors(string $pw, array $avoid = []): array {
    $err = [];
    if (strlen($pw) < 8)                $err[] = 'Password must be at least 8 characters.';
    if (strlen($pw) > 72)               $err[] = 'Password can be at most 72 characters.';
    if (!preg_match('/[A-Za-z]/', $pw)) $err[] = 'Password needs at least one letter.';
    if (!preg_match('/[0-9]/', $pw))    $err[] = 'Password needs at least one number.';
    if (preg_match('/\s/', $pw))        $err[] = 'Password cannot contain spaces.';
    foreach ($avoid as $a) {
        if ($a !== '' && strcasecmp($pw, $a) === 0) { $err[] = 'Password cannot be the same as your email or mobile number.'; break; }
    }
    return $err;
}

/* ---------- Files ---------- */
/**
 * Checks an uploaded file WITHOUT saving it.
 * Returns null when nothing was uploaded or the file is not valid (errors are added to $errors),
 * otherwise ['ext' => ..., 'mime' => ..., 'field' => ...].
 */
function check_upload(string $field, array $exts, int $maxBytes, array &$errors, string $label): ?array {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        $errors[] = "$label is too big (maximum " . round($maxBytes / 1048576) . " MB)."; return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { $errors[] = "$label could not be uploaded. Please try again."; return null; }
    if ($f['size'] <= 0)         { $errors[] = "$label is empty."; return null; }
    if ($f['size'] > $maxBytes)  { $errors[] = "$label is too big (maximum " . round($maxBytes / 1048576) . " MB)."; return null; }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true)) { $errors[] = "$label must be one of: " . implode(', ', $exts) . '.'; return null; }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $okMime = [
        'jpg'  => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];
    if (!in_array($mime, $okMime[$ext] ?? [], true)) { $errors[] = "$label does not look like a valid $ext file."; return null; }

    // Pictures must really be pictures, and a sensible size
    if (str_starts_with($mime, 'image/')) {
        $info = @getimagesize($f['tmp_name']);
        if (!$info) { $errors[] = "$label is not a readable picture."; return null; }
        if ($info[0] < 100 || $info[1] < 100)     { $errors[] = "$label is too small (at least 100 × 100 pixels)."; return null; }
        if ($info[0] > 8000 || $info[1] > 8000)   { $errors[] = "$label is too large (at most 8000 × 8000 pixels)."; return null; }
    }
    return ['ext' => $ext, 'mime' => $mime, 'field' => $field];
}

/** Saves a file that passed check_upload(). Returns the stored name, or null with an error added. */
function store_upload(?array $chk, array &$errors, string $label): ?string {
    if (!$chk) return null;
    $f = $_FILES[$chk['field']]; $ext = $chk['ext']; $mime = $chk['mime'];

    // 1) Try the uploads folder. 2) If it is locked, keep the file in the database instead.
    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0775, true);
    if (is_dir(UPLOAD_DIR) && is_writable(UPLOAD_DIR)) {
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        if (@move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) return $name;
    }
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS stored_files (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            owner_id INT UNSIGNED NOT NULL,
            kind ENUM("image","cv") NOT NULL,
            mime VARCHAR(100) NOT NULL,
            filename VARCHAR(190) NOT NULL,
            data LONGBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_owner (owner_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $u = current_user();
        $st = db()->prepare('INSERT INTO stored_files (owner_id, kind, mime, filename, data) VALUES (?,?,?,?,?)');
        $st->bindValue(1, $u['id'] ?? 0, PDO::PARAM_INT);
        $st->bindValue(2, in_array($ext, ['pdf', 'doc', 'docx'], true) ? 'cv' : 'image');
        $st->bindValue(3, $mime);
        $st->bindValue(4, mb_substr(preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($f['name'])), 0, 180));
        $st->bindValue(5, file_get_contents($f['tmp_name']), PDO::PARAM_LOB);
        $st->execute();
        return 'db:' . db()->lastInsertId();
    } catch (Throwable $ex) {
        error_log('HireSwipe: could not save upload: ' . $ex->getMessage());
        $errors[] = "$label could not be saved. Please try a smaller file or try again.";
        return null;
    }
}

/** Check and save in one step (kept for simple uses). */
function save_upload(string $field, array $exts, int $maxBytes, array &$errors, string $label): ?string {
    return store_upload(check_upload($field, $exts, $maxBytes, $errors, $label), $errors, $label);
}

/** Web address for a stored picture or CV (folder file or database file). */
function file_url(?string $v): string {
    if (!$v) return '';
    if (strncmp($v, 'db:', 3) === 0) return 'file.php?id=' . (int)substr($v, 3);
    return UPLOAD_URL . $v;
}

function initials(string $name): string {
    $p = preg_split('/\s+/', trim($name));
    $i = mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1));
    if (count($p) > 1) $i .= mb_strtoupper(mb_substr(end($p), 0, 1));
    return $i;
}
function avatar(string $name, ?string $file, string $class = ''): string {
    if ($file) return '<img class="avatar ' . $class . '" src="' . e(file_url($file)) . '" alt="">';
    return '<span class="avatar avatar-text ' . $class . '">' . e(initials($name)) . '</span>';
}
function money($n): string { return CURRENCY . number_format((int)$n); }

/* ---------- Matching score (0-100) ---------- */
function split_list($s): array {
    // Accepts a comma-separated string (from the database) or an array (from a submitted form)
    if (is_array($s)) $items = $s;
    else $items = explode(',', (string)$s);
    return array_values(array_filter(array_map(fn($v) => trim((string)$v), $items), fn($v) => $v !== ''));
}
function match_score(array $seeker, array $employer): int {
    $score = 0;
    if (in_array($employer['industry'], split_list($seeker['industries']), true)) $score += 40;
    if ($employer['employment_type'] === $seeker['employment_type']) $score += 30;
    $offer = (int)$employer['salary']; $want = (int)$seeker['expected_salary'];
    if ($offer >= $want) $score += 30;
    elseif ($want > 0 && $offer >= 0.8 * $want) $score += 15;
    return $score;
}

function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
/* ---------- Map coordinates ---------- */
/** Adds the lat / lng columns to older databases (runs once per login session). */
function ensure_geo_columns(): void {
    if (!empty($_SESSION['geo_ok'])) return;
    try {
        foreach (['seeker_profiles', 'employer_profiles'] as $t) {
            $c = db()->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'lat'");
            $c->execute([$t]);
            if (!$c->fetchColumn()) db()->exec("ALTER TABLE $t ADD COLUMN lat DECIMAL(9,6) NULL, ADD COLUMN lng DECIMAL(9,6) NULL");
        }
        $_SESSION['geo_ok'] = 1;
    } catch (Throwable $ex) { error_log('HireSwipe: could not add map columns: ' . $ex->getMessage()); }
}

/** Distance label like "4.2 km away" between two profiles, or null when either has no pin. */
function geo_label(array $a, array $b): ?string {
    foreach ([$a, $b] as $r) if (!isset($r['lat'], $r['lng']) || $r['lat'] === '' || $r['lng'] === '') return null;
    $rad = M_PI / 180;
    $dLat = ((float)$b['lat'] - (float)$a['lat']) * $rad; $dLng = ((float)$b['lng'] - (float)$a['lng']) * $rad;
    $h = sin($dLat / 2) ** 2 + cos((float)$a['lat'] * $rad) * cos((float)$b['lat'] * $rad) * sin($dLng / 2) ** 2;
    $km = 6371 * 2 * asin(min(1, sqrt($h)));
    if ($km < 1) return 'Under 1 km away';
    return ($km < 10 ? number_format($km, 1) : number_format(round($km))) . ' km away';
}
