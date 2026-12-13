<?php
$title = 'Admin — Overview';
$active = 'overview';
require_once __DIR__ . '/../includes/admin_header.php';

$counts = [
    'pending_rooms'  => 0,
    'approved_rooms' => 0,
    'users'          => 0,
    'active_bookings' => 0,
];
$dbError = null;

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $counts['pending_rooms']  = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE listing_status = 'pending'")->fetchColumn();
        $counts['approved_rooms'] = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE listing_status = 'approved'")->fetchColumn();
        $counts['users']          = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $counts['active_bookings'] = (int)$pdo->query(
            "SELECT COUNT(*) FROM reservations
             WHERE status IN ('approved', 'checked_in') AND check_out >= CURDATE()"
        )->fetchColumn();
    } catch (Throwable $e) {
        error_log('Admin overview count error: ' . $e->getMessage());
        $dbError = 'Could not load the dashboard numbers.';
    }
} else {
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}
?>
<h1><?= icon('overview', 'ic-lg') ?> <span>Overview</span></h1>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php else: ?>
  <div class="stats">
    <div class="stat">
      <?= icon('pending') ?>
      <span>Pending rooms</span>
      <b><?= $counts['pending_rooms'] ?></b>
    </div>
    <div class="stat">
      <?= icon('approve') ?>
      <span>Approved rooms</span>
      <b><?= $counts['approved_rooms'] ?></b>
    </div>
    <div class="stat">
      <?= icon('users') ?>
      <span>Users</span>
      <b><?= $counts['users'] ?></b>
    </div>
    <div class="stat">
      <?= icon('reservations') ?>
      <span>Active bookings</span>
      <b><?= $counts['active_bookings'] ?></b>
    </div>
  </div>
  <div class="card">
    <p>Review newly submitted rooms or look through every listing.</p>
    <p class="actions">
      <a class="btn" href="/admin/pending.php"><?= icon('pending') ?><span>Review pending rooms</span></a>
      <a class="btn btn-soft" href="/admin/rooms.php"><?= icon('rooms') ?><span>All rooms</span></a>
      <a class="btn btn-soft" href="/admin/capacity.php"><?= icon('capacity') ?><span>View capacity</span></a>
    </p>
  </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
