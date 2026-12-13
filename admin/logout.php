<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid request security token.');
}

// Students leave through the public site; admins return to the admin login.
$actorId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$wasAdmin = ($_SESSION['role'] ?? '') === 'admin';
$actorRole = $wasAdmin ? 'admin' : ($actorId ? 'user' : 'guest');

try {
    require_once __DIR__ . '/../db.php';
    if (isset($pdo) && $pdo instanceof PDO && $actorId) {
        log_activity($pdo, $actorId, $actorRole, 'logout', 'user', $actorId, null);
    }
} catch (Throwable $e) {
    error_log('logout activity log failed: ' . $e->getMessage());
}

$_SESSION = [];
session_destroy();
header('Location: ' . ($wasAdmin ? '/adminlogin.php' : '/index.php'));
exit;
