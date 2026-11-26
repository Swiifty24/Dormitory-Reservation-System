<?php
/*
 * One-time helper: create an admin account from the command line.
 * Run: php scripts/create-admin.php
 * Delete this file after use. There is no default admin password in the repo.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the terminal.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../db.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    exit("Database connection is not available. Check db.php.\n");
}

function ask(string $prompt): string
{
    echo $prompt . ': ';
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

$login    = strtolower(ask('Admin username (admin) or email'));
$password = ask('Password (at least 8 characters, visible while typing)');
$confirm  = ask('Confirm password');

if (!valid_login_identifier($login)) {
    exit("Please enter 'admin' or a valid email address.\n");
}
if (strlen($password) < 8) {
    exit("Password must be at least 8 characters.\n");
}
if ($password !== $confirm) {
    exit("Passwords do not match.\n");
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$storedEmail = normalize_login_identifier($login);

try {
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$storedEmail]);
    if ($check->fetch()) {
        exit("An account for $login already exists.\n");
    }

    $insert = $pdo->prepare("INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'admin')");
    $insert->execute([$storedEmail, $hash]);

    echo "Admin account created for $login. Delete scripts/create-admin.php now.\n";
} catch (PDOException $e) {
    error_log('create-admin failed: ' . $e->getMessage());
    exit("Could not create the admin account. Check the server log.\n");
}
