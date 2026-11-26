<?php
$title = 'Admin — Capacity';
$active = 'capacity';

require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    if (is_file(__DIR__ . '/../db.php')) {
        require_once __DIR__ . '/../db.php';
    }
} catch (Throwable $e) {
    $dbError = 'Database server is unreachable. Ensure the MariaDB VM is running.';
}

$roomsList = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT rm.id, rm.room_no, rm.capacity, rm.status,
                    (
                      SELECT COUNT(*) FROM reservations r
                      WHERE r.room_id = rm.id
                        AND r.status IN ('approved', 'checked_in')
                        AND CURDATE() >= r.check_in
                        AND CURDATE() < r.check_out
                    ) AS occupied_now
             FROM rooms rm
             ORDER BY rm.room_no ASC"
        );
        $stmt->execute();
        $roomsList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $roomsList = [];
    }
}
?>

<h1><?= icon('capacity', 'ic-lg') ?> <span>Capacity</span></h1>

<?php if ($dbError): ?>
  <div class="card">
    <p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p>
  </div>
<?php elseif (empty($roomsList)): ?>
  <div class="card">
    <p>No rooms found.</p>
  </div>
<?php else: ?>
  <div class="card">
   <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Room</th>
          <th>Capacity</th>
          <th>Occupied Now</th>
          <th>Free Slots</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($roomsList as $room): ?>
          <?php
            $cap      = (int)$room['capacity'];
            $occupied = (int)$room['occupied_now'];
            $free     = max(0, $cap - $occupied);
            $max      = max(1, $cap);
            $status   = strtolower((string)$room['status']);
          ?>
          <tr>
            <td>
              <strong>Room <?= htmlspecialchars($room['room_no'], ENT_QUOTES, 'UTF-8') ?></strong>
            </td>
            <td><?= $cap ?> <?= $cap === 1 ? 'bed' : 'beds' ?></td>
            <td>
              <?= $occupied ?> / <?= $cap ?>
              <progress class="bar" max="<?= $max ?>" value="<?= $occupied ?>"></progress>
            </td>
            <td><?= $free ?> <?= $free === 1 ? 'slot' : 'slots' ?></td>
            <td>
              <span class="badge b-<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8') ?></span>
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
