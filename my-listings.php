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

  <?php if ($success): ?>
    <div class="card"><?= icon('pending') ?> Your listing was resubmitted for admin review.</div>
  <?php endif; ?>

  <?php foreach ($errors as $error): ?>
    <div class="card"><?= h($error) ?></div>
  <?php endforeach; ?>

  <?php if (!$rows): ?>
    <div class="card">You have not posted a room yet.</div>
  <?php endif; ?>

  <?php foreach ($rows as $row): ?>
    <?php
    $status = $row['listing_status'];
    $label = ucfirst($status);
    $badge = $badges[$status] ?? 'b-pending';
    ?>
    <article class="card listing">
      <h2><?= h($row['title']) ?></h2>
      <p><span class="badge <?= h($badge) ?>"><?= h($label) ?></span></p>
      <p><?= icon('pin') ?><?= h($row['address']) ?></p>
      <p><?= h($row['description']) ?></p>
      <p>PHP <?= h(number_format((float)$row['price_per_month'], 2)) ?>/month · <?= (int)$row['capacity'] ?> guests</p>

      <?php if ($status === 'declined'): ?>
        <p><?= icon('decline') ?>Reason: <?= h($row['decline_reason'] ?? '') ?></p>
        <a class="btn btn-soft" href="post-room.php?edit=<?= (int)$row['id'] ?>">Edit &amp; Resubmit</a>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
