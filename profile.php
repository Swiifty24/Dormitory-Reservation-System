<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_login();

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$userId = (int)current_user()['id'];
$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $dbError) {
    error_log('Profile database error: ' . get_class($dbError) . ': ' . $dbError->getMessage());
}

$flash = $_SESSION['profile_flash'] ?? '';
unset($_SESSION['profile_flash']);
$errors = [];        // form-level errors (shown at the top)
$fieldErrors = [];   // field name => message (shown next to the field)
$activeTab = 'profile';
$formName = '';
$formEmail = '';
$formPhone = '';

// SELECT * keeps this page working with both versions of the users table:
// the original schema and migrate-admin.sql (which adds full_name and phone).
$profile = [
    'full_name' => '', 'email' => '', 'phone' => '', 'role' => 'student',
    'created_at' => '', 'password_hash' => '', 'has_full_name' => false, 'has_phone' => false,
];
if ($pdo) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $profile['email']         = (string)($row['email'] ?? '');
            $profile['role']          = (string)($row['role'] ?? 'student');
            $profile['created_at']    = (string)($row['created_at'] ?? '');
            $profile['password_hash'] = (string)($row['password_hash'] ?? '');
            $profile['has_full_name'] = array_key_exists('full_name', $row);
            $profile['has_phone']     = array_key_exists('phone', $row);
            $profile['full_name']     = $profile['has_full_name'] ? (string)$row['full_name'] : '';
            $profile['phone']         = $profile['has_phone'] ? (string)($row['phone'] ?? '') : '';
        }
    } catch (Throwable $dbError) {
        error_log('Profile lookup failed: ' . $dbError->getMessage());
    }
}

// Form values normally come from the saved profile; a failed POST keeps
// what the user typed (passwords are never refilled).
$formName = $profile['full_name'];
$formEmail = $profile['email'];
$formPhone = $profile['phone'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } elseif (!$pdo || $profile['email'] === '') {
        $errors[] = 'Account settings are temporarily unavailable. Please try again later.';
    } elseif (($_POST['form'] ?? '') === 'profile') {
        $activeTab = 'profile';
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $formName = $name;
        $formEmail = $email;
        $formPhone = $phone;

        // Server-side rules; the form hints are only a convenience.
        if ($profile['has_full_name'] && (strlen($name) < 2 || strlen($name) > 100)) {
            $fieldErrors['full_name'] = 'Full name must be between 2 and 100 characters.';
        }
        if (strlen($email) === 0 || strlen($email) > 100
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $fieldErrors['email'] = 'Enter a valid email address.';
        } elseif (in_array($email, ['admin@dorm.local', 'test@dorm.local'], true)) {
            $fieldErrors['email'] = 'That email address cannot be used.';
        }
        if ($profile['has_phone'] && $phone !== ''
            && !preg_match('/^[0-9+() .-]{1,20}$/', $phone)) {
            $fieldErrors['phone'] = 'Phone number may only contain digits, spaces and +() . - (max 20).';
        }

        // Changing the email address requires the current password.
        $emailChanged = $email !== strtolower($profile['email']);
        $postedCurrent = (string)($_POST['current_password'] ?? '');
        if ($emailChanged && !password_verify($postedCurrent, $profile['password_hash'])) {
            $fieldErrors['current_password'] = 'Enter your current password to change your email address.';
        }

        if (!$errors && !$fieldErrors) {
            // Keys come from this fixed list, never from user input.
            $updates = ['email' => $email];
            if ($profile['has_full_name']) {
                $updates['full_name'] = $name;
            }
            if ($profile['has_phone']) {
                $updates['phone'] = $phone;
            }
            $set = [];
            $params = [];
            foreach ($updates as $column => $value) {
                $set[] = $column . ' = ?';
                $params[] = $value;
            }
            $params[] = $userId;

            try {
                $update = $pdo->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?');
                $update->execute($params);
                log_activity(
                    $pdo,
                    $userId,
                    'user',
                    'profile_updated',
                    'user',
                    $userId,
                    $emailChanged ? 'Email address changed' : 'Profile details updated'
                );
                $_SESSION['profile_flash'] = 'Profile updated.';
                header('Location: /profile.php#profile');
                exit;
            } catch (PDOException $dbError) {
                $duplicate = (string)$dbError->getCode() === '23000';
                if ($duplicate) {
                    $fieldErrors['email'] = 'An account with that email already exists.';
                } else {
                    $errors[] = 'Could not save your profile. Please try again later.';
                    error_log('Profile update failed: ' . $dbError->getMessage());
                }
            } catch (Throwable $dbError) {
                error_log('Profile update failed: ' . $dbError->getMessage());
                $errors[] = 'Could not save your profile. Please try again later.';
            }
        }
    } elseif (($_POST['form'] ?? '') === 'password') {
        $activeTab = 'password';
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!password_verify($current, $profile['password_hash'])) {
            $fieldErrors['current_password'] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8 || strlen($new) > 128) {
            $fieldErrors['new_password'] = 'New password must be between 8 and 128 characters.';
        }
        if (!preg_match('/[a-z]/', $new) || !preg_match('/[A-Z]/', $new)
            || !preg_match('/[0-9]/', $new)) {
            $fieldErrors['new_password'] = 'New password needs an uppercase letter, a lowercase letter and a number.';
        }
        if ($new !== $confirm) {
            $fieldErrors['confirm_password'] = 'Passwords do not match.';
        }
        if ($new !== '' && password_verify($new, $profile['password_hash'])) {
            $fieldErrors['new_password'] = 'Choose a password you have not used before.';
        }

        if (!$errors && !$fieldErrors) {
            try {
                $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $update->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
                session_regenerate_id(true);
                log_activity($pdo, $userId, 'user', 'password_changed', 'user', $userId, null);
                $_SESSION['profile_flash'] = 'Password changed.';
                header('Location: /profile.php#password');
                exit;
            } catch (Throwable $dbError) {
                error_log('Password change failed: ' . $dbError->getMessage());
                $errors[] = 'Could not change your password. Please try again later.';
            }
        }
    } else {
        $errors[] = 'Invalid form submitted.';
    }
}

$pageTitle = 'Profile & settings';
$pageSubtitle = 'Update your details and keep your password secure.';
$activeNav = 'account';
$hidePageTitleBand = true;
require_once __DIR__ . '/includes/header.php';
?>

<section class="account-wrap profile-page">
  <div class="account-title">
    <h1><?= h($pageTitle) ?></h1>
    <?php if ($pageSubtitle !== ''): ?><p><?= h($pageSubtitle) ?></p><?php endif; ?>
  </div>
  <?php require_once __DIR__ . '/includes/account_nav.php'; ?>
  <?php if ($flash !== ''): ?>
    <div class="form-message ok" role="status"><?= icon('approve') ?> <?= e($flash) ?></div>
  <?php endif; ?>
  <?php foreach ($errors as $error): ?>
    <div class="form-message err" role="alert"><?= e($error) ?></div>
  <?php endforeach; ?>

  <div class="card profile-summary">
    <span class="profile-avatar"><?= icon('users', 'ic-lg') ?></span>
    <div>
      <h2><?= e($profile['full_name'] !== '' ? $profile['full_name'] : $profile['email']) ?></h2>
      <p><?= e($profile['email']) ?></p>
      <p>
        <span class="badge b-approved"><?= e(ucfirst($profile['role'])) ?></span>
        <?php if ($profile['created_at'] !== '' && ($joined = strtotime($profile['created_at']))): ?>
          <span class="profile-note">Member since <?= e(date('M Y', $joined)) ?></span>
        <?php endif; ?>
      </p>
    </div>
  </div>



  <div class="room-tabs profile-tabs" data-tabs data-default-tab="<?= e($activeTab) ?>" data-hash-alias="settings:profile">
    <div class="room-tablist" role="tablist" aria-label="Profile and settings">
      <button type="button" class="room-tab" role="tab" id="tab-profile"
              aria-controls="panel-profile" aria-selected="<?= $activeTab === 'profile' ? 'true' : 'false' ?>"
              tabindex="<?= $activeTab === 'profile' ? '0' : '-1' ?>"
              data-tab="profile"><?= icon('users') ?><span>Profile</span></button>
      <button type="button" class="room-tab" role="tab" id="tab-password"
              aria-controls="panel-password" aria-selected="<?= $activeTab === 'password' ? 'true' : 'false' ?>"
              tabindex="<?= $activeTab === 'password' ? '0' : '-1' ?>"
              data-tab="password"><?= icon('lock') ?><span>Password &amp; security</span></button>
    </div>

    <section class="room-tabpanel" role="tabpanel" id="panel-profile"
             aria-labelledby="tab-profile" data-tabpanel="profile" tabindex="0">
      <div class="card profile-card">
        <h2>Profile</h2>
        <form method="post" class="profile-form">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="form" value="profile">
          <?php if ($profile['has_full_name']): ?>
            <div class="field">
              <label for="profile-full-name">Full name</label>
              <input type="text" id="profile-full-name" name="full_name" maxlength="100" autocomplete="name"
                     value="<?= e($formName) ?>" required<?= !empty($fieldErrors['full_name']) ? ' aria-invalid="true" aria-describedby="err-full-name"' : '' ?>>
              <?php if (!empty($fieldErrors['full_name'])): ?>
                <p class="field-error" id="err-full-name" role="alert"><?= e($fieldErrors['full_name']) ?></p>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <div class="field">
            <label for="profile-email">Email address</label>
            <input type="email" id="profile-email" name="email" maxlength="100" autocomplete="email"
                   value="<?= e($formEmail) ?>" required<?= !empty($fieldErrors['email']) ? ' aria-invalid="true" aria-describedby="err-email"' : '' ?>>
            <?php if (!empty($fieldErrors['email'])): ?>
              <p class="field-error" id="err-email" role="alert"><?= e($fieldErrors['email']) ?></p>
            <?php endif; ?>
          </div>
          <?php if ($profile['has_phone']): ?>
            <div class="field">
              <label for="profile-phone">Phone number (optional)</label>
              <input type="tel" id="profile-phone" name="phone" maxlength="20" autocomplete="tel"
                     value="<?= e($formPhone) ?>"<?= !empty($fieldErrors['phone']) ? ' aria-invalid="true" aria-describedby="err-phone"' : '' ?>>
              <?php if (!empty($fieldErrors['phone'])): ?>
                <p class="field-error" id="err-phone" role="alert"><?= e($fieldErrors['phone']) ?></p>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <div class="field">
            <label for="profile-current-password">Current password</label>
            <div class="pw-field">
              <input type="password" id="profile-current-password" name="current_password" autocomplete="current-password"
                    <?= !empty($fieldErrors['current_password']) && $activeTab === 'profile' ? ' aria-invalid="true" aria-describedby="err-profile-current-password"' : '' ?>>
              <button type="button" class="pw-toggle" data-pw-toggle="profile-current-password" aria-pressed="false" aria-controls="profile-current-password">Show password</button>
            </div>
            <p class="field-hint">Required only when you change your email address.</p>
            <?php if (!empty($fieldErrors['current_password']) && $activeTab === 'profile'): ?>
              <p class="field-error" id="err-profile-current-password" role="alert"><?= e($fieldErrors['current_password']) ?></p>
            <?php endif; ?>
          </div>
          <button type="submit" class="btn btn-primary profile-save">Save changes</button>
        </form>
      </div>
    </section>

    <section class="room-tabpanel" role="tabpanel" id="panel-password"
             aria-labelledby="tab-password" data-tabpanel="password" tabindex="0">
      <div class="card profile-card">
        <h2>Password &amp; security</h2>
        <form method="post" class="profile-form">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="form" value="password">
          <div class="field">
            <label for="pw-current">Current password</label>
            <div class="pw-field">
              <input type="password" id="pw-current" name="current_password" autocomplete="current-password" required
                    <?= !empty($fieldErrors['current_password']) && $activeTab === 'password' ? ' aria-invalid="true" aria-describedby="err-pw-current"' : '' ?>>
              <button type="button" class="pw-toggle" data-pw-toggle="pw-current" aria-pressed="false" aria-controls="pw-current">Show password</button>
            </div>
            <?php if (!empty($fieldErrors['current_password']) && $activeTab === 'password'): ?>
              <p class="field-error" id="err-pw-current" role="alert"><?= e($fieldErrors['current_password']) ?></p>
            <?php endif; ?>
          </div>
          <div class="field">
            <label for="pw-new">New password</label>
            <div class="pw-field">
              <input type="password" id="pw-new" name="new_password" minlength="8" maxlength="128"
                     autocomplete="new-password" required aria-describedby="pw-rules<?= !empty($fieldErrors['new_password']) ? ' err-pw-new' : '' ?>"
                    <?= !empty($fieldErrors['new_password']) ? ' aria-invalid="true"' : '' ?>>
              <button type="button" class="pw-toggle" data-pw-toggle="pw-new" aria-pressed="false" aria-controls="pw-new">Show password</button>
            </div>
            <p class="field-hint" id="pw-rules">Use 8 to 128 characters with an uppercase letter, a lowercase letter and a number, and choose a password you have not used before.</p>
            <?php if (!empty($fieldErrors['new_password'])): ?>
              <p class="field-error" id="err-pw-new" role="alert"><?= e($fieldErrors['new_password']) ?></p>
            <?php endif; ?>
          </div>
          <div class="field">
            <label for="pw-confirm">Confirm new password</label>
            <div class="pw-field">
              <input type="password" id="pw-confirm" name="confirm_password" minlength="8" maxlength="128"
                     autocomplete="new-password" required<?= !empty($fieldErrors['confirm_password']) ? ' aria-invalid="true" aria-describedby="err-pw-confirm"' : '' ?>>
              <button type="button" class="pw-toggle" data-pw-toggle="pw-confirm" aria-pressed="false" aria-controls="pw-confirm">Show password</button>
            </div>
            <?php if (!empty($fieldErrors['confirm_password'])): ?>
              <p class="field-error" id="err-pw-confirm" role="alert"><?= e($fieldErrors['confirm_password']) ?></p>
            <?php endif; ?>
          </div>
          <button type="submit" class="btn btn-primary profile-save">Change password</button>
        </form>
      </div>
    </section>
  </div>
</section>

<script src="/tabs.js"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
