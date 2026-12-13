<?php
$title = 'Admin — All Rooms';
$active = 'rooms';
require_once __DIR__ . '/../includes/admin_header.php';

$dbError = null;
$allowedStatuses = ['pending', 'approved', 'declined'];
$statusFilter = strtolower(trim((string)($_GET['status'] ?? '')));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$badgeClasses = [
    'pending'  => 'b-pending',
    'approved' => 'b-approved',
    'declined' => 'b-declined',
];

$rooms = [];
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $sql = "SELECT r.id, r.room_no, r.title, r.capacity, r.price_per_month, r.address,
                       r.listing_status, r.decline_reason, r.created_at,
                       COALESCE(NULLIF(u.full_name, ''), u.email, 'Unknown') AS owner_name
                FROM rooms r
                LEFT JOIN users u ON u.id = r.owner_id";
        $params = [];
        if ($statusFilter !== '') {
            $sql .= ' WHERE r.listing_status = ?';
            $params[] = $statusFilter;
        }
        $sql .= ' ORDER BY r.created_at DESC, r.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Room list query failed: ' . $e->getMessage());
        $dbError = 'Could not load the room list.';
    }
} else {
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}
?>
<h1><?= icon('rooms', 'ic-lg') ?> <span>All rooms</span></h1>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php else: ?>
  <div class="card">
    <form method="GET" action="/admin/rooms.php" class="actions">
      <label for="filter_status">Status</label>
      <select id="filter_status" name="status">
        <option value="">All statuses</option>
        <?php foreach ($allowedStatuses as $option): ?>
          <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= $option === $statusFilter ? 'selected' : '' ?>>
            <?= htmlspecialchars(ucfirst($option), ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-soft"><?= icon('rooms') ?><span>Filter</span></button>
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
            <th>Title</th>
            <th>Owner</th>
            <th>Price</th>
            <th>Capacity</th>
            <th>Address</th>
            <th>Status</th>
            <th>Submitted</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rooms as $room): ?>
            <?php
              $roomTitle = trim((string)$room['title']) !== '' ? (string)$room['title'] : 'Room ' . (string)$room['room_no'];
              $cap = (int)$room['capacity'];
              $listingStatus = strtolower((string)$room['listing_status']);
              $badgeClass = $badgeClasses[$listingStatus] ?? 'b-maintenance';
            ?>
            <tr>
              <td><strong><?= htmlspecialchars($roomTitle, ENT_QUOTES, 'UTF-8') ?></strong></td>
              <td><?= htmlspecialchars((string)$room['owner_name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td>PHP <?= htmlspecialchars(number_format((float)$room['price_per_month'], 2), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= $cap ?> <?= $cap === 1 ? 'bed' : 'beds' ?></td>
              <td><?= htmlspecialchars((string)$room['address'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge <?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($listingStatus), ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><?= htmlspecialchars((string)$room['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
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
