<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$userId = (int)current_user()['id'];
$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('reserve database error: ' . $e->getMessage());
}

$roomId = filter_var($_POST['room_id'] ?? $_GET['room_id'] ?? 0,
    FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$values = [
    'check_in'  => trim((string)($_POST['check_in'] ?? $_GET['check_in'] ?? '')),
    'check_out' => trim((string)($_POST['check_out'] ?? $_GET['check_out'] ?? '')),
    'beds'      => trim((string)($_POST['beds'] ?? $_GET['beds'] ?? '1')),
    'phone'     => trim((string)($_POST['phone'] ?? '')),
];
$error = '';
$success = isset($_GET['ok']);
// Session flash: the phone stays out of the URL, history, referrer headers and
// server logs, and it is removed after one display. Nothing is stored in the DB.
$smsSimulation = $_SESSION['sms_simulation'] ?? null;
unset($_SESSION['sms_simulation']);

$room = null;
if ($pdo && $roomId) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, capacity, status, owner_id FROM rooms
             WHERE id = ? AND listing_status = 'approved'"
        );
        $stmt->execute([$roomId]);
        $room = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('reserve room query failed: ' . $e->getMessage());
        $error = 'Could not load the room. Please try again later.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request security token. Please try again.';
    } elseif (!$roomId || !$room) {
        $error = 'Choose an approved room to reserve.';
    } elseif (!$pdo) {
        $error = 'The booking service is unavailable. Please try again later.';
    } else {
        $checkIn = DateTime::createFromFormat('!Y-m-d', $values['check_in']);
        $checkOut = DateTime::createFromFormat('!Y-m-d', $values['check_out']);
        $beds = filter_var($values['beds'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
        $phoneDigits = preg_replace('/\D/', '', $values['phone']);
        // The browser's `required` hint can be skipped with a direct POST,
        // so the same rule is enforced here before the booking is inserted.

        if ($values['phone'] === '' || strlen($values['phone']) > 20
            || !preg_match('/^[0-9+() .-]+$/', $values['phone']) || strlen($phoneDigits) < 10) {
            $error = 'Enter a valid phone number (at least 10 digits).';
        } elseif (!$checkIn || $checkIn->format('Y-m-d') !== $values['check_in']) {
            $error = 'Please enter a valid check-in date.';
        } elseif (!$checkOut || $checkOut->format('Y-m-d') !== $values['check_out']) {
            $error = 'Please enter a valid check-out date.';
        } elseif ($checkIn < new DateTime('today')) {
            $error = 'Check-in cannot be in the past.';
        } elseif ($checkOut <= $checkIn) {
            $error = 'Check-out must be after check-in.';
        } elseif (!$beds) {
            $error = 'Beds must be a whole number between 1 and 10.';
        } else {
            try {
                $pdo->beginTransaction();
                $lock = $pdo->prepare(
                    "SELECT capacity, status, owner_id, listing_status FROM rooms WHERE id = ? FOR UPDATE"
                );
                $lock->execute([$roomId]);
                $locked = $lock->fetch(PDO::FETCH_ASSOC);

                if (!$locked) {
                    throw new RuntimeException('That room no longer exists.');
                }
                if ($locked['listing_status'] !== 'approved') {
                    throw new RuntimeException('That room is not available for reservations.');
                }
                if ((int)$locked['owner_id'] === $userId) {
                    throw new RuntimeException('You cannot reserve your own listing.');
                }
                if ($locked['status'] === 'maintenance') {
                    throw new RuntimeException('That room is under maintenance.');
                }

                $overlap = $pdo->prepare(
                    "SELECT COALESCE(SUM(beds), 0) FROM reservations
                     WHERE room_id = ? AND status IN ('approved', 'pending')
                       AND check_in < ? AND check_out > ?"
                );
                $overlap->execute([$roomId, $values['check_out'], $values['check_in']]);
                $taken = (int)$overlap->fetchColumn();

                if ($taken + $beds > (int)$locked['capacity']) {
                    throw new RuntimeException('Not enough beds are free for those dates.');
                }

                $insert = $pdo->prepare(
                    "INSERT INTO reservations (user_id, room_id, check_in, check_out, beds, status)
                     VALUES (?, ?, ?, ?, ?, 'pending')"
                );
                $insert->execute([$userId, $roomId, $values['check_in'], $values['check_out'], $beds]);

                $pdo->commit();
                $_SESSION['sms_simulation'] = [
                    'phone'     => $values['phone'],
                    'room'      => $room['title'] ?? ('Room #' . $roomId),
                    'check_in'  => $values['check_in'],
                    'check_out' => $values['check_out'],
                ];
                header('Location: reserve.php?room_id=' . $roomId . '&ok=1');
                exit;
            } catch (RuntimeException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('reservation insert failed: ' . $e->getMessage());
                $error = 'Could not submit the reservation. Please try again.';
            }
        }
    }
}
$pageTitle = 'Reserve a room';
$pageSubtitle = 'Choose your dates and submit a booking request.';
$activeNav = 'reserve';
require_once __DIR__ . '/includes/header.php';
?>

  <?php if ($success): ?>
    <div class="card"><?= icon('pending') ?> Reservation submitted. An admin will review it shortly.</div>
  <?php endif; ?>

  <?php if ($success && $smsSimulation): ?>
    <div class="card sms-simulation">
      <h2><?= icon('reservations') ?> Simulated SMS</h2>
      <p><strong>To:</strong> <?= h($smsSimulation['phone']) ?></p>
      <p><strong>Message:</strong> "Emvy Dorm: your request for <?= h($smsSimulation['room']) ?>
        (<?= h($smsSimulation['check_in']) ?> to <?= h($smsSimulation['check_out']) ?>) is pending review.
        We will contact you at this number once it is decided."</p>
      <p class="sms-note">Simulation only — no real SMS was sent. This project is not connected to an SMS service.</p>
    </div>
  <?php endif; ?>

  <?php if ($error): ?><div class="card"><?= h($error) ?></div><?php endif; ?>

  <form class="card" method="post">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="room_id" value="<?= $roomId ?>">

    <?php if ($room): ?>
      <p><?= icon('rooms') ?><?= h($room['title']) ?></p>
    <?php endif; ?>

    <label class="field">Check in
      <input type="date" name="check_in" value="<?= h($values['check_in']) ?>" required>
    </label>
    <label class="field">Check out
      <input type="date" name="check_out" value="<?= h($values['check_out']) ?>" required>
    </label>
    <label class="field">Beds
      <input type="number" name="beds" min="1" max="10" value="<?= h($values['beds']) ?>" required>
    </label>
    <label class="field">Phone number (for booking updates)
      <input type="tel" name="phone" maxlength="20" autocomplete="tel"
             placeholder="09XX XXX XXXX" value="<?= h($values['phone']) ?>" required>
    </label>

    <button type="submit" class="btn btn-soft">Submit reservation</button>
  </form>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
