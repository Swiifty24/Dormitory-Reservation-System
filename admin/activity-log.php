<?php
$title = 'Admin — Activity Log';
$active = 'activity-log';
require_once __DIR__ . '/../includes/admin_header.php';

$knownActions = [
    'register'          => 'Register',
    'login_success'     => 'Login success',
    'login_failed'      => 'Login failed',
    'logout'            => 'Logout',
    'room_created'      => 'Room created',
    'room_updated'      => 'Room updated',
    'room_resubmitted'  => 'Room resubmitted',
    'room_deleted'      => 'Room deleted',
    'room_approved'     => 'Room approved',
    'room_declined'     => 'Room declined',
    'listing_approved'  => 'Listing approved',
    'listing_declined'  => 'Listing declined',
    'booking_created'   => 'Booking created',
    'booking_cancelled' => 'Booking cancelled',
    'stay_ended'        => 'Stay ended (moved out)',
    'profile_updated'   => 'Profile updated',
    'password_changed'  => 'Password changed',
];

$roleBadges = [
    'admin' => 'b-approved',
    'user'  => 'b-checked_in',
    'guest' => 'b-maintenance',
];

$parseDate = static function ($raw): string {
    if (!is_string($raw)) {
        return '';
    }
    $val = trim($raw);
    if ($val === '') {
        return '';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $val);
    return ($date && $date->format('Y-m-d') === $val) ? $val : '';
};

$search = is_string($_GET['q'] ?? null) ? trim((string)$_GET['q']) : '';
if ($search !== '') {
    $search = function_exists('mb_substr')
        ? mb_substr($search, 0, 100, 'UTF-8')
        : substr($search, 0, 100);
}

$actionFilter = is_string($_GET['action'] ?? null) ? trim((string)$_GET['action']) : '';
if (!isset($knownActions[$actionFilter])) {
    $actionFilter = '';
}

$from = $parseDate($_GET['from'] ?? null);
$to = $parseDate($_GET['to'] ?? null);

$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = ($page === false || $page === null) ? 1 : (int)$page;
$perPage = 25;

$dbError = null;
$rows = [];
$totalRows = 0;
$totalPages = 1;

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $where = [];
        $params = [];

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $like = '%' . $escaped . '%';
            $where[] = "(u.full_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
        }
        if ($actionFilter !== '') {
            $where[] = 'a.action = ?';
            $params[] = $actionFilter;
        }
        if ($from !== '') {
            $where[] = 'a.created_at >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $where[] = 'a.created_at <= ?';
            $params[] = $to . ' 23:59:59';
        }

        $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM activity_log a
             LEFT JOIN users u ON u.id = COALESCE(a.actor_id, a.admin_id)'
            . $whereSql
        );
        $countStmt->execute($params);
        $totalRows = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $listStmt = $pdo->prepare(
            "SELECT a.id, a.admin_id, a.actor_id, a.actor_role, a.action, a.target_type, a.target_id,
                    a.target, a.details, a.created_at,
                    u.full_name, u.email, u.role AS user_role,
                    COALESCE(NULLIF(r.title, ''), NULLIF(rr.title, '')) AS room_title,
                    r.decline_reason AS room_decline_reason
             FROM activity_log a
             LEFT JOIN users u ON u.id = COALESCE(a.actor_id, a.admin_id)
             LEFT JOIN rooms r ON a.target_type = 'room' AND r.id = a.target_id
             LEFT JOIN reservations rv ON a.target_type = 'reservation' AND rv.id = a.target_id
             LEFT JOIN rooms rr ON rr.id = rv.room_id"
            . $whereSql
            . ' ORDER BY a.created_at DESC, a.id DESC
                LIMIT ? OFFSET ?'
        );
        foreach ($params as $index => $value) {
            $listStmt->bindValue($index + 1, $value);
        }
        $listStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
        $listStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
        $listStmt->execute();
        $rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Activity log query failed: ' . $e->getMessage());
        $dbError = 'Could not load the activity log.';
    }
} else {
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}

$baseQuery = array_filter([
    'q'      => $search,
    'action' => $actionFilter,
    'from'   => $from,
    'to'     => $to,
], static fn(string $v): bool => $v !== '');
?>
<h1><?= icon('log', 'ic-lg') ?> <span>Activity log</span></h1>

<div class="card">
  <form method="GET" action="/admin/activity-log.php" class="actions">
    <label for="filter_q">User</label>
    <input type="text" id="filter_q" name="q" maxlength="100" placeholder="Name or email"
           value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">

    <label for="filter_action">Action</label>
    <select id="filter_action" name="action">
      <option value="">All actions</option>
      <?php foreach ($knownActions as $key => $label): ?>
        <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $key === $actionFilter ? 'selected' : '' ?>>
          <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
        </option>
      <?php endforeach; ?>
    </select>

    <label for="filter_from">From</label>
    <input type="date" id="filter_from" name="from" value="<?= htmlspecialchars($from, ENT_QUOTES, 'UTF-8') ?>">

    <label for="filter_to">To</label>
    <input type="date" id="filter_to" name="to" value="<?= htmlspecialchars($to, ENT_QUOTES, 'UTF-8') ?>">

    <button type="submit" class="btn"><?= icon('log') ?><span>Filter</span></button>
    <?php if ($baseQuery): ?>
      <a class="btn btn-soft" href="/admin/activity-log.php">Reset</a>
    <?php endif; ?>
  </form>
</div>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php elseif (empty($rows)): ?>
  <div class="card"><p>No activity found.</p></div>
<?php else: ?>
  <div class="card table-card">
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Time</th>
            <th>Who</th>
            <th>Role</th>
            <th>Action</th>
            <th>Target</th>
            <th>Details</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php
              $role = strtolower((string)($row['actor_role'] ?? 'guest'));
              if ($role === 'guest' && (!empty($row['admin_id']) || ($row['user_role'] ?? '') === 'admin')) {
                  $role = 'admin';
              }
              if (!isset($roleBadges[$role])) {
                  $role = 'guest';
              }
              $fullName = trim((string)($row['full_name'] ?? ''));
              $email = trim((string)($row['email'] ?? ''));
              if ($email !== '' && $fullName !== '') {
                  $who = $fullName . ' (' . $email . ')';
              } elseif ($email !== '') {
                  $who = $email;
              } else {
                  $who = 'guest';
              }
              $actionKey = (string)$row['action'];
              $actionLabel = $knownActions[$actionKey] ?? $actionKey;
              $targetType = trim((string)($row['target_type'] ?? ''));
              $targetId = isset($row['target_id']) ? (int)$row['target_id'] : 0;
              if ($targetType !== '') {
                  $targetText = ucfirst($targetType) . ($targetId > 0 ? ' #' . $targetId : '');
              } elseif (!empty($row['target'])) {
                  $targetText = trim((string)$row['target']);
              } else {
                  $targetText = '';
              }
              $detailsText = trim((string)($row['details'] ?? ''));
              if ($detailsText === '') {
                  $isDecline = in_array($actionKey, ['room_declined', 'listing_declined'], true);
                  $declineReason = trim((string)($row['room_decline_reason'] ?? ''));
                  $roomTitle = trim((string)($row['room_title'] ?? ''));
                  if ($isDecline && $declineReason !== '') {
                      $detailsText = $declineReason;
                  } elseif ($roomTitle !== '') {
                      $detailsText = $roomTitle;
                  } elseif (preg_match('/^Listing #\d+\s*\((.+)\)$/s', (string)($row['target'] ?? ''), $match)) {
                      $detailsText = trim($match[1]);
                  }
              }
            ?>
            <tr>
              <td data-label="Time"><?= htmlspecialchars(admin_format_datetime($row['created_at'] ?? null), ENT_QUOTES, 'UTF-8') ?></td>
              <td data-label="Who"><?= htmlspecialchars($who, ENT_QUOTES, 'UTF-8') ?></td>
              <td data-label="Role"><span class="badge <?= htmlspecialchars($roleBadges[$role], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td data-label="Action"><?= htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8') ?></td>
              <td data-label="Target"><?= $targetText !== '' ? htmlspecialchars($targetText, ENT_QUOTES, 'UTF-8') : '<span class="muted">—</span>' ?></td>
              <td data-label="Details"><?= $detailsText !== '' ? htmlspecialchars($detailsText, ENT_QUOTES, 'UTF-8') : '<span class="muted">—</span>' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <nav class="pager" aria-label="Pagination">
        <?php if ($page > 1): ?>
          <a class="btn btn-soft" href="/admin/activity-log.php?<?= htmlspecialchars(http_build_query($baseQuery + ['page' => $page - 1]), ENT_QUOTES, 'UTF-8') ?>">
            <?= icon('arrow-left') ?><span>Previous</span>
          </a>
        <?php endif; ?>
        <span>Page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$totalRows ?> total)</span>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-soft" href="/admin/activity-log.php?<?= htmlspecialchars(http_build_query($baseQuery + ['page' => $page + 1]), ENT_QUOTES, 'UTF-8') ?>">
            <span>Next</span><?= icon('arrow-right') ?>
          </a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
