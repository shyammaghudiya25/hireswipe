<?php
// Shared helpers for HireSwipe
$requiredFiles = [
    __DIR__ . '/compat.php',
    __DIR__ . '/session.php',
    __DIR__ . '/db.php',
];

foreach ($requiredFiles as $requiredFile) {
    if (!is_file($requiredFile)) {
        throw new RuntimeException('Required project file not found: ' . basename($requiredFile));
    }
    require_once $requiredFile;
}

if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', 'Asia/Kolkata');
}
date_default_timezone_set(APP_TIMEZONE);
try {
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (Throwable $ignored) {
}

/** Escape text for safe HTML output. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Only signed-in employers may continue; returns the employer's users.id. */
function require_employer(): int
{
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employer') {
        header('Location: login.php');
        exit;
    }
    return (int) $_SESSION['user_id'];
}

/** CSRF token stored in the session. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_valid($token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** One-time message shown after a redirect. */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_render(): void
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="flash ' . e($f['type']) . '" role="status">' . e($f['message']) . '</div>';
    }
}

/** Allow only uploaded images (uploads/...) or http(s) image URLs. */
function safe_image_url($url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (preg_match('#^(https?://|uploads/)#i', $url)) {
        return $url;
    }
    return null;
}

/** Decode a JSON array column into a clean list of strings. */
function json_list($value): array
{
    if ($value === null || $value === '') {
        return [];
    }
    $decoded = json_decode((string) $value, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $item) {
        if (is_string($item) && trim($item) !== '') {
            $out[] = trim($item);
        }
    }
    return $out;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $letters !== '' ? $letters : '?';
}

function format_experience($years): string
{
    $years = (float) $years;
    if ($years <= 0) {
        return 'Fresher';
    }
    $text = rtrim(rtrim(number_format($years, 1), '0'), '.');
    return $text . ($years == 1.0 ? ' year' : ' years');
}

/** 700000 INR -> ₹7,00,000 (Indian grouping). Other currencies: USD 700,000. */
function format_money($amount, $currency): string
{
    $amount = (float) $amount;
    if ($currency !== 'INR') {
        return trim(($currency ?: '') . ' ' . number_format($amount));
    }
    $digits = number_format($amount, 0, '.', '');
    if (strlen($digits) > 3) {
        $digits = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($digits, 0, -3)) . ',' . substr($digits, -3);
    }
    return '₹' . $digits;
}

function format_salary($amount, $currency): string
{
    return ($amount === null || $amount === '') ? 'Not specified' : format_money($amount, $currency);
}

function format_salary_range($min, $max, $currency): string
{
    $hasMin = ($min !== null && $min !== '');
    $hasMax = ($max !== null && $max !== '');
    if ($hasMin && $hasMax) {
        return format_money($min, $currency) . ' to ' . format_money($max, $currency);
    }
    if ($hasMin) {
        return 'From ' . format_money($min, $currency);
    }
    if ($hasMax) {
        return 'Up to ' . format_money($max, $currency);
    }
    return 'Salary not specified';
}

function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return $diff < 172800 ? 'yesterday' : floor($diff / 86400) . ' days ago';
    return date('d M Y', $ts);
}

function format_dt(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts ? date('D, d M Y, g:i A', $ts) : '';
}

function like_term(string $text): string
{
    return '%' . addcslashes($text, "%_\\") . '%';
}

function employment_types(): array
{
    return [
        'full_time'  => 'Full-time',
        'part_time'  => 'Part-time',
        'contract'   => 'Contract',
        'internship' => 'Internship',
        'freelance'  => 'Freelance',
        'remote'     => 'Remote',
    ];
}

function parse_skills(string $raw, int $max = 15): array
{
    $skills = [];
    foreach (explode(',', $raw) as $skill) {
        $skill = mb_substr(trim($skill), 0, 40);
        if ($skill !== '' && !in_array($skill, $skills, true)) {
            $skills[] = $skill;
        }
    }
    return array_slice($skills, 0, $max);
}

function known_industries(PDO $pdo): array
{
    $seen = [];
    try {
        foreach ($pdo->query('SELECT industries FROM employees WHERE industries IS NOT NULL LIMIT 5000') as $row) {
            foreach (json_list($row['industries']) as $name) {
                $seen[mb_strtolower($name)] = $name;
            }
        }
    } catch (PDOException $ex) {
    }
    foreach (['SELECT DISTINCT industry FROM job_posts', 'SELECT DISTINCT industry FROM employers'] as $sql) {
        try {
            foreach ($pdo->query($sql) as $row) {
                $name = trim((string) $row['industry']);
                if ($name !== '') {
                    $seen[mb_strtolower($name)] = $name;
                }
            }
        } catch (PDOException $ex) {
        }
    }
    natcasesort($seen);
    return array_values($seen);
}

/** Turns an employees row into the data ui_card() needs. */
function candidate_card(array $c): array
{
    $industries = json_list($c['industries'] ?? null);
    return [
        'name'     => $c['full_name'],
        'qual'     => $c['qualification'] ?: 'Qualification not added',
        'exp'      => format_experience($c['experience_years']),
        'pay'      => format_salary($c['expected_salary'], $c['salary_currency']),
        'location' => $c['location'],
        'industry' => $industries ? implode(', ', array_slice($industries, 0, 2)) : 'Any',
        'skills'   => json_list($c['skills'] ?? null),
        'photo'    => safe_image_url($c['picture_url'] ?? null),
    ];
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="err">' . e($errors[$key]) . '</div>' : '';
}

/** Validates and stores an uploaded image in uploads/<subdir>/. Returns its relative URL or null. */
function save_uploaded_image(array $file, string $subdir, ?string &$error): ?string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'The image could not be uploaded. Try a smaller file.';
        return null;
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        $error = 'The image must be 2 MB or smaller.';
        return null;
    }
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $info    = @getimagesize($file['tmp_name']);
    if (!$info || !isset($allowed[$info[2]])) {
        $error = 'Use a JPG, PNG or WebP image.';
        return null;
    }
    $dir = __DIR__ . '/uploads/' . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $error = 'The server cannot save images yet (uploads/' . $subdir . ' is not writable).';
        return null;
    }
    // Random name; extension comes from the detected image type, never from the upload.
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$info[2]];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'The server cannot save images yet (uploads/' . $subdir . ' is not writable).';
        return null;
    }
    return 'uploads/' . $subdir . '/' . $name;
}

/** Deletes a file we saved earlier (only inside uploads/<subdir>/). */
function delete_uploaded_file(?string $url, string $subdir): void
{
    $url = (string) $url;
    $prefix = 'uploads/' . $subdir . '/';
    if (strpos($url, $prefix) === 0 && strpos($url, '..') === false) {
        @unlink(__DIR__ . '/' . $url);
    }
}
