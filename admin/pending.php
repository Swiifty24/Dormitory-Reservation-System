<?php
$title = 'Admin — Pending Review';
$active = 'pending';
require_once __DIR__ . '/../includes/admin_header.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function back_to(string $tab): void
{
    header('Location: /admin/pending.php?tab=' . ($tab === 'reservations' ? 'reservations' : 'listings'));
    exit;
}

$adminId = (int)current_user()['id'];
$hasDb = isset($pdo) && $pdo instanceof PDO;
$tab = ($_GET['tab'] ?? 'listings') === 'reservations' ? 'reservations' : 'listings';
$flashMessage = $_SESSION['flash_msg'] ?? null;
$flashError = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = ($_POST['tab'] ?? 'listings') === 'reservations' ? 'reservations' : 'listings';
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_err'] = 'Invalid request security token.';
        back_to($back);
    }
    if (!$hasDb) {
        $_SESSION['flash_err'] = 'The database is unavailable.';
        back_to($back);
    }

    $action = (string)($_POST['action'] ?? '');
    $reason = trim((string)($_POST['decline_reason'] ?? ''));
    try {
        if ($action === 'listing_approve' || $action === 'listing_decline') {
            $id = filter_var($_POST['listing_id'] ?? 0, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]);
            if (!$id) {
                throw new RuntimeException('Invalid listing.');
            }
            if ($action === 'listing_decline' && (strlen($reason) < 10 || strlen($reason) > 500)) {
                throw new RuntimeException('Reason must be 10 to 500 characters.');
            }
            $pdo->beginTransaction();
            $rowStmt = $pdo->prepare('SELECT title FROM rooms WHERE id = ? AND listing_status = ? FOR UPDATE');
            $rowStmt->execute([$id, 'pending']);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new RuntimeException('That listing is no longer pending.');
            }
            if ($action === 'listing_approve') {
                $upd = $pdo->prepare(
                    "UPDATE rooms SET listing_status = 'approved', reviewed_by = ?, reviewed_at = NOW()
                     WHERE id = ? AND listing_status = 'pending'"
                );
                $upd->execute([$adminId, $id]);
                $logAction = 'listing_approved';
                $_SESSION['flash_msg'] = 'Listing approved.';
            } else {
                $upd = $pdo->prepare(
                    "UPDATE rooms SET listing_status = 'declined', decline_reason = ?,
                            reviewed_by = ?, reviewed_at = NOW()
                     WHERE id = ? AND listing_status = 'pending'"
                );
                $upd->execute([$reason, $adminId, $id]);
                $logAction = 'listing_declined';
                $_SESSION['flash_msg'] = 'Listing declined: ' . $reason;
            }
            $log = $pdo->prepare('INSERT INTO activity_log (admin_id, action, target) VALUES (?, ?, ?)');
            $log->execute([$adminId, $logAction, 'Listing #' . $id . ' (' . $row['title'] . ')']);
            $pdo->commit();
        } elseif ($action === 'reservation_approve' || $action === 'reservation_decline') {
            $id = filter_var($_POST['reservation_id'] ?? 0, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]);
            if (!$id) {
                throw new RuntimeException('Invalid reservation.');
            }
            if ($action === 'reservation_decline' && (strlen($reason) < 10 || strlen($reason) > 500)) {
                throw new RuntimeException('Reason must be 10 to 500 characters.');
            }
            $pdo->beginTransaction();
            $rowStmt = $pdo->prepare(
                'SELECT room_id, beds, check_in, check_out FROM reservations WHERE id = ? AND status = ? FOR UPDATE'
            );
            $rowStmt->execute([$id, 'pending']);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new RuntimeException('That reservation is no longer pending.');
            }
            if ($action === 'reservation_decline') {
                $upd = $pdo->prepare(
                    "UPDATE reservations SET status = 'declined', decline_reason = ?,
                            decided_by = ?, decided_at = NOW()
                     WHERE id = ? AND status = 'pending'"
                );
                $upd->execute([$reason, $adminId, $id]);
                $logAction = 'reservation_declined';
                $_SESSION['flash_msg'] = 'Reservation declined: ' . $reason;
            } else {
                $roomStmt = $pdo->prepare(
                    "SELECT room_no, capacity, status, listing_status FROM rooms WHERE id = ? FOR UPDATE"
                );
                $roomStmt->execute([(int)$row['room_id']]);
                $room = $roomStmt->fetch(PDO::FETCH_ASSOC);
                if (!$room || $room['listing_status'] !== 'approved') {
                    throw new RuntimeException('That room is not approved for reservations.');
                }
                if ($room['status'] === 'maintenance') {
                    throw new RuntimeException('That room is under maintenance.');
                }
                $busy = $pdo->prepare(
                    "SELECT COALESCE(SUM(beds), 0) FROM reservations
                     WHERE room_id = ? AND id <> ? AND status IN ('approved', 'pending')
                       AND check_in < ? AND check_out > ?"
                );
                $busy->execute([
                    (int)$row['room_id'], $id, $row['check_out'], $row['check_in'],
                ]);
                $taken = (int)$busy->fetchColumn();
                if ($taken + (int)$row['beds'] > (int)$room['capacity']) {
                    throw new RuntimeException('Not enough beds are free for those dates.');
                }
                $upd = $pdo->prepare(
                    "UPDATE reservations SET status = 'approved', decided_by = ?, decided_at = NOW()
                     WHERE id = ? AND status = 'pending'"
                );
                $upd->execute([$adminId, $id]);
                $logAction = 'reservation_approved';
                $_SESSION['flash_msg'] = 'Reservation approved.';
            }
            $log = $pdo->prepare('INSERT INTO activity_log (admin_id, action, target) VALUES (?, ?, ?)');
            $log->execute([$adminId, $logAction, 'Reservation #' . $id]);
            $pdo->commit();
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_err'] = $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('pending decision failed: ' . $e->getMessage());
        $_SESSION['flash_err'] = 'Could not save the decision. Please try again.';
    }
    back_to($back);
}

$listings = [];
$reservations = [];
if ($hasDb) {
    try {
        if ($tab === 'listings') {
            $stmt = $pdo->prepare(
                "SELECT r.id, r.title, r.price_per_month, r.capacity, r.address, r.other_amenities, r.created_at,
                        COALESCE(NULLIF(u.full_name, ''), u.email, 'Unknown') AS owner_name,
                        (SELECT rp.file_path FROM room_photos rp WHERE rp.room_id = r.id
                         ORDER BY rp.sort_order, rp.id LIMIT 1) AS cover
                 FROM rooms r LEFT JOIN users u ON u.id = r.owner_id
                 WHERE r.listing_status = 'pending'
                 ORDER BY r.created_at, r.id"
            );
            $stmt->execute();
            $listings = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $amenitiesByRoom = [];
            $nearbyByRoom = [];
            if ($listings) {
                try {
                    $ids = array_map('intval', array_column($listings, 'id'));
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $aStmt = $pdo->prepare(
                        "SELECT ra.room_id, a.label, a.icon
                         FROM room_amenities ra
                         JOIN amenities a ON a.id = ra.amenity_id
                         WHERE ra.room_id IN ($placeholders)
                         ORDER BY a.label"
                    );
                    $aStmt->execute($ids);
                    foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $amenity) {
                        $amenitiesByRoom[(int)$amenity['room_id']][] = $amenity;
                    }
                    $nStmt = $pdo->prepare(
                        "SELECT room_id, name, category, walk_minutes
                         FROM nearby_places
                         WHERE room_id IN ($placeholders)
                         ORDER BY category, name"
                    );
                    $nStmt->execute($ids);
                    foreach ($nStmt->fetchAll(PDO::FETCH_ASSOC) as $place) {
                        $nearbyByRoom[(int)$place['room_id']][] = $place;
                    }
                } catch (Throwable $e) {
                    error_log('pending extras query failed: ' . $e->getMessage());
                }
            }
        } else {
            $stmt = $pdo->prepare(
                "SELECT rv.id, rv.check_in, rv.check_out, rv.beds, rv.created_at,
                        COALESCE(NULLIF(u.full_name, ''), u.email, 'Unknown') AS user_name,
                        r.title, r.room_no, r.capacity
                 FROM reservations rv
                 LEFT JOIN users u ON u.id = rv.user_id
                 LEFT JOIN rooms r ON r.id = rv.room_id
                 WHERE rv.status = 'pending'
                 ORDER BY rv.created_at, rv.id"
            );
            $stmt->execute();
            $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $e) {
        error_log('pending list query failed: ' . $e->getMessage());
        $_SESSION['flash_err'] = 'Could not load pending items.';
    }
}
?>
<h1><?= icon('pending', 'ic-lg') ?> Pending review</h1>

<?php if ($flashMessage): ?>
  <div class="card"><span class="badge b-approved">Success</span> <?= h($flashMessage) ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
  <div class="card"><span class="badge b-declined">Notice</span> <?= h($flashError) ?></div>
<?php endif; ?>

<nav class="actions">
  <a class="btn <?= $tab === 'listings' ? '' : 'btn-soft' ?>" href="/admin/pending.php?tab=listings">
    <?= icon('rooms') ?> Listings <span class="badge b-pending"><?= h($pendingListings) ?></span>
  </a>
  <a class="btn <?= $tab === 'reservations' ? '' : 'btn-soft' ?>" href="/admin/pending.php?tab=reservations">
    <?= icon('reservations') ?> Reservations <span class="badge b-pending"><?= h($pendingReservations) ?></span>
  </a>
</nav>

<?php if ($tab === 'listings'): ?>
  <?php if (!$listings): ?>
    <div class="card">No pending listings to review.</div>
  <?php else: ?>
    <div class="card table-wrap">
      <table>
        <thead><tr><th>Photo</th><th>Title</th><th>Owner</th><th>Price</th><th>Capacity</th><th>Address</th><th>Submitted</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($listings as $row): ?>
            <tr>
              <td><?php if (!empty($row['cover'])): ?><img src="<?= h($row['cover']) ?>" alt="" width="80" loading="lazy"><?php endif; ?></td>
              <td><?= h($row['title']) ?></td>
              <td><?= h($row['owner_name']) ?></td>
              <td>PHP <?= h(number_format((float)$row['price_per_month'], 2)) ?></td>
              <td><?= (int)$row['capacity'] ?></td>
              <td><?= h($row['address']) ?></td>
              <td><?= h($row['created_at']) ?></td>
              <td><span class="badge b-pending">pending</span></td>
              <td>
                <div class="actions">
                  <form method="post" action="/admin/pending.php">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="tab" value="listings">
                    <input type="hidden" name="action" value="listing_approve">
                    <input type="hidden" name="listing_id" value="<?= (int)$row['id'] ?>">
                    <button type="submit" class="btn"><?= icon('approve') ?>Approve</button>
                  </form>
                  <details>
                    <summary><?= icon('decline') ?>Decline</summary>
                    <form method="post" action="/admin/pending.php">
                      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="tab" value="listings">
                      <input type="hidden" name="action" value="listing_decline">
                      <input type="hidden" name="listing_id" value="<?= (int)$row['id'] ?>">
                      <label>Reason (10–500 characters)
                        <textarea name="decline_reason" minlength="10" maxlength="500" required></textarea>
                      </label>
                      <button type="submit" class="btn btn-soft">Save decline</button>
                    </form>
                  </details>
                </div>
              </td>
            </tr>
            <?php
            $rowAmenities = $amenitiesByRoom[(int)$row['id']] ?? [];
            $rowNearby = $nearbyByRoom[(int)$row['id']] ?? [];
            ?>
            <tr class="pending-detail">
              <td colspan="9">
                <div class="pending-extras">
                  <div>
                    <h3>Amenities</h3>
                    <?php if ($rowAmenities): ?>
                      <ul class="room-chips">
                        <?php foreach ($rowAmenities as $amenity): ?>
                          <li class="room-chip"><?= icon((string)$amenity['icon']) ?><span><?= h((string)$amenity['label']) ?></span></li>
                        <?php endforeach; ?>
                      </ul>
                    <?php else: ?>
                      <p class="pending-empty">None listed.</p>
                    <?php endif; ?>
                    <?php if (!empty($row['other_amenities'])): ?>
                      <p class="room-other-amenities">Other: <?= h((string)$row['other_amenities']) ?></p>
                    <?php endif; ?>
                  </div>
                  <div>
                    <h3>Nearby</h3>
                    <?php if ($rowNearby): ?>
                      <ul class="pending-nearby">
                        <?php foreach ($rowNearby as $place): ?>
                          <li>
                            <span><?= h((string)$place['name']) ?></span>
                            <span><?= h(ucfirst((string)$place['category'])) ?> · <?= (int)$place['walk_minutes'] ?> min walk</span>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    <?php else: ?>
                      <p class="pending-empty">None listed.</p>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php else: ?>
  <?php if (!$reservations): ?>
    <div class="card">No pending reservations to review.</div>
  <?php else: ?>
    <div class="card table-wrap">
      <table>
        <thead><tr><th>User</th><th>Room</th><th>Dates</th><th>Beds</th><th>Submitted</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($reservations as $row): ?>
            <tr>
              <td><?= h($row['user_name']) ?></td>
              <td><?= h($row['title'] !== '' ? $row['title'] : 'Room ' . $row['room_no']) ?></td>
              <td><?= h($row['check_in']) ?> → <?= h($row['check_out']) ?></td>
              <td><?= (int)$row['beds'] ?> / <?= (int)$row['capacity'] ?></td>
              <td><?= h($row['created_at']) ?></td>
              <td><span class="badge b-pending">pending</span></td>
              <td>
                <div class="actions">
                  <form method="post" action="/admin/pending.php">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="tab" value="reservations">
                    <input type="hidden" name="action" value="reservation_approve">
                    <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                    <button type="submit" class="btn"><?= icon('approve') ?>Approve</button>
                  </form>
                  <details>
                    <summary><?= icon('decline') ?>Decline</summary>
                    <form method="post" action="/admin/pending.php">
                      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="tab" value="reservations">
                      <input type="hidden" name="action" value="reservation_decline">
                      <input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
                      <label>Reason (10–500 characters)
                        <textarea name="decline_reason" minlength="10" maxlength="500" required></textarea>
                      </label>
                      <button type="submit" class="btn btn-soft">Save decline</button>
                    </form>
                  </details>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
