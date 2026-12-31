<?php
// Setup check. Opens only on the computer the site runs on, so visitors can never see it.
define('HIRESWIPE_CHECK', true);
require __DIR__ . '/ui.php';

if (!is_this_computer()) {
    http_response_code(404);
    exit('Not found');
}

$rows = [];
$add  = function (bool $ok, string $title, string $fix = '') use (&$rows): bool {
    $rows[] = [$ok, $title, $ok ? '' : $fix];
    return $ok;
};

$add(PHP_VERSION_ID >= 70400, 'PHP ' . PHP_VERSION, 'Hireswipe needs PHP 7.4 or newer.');
$driver = $add(extension_loaded('pdo_mysql'), 'PHP can talk to MySQL', 'In php.ini, remove the ; before extension=pdo_mysql, then restart the server.');
foreach (['profiles', 'logos'] as $dir) {
    $path = __DIR__ . '/uploads/' . $dir;
    $add(is_dir($path) && is_writable($path), "Pictures can be saved in uploads/$dir", "Create the folder uploads/$dir and let the web server write to it.");
}

$connected = false;
if ($driver) {
    try {
        require __DIR__ . '/db.php';
        $connected = $add(true, 'Connected to the database "' . $DB_NAME . '"');
    } catch (Throwable $ex) {
        $code = (int) $ex->getCode();
        $fix = [
            1049 => 'This database does not exist. In phpMyAdmin, import database/hireswipe.sql.',
            1045 => 'The user name or password in db.php is wrong.',
            2002 => 'MySQL is not running. Start it in the XAMPP Control Panel.',
        ][$code] ?? $ex->getMessage();
        $add(false, 'Connected to the database', $fix);
    }
}

if ($connected) {
    $need = [
        'users' => ['email', 'password_hash', 'role'], 'employers' => ['company_name', 'website', 'about'],
        'employees' => ['full_name', 'skills', 'industries'], 'employer_decisions' => ['decision'],
        'job_posts' => ['title', 'status'], 'interviews' => ['scheduled_at', 'mode'], 'password_resets' => ['token_hash'],
    ];
    foreach ($need as $table => $columns) {
        try {
            $pdo->query('SELECT ' . implode(', ', $columns) . " FROM $table LIMIT 1");
            $add(true, "Table $table is ready");
        } catch (PDOException $ex) {
            $add(false, "Table $table is ready", 'Missing or out of date. New install: import database/hireswipe.sql. Older database: import database/upgrade.sql.');
        }
    }
}
require __DIR__ . '/session.php';
$add(session_status() === PHP_SESSION_ACTIVE, 'Sign-in sessions work', 'Let the web server write to the sessions folder.');

$bad = count(array_filter($rows, fn($r) => !$r[0]));
ui_head('Setup check', 'bare');
?>
<main class="page">
  <div class="page-head"><div class="titles">
    <h1><?= $bad ? ($bad === 1 ? '1 thing to fix' : $bad . ' things to fix') : 'Hireswipe is ready' ?></h1>
    <p><?= $bad ? 'Fix the items marked below, then reload this page.' : 'Everything it needs is in place.' ?></p>
  </div><?php if (!$bad): ?><a class="btn btn-main" href="index.php">Open Hireswipe</a><?php endif; ?></div>
  <div class="panel rows">
    <?php foreach ($rows as [$ok, $title, $fix]): ?>
      <div class="row row-top"><div><b><?= htmlspecialchars($title) ?></b><?php if ($fix): ?><p class="text"><?= htmlspecialchars($fix) ?></p><?php endif; ?></div>
      <span class="state <?= $ok ? 'open' : 'cancelled' ?>"><?= $ok ? 'OK' : 'Fix this' ?></span></div>
    <?php endforeach; ?>
  </div>
</main>
<?php ui_foot();
