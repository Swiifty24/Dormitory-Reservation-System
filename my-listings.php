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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } elseif (!$pdo) {
        $errors[] = 'Listings are temporarily unavailable. Please try again later.';
    } else {
        $roomId = filter_var($_POST['room_id'] ?? 0, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        if (!$roomId) {
            $errors[] = 'Invalid listing.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE rooms SET listing_status = 'pending', decline_reason = NULL
                     WHERE id = ? AND owner_id = ? AND listing_status = 'declined'"
                );
                $stmt->execute([$roomId, $userId]);
                if ($stmt->rowCount() === 0) {
                    $errors[] = 'That listing is not available for resubmission.';
                } else {
                    header('Location: my-listings.php?ok=1');
                    exit;
                }
            } catch (Throwable $e) {
                error_log('resubmit failed: ' . $e->getMessage());
                $errors[] = 'Could not resubmit the listing. Please try again.';
            }
        }
    }
}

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
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="room_id" value="<?= (int)$row['id'] ?>">
          <button type="submit" class="btn btn-soft">Edit &amp; Resubmit</button>
        </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
