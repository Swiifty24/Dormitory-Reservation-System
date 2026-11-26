<?php
$title = 'Admin — Overview';
$active = 'overview';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    require_once __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin overview database error: ' . $e->getMessage());
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$counts = ['pending' => 0, 'approved' => 0, 'rooms' => 0, 'available' => 0];
if ($pdo) {
    try {
        $counts['pending']   = (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'pending'")->fetchColumn();
        $counts['approved']  = (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'approved'")->fetchColumn();
        $counts['rooms']     = (int)$pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
        $counts['available'] = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status = 'available'")->fetchColumn();
    } catch (Throwable $e) {
        error_log('Admin overview count error: ' . $e->getMessage());
        $dbError = 'Could not load the dashboard numbers.';
    }
}
?>
<h1><?= icon('overview', 'ic-lg') ?> <span>Overview</span></h1>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php else: ?>
  <div class="stats">
    <div class="stat">
      <?= icon('pending') ?>
      <span>Pending reservations</span>
      <b><?= $counts['pending'] ?></b>
    </div>
    <div class="stat">
      <?= icon('approve') ?>
      <span>Approved reservations</span>
      <b><?= $counts['approved'] ?></b>
    </div>
    <div class="stat">
      <?= icon('rooms') ?>
      <span>Rooms</span>
      <b><?= $counts['rooms'] ?></b>
    </div>
    <div class="stat">
      <?= icon('capacity') ?>
      <span>Available rooms</span>
      <b><?= $counts['available'] ?></b>
    </div>
  </div>
  <div class="card">
    <p>Review new requests or check how full each room is.</p>
    <p>
      <a class="btn" href="/admin/pending.php"><?= icon('pending') ?><span>Review pending</span></a>
      <a class="btn btn-soft" href="/admin/capacity.php"><?= icon('capacity') ?><span>View capacity</span></a>
    </p>
  </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
