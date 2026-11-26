<?php
/*
 * LOCAL TESTING ONLY — php tools/create-test-user.php [password]
 * Creates/updates the test account: username "test", password "test123".
 * The known password is only for development. Delete this account and file
 * before the site is used by real students.
 * CLI only; the PHP built-in server needs a router check to deny /tools/.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the terminal.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../db.php';

$password = $argv[1] ?? 'test123';
if ($password === '') {
    exit("Password must not be empty.\n");
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    exit("Database connection is not available. Check db.php.\n");
}

$email = normalize_login_identifier('test');
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$email]);
    $action = $check->fetch() ? 'updated' : 'created';

    // Only email/password_hash are written; the DB default role works with both
    // ENUM('student','admin') and the newer ENUM('user','admin') tables.
    $stmt = $pdo->prepare(
        "INSERT INTO users (email, password_hash) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = DEFAULT(role)"
    );
    $stmt->execute([$email, $hash]);

    // Confirm what the login page will actually see.
    $checkUser = $pdo->prepare('SELECT role, password_hash FROM users WHERE email = ?');
    $checkUser->execute([$email]);
    $row = $checkUser->fetch(PDO::FETCH_ASSOC);
    $passwordOk = $row && password_verify($password, $row['password_hash']);
    echo $action . ' ' . $email
        . ' (role: ' . ($row['role'] ?? 'missing')
        . ', password: ' . ($passwordOk ? 'ok' : 'MISMATCH') . ")\n";
} catch (Throwable $e) {
    error_log('create-test-user failed: ' . $e->getMessage());
    exit("Could not create or update the test account. Check the server log.\n");
}
