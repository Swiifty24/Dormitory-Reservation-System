<?php
// Copy this file to db.php and fill in the real values for your VM.
// db.php is ignored by git — never commit real credentials.

$host = '192.168.56.10';   // VM IP from `ip a`
$db   = 'dorm_db';
$user = 'dorm';
$pass = 'REPLACE_WITH_YOUR_PASSWORD';

$dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    // Never show the real error to visitors; keep details in the server log.
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    echo 'Database temporarily unavailable. Please try again later.';
    exit;
}
