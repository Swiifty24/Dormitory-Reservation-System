<?php
require_once __DIR__ . '/includes/auth.php';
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
$errors = [];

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } elseif (!$pdo || $profile['email'] === '') {
        $errors[] = 'Account settings are temporarily unavailable. Please try again later.';
    } elseif (($_POST['form'] ?? '') === 'profile') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));

        // Server-side rules; the form hints are only a convenience.
        if ($profile['has_full_name'] && (strlen($name) < 2 || strlen($name) > 100)) {
            $errors[] = 'Full name must be between 2 and 100 characters.';
        }
        if (strlen($email) === 0 || strlen($email) > 100
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Enter a valid email address.';
        } elseif (in_array($email, ['admin@dorm.local', 'test@dorm.local'], true)) {
            $errors[] = 'That email address cannot be used.';
        }
        if ($profile['has_phone'] && $phone !== ''
            && !preg_match('/^[0-9+() .-]{1,20}$/', $phone)) {
            $errors[] = 'Phone number may only contain digits, spaces and +() . - (max 20).';
        }

        if (!$errors) {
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
                $_SESSION['profile_flash'] = 'Profile updated.';
                header('Location: /profile.php');
                exit;
            } catch (PDOException $dbError) {
                $duplicate = (string)$dbError->getCode() === '23000';
                $errors[] = $duplicate
                    ? 'An account with that email already exists.'
                    : 'Could not save your profile. Please try again later.';
                if (!$duplicate) {
                    error_log('Profile update failed: ' . $dbError->getMessage());
                }
            } catch (Throwable $dbError) {
                error_log('Profile update failed: ' . $dbError->getMessage());
                $errors[] = 'Could not save your profile. Please try again later.';
            }
        }
    } elseif (($_POST['form'] ?? '') === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!password_verify($current, $profile['password_hash'])) {
            $errors[] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8 || strlen($new) > 128) {
            $errors[] = 'New password must be between 8 and 128 characters.';
        }
        if (!preg_match('/[a-z]/', $new) || !preg_match('/[A-Z]/', $new)
            || !preg_match('/[0-9]/', $new)) {
            $errors[] = 'New password needs an uppercase letter, a lowercase letter and a number.';
        }
        if ($new !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
        if ($new !== '' && password_verify($new, $profile['password_hash'])) {
            $errors[] = 'Choose a password you have not used before.';
        }

        if (!$errors) {
            try {
                $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $update->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
                session_regenerate_id(true);
                $_SESSION['profile_flash'] = 'Password changed.';
                header('Location: /profile.php');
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

$pageTitle = 'My Profile';
$pageSubtitle = 'Manage your account details and password.';
$activeNav = 'account';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container profile-page">
  <div class="create-room-row">
    <a href="/post-room.php" class="create-room-btn"><?= icon('rooms') ?>Create a room</a>
  </div>

  <?php if ($flash !== ''): ?>
    <div class="form-message ok"><?= e($flash) ?></div>
  <?php endif; ?>
  <?php foreach ($errors as $error): ?>
    <div class="form-message err"><?= e($error) ?></div>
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

  <div class="profile-grid">
    <div class="card" id="settings">
      <h2>Account settings</h2>

      <h3>Edit profile</h3>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="form" value="profile">
        <?php if ($profile['has_full_name']): ?>
          <label class="field">Full name
            <input type="text" name="full_name" maxlength="100" autocomplete="name"
                   value="<?= e($profile['full_name']) ?>" required>
          </label>
        <?php endif; ?>
        <label class="field">Email address
          <input type="email" name="email" maxlength="100" autocomplete="email"
                 value="<?= e($profile['email']) ?>" required>
        </label>
        <?php if ($profile['has_phone']): ?>
          <label class="field">Phone number (optional)
            <input type="tel" name="phone" maxlength="20" autocomplete="tel"
                   value="<?= e($profile['phone']) ?>">
          </label>
        <?php endif; ?>
        <button type="submit" class="btn btn-soft">Save changes</button>
      </form>

      <hr class="profile-divider">

      <h3>Change password</h3>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="form" value="password">
        <label class="field">Current password
          <input type="password" name="current_password" autocomplete="current-password" required>
        </label>
        <label class="field">New password
          <input type="password" name="new_password" minlength="8" maxlength="128"
                 autocomplete="new-password" required>
        </label>
        <label class="field">Confirm new password
          <input type="password" name="confirm_password" minlength="8" maxlength="128"
                 autocomplete="new-password" required>
        </label>
        <button type="submit" class="btn btn-soft">Change password</button>
      </form>
    </div>

    <aside class="card profile-links">
      <h2>Your account</h2>
      <a href="/my-reservations.php"><?= icon('reservations') ?>My Reservations</a>
      <a href="/my-listings.php"><?= icon('rooms') ?>My Listings</a>
      <?php if ($user['role'] === 'admin'): ?>
        <a href="/admin/overview.php"><?= icon('overview') ?>Admin</a>
      <?php endif; ?>
      <p class="profile-note">Need a new booking? <a href="/reserve.php">Reserve a room</a>.</p>
    </aside>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
