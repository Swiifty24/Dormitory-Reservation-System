<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Returns a posted field only when it is a plain string. */
function posted_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

$existingUser = current_user();
if ($existingUser) {
    header('Location: ' . ($existingUser['role'] === 'admin' ? '/admin/overview.php' : '/my-reservations.php'));
    exit;
}

// Only local paths are accepted as a post-registration destination.
$redirectInput = $_POST['redirect'] ?? $_GET['redirect'] ?? '';
$requestedRedirect = is_string($redirectInput) ? trim($redirectInput) : '';
if ($requestedRedirect === '' || $requestedRedirect[0] !== '/'
    || str_starts_with($requestedRedirect, '//')
    || str_contains($requestedRedirect, '\\')
    || preg_match('/[\r\n]/', $requestedRedirect)) {
    $requestedRedirect = '/profile.php';
}

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('Register database error: ' . get_class($e) . ': ' . $e->getMessage());
}

$values = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
    'terms'     => false,
];
$errors = [];
$activeStep = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $values['full_name'] = trim(posted_string('full_name'));
    $values['email'] = strtolower(trim(posted_string('email')));
    $values['phone'] = trim(posted_string('phone'));
    $values['terms'] = isset($_POST['terms']);
    $password = posted_string('password');
    $confirm = posted_string('confirm_password');

    // Every rule is re-checked here on the server; the HTML/JS hints are only
    // a convenience for the visitor.
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
        $errors['_form'] = 'Invalid request security token. Please try again.';
    }

    $emailLength = strlen($values['email']);
    if ($emailLength === 0 || $emailLength > 100
        || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (in_array($values['email'], ['admin@dorm.local', 'test@dorm.local'], true)) {
        $errors['email'] = 'That email address cannot be registered.';
    }

    if (strlen($password) < 8 || strlen($password) > 128) {
        $errors['password'] = 'Password must be between 8 and 128 characters.';
    } elseif ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (strlen($values['full_name']) < 2 || strlen($values['full_name']) > 80) {
        $errors['full_name'] = 'Full name must be between 2 and 80 characters.';
    }

    $phoneDigits = preg_replace('/[\s+\-]/', '', $values['phone']);
    if (strlen($values['phone']) > 20 || $phoneDigits === null
        || !preg_match('/^\d{7,15}$/', $phoneDigits)) {
        $errors['phone'] = 'Enter a phone number with 7 to 15 digits.';
    }

    if (!$values['terms']) {
        $errors['terms'] = 'You must agree to the terms and house rules.';
    }

    // Check uniqueness as soon as the email format is valid, so a duplicate is
    // reported on step 1 even when another field also needs attention.
    if (!isset($errors['_form'])
        && (!isset($errors['email']) || $errors['email'] === '')) {
        if (!$pdo) {
            $errors['create'] = 'Registration is temporarily unavailable. Please try again later.';
        } else {
            try {
                $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $check->execute([$values['email']]);
                if ($check->fetch()) {
                    $errors['email'] = 'An account with this email may already exist. Try signing in.';
                }
            } catch (Throwable $e) {
                error_log('Registration email check failed: ' . $e->getMessage());
                $errors['create'] = 'Could not create the account. Please try again later.';
            }
        }
    }

    if (!$errors) {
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
            $errors['create'] = 'Registration is temporarily unavailable. Please try again later.';
        } else {
            // Never accept a role from the request. 'user' is the normal value;
            // old schemas only allowed ENUM('student','admin'), so fall back there.
            $role = 'user';
            $roleType = $columnTypes['role'] ?? '';
            if (stripos($roleType, "'user'") === false
                && stripos($roleType, "'student'") !== false) {
                $role = 'student';
            }

            // Only insert columns that this installation of the users table has.
            $insertData = [
                'email'         => $values['email'],
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role'          => $role,
            ];
            if (isset($columns['full_name'])) {
                $insertData['full_name'] = $values['full_name'];
            }
            if (isset($columns['phone'])) {
                $insertData['phone'] = $values['phone'];
            }

            try {
                $sql = 'INSERT INTO users (' . implode(', ', array_keys($insertData)) . ')
                        VALUES (' . implode(', ', array_fill(0, count($insertData), '?')) . ')';
                $insert = $pdo->prepare($sql);
                $insert->execute(array_values($insertData));

                // Invalidate the old session id so it cannot be reused (session fixation).
                session_regenerate_id(true);
                $newUserId = (int)$pdo->lastInsertId();
                $_SESSION['user_id'] = $newUserId;
                $_SESSION['role'] = 'student';
                log_activity($pdo, $newUserId, 'user', 'register', 'user', $newUserId, $values['email']);
                $_SESSION['profile_flash'] = 'Welcome to EMVY! Your account has been created.';
                header('Location: ' . $requestedRedirect);
                exit;
            } catch (PDOException $e) {
                // The UNIQUE email constraint is the real guard against duplicates.
                if ((string)$e->getCode() === '23000') {
                    $errors['email'] = 'An account with this email may already exist. Try signing in.';
                } else {
                    error_log('Registration failed: ' . $e->getMessage());
                    $errors['create'] = 'Could not create the account. Please try again later.';
                }
            } catch (Throwable $e) {
                error_log('Registration failed: ' . $e->getMessage());
                $errors['create'] = 'Could not create the account. Please try again later.';
            }
        }
    }

    // Open the form at the step that contains the first error.
    if ($errors) {
        $stepOne = isset($errors['_form']) || isset($errors['email'])
            || isset($errors['password']) || isset($errors['confirm_password']);
        $stepTwo = isset($errors['full_name']) || isset($errors['phone']);
        if ($stepOne) {
            $activeStep = 1;
        } elseif ($stepTwo) {
            $activeStep = 2;
        } else {
            $activeStep = 3;
        }
    }
}

$passwordDescribedBy = 'password-rules password-strength'
    . (isset($errors['password']) ? ' password-error' : '');
$phoneDescribedBy = 'phone-hint' . (isset($errors['phone']) ? ' phone-error' : '');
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
<body class="login-page register-page">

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
                <p>Create your account in three steps</p>
            </div>

            <?php if (isset($errors['_form'])): ?>
                <div class="login-error" role="alert"><?= h($errors['_form']) ?></div>
            <?php endif; ?>

            <ol class="reg-steps" aria-label="Registration progress">
                <?php foreach ([1 => 'Account', 2 => 'Profile', 3 => 'Review'] as $step => $label): ?>
                    <li class="reg-step-item<?= $step === $activeStep ? ' is-active' : '' ?><?= $step < $activeStep ? ' is-complete' : '' ?>"
                        <?= $step === $activeStep ? 'aria-current="step"' : '' ?>>
                        <span class="reg-step-number" aria-hidden="true"><?= $step ?></span>
                        <span class="reg-step-label"><?= h($label) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <p class="reg-live" id="reg-live" role="status" aria-live="polite"></p>

            <form method="post" action="" id="registerForm" class="register-form"
                  data-initial-step="<?= (int)$activeStep ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="redirect" value="<?= h($requestedRedirect) ?>">

                <section class="reg-panel" data-step="1" aria-labelledby="reg-step-1-title">
                    <h2 class="reg-panel-title" id="reg-step-1-title">Account</h2>

                    <div class="form-group">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" autocomplete="email"
                               maxlength="100" placeholder="you@example.com"
                               value="<?= h($values['email']) ?>" required
                               <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
                        <?php if (isset($errors['email'])): ?>
                            <p class="field-error" id="email-error"><?= h($errors['email']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" autocomplete="new-password"
                               minlength="8" maxlength="128" placeholder="At least 8 characters" required
                               aria-describedby="<?= h($passwordDescribedBy) ?>">
                        <ul class="password-rules" id="password-rules">
                            <li>At least 8 characters (maximum 128).</li>
                            <li>Mix uppercase, lowercase, numbers and symbols for a stronger password.</li>
                        </ul>
                        <p class="password-hint" id="password-strength" aria-live="polite">Password strength will appear as you type.</p>
                        <?php if (isset($errors['password'])): ?>
                            <p class="field-error" id="password-error"><?= h($errors['password']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm password</label>
                        <input type="password" id="confirm_password" name="confirm_password"
                               autocomplete="new-password" minlength="8" maxlength="128"
                               placeholder="Repeat your password" required
                               <?= isset($errors['confirm_password']) ? 'aria-invalid="true" aria-describedby="confirm-password-error"' : '' ?>>
                        <?php if (isset($errors['confirm_password'])): ?>
                            <p class="field-error" id="confirm-password-error"><?= h($errors['confirm_password']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="reg-nav">
                        <button type="button" class="login-btn reg-next">Next</button>
                    </div>
                </section>

                <section class="reg-panel" data-step="2" aria-labelledby="reg-step-2-title">
                    <h2 class="reg-panel-title" id="reg-step-2-title">Profile</h2>

                    <div class="form-group">
                        <label for="full_name">Full name</label>
                        <input type="text" id="full_name" name="full_name" autocomplete="name"
                               minlength="2" maxlength="80" placeholder="Your full name"
                               value="<?= h($values['full_name']) ?>" required
                               <?= isset($errors['full_name']) ? 'aria-invalid="true" aria-describedby="full-name-error"' : '' ?>>
                        <?php if (isset($errors['full_name'])): ?>
                            <p class="field-error" id="full-name-error"><?= h($errors['full_name']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone number</label>
                        <input type="tel" id="phone" name="phone" autocomplete="tel" inputmode="tel"
                               maxlength="20" pattern="[0-9+\s-]{7,20}"
                               placeholder="e.g. +63 912 345 6789"
                               value="<?= h($values['phone']) ?>" required
                               aria-describedby="<?= h($phoneDescribedBy) ?>">
                        <p class="field-hint" id="phone-hint">7 to 15 digits. Spaces, + and - are allowed.</p>
                        <?php if (isset($errors['phone'])): ?>
                            <p class="field-error" id="phone-error"><?= h($errors['phone']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="reg-nav">
                        <button type="button" class="login-btn reg-back">Back</button>
                        <button type="button" class="login-btn reg-next">Next</button>
                    </div>
                </section>

                <section class="reg-panel" data-step="3" aria-labelledby="reg-step-3-title">
                    <h2 class="reg-panel-title" id="reg-step-3-title">Review</h2>

                    <dl class="reg-review">
                        <div>
                            <dt>Email</dt>
                            <dd id="review-email"><?= h($values['email'] !== '' ? $values['email'] : 'Not provided') ?></dd>
                        </div>
                        <div>
                            <dt>Full name</dt>
                            <dd id="review-full-name"><?= h($values['full_name'] !== '' ? $values['full_name'] : 'Not provided') ?></dd>
                        </div>
                        <div>
                            <dt>Phone</dt>
                            <dd id="review-phone"><?= h($values['phone'] !== '' ? $values['phone'] : 'Not provided') ?></dd>
                        </div>
                        <div>
                            <dt>Password</dt>
                            <dd>Hidden for security</dd>
                        </div>
                    </dl>
                    <p class="reg-review-note">Review your details before creating your account.</p>

                    <?php if (isset($errors['create'])): ?>
                        <div class="login-error" role="alert"><?= h($errors['create']) ?></div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="reg-checkbox" for="terms">
                            <input type="checkbox" id="terms" name="terms" value="1" required
                                   <?= $values['terms'] ? 'checked' : '' ?>
                                   <?= isset($errors['terms']) ? 'aria-invalid="true" aria-describedby="terms-error"' : '' ?>>
                            <span>I agree to the terms and house rules.</span>
                        </label>
                        <?php if (isset($errors['terms'])): ?>
                            <p class="field-error" id="terms-error"><?= h($errors['terms']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="reg-nav">
                        <button type="button" class="login-btn reg-back">Back</button>
                        <button type="submit" class="login-btn reg-submit">Create account</button>
                    </div>
                </section>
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

    <script>
    (function () {
        var form = document.getElementById('registerForm');
        if (!form) {
            return;
        }

        var panels = Array.prototype.slice.call(form.querySelectorAll('.reg-panel'));
        var indicators = Array.prototype.slice.call(document.querySelectorAll('.reg-step-item'));
        var live = document.getElementById('reg-live');
        var stepNames = ['Account', 'Profile', 'Review'];
        var current = parseInt(form.getAttribute('data-initial-step'), 10);

        if (!Number.isInteger(current) || current < 1 || current > panels.length) {
            current = 1;
        }

        form.classList.add('steps-ready');

        function panelFor(step) {
            return panels.find(function (panel) {
                return Number(panel.getAttribute('data-step')) === step;
            });
        }

        function focusFirst(step) {
            var panel = panelFor(step);
            if (!panel) {
                return;
            }
            var field = panel.querySelector('input:not([type="hidden"]), select, textarea, button');
            if (field) {
                field.focus();
            }
        }

        function showStep(step, announce, moveFocus) {
            current = step;
            panels.forEach(function (panel) {
                var active = Number(panel.getAttribute('data-step')) === step;
                panel.hidden = !active;
                panel.classList.toggle('is-active', active);
            });
            indicators.forEach(function (item, index) {
                var itemStep = index + 1;
                item.classList.toggle('is-active', itemStep === step);
                item.classList.toggle('is-complete', itemStep < step);
                if (itemStep === step) {
                    item.setAttribute('aria-current', 'step');
                } else {
                    item.removeAttribute('aria-current');
                }
            });
            if (announce && live) {
                live.textContent = 'Step ' + step + ' of ' + panels.length + ': ' + stepNames[step - 1];
            }
            if (step === 3) {
                updateReview();
            }
            if (moveFocus !== false) {
                focusFirst(step);
            }
        }

        function setMatchValidity() {
            var password = document.getElementById('password');
            var confirm = document.getElementById('confirm_password');
            if (!password || !confirm) {
                return true;
            }
            if (confirm.value !== '' && password.value !== confirm.value) {
                confirm.setCustomValidity('Passwords do not match.');
                return false;
            }
            confirm.setCustomValidity('');
            return true;
        }

        function validateStep(step) {
            var panel = panelFor(step);
            if (!panel) {
                return true;
            }
            if (step === 1) {
                setMatchValidity();
            }
            var fields = Array.prototype.slice.call(
                panel.querySelectorAll('input:not([type="hidden"]), select, textarea')
            );
            for (var i = 0; i < fields.length; i += 1) {
                if (!fields[i].reportValidity()) {
                    return false;
                }
            }
            if (step === 1 && !setMatchValidity()) {
                document.getElementById('confirm_password').reportValidity();
                return false;
            }
            return true;
        }

        var confirmField = document.getElementById('confirm_password');
        if (confirmField) {
            confirmField.addEventListener('input', function () {
                confirmField.setCustomValidity('');
            });
        }

        form.addEventListener('click', function (event) {
            var next = event.target.closest('.reg-next');
            if (next) {
                event.preventDefault();
                if (validateStep(current) && current < panels.length) {
                    showStep(current + 1, true, true);
                }
                return;
            }
            var back = event.target.closest('.reg-back');
            if (back) {
                event.preventDefault();
                if (current > 1) {
                    showStep(current - 1, true, true);
                }
            }
        });

        form.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' || current >= panels.length) {
                return;
            }
            if (!event.target.matches('input:not([type="checkbox"]), select, textarea')) {
                return;
            }
            event.preventDefault();
            var next = form.querySelector('.reg-panel.is-active .reg-next');
            if (next) {
                next.click();
            }
        });

        form.addEventListener('submit', function (event) {
            for (var step = 1; step <= panels.length; step += 1) {
                if (step !== current) {
                    showStep(step, false, false);
                }
                if (!validateStep(step)) {
                    showStep(step, true, false);
                    event.preventDefault();
                    return;
                }
            }
        });

        var password = document.getElementById('password');
        var strength = document.getElementById('password-strength');
        if (password && strength) {
            password.addEventListener('input', function () {
                var value = password.value;
                var score = 0;
                if (value.length >= 8) { score += 1; }
                if (value.length >= 12) { score += 1; }
                if (/[a-z]/.test(value) && /[A-Z]/.test(value)) { score += 1; }
                if (/\d/.test(value)) { score += 1; }
                if (/[^A-Za-z0-9]/.test(value)) { score += 1; }

                var label = '';
                var level = '';
                if (value.length > 0) {
                    if (score <= 1) {
                        label = 'Weak';
                        level = 'weak';
                    } else if (score === 2) {
                        label = 'Fair';
                        level = 'fair';
                    } else if (score === 3) {
                        label = 'Good';
                        level = 'good';
                    } else {
                        label = 'Strong';
                        level = 'strong';
                    }
                }
                strength.textContent = value.length
                    ? 'Password strength: ' + label + '.'
                    : 'Password strength will appear as you type.';
                if (level) {
                    strength.setAttribute('data-strength', level);
                } else {
                    strength.removeAttribute('data-strength');
                }
            });
        }

        var reviewMap = [
            ['email', 'review-email'],
            ['full_name', 'review-full-name'],
            ['phone', 'review-phone']
        ];

        function updateReview() {
            reviewMap.forEach(function (pair) {
                var field = document.getElementById(pair[0]);
                var target = document.getElementById(pair[1]);
                if (!field || !target) {
                    return;
                }
                var value = field.value.trim();
                target.textContent = value || 'Not provided';
            });
        }

        reviewMap.forEach(function (pair) {
            var field = document.getElementById(pair[0]);
            if (field) {
                field.addEventListener('input', updateReview);
            }
        });
        updateReview();

        showStep(current, false, false);
    })();
    </script>

</body>
</html>
