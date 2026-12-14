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
    <div class="card table-card">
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
              $ownerRaw = trim((string)($room['owner_name'] ?? ''));
              $ownerDisplay = strcasecmp($ownerRaw, 'Unknown') === 0 ? '' : $ownerRaw;
              $price = (float)($room['price_per_month'] ?? 0);
              $priceDisplay = $price > 0 ? 'PHP ' . number_format($price, 2) : '';
              $cap = (int)$room['capacity'];
              $listingStatus = strtolower((string)$room['listing_status']);
              $badgeClass = $badgeClasses[$listingStatus] ?? 'b-maintenance';
            ?>
            <tr>
              <td data-label="Title"><strong><?= htmlspecialchars($roomTitle, ENT_QUOTES, 'UTF-8') ?></strong></td>
              <td data-label="Owner"><?= admin_or_not_set($ownerDisplay) ?></td>
              <td data-label="Price"><?= admin_or_not_set($priceDisplay) ?></td>
              <td data-label="Capacity"><?= $cap ?> <?= $cap === 1 ? 'bed' : 'beds' ?></td>
              <td data-label="Address"><?= admin_or_not_set($room['address'] ?? '') ?></td>
              <td data-label="Status"><span class="badge <?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($listingStatus), ENT_QUOTES, 'UTF-8') ?></span></td>
              <td data-label="Submitted"><?= htmlspecialchars(admin_format_datetime($room['created_at'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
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
