<?php
$title = 'Admin — Activity Log';
$active = 'activity';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = null;
$dbError = null;
try {
    require_once __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin activity database error: ' . $e->getMessage());
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$rows = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT a.id, a.action, a.target, a.created_at,
                    COALESCE(u.email, 'Unknown admin') AS admin_email
             FROM activity_log a
             LEFT JOIN users u ON a.admin_id = u.id
             ORDER BY a.created_at DESC
             LIMIT 100"
        );
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Activity log query failed: ' . $e->getMessage());
        $dbError = 'Could not load the activity log.';
    }
}

$badgeClasses = [
    'approved' => 'b-approved',
    'declined' => 'b-declined',
];
?>
<h1><?= icon('log', 'ic-lg') ?> <span>Activity Log</span></h1>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php elseif (empty($rows)): ?>
  <div class="card"><p>No activity recorded yet.</p></div>
<?php else: ?>
  <div class="card table-card">
   <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>When</th>
          <th>Admin</th>
          <th>Action</th>
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <?php
            $action = strtolower((string)$row['action']);
            $badgeClass = $badgeClasses[$action] ?? 'b-maintenance';
          ?>
          <tr>
            <td data-label="When"><?= htmlspecialchars(admin_format_datetime($row['created_at'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
            <td data-label="Admin"><?= htmlspecialchars((string)$row['admin_email'], ENT_QUOTES, 'UTF-8') ?></td>
            <td data-label="Action"><span class="badge <?= htmlspecialchars($badgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?></span></td>
            <td data-label="Details"><?= htmlspecialchars((string)($row['target'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
   </div>
  </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
