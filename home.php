<?php
// Sends each signed-in person to the page that is theirs.
require __DIR__ . '/session.php';

$pages = ['employer' => 'employer_dashboard.php', 'employee' => 'employee_dashboard.php'];
header('Location: ' . (isset($_SESSION['user_id']) ? ($pages[$_SESSION['role'] ?? ''] ?? 'login.php') : 'login.php'));
exit;
