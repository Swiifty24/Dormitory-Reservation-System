<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity.php';
require_role('admin');

try {
    require_once __DIR__ . '/../db.php';
} catch (Throwable $e) {
    error_log('Admin pending database error: ' . $e->getMessage());
}

$adminId = (int)current_user()['id'];
$hasDb = isset($pdo) && $pdo instanceof PDO;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_err'] = 'Invalid request security token.';
        header('Location: /admin/pending.php');
        exit;
    }
    if (!$hasDb) {
        $_SESSION['flash_err'] = 'The database is unavailable.';
        header('Location: /admin/pending.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    $reason = trim((string)($_POST['decline_reason'] ?? ''));
    try {
        if ($action !== 'listing_approve' && $action !== 'listing_decline') {
            throw new RuntimeException('Unknown action.');
        }
        $id = filter_var($_POST['listing_id'] ?? 0, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        if (!$id) {
            throw new RuntimeException('Invalid room.');
        }
        $reasonLen = function_exists('mb_strlen') ? mb_strlen($reason, 'UTF-8') : strlen($reason);
        if ($action === 'listing_decline' && ($reasonLen < 10 || $reasonLen > 500)) {
            throw new RuntimeException('Reason must be 10 to 500 characters.');
        }

        $pdo->beginTransaction();
        $rowStmt = $pdo->prepare('SELECT title FROM rooms WHERE id = ? AND listing_status = ? FOR UPDATE');
        $rowStmt->execute([$id, 'pending']);
        $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('That room is no longer pending.');
        }

        if ($action === 'listing_approve') {
            $upd = $pdo->prepare(
                "UPDATE rooms SET listing_status = 'approved', reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ? AND listing_status = 'pending'"
            );
            $upd->execute([$adminId, $id]);
            $_SESSION['flash_msg'] = 'Room approved.';
            $pdo->commit();
            log_activity(
                $pdo,
                $adminId,
                'admin',
                'room_approved',
                'room',
                $id,
                trim((string)$row['title']) !== '' ? (string)$row['title'] : null
            );
        } else {
            $upd = $pdo->prepare(
                "UPDATE rooms SET listing_status = 'declined', decline_reason = ?,
                        reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ? AND listing_status = 'pending'"
            );
            $upd->execute([$reason, $adminId, $id]);
            $_SESSION['flash_msg'] = 'Room declined: ' . $reason;
            $pdo->commit();
            log_activity($pdo, $adminId, 'admin', 'room_declined', 'room', $id, $reason);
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
    header('Location: /admin/pending.php');
    exit;
}

$title = 'Admin — Pending Rooms';
$active = 'pending';
require_once __DIR__ . '/../includes/admin_header.php';

$hasDb = isset($pdo) && $pdo instanceof PDO;
$flashMessage = $_SESSION['flash_msg'] ?? null;
$flashError = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);

$listings = [];
$photosByRoom = [];
$amenitiesByRoom = [];
$nearbyByRoom = [];
$dbError = null;

if ($hasDb) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.room_no, r.title, r.price_per_month, r.capacity, r.address,
                    r.other_amenities, r.latitude, r.longitude, r.created_at,
                    COALESCE(NULLIF(u.full_name, ''), u.email, 'Unknown') AS owner_name
             FROM rooms r
             LEFT JOIN users u ON u.id = r.owner_id
             WHERE r.listing_status = 'pending'
             ORDER BY r.created_at, r.id"
        );
        $stmt->execute();
        $listings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($listings) {
            $ids = array_map('intval', array_column($listings, 'id'));
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            $pStmt = $pdo->prepare(
                "SELECT room_id, file_path
                 FROM room_photos
                 WHERE room_id IN ($placeholders)
                 ORDER BY sort_order, id"
            );
            $pStmt->execute($ids);
            foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $photo) {
                if (is_string($photo['file_path']) && trim($photo['file_path']) !== '') {
                    $photosByRoom[(int)$photo['room_id']][] = $photo['file_path'];
                }
            }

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
        }
    } catch (Throwable $e) {
        error_log('pending list query failed: ' . $e->getMessage());
        $dbError = 'Could not load pending rooms.';
    }
} else {
    $dbError = 'Database is unavailable. Make sure the MariaDB VM is running.';
}
?>
<h1><?= icon('pending', 'ic-lg') ?> <span>Pending rooms</span></h1>

<?php if ($flashMessage): ?>
  <div class="card"><span class="badge b-approved">Success</span> <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
  <div class="card"><span class="badge b-declined">Notice</span> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($dbError): ?>
  <div class="card"><p><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></p></div>
<?php elseif (!$listings): ?>
  <div class="card empty-state">
    <div class="empty-icon"><?= icon('approve', 'ic-lg') ?></div>
    <h2>You're all caught up</h2>
    <p class="muted">No pending rooms to review right now.</p>
    <a class="btn btn-soft" href="/admin/rooms.php"><?= icon('rooms') ?><span>All rooms</span></a>
  </div>
<?php else: ?>
  <?php foreach ($listings as $row): ?>
    <?php
      $roomId = (int)$row['id'];
      $rowTitle = trim((string)$row['title']) !== '' ? (string)$row['title'] : 'Room ' . (string)$row['room_no'];
      $ownerRaw = trim((string)($row['owner_name'] ?? ''));
      $ownerDisplay = strcasecmp($ownerRaw, 'Unknown') === 0 ? '' : $ownerRaw;
      $price = (float)($row['price_per_month'] ?? 0);
      $priceDisplay = $price > 0 ? 'PHP ' . number_format($price, 2) . ' / month' : '';
      $cap = (int)$row['capacity'];
      $rowPhotos = $photosByRoom[$roomId] ?? [];
      $rowAmenities = $amenitiesByRoom[$roomId] ?? [];
      $rowNearby = $nearbyByRoom[$roomId] ?? [];
      $hasCoords = is_numeric($row['latitude'] ?? null) && is_numeric($row['longitude'] ?? null);
      $mapUrl = $hasCoords
          ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((float)$row['latitude'] . ',' . (float)$row['longitude'])
          : '';
    ?>
    <article class="card listing">
      <div class="listing-head">
        <h2><?= htmlspecialchars($rowTitle, ENT_QUOTES, 'UTF-8') ?></h2>
        <span class="badge b-pending">Pending</span>
      </div>

      <div class="listing-meta">
        <span><strong>Owner:</strong> <?= admin_or_not_set($ownerDisplay) ?></span>
        <span><strong>Price:</strong> <?= admin_or_not_set($priceDisplay) ?></span>
        <span><strong>Capacity:</strong> <?= $cap ?> <?= $cap === 1 ? 'bed' : 'beds' ?></span>
        <span>
          <strong>Address:</strong> <?= admin_or_not_set($row['address'] ?? '') ?>
          <?php if ($hasCoords): ?>
            · <a href="<?= htmlspecialchars($mapUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"><?= icon('pin') ?><span>View on map</span></a>
          <?php endif; ?>
        </span>
        <span><strong>Submitted:</strong> <?= htmlspecialchars(admin_format_datetime($row['created_at'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <?php if ($rowPhotos): ?>
        <div class="photo-strip">
          <?php foreach ($rowPhotos as $photoPath): ?>
            <img src="<?= htmlspecialchars((string)$photoPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($rowTitle, ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="pending-extras">
        <div>
          <h3>Amenities</h3>
          <?php if ($rowAmenities): ?>
            <ul class="room-chips">
              <?php foreach ($rowAmenities as $amenity): ?>
                <li class="room-chip"><?= icon((string)$amenity['icon']) ?><span><?= htmlspecialchars((string)$amenity['label'], ENT_QUOTES, 'UTF-8') ?></span></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="pending-empty">None listed.</p>
          <?php endif; ?>
          <?php if (!empty($row['other_amenities'])): ?>
            <p class="room-other-amenities">Other: <?= htmlspecialchars((string)$row['other_amenities'], ENT_QUOTES, 'UTF-8') ?></p>
          <?php endif; ?>
        </div>
        <div>
          <h3>Nearby places</h3>
          <?php if ($rowNearby): ?>
            <ul class="pending-nearby">
              <?php foreach ($rowNearby as $place): ?>
                <li>
                  <span><?= htmlspecialchars((string)$place['name'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span><?= htmlspecialchars(ucfirst((string)$place['category']), ENT_QUOTES, 'UTF-8') ?> · <?= (int)$place['walk_minutes'] ?> min walk</span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="pending-empty">None listed.</p>
          <?php endif; ?>
        </div>
      </div>

      <div class="actions">
        <form method="post" action="/admin/pending.php">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="listing_approve">
          <input type="hidden" name="listing_id" value="<?= $roomId ?>">
          <button type="submit" class="btn"><?= icon('approve') ?><span>Approve</span></button>
        </form>
        <details>
          <summary class="btn btn-soft"><?= icon('decline') ?><span>Decline</span></summary>
          <form method="post" action="/admin/pending.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="listing_decline">
            <input type="hidden" name="listing_id" value="<?= $roomId ?>">
            <label>Reason (10–500 characters)
              <textarea name="decline_reason" minlength="10" maxlength="500" required></textarea>
            </label>
            <button type="submit" class="btn btn-soft">Save decline</button>
          </form>
        </details>
      </div>
    </article>
  <?php endforeach; ?>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/admin_footer.php';
