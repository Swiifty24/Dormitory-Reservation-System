<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity.php';

// Already signed in as an admin? Go straight to the dashboard.
$existingUser = current_user();
if ($existingUser && $existingUser['role'] === 'admin') {
    header('Location: /admin/overview.php');
    exit;
}

$pdo = null;
try {
    require __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin login database error: ' . get_class($e) . ': ' . $e->getMessage());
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

                // Same message for a bad email, bad password or a non-admin account.
                if (!$user || $user['role'] !== 'admin' || !password_verify($password, $user['password_hash'])) {
                    login_record_failure($pdo, $normalizedLogin, $clientIp);
                    log_activity($pdo, null, 'guest', 'login_failed', null, null, $normalizedLogin);
                    $error = 'Invalid email or password.';
                } else {
                    login_clear_failures($pdo, $normalizedLogin, $clientIp);
                    session_regenerate_id(true);
                    $adminId = (int)$user['id'];
                    $_SESSION['user_id'] = $adminId;
                    $_SESSION['role'] = 'admin';
                    log_activity($pdo, $adminId, 'admin', 'login_success', 'user', $adminId, null);
                    header('Location: /admin/overview.php');
                    exit;
                }
            }
        } catch (Throwable $e) {
            error_log('Admin login failed: ' . $e->getMessage());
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
    <title>Emvy Dorm — Admin Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --primary:      #16111C;
            --primary-dark: #C2185B;
            --bg:           #ffd1dc;
            --bg-alt:       #FAF8F9;
            --surface:      #ffffff;
            --text:         #1e293b;
            --text-muted:   #64748b;
            --border:       #e8e4e6;
            --radius:       12px;
            --shadow:       0 4px 24px rgba(0,0,0,.06);
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: linear-gradient(135deg, #fff6f8 0%, #ffe3ea 50%, #ffd1dc 100%);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
        }

        .login-brand {
            text-align: center;
            margin-bottom: 2rem;
        }
        .login-brand a {
            font-size: 1.5rem;
            font-weight: 900;
            letter-spacing: .04em;
            color: var(--primary-dark);
            text-decoration: none;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(194, 24, 91, 0.12);
            border-radius: 20px;
            padding: 2.5rem 2rem;
            box-shadow: 0 14px 40px rgba(61, 43, 58, .09);
        }

        .login-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .login-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 56px;
            height: 56px;
            background: rgba(255, 209, 220, 0.5);
            border-radius: 16px;
            margin-bottom: 1rem;
        }
        .login-icon svg {
            width: 28px;
            height: 28px;
            color: var(--primary-dark);
        }
        .login-header h1 {
            font-family: 'Fraunces', serif;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: .35rem;
        }
        .login-header p {
            font-size: .9rem;
            color: var(--text-muted);
        }

        .form-group {
            margin-bottom: 1.25rem;
        }
        .form-group label {
            display: block;
            font-size: .8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: var(--text-muted);
            margin-bottom: .4rem;
        }
        .form-group input {
            width: 100%;
            padding: .75rem 1rem;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-size: 1rem;
            font-family: inherit;
            color: var(--text);
            background: var(--surface);
            transition: border-color .2s, box-shadow .2s;
        }
        .form-group input:focus {
            outline: none;
            border-color: var(--primary-dark);
            box-shadow: 0 0 0 3px rgba(194, 24, 91, 0.1);
        }
        .form-group input::placeholder {
            color: var(--text-muted);
        }

        .login-btn {
            display: block;
            width: 100%;
            padding: .85rem;
            background: var(--primary);
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: background .2s;
            margin-top: .5rem;
        }
        .login-btn:hover {
            background: var(--primary-dark);
        }

        .login-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: 10px;
            padding: .75rem 1rem;
            font-size: .88rem;
            margin-bottom: 1.25rem;
            text-align: center;
        }

        .login-footer {
            text-align: center;
            margin-top: 1.5rem;
        }
        .login-footer a {
            color: var(--text-muted);
            font-size: .88rem;
            text-decoration: none;
            transition: color .15s;
        }
        .login-footer a:hover {
            color: var(--primary-dark);
        }
        .login-footer svg {
            width: 14px;
            height: 14px;
            vertical-align: -2px;
            margin-right: .25rem;
        }

        @media (max-width: 480px) {
            body { padding: 1rem; align-items: flex-start; }
            .login-card { padding: 1.75rem 1.25rem; }
            .login-brand { margin-bottom: 1.25rem; }
        }
    </style>
</head>
<body>

    <div class="login-container">
        <div class="login-brand">
            <a href="/index.php">EMVY</a>
        </div>

        <div class="login-card">
            <div class="login-header">
                <div class="login-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                </div>
                <h1>Admin Login</h1>
                <p>Sign in to manage Emvy Dorm</p>
            </div>

            <?php if ($error): ?>
                <div class="login-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                    <label for="login">Email or username</label>
                    <input type="text" id="login" name="login" placeholder="Email or admin"
                           value="<?= htmlspecialchars($login, ENT_QUOTES, 'UTF-8') ?>" required autofocus>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                </div>
                <button type="submit" class="login-btn">Sign In</button>
            </form>

            <div class="login-footer">
                <a href="/index.php">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>
                    </svg>
                    Back to Home
                </a>
            </div>
        </div>
    </div>

</body>
</html>
