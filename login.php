<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$redirect = (string)($_POST['redirect'] ?? $_GET['redirect'] ?? '');
// Exact match only: parse_url() would still allow "//evil.com/reserve.php".
$allowedRedirects = ['/reserve.php', '/my-reservations.php', '/my-listings.php',
                     '/post-room.php', '/rooms.php', '/room.php', '/contact.php'];
// Allow returning to reserve.php with booking params (room_id, check_in, check_out, beds).
$reserveReturn = str_starts_with($redirect, '/reserve.php?');
// Room pages carry the room id (and booking state) in the query string.
$roomReturn = str_starts_with($redirect, '/room.php?');
if ((!in_array($redirect, $allowedRedirects, true) && !$reserveReturn && !$roomReturn)
    || preg_match('/[\r\n]/', $redirect)) {
    $redirect = '/my-reservations.php';
}

$existingUser = current_user();
if ($existingUser) {
    header('Location: ' . ($existingUser['role'] === 'admin' ? '/admin/overview.php' : $redirect));
    exit;
}

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('User login database error: ' . get_class($e) . ': ' . $e->getMessage());
}

$error = '';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request security token. Please try again.';
    } elseif (!$pdo) {
        $error = 'Sign-in is temporarily unavailable. Please try again later.';
    } elseif (!valid_login_identifier($login) || $password === '') {
        $clientIp = login_client_ip();
        $attemptedEmail = $login !== '' ? normalize_login_identifier($login) : '';
        if ($attemptedEmail !== '' && !login_is_throttled($pdo, $attemptedEmail, $clientIp)) {
            login_record_failure($pdo, $attemptedEmail, $clientIp);
            log_activity($pdo, null, 'guest', 'login_failed', null, null, $attemptedEmail);
        }
        $error = 'Invalid email or password.';
    } else {
        try {
            $normalizedLogin = normalize_login_identifier($login);
            $clientIp = login_client_ip();
            if (login_is_throttled($pdo, $normalizedLogin, $clientIp)) {
                $error = 'Invalid email or password.';
            } else {
                $stmt = $pdo->prepare('SELECT id, password_hash, role FROM users WHERE email = ?');
                $stmt->execute([$normalizedLogin]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                // Same message for a bad email, a bad password or an unknown role.
                if (!$user || !in_array($user['role'], ['student', 'user', 'admin'], true)
                    || !password_verify($password, $user['password_hash'])) {
                    login_record_failure($pdo, $normalizedLogin, $clientIp);
                    log_activity($pdo, null, 'guest', 'login_failed', null, null, $normalizedLogin);
                    $error = 'Invalid email or password.';
                } else {
                    login_clear_failures($pdo, $normalizedLogin, $clientIp);
                    session_regenerate_id(true);
                    $loggedUserId = (int)$user['id'];
                    $_SESSION['user_id'] = $loggedUserId;
                    $_SESSION['role'] = $user['role'] === 'admin' ? 'admin' : 'student';
                    $actorRole = $_SESSION['role'] === 'admin' ? 'admin' : 'user';
                    log_activity($pdo, $loggedUserId, $actorRole, 'login_success', 'user', $loggedUserId, null);
                    header('Location: ' . ($_SESSION['role'] === 'admin' ? '/admin/overview.php' : $redirect));
                    exit;
                }
            }
        } catch (Throwable $e) {
            error_log('User login failed: ' . $e->getMessage());
            $error = 'Sign-in is temporarily unavailable. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emvy Dorm — Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/style.css">
</head>
<body class="login-page">

    <div class="login-container">
        <div class="login-brand">
            <a href="/index.php">EMVY</a>
        </div>

        <div class="login-card">
            <div class="login-header">
                <div class="login-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                </div>
                <h1>Welcome to EMVY</h1>
                <p>Login here</p>
            </div>

            <?php if ($error): ?>
                <div class="login-error"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="redirect" value="<?= h($redirect) ?>">
                <div class="form-group">
                    <label for="login">Email or username</label>
                    <input type="text" id="login" name="login" placeholder="Email or username"
                           value="<?= h($login) ?>" required autofocus>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                </div>
                <button type="submit" class="login-btn">Sign In</button>
            </form>

            <div class="login-footer">
                <p>New here? <a href="/register.php">Create an account</a></p>
                <a href="/index.php">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>
                    </svg>
                    Back to Home
                </a>
            </div>
        </div>
    </div>

</body>
</html>
