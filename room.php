<?php
$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    exit('Room not found.');
}

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('room database error: ' . $e->getMessage());
}

$room = null;
$photos = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.title, r.description, r.price_per_month, r.capacity, r.status, r.address,
                    COALESCE(NULLIF(u.full_name, ''), 'Dorm owner') AS owner_name
             FROM rooms r LEFT JOIN users u ON u.id = r.owner_id
             WHERE r.id = ? AND r.listing_status = 'approved'"
        );
        $stmt->execute([$id]);
        $room = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($room) {
            $photoStmt = $pdo->prepare(
                'SELECT file_path FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
            );
            $photoStmt->execute([$id]);
            $photos = $photoStmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (Throwable $e) {
        error_log('room query failed: ' . $e->getMessage());
    }
}
if (!$room) {
    http_response_code(404);
    exit('Room not found.');
}

$checkInRaw = trim((string)($_GET['check_in'] ?? ''));
$checkOutRaw = trim((string)($_GET['check_out'] ?? ''));
$dateError = '';
$freeBeds = null;
$checkIn = DateTime::createFromFormat('!Y-m-d', $checkInRaw);
$checkOut = DateTime::createFromFormat('!Y-m-d', $checkOutRaw);
if ($checkInRaw !== '' || $checkOutRaw !== '') {
    if (!$checkIn || $checkIn->format('Y-m-d') !== $checkInRaw
        || !$checkOut || $checkOut->format('Y-m-d') !== $checkOutRaw) {
        $dateError = 'Enter valid check-in and check-out dates.';
    } elseif ($checkIn < new DateTime('today')) {
        $dateError = 'Check-in cannot be in the past.';
    } elseif ($checkOut <= $checkIn) {
        $dateError = 'Check-out must be after check-in.';
    } elseif ($pdo) {
        $busy = $pdo->prepare(
            "SELECT COALESCE(SUM(beds), 0) FROM reservations
             WHERE room_id = ? AND status IN ('approved', 'pending')
               AND check_in < ? AND check_out > ?"
        );
        $busy->execute([$id, $checkOutRaw, $checkInRaw]);
        $freeBeds = max(0, (int)$room['capacity'] - (int)$busy->fetchColumn());
    }
}

$reserveUrl = 'reserve.php?room_id=' . $id;
if (!$dateError && $freeBeds !== null) {
    $reserveUrl .= '&check_in=' . urlencode($checkInRaw)
                . '&check_out=' . urlencode($checkOutRaw)
                . '&beds=1';
}
$pageTitle = $room['title'];
$pageSubtitle = 'Room details and availability for your dates.';
$activeNav = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

  <?php if ($photos): ?>
    <div class="photo-strip card">
      <?php foreach ($photos as $photo): ?>
        <img src="<?= h($photo) ?>" alt="<?= h($room['title']) ?>" loading="lazy">
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <article class="card">
    <p><?= icon('pin') ?><?= h($room['address']) ?></p>
    <p><?= icon('capacity') ?><?= (int)$room['capacity'] ?> guests</p>
    <p>PHP <?= h(number_format((float)$room['price_per_month'], 2)) ?>/month</p>
    <p><?= icon('users') ?>Owner: <?= h($room['owner_name']) ?></p>
    <p><?= h($room['description'] ?? '') ?></p>
  </article>

  <form class="card actions" method="get">
    <label class="field">Check in
      <input type="date" name="check_in" value="<?= h($checkInRaw) ?>" required>
    </label>
    <label class="field">Check out
      <input type="date" name="check_out" value="<?= h($checkOutRaw) ?>" required>
    </label>
    <button type="submit" class="btn btn-soft">Check beds</button>
  </form>

  <?php if ($dateError): ?>
    <div class="card"><?= h($dateError) ?></div>
  <?php elseif ($freeBeds !== null): ?>
    <div class="card"><?= icon('capacity') ?><?= $freeBeds ?> bed(s) free for those dates.</div>
  <?php endif; ?>

  <?php if ($freeBeds !== null && $freeBeds <= 0): ?>
    <div class="card">No beds are free for those dates.</div>
  <?php else: ?>
    <a class="btn btn-soft" href="<?= h($reserveUrl) ?>">Reserve</a>
  <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
