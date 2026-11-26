<?php
/*
 * CLI-only helper: php tools/create-admin.php [login] [password]
 * One argument means [password] for the default login admin@dorm.local.
 * No .htaccess here; the PHP built-in server needs a router check to deny /tools/.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the terminal.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../db.php';

$hasLogin = isset($argv[2]);
$login    = $hasLogin ? $argv[1] : normalize_login_identifier('admin');
$password = $hasLogin ? $argv[2] : ($argv[1] ?? '');

if (!valid_login_identifier($login) || strtolower(trim($login)) === TEST_USERNAME) {
    exit("Please use 'admin' or a valid email address.\n");
}
if ($password === '') {
    exit("Password must not be empty.\n");
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    exit("Database connection is not available. Check db.php.\n");
}

$storedEmail = normalize_login_identifier($login);
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$storedEmail]);
    $action = $check->fetch() ? 'updated' : 'created';

    $stmt = $pdo->prepare(
        "INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'admin')
         ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = 'admin'"
    );
    $stmt->execute([$storedEmail, $hash]);

    echo $action . ' ' . $storedEmail . "\n";
} catch (Throwable $e) {
    error_log('create-admin failed: ' . $e->getMessage());
    exit("Could not create or update the admin account. Check the server log.\n");
}
