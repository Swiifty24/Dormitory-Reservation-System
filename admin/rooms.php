<?php
$title = 'Admin — Rooms';
$active = 'rooms';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    require_once __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin rooms database error: ' . $e->getMessage());
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$flashMessage = $_SESSION['flash_msg'] ?? null;
$flashError   = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);

$allowedStatuses = ['available', 'full', 'maintenance'];
$badgeClasses = [
    'available'   => 'b-available',
    'full'        => 'b-full',
    'maintenance' => 'b-maintenance',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_err'] = 'Invalid request security token.';
        header('Location: /admin/rooms.php');
        exit;
    }

    $action   = (string)($_POST['action'] ?? '');
    $roomId   = (int)($_POST['room_id'] ?? 0);
    $roomNo   = strtoupper(trim((string)($_POST['room_no'] ?? '')));
    $capacity = (int)($_POST['capacity'] ?? 0);
    $status   = (string)($_POST['status'] ?? 'available');

    try {
        if ($action === 'add') {
            if ($roomNo === '' || strlen($roomNo) > 10 || $capacity < 1) {
                throw new RuntimeException('Enter a room number and a capacity of at least 1.');
            }
            if (!in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Invalid room status.');
            }
            $check = $pdo->prepare('SELECT id FROM rooms WHERE room_no = ?');
            $check->execute([$roomNo]);
            if ($check->fetch()) {
                throw new RuntimeException('That room number already exists.');
            }
            $insert = $pdo->prepare('INSERT INTO rooms (room_no, capacity, status) VALUES (?, ?, ?)');
            $insert->execute([$roomNo, $capacity, $status]);
            $_SESSION['flash_msg'] = 'Room added.';
        } elseif ($action === 'edit') {
            if ($roomId <= 0 || $roomNo === '' || strlen($roomNo) > 10 || $capacity < 1) {
                throw new RuntimeException('Enter a room number and a capacity of at least 1.');
            }
            if (!in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Invalid room status.');
            }
            $exists = $pdo->prepare('SELECT id FROM rooms WHERE id = ?');
            $exists->execute([$roomId]);
            if (!$exists->fetch()) {
                throw new RuntimeException('Room not found.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM rooms WHERE room_no = ? AND id != ?');
            $duplicate->execute([$roomNo, $roomId]);
            if ($duplicate->fetch()) {
                throw new RuntimeException('That room number is already in use.');
            }
            $update = $pdo->prepare('UPDATE rooms SET room_no = ?, capacity = ?, status = ? WHERE id = ?');
            $update->execute([$roomNo, $capacity, $status, $roomId]);
            $_SESSION['flash_msg'] = 'Room updated.';
        } elseif ($action === 'maintenance') {
            if ($roomId <= 0) {
                throw new RuntimeException('Room not found.');
            }
            $exists = $pdo->prepare('SELECT id FROM rooms WHERE id = ?');
            $exists->execute([$roomId]);
            if (!$exists->fetch()) {
                throw new RuntimeException('Room not found.');
            }
            $update = $pdo->prepare("UPDATE rooms SET status = 'maintenance' WHERE id = ?");
            $update->execute([$roomId]);
            $_SESSION['flash_msg'] = 'Room set to maintenance.';
        } elseif ($action === 'delete') {
            if ($roomId <= 0) {
                throw new RuntimeException('Room not found.');
            }
            $used = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE room_id = ?');
            $used->execute([$roomId]);
            if ((int)$used->fetchColumn() > 0) {
                throw new RuntimeException('Cannot delete a room that has reservations.');
            }
            $delete = $pdo->prepare('DELETE FROM rooms WHERE id = ?');
            $delete->execute([$roomId]);
            $_SESSION['flash_msg'] = 'Room deleted.';
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $e) {
        $_SESSION['flash_err'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Room management failed: ' . $e->getMessage());
        $_SESSION['flash_err'] = 'Could not update the room. Please try again.';
    }
    header('Location: /admin/rooms.php');
    exit;
}

$rooms = [];
if ($pdo) {
    try {
        $rooms = $pdo->query('SELECT id, room_no, capacity, status FROM rooms ORDER BY room_no')
                     ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Room list query failed: ' . $e->getMessage());
        $dbError = 'Could not load the room list.';
    }
}
?>
<h1><?= icon('rooms', 'ic-lg') ?> <span>Rooms</span></h1>

<?php if ($flashMessage): ?>
  <div class="card"><p><span class="badge b-approved">Success</span> <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php endif; ?>
<?php if ($flashError): ?>
  <div class="card"><p><span class="badge b-declined">Notice</span> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php endif; ?>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php else: ?>
  <div class="card">
    <h2>Add room</h2>
    <form method="POST" action="/admin/rooms.php" class="actions">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="add">
      <label for="new_room_no">Room no.</label>
      <input type="text" id="new_room_no" name="room_no" maxlength="10" required>
      <label for="new_capacity">Capacity</label>
      <input type="number" id="new_capacity" name="capacity" min="1" required>
      <label for="new_status">Status</label>
      <select id="new_status" name="status">
        <?php foreach ($allowedStatuses as $option): ?>
          <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($option), ENT_QUOTES, 'UTF-8') ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn"><?= icon('rooms') ?><span>Add room</span></button>
    </form>
  </div>

  <?php if (empty($rooms)): ?>
    <div class="card"><p>No rooms found.</p></div>
  <?php else: ?>
    <div class="card">
     <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Room</th>
            <th>Capacity</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rooms as $room): ?>
            <?php
              $roomStatus = strtolower((string)$room['status']);
              $badgeClass = $badgeClasses[$roomStatus] ?? 'b-maintenance';
              $id = (int)$room['id'];
            ?>
            <tr>
              <td><strong>Room <?= htmlspecialchars((string)$room['room_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
              <td><?= (int)$room['capacity'] ?> <?= (int)$room['capacity'] === 1 ? 'bed' : 'beds' ?></td>
              <td><span class="badge <?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($roomStatus), ENT_QUOTES, 'UTF-8') ?></span></td>
              <td>
                <div class="actions">
                  <form method="POST" action="/admin/rooms.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="room_id" value="<?= $id ?>">
                    <label for="room_no-<?= $id ?>">No.</label>
                    <input type="text" id="room_no-<?= $id ?>" name="room_no" maxlength="10" value="<?= htmlspecialchars((string)$room['room_no'], ENT_QUOTES, 'UTF-8') ?>" required>
                    <label for="capacity-<?= $id ?>">Beds</label>
                    <input type="number" id="capacity-<?= $id ?>" name="capacity" min="1" value="<?= (int)$room['capacity'] ?>" required>
                    <label for="status-<?= $id ?>">Status</label>
                    <select id="status-<?= $id ?>" name="status">
                      <?php foreach ($allowedStatuses as $option): ?>
                        <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= $option === $roomStatus ? 'selected' : '' ?>>
                          <?= htmlspecialchars(ucfirst($option), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-soft"><?= icon('approve') ?><span>Save</span></button>
                  </form>
                  <form method="POST" action="/admin/rooms.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="maintenance">
                    <input type="hidden" name="room_id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-soft"><?= icon('pin') ?><span>Maintenance</span></button>
                  </form>
                  <form method="POST" action="/admin/rooms.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="room_id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-soft"><?= icon('decline') ?><span>Delete</span></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
     </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
