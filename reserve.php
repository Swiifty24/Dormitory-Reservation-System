<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';

// Booking submissions are POST-only. A GET just sends visitors back to browse.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: /rooms.php');
    exit;
}

function posted_value(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function parse_booking_date(string $value): ?DateTimeImmutable
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        return null;
    }
    return $date;
}

function booking_price_per_bed(array $room): float
{
    $capacity = max(1, (int)($room['capacity'] ?? 1));
    if (is_numeric($room['price_per_bed_month'] ?? null)) {
        return (float)$room['price_per_bed_month'];
    }
    if (is_numeric($room['price_per_bed'] ?? null)) {
        return (float)$room['price_per_bed'];
    }
    if (is_numeric($room['price_per_month'] ?? null)) {
        return ((float)$room['price_per_month']) / $capacity;
    }
    return 0.0;
}

function booking_error(string $message, int $step, int $roomId, array $old): void
{
    $_SESSION['booking_flash'] = $message;
    $_SESSION['booking_flash_type'] = 'err';
    $_SESSION['booking_old'] = $old;

    if ($roomId > 0) {
        $step = max(1, min(3, $step));
        header('Location: /room.php?id=' . $roomId . '&book=1&step=' . $step);
    } else {
        header('Location: /rooms.php');
    }
    exit;
}

$roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$roomId = $roomId === false || $roomId === null ? 0 : (int)$roomId;

// Not signed in: send them to login, then back to this room's booking modal.
if (!current_user()) {
    $target = $roomId > 0 ? '/room.php?id=' . $roomId . '&book=1&step=1' : '/rooms.php';
    header('Location: /login.php?redirect=' . urlencode($target));
    exit;
}
$userId = (int)current_user()['id'];

$values = [
    'check_in'  => trim(posted_value('check_in')),
    'check_out' => trim(posted_value('check_out')),
    'beds'      => trim(posted_value('beds')),
    'phone'     => trim(posted_value('phone')),
    'note'      => trim(posted_value('note')),
];
$old = [
    'check_in'  => $values['check_in'],
    'check_out' => $values['check_out'],
    'beds'      => $values['beds'],
    'phone'     => $values['phone'],
    'note'      => $values['note'],
];

$csrfToken = $_POST['csrf_token'] ?? null;
if (!is_string($csrfToken) || !csrf_verify($csrfToken)) {
    booking_error('Invalid request security token. Please try again.', 3, $roomId, $old);
}

if ($roomId <= 0) {
    booking_error('Choose a room to book.', 1, 0, $old);
}

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('reserve database error: ' . get_class($e) . ': ' . $e->getMessage());
}
if (!$pdo) {
    booking_error('The booking service is unavailable. Please try again later.', 3, $roomId, $old);
}

// ── Room must exist and be approved ──
$room = null;
try {
    $roomStmt = $pdo->prepare("SELECT * FROM rooms WHERE id = ? AND listing_status = 'approved'");
    $roomStmt->execute([$roomId]);
    $room = $roomStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
    error_log('reserve room query failed: ' . $e->getMessage());
    booking_error('Could not load the room. Please try again later.', 1, $roomId, $old);
}
if (!$room) {
    booking_error('That room is not available for booking.', 1, 0, $old);
}
if ((int)($room['owner_id'] ?? 0) === $userId) {
    booking_error('You cannot book your own listing.', 1, $roomId, $old);
}

// ── Dates ──
$today = new DateTimeImmutable('today');
$checkIn = parse_booking_date($values['check_in']);
$checkOut = parse_booking_date($values['check_out']);
if (!$checkIn || !$checkOut) {
    booking_error('Choose valid check-in and check-out dates.', 1, $roomId, $old);
}
if ($checkIn < $today) {
    booking_error('Check-in cannot be in the past.', 1, $roomId, $old);
}
if ($checkOut <= $checkIn) {
    booking_error('Check-out must be after check-in.', 1, $roomId, $old);
}
$nights = (int)$checkIn->diff($checkOut)->days;
if ($nights < 1 || $nights > 365) {
    booking_error('Stays are limited to 365 nights or fewer.', 1, $roomId, $old);
}

// ── Beds ──
$capacity = max(1, (int)($room['capacity'] ?? 1));
$beds = filter_var($values['beds'], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => $capacity],
]);
if ($beds === false || $beds === null) {
    booking_error('Beds must be between 1 and ' . $capacity . '.', 1, $roomId, $old);
}
$beds = (int)$beds;

// ── Phone ──
$phoneDigits = preg_replace('/[\s+\-]/', '', $values['phone']);
if ($values['phone'] === '' || mb_strlen($values['phone']) > 30
    || $phoneDigits === null || !preg_match('/^\d{7,15}$/', $phoneDigits)) {
    booking_error('Enter a phone number with 7 to 15 digits.', 2, $roomId, $old);
}

// ── Optional note ──
if (mb_strlen($values['note']) > 255) {
    booking_error('The note must be 255 characters or fewer.', 2, $roomId, $old);
}

// ── House rules ──
if (!isset($_POST['agree'])) {
    booking_error('Please agree to the house rules to confirm your booking.', 3, $roomId, $old);
}

// ── One active booking per user for the same room and overlapping dates ──
try {
    $userOverlap = $pdo->prepare(
        "SELECT id FROM reservations
         WHERE user_id = ? AND room_id = ?
           AND status IN ('approved', 'pending')
           AND check_in < ? AND check_out > ?
         LIMIT 1"
    );
    $userOverlap->execute([$userId, $roomId, $values['check_out'], $values['check_in']]);
    if ($userOverlap->fetch()) {
        booking_error('You already have a booking for this room that overlaps these dates.', 1, $roomId, $old);
    }
} catch (Throwable $e) {
    error_log('reserve existing booking check failed: ' . $e->getMessage());
    booking_error('Could not check your existing bookings. Please try again later.', 3, $roomId, $old);
}

// ── Confirm the booking atomically ──
try {
    $pdo->beginTransaction();

    $lock = $pdo->prepare('SELECT * FROM rooms WHERE id = ? FOR UPDATE');
    $lock->execute([$roomId]);
    $locked = $lock->fetch(PDO::FETCH_ASSOC);

    if (!$locked || ($locked['listing_status'] ?? '') !== 'approved') {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        booking_error('That room is not available for booking.', 1, 0, $old);
    }
    if ((int)($locked['owner_id'] ?? 0) === $userId) {
        throw new RuntimeException('You cannot book your own listing.');
    }

    $lockedCapacity = max(1, (int)($locked['capacity'] ?? 1));
    if ($beds > $lockedCapacity) {
        throw new RuntimeException('Beds must be between 1 and ' . $lockedCapacity . '.');
    }

    $busy = $pdo->prepare(
        "SELECT COALESCE(SUM(beds), 0) FROM reservations
         WHERE room_id = ? AND status = 'approved'
           AND check_in < ? AND check_out > ?"
    );
    $busy->execute([$roomId, $values['check_out'], $values['check_in']]);
    $taken = (int)$busy->fetchColumn();

    if ($taken + $beds > $lockedCapacity) {
        throw new RuntimeException('Not enough beds are free for those dates.');
    }

    // Re-check inside the room lock so a double submit cannot slip through.
    $userOverlapTx = $pdo->prepare(
        "SELECT id FROM reservations
         WHERE user_id = ? AND room_id = ?
           AND status IN ('approved', 'pending')
           AND check_in < ? AND check_out > ?
         LIMIT 1"
    );
    $userOverlapTx->execute([$userId, $roomId, $values['check_out'], $values['check_in']]);
    if ($userOverlapTx->fetch()) {
        throw new RuntimeException('You already have a booking for this room that overlaps these dates.');
    }

    // Recomputed on the server from the locked room row; any posted total is ignored.
    $pricePerBed = booking_price_per_bed($locked);
    $total = round($pricePerBed * $beds * $nights / 30, 2);

    $insert = $pdo->prepare(
        "INSERT INTO reservations
            (user_id, room_id, check_in, check_out, beds, status, guest_phone, note)
         VALUES (?, ?, ?, ?, ?, 'approved', ?, ?)"
    );
    $insert->execute([
        $userId,
        $roomId,
        $values['check_in'],
        $values['check_out'],
        $beds,
        $values['phone'],
        $values['note'] !== '' ? $values['note'] : null,
    ]);
    $reservationId = (int)$pdo->lastInsertId();

    $pdo->commit();

    log_activity(
        $pdo,
        $userId,
        'user',
        'booking_created',
        'reservation',
        $reservationId,
        'Room #' . $roomId . ' (' . $values['check_in'] . ' to ' . $values['check_out'] . ')'
    );

    $_SESSION['booking_flash'] = 'Booking confirmed for ' . $nights . ' night'
        . ($nights === 1 ? '' : 's') . '. Estimated total: PHP ' . number_format($total, 2) . '.';
    $_SESSION['booking_flash_type'] = 'ok';
    unset($_SESSION['booking_old']);
    header('Location: /my-reservations.php');
    exit;
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    booking_error($e->getMessage(), 1, $roomId, $old);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('booking insert failed: ' . $e->getMessage());
    booking_error('Could not confirm the booking. Please try again later.', 3, $roomId, $old);
}
