<?php
require_once __DIR__ . '/includes/auth.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$existingUser = current_user();
if ($existingUser) {
    header('Location: ' . ($existingUser['role'] === 'admin' ? '/admin/overview.php' : '/my-reservations.php'));
    exit;
}

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('Register database error: ' . get_class($e) . ': ' . $e->getMessage());
}

$values = ['full_name' => '', 'email' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $values['full_name'] = trim((string)($_POST['full_name'] ?? ''));
    $values['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    // Every rule is checked here on the server; the form hints are only a convenience.
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    }
    if (strlen($values['full_name']) < 2 || strlen($values['full_name']) > 100) {
        $errors[] = 'Full name must be between 2 and 100 characters.';
    }
    $emailLength = strlen($values['email']);
    if ($emailLength === 0 || $emailLength > 100 || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Enter a valid email address.';
    } elseif (in_array($values['email'], ['admin@dorm.local', 'test@dorm.local'], true)) {
        $errors[] = 'That email address cannot be registered.';
    }
    if (strlen($password) < 8 || strlen($password) > 128) {
        $errors[] = 'Password must be between 8 and 128 characters.';
    }
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password needs an uppercase letter, a lowercase letter and a number.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        if (!$pdo) {
            $errors[] = 'Registration is temporarily unavailable. Please try again later.';
        } else {
            // Works with schema.sql (no full_name) and migrate-admin.sql (with it).
            $columns = [];
            $columnTypes = [];
            try {
                foreach ($pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_ASSOC) as $column) {
                    $columns[$column['Field']] = true;
                    $columnTypes[$column['Field']] = (string)($column['Type'] ?? '');
                }
            } catch (Throwable $e) {
                error_log('Could not read users columns: ' . $e->getMessage());
            }

            if (!$columns) {
                $errors[] = 'Registration is temporarily unavailable. Please try again later.';
            } else {
                // The role is fixed here; it never comes from the form. Older tables
                // used ENUM('user','admin'), so fall back to 'user' in that case.
                $role = 'student';
                $roleType = $columnTypes['role'] ?? '';
                if (stripos($roleType, "'student'") === false
                    && stripos($roleType, "'user'") !== false) {
                    $role = 'user';
                }
                $insertData = [
                    'email'         => $values['email'],
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role'          => $role,
                ];
                if (isset($columns['full_name'])) {
                    $insertData['full_name'] = $values['full_name'];
                }

                try {
                    $sql = 'INSERT INTO users (' . implode(', ', array_keys($insertData)) . ')
                            VALUES (' . implode(', ', array_fill(0, count($insertData), '?')) . ')';
                    $insert = $pdo->prepare($sql);
                    $insert->execute(array_values($insertData));

                    // Invalidate the old session id so it cannot be reused (session fixation).
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$pdo->lastInsertId();
                    $_SESSION['role'] = 'student';
                    header('Location: /my-reservations.php');
                    exit;
                } catch (PDOException $e) {
                    // The UNIQUE email constraint is the real guard against duplicates.
                    if ((string)$e->getCode() === '23000') {
                        $errors[] = 'An account with that email already exists.';
                    } else {
                        error_log('Registration failed: ' . $e->getMessage());
                        $errors[] = 'Could not create the account. Please try again later.';
                    }
                } catch (Throwable $e) {
                    error_log('Registration failed: ' . $e->getMessage());
                    $errors[] = 'Could not create the account. Please try again later.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emvy Dorm — Create Account</title>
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
                        <path d="M20 21a8 8 0 0 0-16 0"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                </div>
                <h1>Welcome to EMVY</h1>
                <p>Create your account here</p>
            </div>

            <?php foreach ($errors as $error): ?>
                <div class="login-error"><?= h($error) ?></div>
            <?php endforeach; ?>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <div class="form-group">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" autocomplete="name"
                           maxlength="100" placeholder="Your full name"
                           value="<?= h($values['full_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" autocomplete="email"
                           maxlength="100" placeholder="you@example.com"
                           value="<?= h($values['email']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" autocomplete="new-password"
                           minlength="8" maxlength="128" placeholder="At least 8 characters" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm password</label>
                    <input type="password" id="confirm_password" name="confirm_password"
                           autocomplete="new-password" maxlength="128" placeholder="Repeat your password" required>
                </div>
                <button type="submit" class="login-btn">Create account</button>
            </form>

            <div class="login-footer">
                <p>Already have an account? <a href="/login.php">Login here</a></p>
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
