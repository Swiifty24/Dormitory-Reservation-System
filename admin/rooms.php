<?php
$title = 'Admin — Rooms';
$active = 'rooms';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    require __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin rooms database error: ' . $e->getMessage());
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$flashMessage = $_SESSION['flash_msg'] ?? null;
$flashError   = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);

$allowedStatuses = ['available', 'full', 'maintenance'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_err'] = 'Invalid request security token.';
        header('Location: /admin/rooms.php');
        exit;
    }

    $roomId = (int)($_POST['room_id'] ?? 0);
    $status = (string)($_POST['status'] ?? '');

    if ($roomId <= 0 || !in_array($status, $allowedStatuses, true)) {
        $_SESSION['flash_err'] = 'Invalid room or status.';
    } else {
        try {
            $check = $pdo->prepare('SELECT id FROM rooms WHERE id = ?');
            $check->execute([$roomId]);
            if (!$check->fetch()) {
                $_SESSION['flash_err'] = 'Room not found.';
            } else {
                $update = $pdo->prepare('UPDATE rooms SET status = ? WHERE id = ?');
                $update->execute([$status, $roomId]);
                $_SESSION['flash_msg'] = 'Room status updated.';
            }
        } catch (Throwable $e) {
            error_log('Room status update failed: ' . $e->getMessage());
            $_SESSION['flash_err'] = 'Could not update the room. Please try again.';
        }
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
<?php elseif (empty($rooms)): ?>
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
          <th>Change status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rooms as $room): ?>
          <?php
            $status = strtolower((string)$room['status']);
            $badgeClass = in_array($status, $allowedStatuses, true) ? 'b-' . $status : 'b-maintenance';
          ?>
          <tr>
            <td><strong>Room <?= htmlspecialchars((string)$room['room_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
            <td><?= (int)$room['capacity'] ?> <?= (int)$room['capacity'] === 1 ? 'bed' : 'beds' ?></td>
            <td><span class="badge <?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8') ?></span></td>
            <td>
              <form method="POST" action="/admin/rooms.php" class="actions">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                <label for="status-<?= (int)$room['id'] ?>">Status</label>
                <select id="status-<?= (int)$room['id'] ?>" name="status">
                  <?php foreach ($allowedStatuses as $option): ?>
                    <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= $option === $status ? 'selected' : '' ?>>
                      <?= htmlspecialchars(ucfirst($option), ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-soft"><?= icon('checkin') ?><span>Save</span></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
   </div>
  </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
