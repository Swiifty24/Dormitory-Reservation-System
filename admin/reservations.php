<?php
$title = 'Admin — Reservations';
$active = 'reservations';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    require_once __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin reservations database error: ' . $e->getMessage());
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$flashMessage = $_SESSION['flash_msg'] ?? null;
$flashError   = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);

$statuses = ['pending', 'approved', 'declined', 'cancelled', 'checked_in', 'completed'];
$badgeClasses = [
    'pending'    => 'b-pending',
    'approved'   => 'b-approved',
    'declined'   => 'b-declined',
    'cancelled'  => 'b-cancelled',
    'checked_in' => 'b-checked_in',
    'completed'  => 'b-completed',
];

$validDate = static function (string $value): bool {
    if ($value === '') {
        return false;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_err'] = 'Invalid request security token.';
        header('Location: /admin/reservations.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    $resId  = (int)($_POST['reservation_id'] ?? 0);
    $admin  = current_user();
    $adminId = $admin ? (int)$admin['id'] : 0;

    try {
        if (!in_array($action, ['check_in', 'check_out', 'cancel'], true) || $resId <= 0 || $adminId <= 0) {
            throw new RuntimeException('Invalid reservation action.');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT r.status, rm.room_no FROM reservations r
             JOIN rooms rm ON r.room_id = rm.id
             WHERE r.id = ? FOR UPDATE'
        );
        $stmt->execute([$resId]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$res) {
            throw new RuntimeException('Reservation not found.');
        }

        $current = (string)$res['status'];
        if ($action === 'check_in' && $current !== 'approved') {
            throw new RuntimeException('Only approved reservations can be checked in.');
        }
        if ($action === 'check_out' && $current !== 'checked_in') {
            throw new RuntimeException('Only checked-in reservations can be checked out.');
        }
        if ($action === 'cancel' && !in_array($current, ['pending', 'approved', 'checked_in'], true)) {
            throw new RuntimeException('That reservation cannot be cancelled.');
        }

        $newStatus = $action === 'check_in' ? 'checked_in' : ($action === 'check_out' ? 'completed' : 'cancelled');
        $logAction = $action === 'cancel' ? 'cancelled' : $action;

        $update = $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ?');
        $update->execute([$newStatus, $resId]);

        $log = $pdo->prepare('INSERT INTO activity_log (admin_id, action, target) VALUES (?, ?, ?)');
        $log->execute([$adminId, $logAction, "Reservation #{$resId} (Room {$res['room_no']})"]);

        $pdo->commit();
        $_SESSION['flash_msg'] = 'Reservation updated.';
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_err'] = $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Reservation action failed: ' . $e->getMessage());
        $_SESSION['flash_err'] = 'Could not update the reservation. Please try again.';
    }
    header('Location: /admin/reservations.php');
    exit;
}

$rooms = [];
$rows = [];
$statusFilter = '';
$roomFilter = 0;
$from = '';
$to = '';
if ($pdo) {
    try {
        $rooms = $pdo->query('SELECT id, room_no FROM rooms ORDER BY room_no')
                     ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Room filter query failed: ' . $e->getMessage());
        $dbError = 'Could not load the room filter.';
    }

    $statusFilter = (string)($_GET['status'] ?? '');
    if (!in_array($statusFilter, $statuses, true)) {
        $statusFilter = '';
    }
    $roomFilter = (int)($_GET['room_id'] ?? 0);
    $from = (string)($_GET['from'] ?? '');
    $to   = (string)($_GET['to'] ?? '');
    $from = $validDate($from) ? $from : '';
    $to   = $validDate($to) ? $to : '';

    if (!$dbError) {
        try {
            $where = [];
            $params = [];
            if ($statusFilter !== '') {
                $where[] = 'r.status = ?';
                $params[] = $statusFilter;
            }
            if ($roomFilter > 0) {
                $where[] = 'r.room_id = ?';
                $params[] = $roomFilter;
            }
            if ($from !== '') {
                $where[] = 'r.check_out > ?';
                $params[] = $from;
            }
            if ($to !== '') {
                $where[] = 'r.check_in < ?';
                $params[] = $to;
            }

            $sql = 'SELECT r.id, r.check_in, r.check_out, r.status, r.created_at,
                           s.full_name, s.student_no, rm.room_no
                    FROM reservations r
                    JOIN students s ON r.student_id = s.id
                    JOIN rooms rm ON r.room_id = rm.id'
                   . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
                   . ' ORDER BY r.created_at DESC';

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Reservation list query failed: ' . $e->getMessage());
            $dbError = 'Could not load reservations.';
        }
    }
}
?>
<h1><?= icon('reservations', 'ic-lg') ?> <span>Reservations</span></h1>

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
    <form method="GET" action="/admin/reservations.php" class="actions">
      <label for="filter_status">Status</label>
      <select id="filter_status" name="status">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $option): ?>
          <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= $option === $statusFilter ? 'selected' : '' ?>>
            <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $option)), ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
      <label for="filter_room">Room</label>
      <select id="filter_room" name="room_id">
        <option value="">All rooms</option>
        <?php foreach ($rooms as $room): ?>
          <option value="<?= (int)$room['id'] ?>" <?= (int)$room['id'] === $roomFilter ? 'selected' : '' ?>>
            Room <?= htmlspecialchars((string)$room['room_no'], ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
      <label for="filter_from">From</label>
      <input type="date" id="filter_from" name="from" value="<?= htmlspecialchars($from, ENT_QUOTES, 'UTF-8') ?>">
      <label for="filter_to">To</label>
      <input type="date" id="filter_to" name="to" value="<?= htmlspecialchars($to, ENT_QUOTES, 'UTF-8') ?>">
      <button type="submit" class="btn btn-soft"><?= icon('reservations') ?><span>Filter</span></button>
    </form>
  </div>

  <?php if (empty($rows)): ?>
    <div class="card"><p>No reservations found.</p></div>
  <?php else: ?>
    <div class="card">
     <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Student</th>
            <th>Room</th>
            <th>Dates</th>
            <th>Status</th>
            <th>Created</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php
              $status = strtolower((string)$row['status']);
              $badgeClass = $badgeClasses[$status] ?? '';
            ?>
            <tr>
              <td>#<?= (int)$row['id'] ?></td>
              <td>
                <strong><?= htmlspecialchars((string)$row['full_name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                <small><?= htmlspecialchars((string)$row['student_no'], ENT_QUOTES, 'UTF-8') ?></small>
              </td>
              <td>Room <?= htmlspecialchars((string)$row['room_no'], ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?= htmlspecialchars((string)$row['check_in'], ENT_QUOTES, 'UTF-8') ?> &rarr;
                <?= htmlspecialchars((string)$row['check_out'], ENT_QUOTES, 'UTF-8') ?>
              </td>
              <td><span class="badge <?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><?= htmlspecialchars((string)$row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <div class="actions">
                  <form method="POST" action="/admin/reservations.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="check_in">
                    <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                    <button type="submit" class="btn btn-soft"><?= icon('checkin') ?><span>Check in</span></button>
                  </form>
                  <form method="POST" action="/admin/reservations.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="check_out">
                    <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                    <button type="submit" class="btn btn-soft"><?= icon('checkout') ?><span>Check out</span></button>
                  </form>
                  <form method="POST" action="/admin/reservations.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                    <button type="submit" class="btn btn-soft"><?= icon('decline') ?><span>Cancel</span></button>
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
