<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_login();

$userId = (int)current_user()['id'];
$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('my-reservations database error: ' . $e->getMessage());
}

$errors = [];
$success = isset($_GET['ok']);

// One-time flash from reserve.php (errors reopen the modal on room.php, so
// this is mostly a fallback for anything that lands here).
$flash = $_SESSION['booking_flash'] ?? '';
$flashType = ($_SESSION['booking_flash_type'] ?? 'ok') === 'err' ? 'err' : 'ok';
unset($_SESSION['booking_flash'], $_SESSION['booking_flash_type']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } elseif (!$pdo) {
        $errors[] = 'Reservations are temporarily unavailable. Please try again later.';
    } else {
        $id = filter_var($_POST['reservation_id'] ?? 0, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        if (!$id) {
            $errors[] = 'Invalid reservation.';
        } else {
            try {
                // Own rows only; pending/approved only; and only before check-in.
                $stmt = $pdo->prepare(
                    "UPDATE reservations SET status = 'cancelled'
                     WHERE id = ? AND user_id = ?
                       AND status IN ('pending', 'approved')
                       AND check_in > CURDATE()"
                );
                $stmt->execute([$id, $userId]);
                if ($stmt->rowCount() === 0) {
                    $errors[] = 'That reservation can no longer be cancelled.';
                } else {
                    log_activity($pdo, $userId, 'user', 'booking_cancelled', 'reservation', (int)$id, null);
                    header('Location: my-reservations.php?ok=1');
                    exit;
                }
            } catch (Throwable $e) {
                error_log('cancel failed: ' . $e->getMessage());
                $errors[] = 'Could not cancel the reservation. Please try again.';
            }
        }
    }
}

$rows = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT rv.id, rv.check_in, rv.check_out, rv.beds, rv.status, rv.decline_reason,
                    r.title, r.address
             FROM reservations rv LEFT JOIN rooms r ON r.id = rv.room_id
             WHERE rv.user_id = ?
             ORDER BY rv.created_at DESC, rv.id DESC"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('my-reservations query failed: ' . $e->getMessage());
        $errors[] = 'Reservations are temporarily unavailable. Please try again later.';
    }
}

$badges = [
    'pending' => 'b-pending', 'approved' => 'b-approved', 'declined' => 'b-declined',
    'cancelled' => 'b-cancelled', 'checked_in' => 'b-checked_in', 'completed' => 'b-completed',
];
$pageTitle = 'My bookings';
$pageSubtitle = 'Track your bookings and their status.';
$activeNav = 'bookings';
require_once __DIR__ . '/includes/header.php';
?>

  <?php if ($flash !== '' && $flashType === 'ok'): ?>
    <div class="card flash-ok"><?= icon('approve') ?> <?= h($flash) ?></div>
  <?php elseif ($success): ?>
    <div class="card flash-ok"><?= icon('approve') ?> Booking cancelled.</div>
  <?php endif; ?>

  <?php if ($flash !== '' && $flashType === 'err'): ?>
    <div class="card flash-err"><?= h($flash) ?></div>
  <?php endif; ?>

  <?php foreach ($errors as $error): ?>
    <div class="card flash-err"><?= h($error) ?></div>
  <?php endforeach; ?>

  <?php if (!$rows): ?>
    <div class="card">You have no bookings yet.</div>
  <?php endif; ?>

  <?php $todayStr = (new DateTimeImmutable('today'))->format('Y-m-d'); ?>
  <?php foreach ($rows as $row): ?>
    <?php
    $status = $row['status'];
    $label = ucfirst(str_replace('_', ' ', $status));
    ?>
    <article class="card listing">
      <h2><?= h($row['title'] ?? 'Room') ?></h2>
      <p><?= icon('pin') ?><?= h($row['address'] ?? '') ?></p>
      <p><?= icon('checkin') ?><?= h($row['check_in']) ?> → <?= h($row['check_out']) ?>
         · <?= (int)$row['beds'] ?> bed(s)</p>
      <p><span class="badge <?= h($badges[$status] ?? 'b-pending') ?>"><?= h($label) ?></span></p>
      <?php if (!empty($row['decline_reason'])): ?>
        <p><?= icon('decline') ?>Reason: <?= h($row['decline_reason']) ?></p>
      <?php endif; ?>
      <?php if (in_array($status, ['pending', 'approved'], true) && $row['check_in'] > $todayStr): ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
          <button type="submit" class="btn btn-soft">Cancel</button>
        </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
