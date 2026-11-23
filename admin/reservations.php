<?php
$title = 'Admin — Reservations';
$active = 'reservations';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    require __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin reservations database error: ' . $e->getMessage());
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$rows = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.check_in, r.check_out, r.status, r.created_at,
                    s.full_name, s.student_no,
                    rm.room_no
             FROM reservations r
             JOIN students s ON r.student_id = s.id
             JOIN rooms rm ON r.room_id = rm.id
             ORDER BY r.created_at DESC
             LIMIT 100"
        );
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Reservation list query failed: ' . $e->getMessage());
        $dbError = 'Could not load reservations.';
    }
}

$badgeClasses = [
    'pending'    => 'b-pending',
    'approved'   => 'b-approved',
    'declined'   => 'b-declined',
    'cancelled'  => 'b-cancelled',
    'checked_in' => 'b-checked_in',
    'completed'  => 'b-completed',
];
?>
<h1><?= icon('reservations', 'ic-lg') ?> <span>Reservations</span></h1>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php elseif (empty($rows)): ?>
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
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
   </div>
  </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
