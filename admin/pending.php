<?php
$title = 'Admin — Pending Reservations';
$active = 'pending';

require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    if (is_file(__DIR__ . '/../db.php')) {
        require __DIR__ . '/../db.php';
    }
} catch (Throwable $e) {
    $dbError = 'Database server is unreachable. Ensure the MariaDB VM is running.';
}

$flashMessage = $_SESSION['flash_msg'] ?? null;
$flashError   = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);

// Handle Decisions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_err'] = 'Invalid request security token.';
        header('Location: /admin/pending.php');
        exit;
    }

    $action  = $_POST['action'] ?? '';
    $resId   = (int)($_POST['reservation_id'] ?? 0);
    $user    = current_user();
    $adminId = $user ? (int)$user['id'] : 1;

    // ── Approve ──
    if ($action === 'approve' && $resId > 0) {
        try {
            $pdo->beginTransaction();

            // Lock reservation row
            $stmt = $pdo->prepare("SELECT * FROM reservations WHERE id = ? FOR UPDATE");
            $stmt->execute([$resId]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$res || $res['status'] !== 'pending') {
                throw new RuntimeException("Reservation #{$resId} is no longer pending.");
            }

            // Lock room row
            $roomStmt = $pdo->prepare("SELECT id, room_no, capacity, status FROM rooms WHERE id = ? FOR UPDATE");
            $roomStmt->execute([$res['room_id']]);
            $room = $roomStmt->fetch(PDO::FETCH_ASSOC);

            if (!$room) {
                throw new RuntimeException('Room was not found.');
            }

            if ($room['status'] === 'maintenance') {
                throw new RuntimeException("Cannot approve: Room {$room['room_no']} is under maintenance.");
            }

            // Re-check overlap against approved reservations
            $chkStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM reservations
                 WHERE room_id = ?
                   AND id != ?
                   AND status IN ('approved', 'checked_in')
                   AND check_in < ? AND check_out > ?"
            );
            $chkStmt->execute([$room['id'], $resId, $res['check_out'], $res['check_in']]);
            $overlapCount = (int)$chkStmt->fetchColumn();

            if ($overlapCount >= (int)$room['capacity']) {
                throw new RuntimeException("Cannot approve: Room {$room['room_no']} is full for those dates ({$overlapCount}/{$room['capacity']} beds booked).");
            }

            // Update reservation status and decision metadata
            $upd = $pdo->prepare(
                "UPDATE reservations
                 SET status = 'approved', decided_by = ?, decided_at = NOW()
                 WHERE id = ?"
            );
            $upd->execute([$adminId, $resId]);

            // Audit log
            $log = $pdo->prepare("INSERT INTO activity_log (admin_id, action, target) VALUES (?, 'approved', ?)");
            $log->execute([$adminId, "Reservation #{$resId} (Room {$room['room_no']})"]);

            $pdo->commit();
            $_SESSION['flash_msg'] = "Reservation #{$resId} approved.";
        } catch (RuntimeException $e) {
            // Our own validation messages are safe to show.
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_err'] = $e->getMessage();
        } catch (Throwable $e) {
            // Database or coding errors stay in the log, not on the page.
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Reservation approval failed: ' . $e->getMessage());
            $_SESSION['flash_err'] = 'Could not update the reservation. Please try again.';
        }
        header('Location: /admin/pending.php');
        exit;
    }

    // ── Decline ──
    if ($action === 'decline' && $resId > 0) {
        $reason = trim($_POST['decline_reason'] ?? '');
        if ($reason === '') {
            $reason = 'No reason provided';
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT id, room_id FROM reservations WHERE id = ? FOR UPDATE");
            $stmt->execute([$resId]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$res || $res['status'] !== 'pending') {
                throw new RuntimeException("Reservation #{$resId} is no longer pending.");
            }

            $upd = $pdo->prepare(
                "UPDATE reservations
                 SET status = 'declined', decline_reason = ?, decided_by = ?, decided_at = NOW()
                 WHERE id = ?"
            );
            $upd->execute([$reason, $adminId, $resId]);

            $log = $pdo->prepare("INSERT INTO activity_log (admin_id, action, target) VALUES (?, 'declined', ?)");
            $log->execute([$adminId, "Reservation #{$resId} (Reason: {$reason})"]);

            $pdo->commit();
            $_SESSION['flash_msg'] = "Reservation #{$resId} declined.";
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_err'] = $e->getMessage();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Reservation decline failed: ' . $e->getMessage());
            $_SESSION['flash_err'] = 'Could not update the reservation. Please try again.';
        }
        header('Location: /admin/pending.php');
        exit;
    }
}

// Fetch pending reservations
$pendingList = [];
if ($pdo) {
    try {
        $query = "SELECT r.id, r.check_in, r.check_out, r.status, r.created_at,
                         s.student_no, s.full_name, s.email,
                         rm.room_no, rm.capacity,
                         (
                           SELECT COUNT(*) FROM reservations occ
                           WHERE occ.room_id = rm.id
                             AND occ.status IN ('approved', 'checked_in')
                             AND CURDATE() >= occ.check_in
                             AND CURDATE() < occ.check_out
                         ) AS occupancy_now
                  FROM reservations r
                  JOIN students s ON r.student_id = s.id
                  JOIN rooms rm ON r.room_id = rm.id
                  WHERE r.status = 'pending'
                  ORDER BY r.created_at ASC";
        $pendingList = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $pendingList = [];
    }
}
?>

<h1><?= icon('pending', 'ic-lg') ?> <span>Pending Reservations</span></h1>

<?php if ($flashMessage): ?>
  <div class="card">
    <p><span class="badge b-approved">Success</span> <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></p>
  </div>
<?php endif; ?>

<?php if ($flashError): ?>
  <div class="card">
    <p><span class="badge b-declined">Notice</span> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></p>
  </div>
<?php endif; ?>

<?php if ($dbError): ?>
  <div class="card">
    <p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p>
  </div>
<?php elseif (empty($pendingList)): ?>
  <div class="card">
    <p>No pending reservations to review.</p>
  </div>
<?php else: ?>
  <div class="card">
   <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>User</th>
          <th>Room</th>
          <th>Dates</th>
          <th>Nights</th>
          <th>Room Occupancy Now</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pendingList as $row): ?>
          <?php
            $inDate  = new DateTime($row['check_in']);
            $outDate = new DateTime($row['check_out']);
            $nights  = (int)$inDate->diff($outDate)->format('%a');
          ?>
          <tr>
            <td>
              <strong><?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
              <small><?= htmlspecialchars($row['student_no'], ENT_QUOTES, 'UTF-8') ?></small>
            </td>
            <td>
              Room <?= htmlspecialchars($row['room_no'], ENT_QUOTES, 'UTF-8') ?>
            </td>
            <td>
              <?= htmlspecialchars($row['check_in'], ENT_QUOTES, 'UTF-8') ?> &rarr; <?= htmlspecialchars($row['check_out'], ENT_QUOTES, 'UTF-8') ?>
            </td>
            <td>
              <?= $nights ?> <?= $nights === 1 ? 'night' : 'nights' ?>
            </td>
            <td>
              <?= (int)$row['occupancy_now'] ?> / <?= (int)$row['capacity'] ?>
            </td>
            <td>
              <span class="badge b-pending">pending</span>
            </td>
            <td>
              <div class="actions">
                <form method="POST" action="/admin/pending.php">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                  <button type="submit" class="btn">
                    <?= icon('approve') ?>
                    <span>Approve</span>
                  </button>
                </form>

                <form method="POST" action="/admin/pending.php">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="decline">
                  <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                  <input type="text" name="decline_reason" placeholder="Reason (optional)" aria-label="Decline reason">
                  <button type="submit" class="btn btn-soft">
                    <?= icon('decline') ?>
                    <span>Decline</span>
                  </button>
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

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
