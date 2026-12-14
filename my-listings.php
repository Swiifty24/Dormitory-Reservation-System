<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/price.php';
require_login();

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('my-listings database error: ' . $e->getMessage());
}

$userId = (int)current_user()['id'];
$errors = [];
$success = isset($_GET['ok']);

// One-time message from edit-room.php or delete-room.php.
$flash = $_SESSION['listing_flash'] ?? null;
unset($_SESSION['listing_flash']);
$flashMessage = is_array($flash) ? (string)($flash['message'] ?? '') : '';
$flashType = is_array($flash) && ($flash['type'] ?? '') === 'err' ? 'err' : 'ok';

$rows = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, title, description, price_per_month, capacity, address, listing_status, decline_reason,
                    (SELECT rp.file_path FROM room_photos rp WHERE rp.room_id = rooms.id
                     ORDER BY rp.sort_order, rp.id LIMIT 1) AS cover,
                    (SELECT COUNT(*) FROM reservations rv
                     WHERE rv.room_id = rooms.id
                       AND rv.status IN ('approved', 'checked_in')
                       AND COALESCE(rv.check_out, '9999-12-31') >= CURDATE()) AS active_bookings
             FROM rooms WHERE owner_id = ? ORDER BY created_at DESC, id DESC"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('my-listings query failed: ' . $e->getMessage());
        $errors[] = 'Listings are temporarily unavailable. Please try again later.';
    }
}

$badges = [
    'pending'  => 'b-pending',
    'approved' => 'b-approved',
    'declined' => 'b-declined',
];
$statusIcons = ['pending' => 'pending', 'approved' => 'approve', 'declined' => 'decline'];

// Status filter pills (presentation only: filters this owner's rows in PHP).
$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'approved', 'pending', 'declined'], true)) {
    $statusFilter = 'all';
}
$statusCounts = ['all' => count($rows), 'approved' => 0, 'pending' => 0, 'declined' => 0];
foreach ($rows as $countRow) {
    $countStatus = (string)($countRow['listing_status'] ?? '');
    if (isset($statusCounts[$countStatus])) {
        $statusCounts[$countStatus]++;
    }
}
$visibleRows = $statusFilter === 'all'
    ? $rows
    : array_values(array_filter($rows, static fn($r) => (string)($r['listing_status'] ?? '') === $statusFilter));
$pageTitle = 'My listings';
$pageSubtitle = 'Manage the rooms you have posted.';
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


  <?php if ($flashMessage !== ''): ?>
    <div class="card <?= $flashType === 'err' ? 'flash-err' : 'flash-ok' ?>">
      <?= icon($flashType === 'err' ? 'decline' : 'approve') ?> <?= h($flashMessage) ?>
    </div>
  <?php elseif ($success): ?>
    <div class="card flash-ok"><?= icon('approve') ?> Your listing was submitted for admin review.</div>
  <?php endif; ?>

  <?php foreach ($errors as $error): ?>
    <div class="card flash-err"><?= h($error) ?></div>
  <?php endforeach; ?>

  <?php if ($rows): ?>
    <div class="listing-filters" role="group" aria-label="Filter listings by status">
      <?php foreach (['all' => 'All', 'approved' => 'Approved', 'pending' => 'Pending', 'declined' => 'Declined'] as $filterKey => $filterLabel): ?>
        <a class="account-nav-link listing-filter-pill<?= $statusFilter === $filterKey ? ' is-active' : '' ?>"
           href="/my-listings.php<?= $filterKey === 'all' ? '' : '?status=' . $filterKey ?>"
           <?= $statusFilter === $filterKey ? 'aria-current="true"' : '' ?>><span><?= h($filterLabel) ?></span><span class="listing-filter-count"><?= (int)$statusCounts[$filterKey] ?></span></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="create-room-row listings-create-row">
    <a href="/post-room.php" class="create-room-btn"><?= icon('plus') ?>Create a room</a>
  </div>

  <?php if (!$rows): ?>
    <div class="bookings-empty">
      <span class="rooms-empty-icon"><?= icon('rooms') ?></span>
      <h2>You have not posted a room yet</h2>
      <p>Create your first listing and send it to the admin for review.</p>
      <a class="btn btn-primary" href="/post-room.php">Create a room</a>
    </div>
  <?php elseif (!$visibleRows): ?>
    <div class="card listing-filter-empty">
      <p>No <?= h($statusFilter) ?> listings yet. <a href="/my-listings.php">Show all listings</a></p>
    </div>
  <?php else: ?>
  <div class="listings-grid">
  <?php foreach ($visibleRows as $row): ?>
    <?php
    $roomId = (int)$row['id'];
    $status = (string)($row['listing_status'] ?? 'pending');
    $label = ucfirst($status);
    $badge = $badges[$status] ?? 'b-pending';
    $statusIcon = $statusIcons[$status] ?? 'pending';
    $dialogId = 'delete-room-' . $roomId;
    $listingTitle = trim((string)($row['title'] ?? '')) !== '' ? trim((string)$row['title']) : 'Room ' . $roomId;
    $listingAddress = trim((string)($row['address'] ?? ''));
    $listingBeds = max(0, (int)($row['capacity'] ?? 0));
    $listingPricePerBed = room_price_per_bed($row, $listingBeds);
    $listingWholePrice = (float)($row['price_per_month'] ?? 0);
    $activeBookings = max(0, (int)($row['active_bookings'] ?? 0));
    if ($status === 'approved') {
        $statusMeaning = 'visible to guests';
    } elseif ($status === 'declined') {
        $declineReason = trim((string)($row['decline_reason'] ?? ''));
        $statusMeaning = $declineReason !== '' ? $declineReason : 'no reason given';
    } else {
        $statusMeaning = 'waiting for admin review';
    }
    ?>
    <article class="card listing-card">
      <div class="room-card-media">
        <span class="room-card-placeholder" aria-hidden="true"><?= icon('rooms') ?></span>
        <?php if (!empty($row['cover'])): ?>
          <img src="<?= h((string)$row['cover']) ?>" alt="<?= h($listingTitle) ?>" width="800" height="600"
               loading="lazy" onerror="this.hidden=true">
        <?php endif; ?>
      </div>
      <div class="listing-card-body">
        <h3><?= h($listingTitle) ?></h3>
        <p class="listing-status-line">
          <span class="badge listing-status-badge <?= h($badge) ?>"><?= icon($statusIcon) ?><span><?= h($label) ?></span></span>
          <span class="listing-status-meaning">- <?= h($statusMeaning) ?></span>
        </p>
        <p class="listing-address"><?= icon('pin') ?><?php if ($listingAddress !== ''): ?><span><?= h($listingAddress) ?></span><?php else: ?><span class="muted">Address not set</span><?php endif; ?></p>
        <p class="room-card-price">
          <strong><?= h(format_room_price($listingPricePerBed)) ?></strong>
          <?php if ($listingPricePerBed !== null): ?><span class="room-card-price-unit">/ bed / month</span><?php endif; ?>
        </p>
        <?php if ($listingWholePrice > 0): ?>
          <p class="room-card-price-room"><?= h(format_room_price($listingWholePrice)) ?> per room</p>
        <?php endif; ?>
        <p class="listing-beds"><?= icon('bed') ?><span><?= $listingBeds ?> <?= $listingBeds === 1 ? 'bed' : 'beds' ?></span></p>

        <a class="btn btn-primary listing-manage" href="/owner-bookings.php?room_id=<?= $roomId ?>">
          <span>Manage bookings</span>
          <span class="listing-count-badge" aria-label="<?= $activeBookings ?> active booking<?= $activeBookings === 1 ? '' : 's' ?>"><?= $activeBookings ?></span>
        </a>
        <div class="listing-secondary">
          <a class="btn btn-soft" href="/edit-room.php?id=<?= $roomId ?>">Edit</a>
          <a class="btn btn-soft" href="/room.php?id=<?= $roomId ?>">View</a>
        </div>
        <button type="button" class="btn-delete-link" data-delete-open="<?= h($dialogId) ?>">Delete listing</button>
      </div>

      <dialog class="confirm-dialog" id="<?= h($dialogId) ?>" aria-labelledby="<?= h($dialogId) ?>-title">
        <form method="post" action="/delete-room.php">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="room_id" value="<?= $roomId ?>">
          <h2 id="<?= h($dialogId) ?>-title">Delete this listing?</h2>
          <p>&ldquo;<?= h($listingTitle) ?>&rdquo; and its photos will be permanently deleted. This cannot be undone. A room with future bookings cannot be deleted.</p>
          <div class="dialog-actions">
            <button type="button" class="btn btn-soft" data-delete-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Delete listing</button>
          </div>
        </form>
      </dialog>
    </article>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>

<script>
(function () {
  'use strict';

  document.querySelectorAll('[data-delete-open]').forEach(function (button) {
    button.addEventListener('click', function () {
      var dialog = document.getElementById(button.getAttribute('data-delete-open') || '');
      if (!dialog) return;
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      } else {
        dialog.setAttribute('open', '');
      }
    });
  });

  document.querySelectorAll('.confirm-dialog').forEach(function (dialog) {
    function close() {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    }
    dialog.querySelectorAll('[data-delete-close]').forEach(function (button) {
      button.addEventListener('click', close);
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) close(); // backdrop click
    });
  });
})();
</script>

  </div><!-- /.account-wrap -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
