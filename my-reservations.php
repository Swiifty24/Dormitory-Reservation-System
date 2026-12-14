<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_once __DIR__ . '/includes/availability.php';
require_once __DIR__ . '/includes/price.php';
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

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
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
                // Own rows only; pending/approved only; and only before the move-in date.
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
                    r.id AS room_id, r.title, r.room_no, r.address, r.price_per_month, r.capacity,
                    (SELECT rp.file_path FROM room_photos rp WHERE rp.room_id = r.id
                     ORDER BY rp.sort_order, rp.id LIMIT 1) AS cover,
                    o.full_name AS owner_name, o.phone AS owner_phone
             FROM reservations rv
             LEFT JOIN rooms r ON r.id = rv.room_id
             LEFT JOIN users o ON o.id = r.owner_id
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
$hidePageTitleBand = true;
require_once __DIR__ . '/includes/header.php';
?>

  <div class="account-wrap">
  <div class="account-title">
    <h1><?= h($pageTitle) ?></h1>
    <?php if ($pageSubtitle !== ''): ?><p><?= h($pageSubtitle) ?></p><?php endif; ?>
  </div>
  <?php require_once __DIR__ . '/includes/account_nav.php'; ?>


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

  <?php $todayStr = (new DateTimeImmutable('today'))->format('Y-m-d'); ?>
  <?php
  $statusIcons = [
      'pending' => 'pending', 'approved' => 'approve', 'checked_in' => 'checkin',
      'completed' => 'approve', 'cancelled' => 'decline', 'declined' => 'decline',
  ];
  $bookingGroups = ['upcoming' => [], 'now' => [], 'past' => []];
  foreach ($rows as $bookingRow) {
      $bStatus = (string)($bookingRow['status'] ?? '');
      $bMoveIn = (string)($bookingRow['check_in'] ?? '');
      $bMoveOut = (string)($bookingRow['check_out'] ?? '');
      if (in_array($bStatus, ['approved', 'checked_in'], true) && $bMoveIn <= $todayStr && ($bMoveOut === '' || $bMoveOut > $todayStr)) {
          $bookingGroups['now'][] = $bookingRow;
      } elseif (in_array($bStatus, ['pending', 'approved'], true) && $bMoveIn > $todayStr) {
          $bookingGroups['upcoming'][] = $bookingRow;
      } else {
          $bookingGroups['past'][] = $bookingRow;
      }
  }
  $groupLabels = [
      'upcoming' => 'Upcoming',
      'now' => 'Staying now',
      'past' => 'Past & cancelled',
  ];
  $renderBookingCard = static function (array $row) use ($badges, $statusIcons, $todayStr): void {
      $bStatus = (string)($row['status'] ?? '');
      $bLabel = ucfirst(str_replace('_', ' ', $bStatus));
      $bIcon = $statusIcons[$bStatus] ?? 'pending';
      $bTitle = trim((string)($row['title'] ?? '')) !== ''
          ? trim((string)$row['title'])
          : 'Room ' . trim((string)($row['room_no'] ?? ($row['room_id'] ?? '')));
      $bAddress = trim((string)($row['address'] ?? ''));
      $bRoomId = (int)($row['room_id'] ?? 0);
      $bBeds = (int)($row['beds'] ?? 1);
      $bPricePerBed = room_price_per_bed($row, (int)($row['capacity'] ?? 0));
      $bDialogId = 'cancel-booking-' . (int)$row['id'];
      ?>
      <article class="card booking-card">
        <div class="room-card-media">
          <span class="room-card-placeholder" aria-hidden="true"><?= icon('rooms') ?></span>
          <?php if (!empty($row['cover'])): ?>
            <img src="<?= h((string)$row['cover']) ?>" alt="<?= h($bTitle) ?>" width="800" height="600"
                 loading="lazy" onerror="this.hidden=true">
          <?php endif; ?>
        </div>
        <div class="booking-card-body">
          <h3><?php if ($bRoomId > 0): ?><a href="/room.php?id=<?= $bRoomId ?>"><?= h($bTitle) ?></a><?php else: ?><?= h($bTitle) ?><?php endif; ?></h3>
          <p class="booking-address"><?= icon('pin') ?><?php if ($bAddress !== ''): ?><span><?= h($bAddress) ?></span><?php else: ?><span class="muted">Address not set</span><?php endif; ?></p>
          <p class="booking-movein"><?= icon('checkin') ?>Move-in <?= h(format_stay_date((string)($row['check_in'] ?? ''))) ?>
             <?php if (!empty($row['check_out'])): ?>- moved out <?= h(format_stay_date((string)$row['check_out'])) ?><?php else: ?>- open-ended<?php endif; ?></p>
          <p class="booking-beds"><?= icon('bed') ?><span><?= $bBeds ?> <?= $bBeds === 1 ? 'bed' : 'beds' ?></span></p>
          <p class="room-card-price">
            <strong><?= h(format_room_price($bPricePerBed)) ?></strong>
            <?php if ($bPricePerBed !== null): ?><span class="room-card-price-unit">/ bed / month</span><?php endif; ?>
          </p>
          <p><span class="badge booking-status-badge <?= h($badges[$bStatus] ?? 'b-pending') ?>"><?= icon($bIcon) ?><span><?= h($bLabel) ?></span></span></p>
          <?php if (!empty($row['decline_reason'])): ?>
            <p class="booking-decline"><?= icon('decline') ?>Reason: <?= h($row['decline_reason']) ?></p>
          <?php endif; ?>
          <?php if (in_array($bStatus, ['approved', 'checked_in'], true) && (string)($row['check_in'] ?? '') <= $todayStr): ?>
            <p class="owner-contact">
              To end your stay, tell the owner
              <?php if (trim((string)($row['owner_name'] ?? '')) !== ''): ?> <strong><?= h(trim((string)$row['owner_name'])) ?></strong><?php endif; ?>
              <?php if (trim((string)($row['owner_phone'] ?? '')) !== ''): ?> (<?= h(trim((string)$row['owner_phone'])) ?>)<?php endif; ?>.
            </p>
          <?php endif; ?>
          <?php if (in_array($bStatus, ['pending', 'approved'], true) && (string)($row['check_in'] ?? '') > $todayStr): ?>
            <button type="button" class="btn btn-soft booking-cancel-btn" data-cancel-open="<?= h($bDialogId) ?>">Cancel booking</button>
            <dialog class="confirm-dialog" id="<?= h($bDialogId) ?>" aria-labelledby="<?= h($bDialogId) ?>-title">
              <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                <h2 id="<?= h($bDialogId) ?>-title">Cancel this booking?</h2>
                <p>Cancel your booking for &ldquo;<?= h($bTitle) ?>&rdquo; starting <?= h(format_stay_date((string)($row['check_in'] ?? ''))) ?>? This cannot be undone.</p>
                <div class="dialog-actions">
                  <button type="button" class="btn btn-soft" data-cancel-close>Keep booking</button>
                  <button type="submit" class="btn btn-primary">Yes, cancel booking</button>
                </div>
              </form>
            </dialog>
          <?php endif; ?>
        </div>
      </article>
      <?php
  };
  ?>

  <?php if (!$rows): ?>
    <div class="bookings-empty">
      <span class="rooms-empty-icon"><?= icon('calendar') ?></span>
      <h2>No bookings yet</h2>
      <p>When you book a room, it will show up here.</p>
      <a class="btn btn-primary" href="/rooms.php">Browse rooms</a>
    </div>
  <?php else: ?>
    <?php foreach ($bookingGroups as $groupKey => $groupRows): ?>
      <?php if ($groupRows): ?>
        <section class="bookings-group" aria-label="<?= h($groupLabels[$groupKey]) ?>">
          <h2><?= h($groupLabels[$groupKey]) ?> <span class="bookings-group-count">(<?= count($groupRows) ?>)</span></h2>
          <div class="bookings-grid">
            <?php foreach ($groupRows as $row): ?>
              <?php $renderBookingCard($row); ?>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endif; ?>

<script>
(function () {
  'use strict';

  document.querySelectorAll('[data-cancel-open]').forEach(function (button) {
    button.addEventListener('click', function () {
      var dialog = document.getElementById(button.getAttribute('data-cancel-open') || '');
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
    dialog.querySelectorAll('[data-cancel-close], [data-delete-close]').forEach(function (button) {
      button.addEventListener('click', close);
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) close(); // backdrop click
    });
  });
})();
</script>

  </div><!-- /.account-wrap -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
