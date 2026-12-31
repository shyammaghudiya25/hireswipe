<?php
// Settings for Hireswipe. This is the only file you need to edit.

$DB_HOST = 'localhost';
$DB_NAME = 'hireswipe';   // case-sensitive on Linux
$DB_USER = 'root';        // XAMPP default
$DB_PASS = '';            // XAMPP default is empty

// The address of your live site, without a slash at the end, e.g. 'https://hireswipe.example.com'.
// Leave it empty while you work on your own computer. It is needed to email password reset links.
$APP_URL   = '';
$MAIL_FROM = 'no-reply@example.com';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    error_log('Hireswipe database: ' . $e->getMessage());
    if (defined('HIRESWIPE_CHECK')) {
        throw $e;   // check.php explains the problem
    }
    http_response_code(503);
    require_once __DIR__ . '/ui.php';
    ui_head('Database not connected', 'bare');
    echo '<main class="page"><div class="panel blank"><h1>Database not connected</h1>'
       . '<p>Start MySQL, import database/hireswipe.sql, and check the settings in db.php.</p>'
       . '<a class="btn btn-main" href="check.php">See what is wrong</a></div></main>';
    ui_foot();
    exit;
}
