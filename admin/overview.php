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
        $pendingStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE listing_status = ?');
        $pendingStmt->execute(['pending']);
        $counts['pending_rooms'] = (int)$pendingStmt->fetchColumn();

        $approvedStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE listing_status = ?');
        $approvedStmt->execute(['approved']);
        $counts['approved_rooms'] = (int)$approvedStmt->fetchColumn();

        $usersStmt = $pdo->prepare('SELECT COUNT(*) FROM users');
        $usersStmt->execute();
        $counts['users'] = (int)$usersStmt->fetchColumn();

        $bookingsStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM reservations
             WHERE status IN ('approved', 'checked_in') AND COALESCE(check_out, '9999-12-31') >= CURDATE()"
        );
        $bookingsStmt->execute();
        $counts['active_bookings'] = (int)$bookingsStmt->fetchColumn();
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
    <a class="stat" href="/admin/pending.php">
      <?= icon('pending') ?>
      <span>Pending rooms</span>
      <b><?= $counts['pending_rooms'] ?></b>
    </a>
    <a class="stat" href="/admin/rooms.php?status=approved">
      <?= icon('approve') ?>
      <span>Approved rooms</span>
      <b><?= $counts['approved_rooms'] ?></b>
    </a>
    <div class="stat">
      <?= icon('users') ?>
      <span>Users</span>
      <b><?= $counts['users'] ?></b>
    </div>
    <a class="stat" href="/admin/capacity.php">
      <?= icon('reservations') ?>
      <span>Active bookings</span>
      <b><?= $counts['active_bookings'] ?></b>
    </a>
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
