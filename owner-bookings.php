<?php
// owner-bookings.php — read-only list of one room's bookings, for its owner.
// 20 per page, newest first. Other users get a 404.

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_once __DIR__ . '/includes/availability.php';
require_login();

function owner_bookings_not_found(): void
{
    http_response_code(404);
    $pageTitle = 'Room not found';
    $pageSubtitle = '';
    $activeNav = 'rooms';
    $hidePageTitleBand = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="account-wrap">
      <div class="card">
        <h1>Room not found</h1>
        <p>This room does not exist or does not belong to you.</p>
        <a class="btn btn-soft" href="/my-listings.php">Back to my listings</a>
      </div>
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

// ── Mark a stay as moved out (owner of this room only; room check above) ──
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } elseif (!$pdo) {
        $errors[] = 'Bookings are temporarily unavailable. Please try again later.';
    } elseif (($_POST['action'] ?? '') === 'mark_moved_out') {
        $reservationId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        if ($reservationId === false || $reservationId === null) {
            $errors[] = 'Invalid booking.';
        } else {
            try {
                $endStmt = $pdo->prepare(
                    "UPDATE reservations
                     SET status = 'completed', check_out = CURDATE()
                     WHERE id = ? AND room_id = ?
                       AND status IN ('approved', 'checked_in')"
                );
                $endStmt->execute([(int)$reservationId, $roomId]);
                if ($endStmt->rowCount() === 0) {
                    $errors[] = 'That booking can no longer be ended.';
                } else {
                    log_activity($pdo, $userId, 'user', 'stay_ended', 'reservation', (int)$reservationId, null);
                    header('Location: /owner-bookings.php?room_id=' . $roomId . '&page=' . $page . '&ended=1');
                    exit;
                }
            } catch (Throwable $e) {
                error_log('owner-bookings mark moved out failed: ' . $e->getMessage());
                $errors[] = 'Could not end that stay. Please try again.';
            }
        }
    }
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
$pageSubtitle = 'Bookings for this room, and moved-out stays.';
$activeNav = 'rooms';
$hidePageTitleBand = true;
require_once __DIR__ . '/includes/header.php';
?>

  <div class="account-wrap">
  <div class="account-title">
    <h1><?= h($pageTitle) ?></h1>
    <?php if ($pageSubtitle !== ''): ?><p><?= h($pageSubtitle) ?></p><?php endif; ?>
  </div>
  <?php require_once __DIR__ . '/includes/account_nav.php'; ?>


  <div class="create-room-row listings-create-row">
    <a class="btn btn-soft" href="/my-listings.php"><?= icon('back') ?>My listings</a>
  </div>

  <?php if (isset($_GET['ended'])): ?>
    <div class="card flash-ok"><?= icon('approve') ?> Stay ended — the beds are free again.</div>
  <?php endif; ?>

  <?php if ($errors): ?>
    <?php foreach ($errors as $error): ?>
      <div class="card flash-err"><?= h($error) ?></div>
    <?php endforeach; ?>
  <?php elseif (!$rows): ?>
    <div class="card">No bookings for this room yet.</div>
  <?php else: ?>
    <div class="card">
      <p class="listing-meta"><?= (int)$total ?> booking<?= $total === 1 ? '' : 's' ?> · newest first</p>
      <?php
      $activeRows = array_values(array_filter($rows, static fn($r) => in_array((string)($r['status'] ?? ''), ['pending', 'approved', 'checked_in'], true)));
      $pastRows = array_values(array_filter($rows, static fn($r) => !in_array((string)($r['status'] ?? ''), ['pending', 'approved', 'checked_in'], true)));
      $renderBookings = static function (array $list) use ($badges, $roomId): void {
          ?>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Guest</th>
                  <th>Phone</th>
                  <th>Move-in</th>
                  <th>Move-out</th>
                  <th>Beds</th>
                  <th>Status</th>
                  <th>Booked</th>
                  <th><span class="sr-only">Action</span></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($list as $row): ?>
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
                  $moveOut = !empty($row['check_out']) ? format_stay_date((string)$row['check_out']) : 'Open-ended';
                  ?>
                  <tr>
                    <td><?= h($guestName) ?></td>
                    <td><?= $phone !== '' ? h($phone) : '—' ?></td>
                    <td><?= h(format_stay_date((string)($row['check_in'] ?? ''))) ?></td>
                    <td><?= h($moveOut) ?></td>
                    <td><?= (int)$row['beds'] ?></td>
                    <td><span class="badge <?= h($badge) ?>"><?= h($label) ?></span></td>
                    <td><?= h($booked) ?></td>
                    <td>
                      <?php if (in_array($status, ['approved', 'checked_in'], true)): ?>
                        <form method="post">
                          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="mark_moved_out">
                          <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                          <button type="submit" class="btn btn-soft btn-sm">Mark as moved out</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php
      };
      ?>
      <h2>Active bookings</h2>
      <?php if ($activeRows): ?>
        <?php $renderBookings($activeRows); ?>
      <?php else: ?>
        <p>No active bookings.</p>
      <?php endif; ?>

      <h2>Past</h2>
      <?php if ($pastRows): ?>
        <?php $renderBookings($pastRows); ?>
      <?php else: ?>
        <p>No past bookings yet.</p>
      <?php endif; ?>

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

  </div><!-- /.account-wrap -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
