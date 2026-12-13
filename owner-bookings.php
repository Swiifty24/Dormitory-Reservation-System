<?php
// owner-bookings.php — read-only list of one room's bookings, for its owner.
// 20 per page, newest first. Other users get a 404.

require_once __DIR__ . '/includes/auth.php';
require_login();

function owner_bookings_not_found(): void
{
    http_response_code(404);
    $pageTitle = 'Room not found';
    $pageSubtitle = '';
    $activeNav = 'rooms';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="card">
      <h1>Room not found</h1>
      <p>This room does not exist or does not belong to you.</p>
      <a class="btn btn-soft" href="/my-listings.php">Back to my listings</a>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$userId = (int)current_user()['id'];

$roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
if ($roomId === false || $roomId === null) {
    owner_bookings_not_found();
}
$roomId = (int)$roomId;

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('owner-bookings database error: ' . get_class($e) . ': ' . $e->getMessage());
}

$room = null;
$rows = [];
$total = 0;
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$totalPages = 1;
$errors = [];

if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            'SELECT id, title, room_no FROM rooms WHERE id = ? AND owner_id = ?'
        );
        $stmt->execute([$roomId, $userId]);
        $room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        error_log('owner-bookings room check failed: ' . $e->getMessage());
    }
}
if (!$room) {
    owner_bookings_not_found();
}

if ($pdo) {
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE room_id = ?');
        $stmt->execute([$roomId]);
        $total = (int)$stmt->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            "SELECT rv.id, rv.check_in, rv.check_out, rv.beds, rv.status,
                    rv.guest_phone, rv.created_at,
                    u.full_name AS guest_name, u.email AS guest_email, u.phone AS account_phone
             FROM reservations rv
             LEFT JOIN users u ON u.id = rv.user_id
             WHERE rv.room_id = ?
             ORDER BY rv.created_at DESC, rv.id DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $roomId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('owner-bookings query failed: ' . $e->getMessage());
        $errors[] = 'Bookings are temporarily unavailable. Please try again later.';
    }
}

$badges = [
    'pending' => 'b-pending', 'approved' => 'b-approved', 'declined' => 'b-declined',
    'cancelled' => 'b-cancelled', 'checked_in' => 'b-checked_in', 'completed' => 'b-completed',
];

$roomTitle = trim((string)($room['title'] ?? ''));
if ($roomTitle === '') {
    $roomTitle = 'Room ' . trim((string)($room['room_no'] ?? ''));
}
$pageTitle = 'Bookings · ' . $roomTitle;
$pageSubtitle = 'Read-only list of bookings for this room.';
$activeNav = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

  <div class="create-room-row listings-create-row">
    <a class="btn btn-soft" href="/my-listings.php"><?= icon('back') ?>My listings</a>
  </div>

  <?php if ($errors): ?>
    <?php foreach ($errors as $error): ?>
      <div class="card flash-err"><?= h($error) ?></div>
    <?php endforeach; ?>
  <?php elseif (!$rows): ?>
    <div class="card">No bookings for this room yet.</div>
  <?php else: ?>
    <div class="card">
      <p class="listing-meta"><?= (int)$total ?> booking<?= $total === 1 ? '' : 's' ?> · newest first</p>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Guest</th>
              <th>Phone</th>
              <th>Check-in</th>
              <th>Check-out</th>
              <th>Beds</th>
              <th>Status</th>
              <th>Booked</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
              $guestName = trim((string)($row['guest_name'] ?? ''));
              if ($guestName === '') {
                  $guestName = trim((string)($row['guest_email'] ?? ''));
              }
              if ($guestName === '') {
                  $guestName = 'Guest';
              }
              $phone = trim((string)($row['guest_phone'] ?? ''));
              if ($phone === '') {
                  $phone = trim((string)($row['account_phone'] ?? ''));
              }
              $status = (string)$row['status'];
              $label = ucfirst(str_replace('_', ' ', $status));
              $badge = $badges[$status] ?? 'b-pending';
              $booked = !empty($row['created_at']) ? date('M j, Y', strtotime((string)$row['created_at'])) : '—';
              ?>
              <tr>
                <td><?= h($guestName) ?></td>
                <td><?= $phone !== '' ? h($phone) : '—' ?></td>
                <td><?= h((string)$row['check_in']) ?></td>
                <td><?= h((string)$row['check_out']) ?></td>
                <td><?= (int)$row['beds'] ?></td>
                <td><span class="badge <?= h($badge) ?>"><?= h($label) ?></span></td>
                <td><?= h($booked) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1): ?>
        <nav class="pager" aria-label="Bookings pages">
          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-soft' ?>"
               href="/owner-bookings.php?room_id=<?= $roomId ?>&amp;page=<?= $p ?>"><?= $p ?></a>
          <?php endfor; ?>
        </nav>
      <?php endif; ?>
    </div>
  <?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
