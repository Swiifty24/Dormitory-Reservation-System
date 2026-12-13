<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('my-listings database error: ' . $e->getMessage());
}

$userId = (int)current_user()['id'];
$errors = [];
$success = isset($_GET['ok']);

// One-time message from edit-room.php or delete-room.php.
$flash = $_SESSION['listing_flash'] ?? null;
unset($_SESSION['listing_flash']);
$flashMessage = is_array($flash) ? (string)($flash['message'] ?? '') : '';
$flashType = is_array($flash) && ($flash['type'] ?? '') === 'err' ? 'err' : 'ok';

$rows = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            'SELECT id, title, description, price_per_month, capacity, address, listing_status, decline_reason
             FROM rooms WHERE owner_id = ? ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('my-listings query failed: ' . $e->getMessage());
        $errors[] = 'Listings are temporarily unavailable. Please try again later.';
    }
}

$badges = [
    'pending'  => 'b-pending',
    'approved' => 'b-approved',
    'declined' => 'b-declined',
];
$pageTitle = 'My listings';
$pageSubtitle = 'Manage the rooms you have posted.';
$activeNav = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

  <div class="create-room-row listings-create-row">
    <a href="/post-room.php" class="create-room-btn"><?= icon('rooms') ?>Create a room</a>
  </div>

  <?php if ($flashMessage !== ''): ?>
    <div class="card <?= $flashType === 'err' ? 'flash-err' : 'flash-ok' ?>">
      <?= icon($flashType === 'err' ? 'decline' : 'approve') ?> <?= h($flashMessage) ?>
    </div>
  <?php elseif ($success): ?>
    <div class="card flash-ok"><?= icon('approve') ?> Your listing was submitted for admin review.</div>
  <?php endif; ?>

  <?php foreach ($errors as $error): ?>
    <div class="card flash-err"><?= h($error) ?></div>
  <?php endforeach; ?>

  <?php if (!$rows): ?>
    <div class="card">You have not posted a room yet.</div>
  <?php endif; ?>

  <?php foreach ($rows as $row): ?>
    <?php
    $roomId = (int)$row['id'];
    $status = $row['listing_status'];
    $label = ucfirst($status);
    $badge = $badges[$status] ?? 'b-pending';
    $dialogId = 'delete-room-' . $roomId;
    ?>
    <article class="card listing">
      <h2><?= h($row['title']) ?></h2>
      <p><span class="badge <?= h($badge) ?>"><?= h($label) ?></span></p>
      <p><?= icon('pin') ?><?= h($row['address']) ?></p>
      <p><?= h($row['description']) ?></p>
      <p class="listing-meta">PHP <?= h(number_format((float)$row['price_per_month'], 2)) ?>/month · <?= (int)$row['capacity'] ?> guests</p>

      <?php if ($status === 'declined'): ?>
        <p><?= icon('decline') ?>Reason: <?= h($row['decline_reason'] ?? '') ?></p>
      <?php endif; ?>

      <div class="listing-actions">
        <a class="btn btn-soft btn-sm" href="/room.php?id=<?= $roomId ?>">View</a>
        <a class="btn btn-soft btn-sm" href="/edit-room.php?id=<?= $roomId ?>">Edit</a>
        <a class="btn btn-soft btn-sm" href="/owner-bookings.php?room_id=<?= $roomId ?>">Bookings</a>
        <button type="button" class="btn btn-soft btn-sm" data-delete-open="<?= h($dialogId) ?>">Delete</button>
      </div>

      <dialog class="confirm-dialog" id="<?= h($dialogId) ?>" aria-labelledby="<?= h($dialogId) ?>-title">
        <form method="post" action="/delete-room.php">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="room_id" value="<?= $roomId ?>">
          <h2 id="<?= h($dialogId) ?>-title">Delete this listing?</h2>
          <p>“<?= h($row['title']) ?>” and its photos will be deleted. This cannot be undone.</p>
          <div class="dialog-actions">
            <button type="button" class="btn btn-soft" data-delete-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Delete listing</button>
          </div>
        </form>
      </dialog>
    </article>
  <?php endforeach; ?>

<script>
(function () {
  'use strict';

  document.querySelectorAll('[data-delete-open]').forEach(function (button) {
    button.addEventListener('click', function () {
      var dialog = document.getElementById(button.getAttribute('data-delete-open') || '');
      if (!dialog) return;
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      } else {
        dialog.setAttribute('open', '');
      }
    });
  });

  document.querySelectorAll('.confirm-dialog').forEach(function (dialog) {
    function close() {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    }
    dialog.querySelectorAll('[data-delete-close]').forEach(function (button) {
      button.addEventListener('click', close);
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) close(); // backdrop click
    });
  });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
