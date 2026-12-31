<?php
// Starts the session. If PHP's default session folder isn't writable
// (common on XAMPP/Windows), it falls back to a local "sessions" folder.
$path = session_save_path();
if ($path === '' || !is_dir($path) || !is_writable($path)) {
    $local = __DIR__ . '/sessions';
    if (!is_dir($local)) {
        mkdir($local, 0777, true);
    }
    session_save_path($local);
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
