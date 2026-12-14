<?php
// ─────────────────────────────────────────────────────────────
// room.php — room detail page (redesign per wireframe).
// Only listing_status = 'approved' rooms are shown; anything else → 404.
// Prepared statements only; id is cast to int; all output is escaped with h().
// ─────────────────────────────────────────────────────────────

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/price.php';
require_once __DIR__ . '/includes/availability.php';
require_once __DIR__ . '/includes/photo_areas.php';

$pageTitle = 'Room not found';
$pageSubtitle = '';
$activeNav = 'rooms';
$hidePageTitleBand = true;

/** Friendly 404 page — never an empty page. */
function room_not_found(): void
{
    http_response_code(404);
    $pageTitle = 'Room not found';   // header.php reads these from current scope
    $pageSubtitle = '';
    $activeNav = 'rooms';
    $hidePageTitleBand = true;
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="room-wrap room-not-found">
      <h1>Room not found</h1>
      <p class="room-muted">Sorry, we couldn't find that room. It may have been removed or isn't available.</p>
      <p><a class="btn btn-primary" href="/rooms.php">Back to all rooms</a></p>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

/** Strict Y-m-d date parser; returns null on bad input. */
function room_parse_date(string $value): ?DateTimeImmutable
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        return null;
    }
    return $date;
}

/** Root-relative photo src: 'images/x.jpg' → '/images/x.jpg'. Leaves absolute URLs alone. */
function room_photo_src(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^(https?:)?//#i', $path) || str_starts_with($path, 'data:')) {
        return $path;
    }
    return '/' . ltrim($path, '/');
}

/** icon($name) if symbol `i-$name` exists in images/icons.svg, else icon($fallback). */
function room_icon(string $name, string $fallback = 'pin'): string
{
    static $ids = null;
    if ($ids === null) {
        $svg = (string)@file_get_contents(__DIR__ . '/images/icons.svg');
        preg_match_all('/id="i-([^"]+)"/', $svg, $m);
        $ids = array_flip($m[1] ?? []);
    }
    return icon(isset($ids[$name]) ? $name : $fallback);
}

// ── Validate id (cast to int, must be ≥ 1) ──
$rawId = $_GET['id'] ?? null;
$id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    room_not_found();
}
$id = (int)$id;

// ── Load room (approved only) ──
$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('room database error: ' . $e->getMessage());
}

$room = null;
$photos = [];
$photoAreaCounts = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.*, COALESCE(NULLIF(u.full_name, ''), '') AS owner_name
             FROM rooms r
             LEFT JOIN users u ON u.id = r.owner_id
             WHERE r.id = ? AND r.listing_status = 'approved'"
        );
        $stmt->execute([$id]);
        $room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        error_log('room query failed: ' . $e->getMessage());
        $room = null;
    }
    if ($room) {
        try {
            try {
                $photoStmt = $pdo->prepare(
                    'SELECT file_path, area FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
                );
                $photoStmt->execute([$id]);
                $rawPhotos = $photoStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $areaError) {
                // Before the area migration runs, fall back to the old column.
                $photoStmt = $pdo->prepare(
                    'SELECT file_path FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
                );
                $photoStmt->execute([$id]);
                $rawPhotos = $photoStmt->fetchAll(PDO::FETCH_ASSOC);
            }
            $photos = [];
            foreach ($rawPhotos as $rawPhoto) {
                $path = (string)($rawPhoto['file_path'] ?? '');
                if (trim($path) === '') {
                    continue;
                }
                $photos[] = [
                    'path'  => $path,
                    'area'  => normalize_photo_area($rawPhoto['area'] ?? 'other'),
                ];
            }
        } catch (Throwable $e) {
            error_log('room photos query failed: ' . $e->getMessage());
            $photos = [];
        }
        // Areas this room actually has photos for (for the filter pills).
        $photoAreaCounts = [];
        foreach ($photos as $photo) {
            $photoAreaCounts[$photo['area']] = ($photoAreaCounts[$photo['area']] ?? 0) + 1;
        }
    }
}
if (!$room) {
    room_not_found();
}

// ── Amenities (tables may be missing until the migration is run) ──
$amenities = [];
$amenitiesAvailable = false;
$otherAmenities = trim((string)($room['other_amenities'] ?? ''));
if ($pdo) {
    try {
        $amenStmt = $pdo->prepare(
            'SELECT a.id, a.code, a.label, a.icon
             FROM room_amenities ra
             JOIN amenities a ON a.id = ra.amenity_id
             WHERE ra.room_id = ?
             ORDER BY a.label'
        );
        $amenStmt->execute([$id]);
        $amenities = $amenStmt->fetchAll(PDO::FETCH_ASSOC);
        $amenitiesAvailable = true;
    } catch (Throwable $e) {
        error_log('room amenities query failed: ' . $e->getMessage());
        $amenities = [];
        $amenitiesAvailable = false;
    }
}

// ── Nearby places (table may be missing until the migration is run) ──
$nearby = [];
$nearbyAvailable = false;
if ($pdo) {
    try {
        $nearStmt = $pdo->prepare(
            'SELECT name, category, walk_minutes
             FROM nearby_places
             WHERE room_id = ?
             ORDER BY category, name'
        );
        $nearStmt->execute([$id]);
        $nearby = $nearStmt->fetchAll(PDO::FETCH_ASSOC);
        $nearbyAvailable = true;
    } catch (Throwable $e) {
        error_log('room nearby query failed: ' . $e->getMessage());
        $nearby = [];
        $nearbyAvailable = false;
    }
}

// ── Session user (for login-aware reserve + owner check) ──
$user = current_user();
$capacity = max(1, (int)$room['capacity']);
$ownerId = (int)($room['owner_id'] ?? 0);
$isOwner = $user !== null && $ownerId > 0 && $ownerId === (int)$user['id'];

// Account name/phone for the booking modal's prefilled details.
$accountName = '';
$accountPhone = '';
if ($user && $pdo) {
    try {
        $accountStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $accountStmt->execute([(int)$user['id']]);
        $accountRow = $accountStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($accountRow) {
            $accountName = trim((string)($accountRow['full_name'] ?? ''));
            $accountPhone = trim((string)($accountRow['phone'] ?? ''));
            if ($accountName === '') {
                $accountName = trim((string)($accountRow['email'] ?? ''));
            }
        }
    } catch (Throwable $e) {
        error_log('room account lookup failed: ' . $e->getMessage());
    }
}

// ── Move-in date + availability (open-ended stays) ──
// Shared rule in includes/availability.php: a booking conflicts with every
// active (approved/checked_in) booking whose check_out is NULL or > S.
$today = new DateTimeImmutable('today');

$moveInRaw = trim((string)($_GET['move_in'] ?? $_GET['check_in'] ?? ''));
$moveIn = room_parse_date($moveInRaw);
$dateError = '';

if ($moveInRaw !== '') {
    if (!$moveIn) {
        $dateError = 'Enter a valid move-in date.';
    } elseif ($moveIn < $today) {
        $dateError = 'Move-in date cannot be in the past.';
    } elseif ($moveIn > $today->modify('+12 months')) {
        $dateError = 'Move-in date can be at most 12 months ahead.';
    }
}

$effIn = $today;
if (!$dateError && $moveIn) {
    $effIn = $moveIn;
}
$effInStr = $effIn->format('Y-m-d');
$effInFormatted = format_stay_date($effInStr);

$freeBeds = null;
if ($pdo) {
    try {
        $freeBeds = reservation_beds_free_from($pdo, $id, $capacity, $effInStr);
    } catch (Throwable $e) {
        error_log('availability query failed: ' . $e->getMessage());
        $freeBeds = null;
    }
}
$maxBeds = $freeBeds ?? $capacity;

// Beds requested (1 .. beds free)
$bedsReq = filter_var($_GET['beds'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$beds = $bedsReq === false ? 1 : (int)$bedsReq;
$beds = max(1, min($beds, max(1, $maxBeds)));

// ── Title row data ──
$roomTitle = trim((string)$room['title']) !== '' ? trim((string)$room['title']) : 'Room ' . trim((string)($room['room_no'] ?? ''));
$address = trim((string)($room['address'] ?? ''));
$hasCoords = is_numeric($room['latitude'] ?? null) && is_numeric($room['longitude'] ?? null);
$roomLat = $hasCoords ? (float)$room['latitude'] : null;
$roomLng = $hasCoords ? (float)$room['longitude'] : null;
if ($hasCoords && (!is_finite($roomLat) || !is_finite($roomLng)
    || $roomLat < -90 || $roomLat > 90 || $roomLng < -180 || $roomLng > 180)) {
    $hasCoords = false;
}
$roomLatStr = $hasCoords ? number_format($roomLat, 6, '.', '') : '';
$roomLngStr = $hasCoords ? number_format($roomLng, 6, '.', '') : '';
$osmUrl = $hasCoords
    ? 'https://www.openstreetmap.org/?mlat=' . rawurlencode($roomLatStr)
        . '&mlon=' . rawurlencode($roomLngStr)
        . '#map=16/' . rawurlencode($roomLatStr) . '/' . rawurlencode($roomLngStr)
    : '';
$walkToCampus = $room['walk_to_campus'] ?? ($room['walk_to_campus_minutes'] ?? null);
$walkToCampus = is_scalar($walkToCampus) && trim((string)$walkToCampus) !== '' ? trim((string)$walkToCampus) : null;

$roomType = trim((string)($room['room_type'] ?? $room['type'] ?? ''));
$bathroom = trim((string)($room['bathroom'] ?? ''));

$ownerName = trim((string)($room['owner_name'] ?? ''));
$ownerDisplay = $ownerName;

// ── Price per bed per month (shared rule in includes/price.php) ──
$pricePerBed = room_price_per_bed($room, $capacity);
$priceFormatted = format_room_price($pricePerBed);
$wholePrice = (float)($room['price_per_month'] ?? 0);

// ── Booking modal state (flash + old values from reserve.php) ──
$bookingFlash = $_SESSION['booking_flash'] ?? '';
$bookingFlashType = ($_SESSION['booking_flash_type'] ?? 'err') === 'ok' ? 'ok' : 'err';
unset($_SESSION['booking_flash'], $_SESSION['booking_flash_type']);

$bookingOld = $_SESSION['booking_old'] ?? [];
if (!is_array($bookingOld)) {
    $bookingOld = [];
}
unset($_SESSION['booking_old']);

$bookingOpen = (isset($_GET['book']) && $_GET['book'] === '1')
    || isset($_GET['step'])
    || $bookingFlash !== '';
$bookingStep = filter_var($_GET['step'] ?? 1, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 3],
]);
$bookingStep = $bookingStep === false || $bookingStep === null ? 1 : (int)$bookingStep;

$oldMoveInRaw = '';
if (isset($bookingOld['move_in']) && is_string($bookingOld['move_in'])) {
    $oldMoveInRaw = $bookingOld['move_in'];
} elseif (isset($bookingOld['check_in']) && is_string($bookingOld['check_in'])) {
    $oldMoveInRaw = $bookingOld['check_in'];
}
$oldMoveIn = room_parse_date($oldMoveInRaw);
$bookingMoveIn = $oldMoveIn ? $oldMoveIn->format('Y-m-d') : $effInStr;
$todayStr = $today->format('Y-m-d');
$maxMoveInStr = $today->modify('+12 months')->format('Y-m-d');
if ($bookingMoveIn < $todayStr) {
    $bookingMoveIn = $todayStr;
}
if ($bookingMoveIn > $maxMoveInStr) {
    $bookingMoveIn = $maxMoveInStr;
}

$oldBeds = filter_var($bookingOld['beds'] ?? $beds, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => $capacity],
]);
$bookingBeds = $oldBeds === false || $oldBeds === null ? 1 : (int)$oldBeds;
$bookingPhone = isset($bookingOld['phone']) && is_string($bookingOld['phone'])
    ? trim($bookingOld['phone']) : $accountPhone;
$bookingNote = isset($bookingOld['note']) && is_string($bookingOld['note'])
    ? $bookingOld['note'] : '';
if (mb_strlen($bookingNote) > 255) {
    $bookingNote = mb_substr($bookingNote, 0, 255);
}

$bookingMonthlyTotal = round(($pricePerBed ?? 0) * $bookingBeds, 2);

// Beds free from the prefilled move-in date (display only; the server
// re-checks inside the transaction when the booking is submitted).
$bookingFreeBeds = null;
if ($pdo) {
    try {
        $bookingFreeBeds = reservation_beds_free_from($pdo, $id, $capacity, $bookingMoveIn);
    } catch (Throwable $e) {
        error_log('room booking availability failed: ' . $e->getMessage());
    }
}

// Guests are sent to login first, then returned to the room with the modal open.
$bookReturnUrl = '/room.php?id=' . $id . '&book=1&step=1';
$loginBookUrl = '/login.php?redirect=' . urlencode($bookReturnUrl);

$description = (string)($room['description'] ?? '');
$readMore = mb_strlen($description) > 600;

$pageTitle = $roomTitle;

require_once __DIR__ . '/includes/header.php';
?>

<div class="room-wrap">

  <!-- ── TITLE ROW ── -->
  <header class="room-title-row">
    <h1><?= h($roomTitle) ?></h1>
    <?php if ($address !== '' || $walkToCampus !== null): ?>
      <p class="room-address">
        <?php if ($address !== ''): ?>
          <?= icon('pin') ?>
          <span><?= h($address) ?></span>
        <?php endif; ?>
        <?php if ($walkToCampus !== null): ?>
          <span class="room-walk"><?= icon('walk') ?>Walk to campus: <?= h($walkToCampus) ?></span>
        <?php endif; ?>
      </p>
    <?php endif; ?>
  </header>

  <div class="room-layout">

    <!-- ══════════ LEFT COLUMN ══════════ -->
    <div class="room-main">

      <!-- a. Photo carousel -->
      <section class="room-carousel" data-carousel aria-roledescription="carousel" aria-label="Room photos" tabindex="0">
        <?php if (count($photos) === 0): ?>
          <div class="room-carousel-viewport room-carousel-empty">
            <div class="room-carousel-placeholder"><?= icon('rooms') ?><span>No photos yet</span></div>
          </div>
        <?php else: ?>
          <div class="room-carousel-viewport">
            <ul class="room-carousel-track" data-track>
              <?php foreach ($photos as $i => $photo): ?>
                <li class="room-carousel-slide" data-area="<?= h($photo['area']) ?>">
                  <img src="<?= h(room_photo_src($photo['path'])) ?>"
                       alt="<?= h($roomTitle) ?> — photo <?= $i + 1 ?>"
                       <?= $i === 0 ? '' : 'loading="lazy"' ?>>
                  <span class="room-area-chip"><?= h(photo_area_label($photo['area'])) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
            <?php if (count($photos) > 1): ?>
              <button type="button" class="room-carousel-btn room-carousel-prev" data-prev aria-label="Previous photo"><?= icon('arrow-left') ?></button>
              <button type="button" class="room-carousel-btn room-carousel-next" data-next aria-label="Next photo"><?= icon('arrow-right') ?></button>
            <?php endif; ?>
          </div>
          <p class="room-carousel-counter" aria-live="polite"><span data-current>1</span> / <span data-total><?= count($photos) ?></span></p>
          <?php if (count($photoAreaCounts) > 0): ?>
            <div class="room-area-filters" role="group" aria-label="Filter photos by area">
              <button type="button" class="room-area-pill is-active" data-area-filter="all" aria-pressed="true">All</button>
              <?php foreach (photo_areas() as $areaValue => $areaLabel): ?>
                <?php if (!empty($photoAreaCounts[$areaValue])): ?>
                  <button type="button" class="room-area-pill" data-area-filter="<?= h($areaValue) ?>" aria-pressed="false"><?= h($areaLabel) ?></button>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if (count($photos) > 1): ?>
            <ul class="room-thumbs" data-thumbs>
              <?php foreach ($photos as $i => $photo): ?>
                <li>
                  <button type="button" class="room-thumb<?= $i === 0 ? ' is-active' : '' ?>" data-index="<?= $i ?>" data-area="<?= h($photo['area']) ?>" aria-label="Show photo <?= $i + 1 ?>">
                    <img src="<?= h(room_photo_src($photo['path'])) ?>" alt="" loading="lazy">
                  </button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <!-- b. Room detail tabs (all panels shown stacked when JS is off) -->
      <div class="room-tabs" data-room-tabs>
        <div class="room-tablist" role="tablist" aria-label="Room details">
          <button type="button" class="room-tab" role="tab" id="tab-overview"
                  aria-controls="panel-overview" aria-selected="true" tabindex="0"
                  data-tab="overview"><?= icon('overview') ?><span>Overview</span></button>
          <button type="button" class="room-tab" role="tab" id="tab-amenities"
                  aria-controls="panel-amenities" aria-selected="false" tabindex="-1"
                  data-tab="amenities"><?= icon('furnished') ?><span>Amenities</span></button>
          <button type="button" class="room-tab" role="tab" id="tab-location"
                  aria-controls="panel-location" aria-selected="false" tabindex="-1"
                  data-tab="location"><?= icon('pin') ?><span>Location &amp; nearby</span></button>
        </div>

        <!-- Overview: description first, then key facts -->
        <section class="room-tabpanel" role="tabpanel" id="panel-overview"
                 aria-labelledby="tab-overview" data-tabpanel="overview" tabindex="0">
      <!-- About this place (directly under the gallery) -->
      <?php if (trim($description) !== ''): ?>
        <section class="room-description card" aria-label="About this place">
          <h2>About this place</h2>
          <div class="room-description-text<?= $readMore ? ' is-collapsed' : '' ?>" data-readmore-text>
            <?= nl2br(h($description)) ?>
          </div>
          <?php if ($readMore): ?>
            <button type="button" class="room-readmore" data-readmore-toggle aria-expanded="false">Read more</button>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <!-- c. Quick facts -->
      <section class="room-card card room-facts-card" aria-label="Quick facts">
        <h2 class="room-card-title">Quick facts</h2>
        <ul class="room-facts">
          <li><?= icon('capacity') ?><span><strong><?= $capacity ?></strong> <?= $capacity === 1 ? 'bed' : 'beds' ?></span></li>
          <?php if ($roomType !== ''): ?>
            <li><?= icon('rooms') ?><span><?= h($roomType) ?></span></li>
          <?php endif; ?>
          <?php if ($bathroom !== ''): ?>
            <li><?= icon('bath') ?><span><?= h($bathroom) ?></span></li>
          <?php endif; ?>
        </ul>
      </section>
        </section><!-- /panel-overview -->

        <!-- Amenities -->
        <section class="room-tabpanel" role="tabpanel" id="panel-amenities"
                 aria-labelledby="tab-amenities" data-tabpanel="amenities" tabindex="0">
          <section class="room-card card room-amenities" aria-label="Amenities">
            <h2 class="room-card-title">Amenities</h2>
            <?php if (count($amenities) > 0 || $otherAmenities !== ''): ?>
              <?php if (count($amenities) > 0): ?>
                <ul class="room-chips">
                  <?php foreach ($amenities as $amenity): ?>
                    <li class="room-chip">
                      <?= room_icon((string)($amenity['icon'] ?? ''), 'approve') ?>
                      <span><?= h((string)($amenity['label'] ?? '')) ?></span>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
              <?php if ($otherAmenities !== ''): ?>
                <p class="room-other-amenities"><?= h($otherAmenities) ?></p>
              <?php endif; ?>
            <?php else: ?>
              <p class="room-tab-empty">No amenities listed yet</p>
            <?php endif; ?>
          </section>
        </section><!-- /panel-amenities -->

        <!-- Location & nearby: address, map, then nearby places -->
        <section class="room-tabpanel" role="tabpanel" id="panel-location"
                 aria-labelledby="tab-location" data-tabpanel="location" tabindex="0">
          <?php if ($address !== '' || $hasCoords): ?>
            <section class="room-card card room-location" aria-label="Location">
              <h2 class="room-card-title">Location</h2>
              <?php if ($address !== ''): ?>
                <p class="room-location-address"><?= icon('pin') ?><span><?= h($address) ?></span></p>
              <?php endif; ?>
              <?php if ($hasCoords): ?>
                <div class="map-box" id="room-map"
                     data-lat="<?= h($roomLatStr) ?>"
                     data-lng="<?= h($roomLngStr) ?>"
                     aria-label="Room location map"></div>
                <p class="room-map-links"><a href="<?= h($osmUrl) ?>" target="_blank" rel="noopener noreferrer">Open in OpenStreetMap</a></p>
                <p class="room-map-attrib">&copy; OpenStreetMap contributors</p>
              <?php endif; ?>
            </section>
          <?php endif; ?>

          <?php if ($nearbyAvailable && count($nearby) > 0): ?>
            <section class="room-card card room-nearby" aria-label="Nearby">
              <h2 class="room-card-title">Nearby</h2>
          <?php
          $nearbyCategoryMeta = [
              'grocery'     => ['label' => 'Grocery', 'icon' => 'store'],
              'convenience' => ['label' => 'Convenience store', 'icon' => 'store'],
              'pharmacy'    => ['label' => 'Pharmacy', 'icon' => 'pharmacy'],
              'laundry'     => ['label' => 'Laundry', 'icon' => 'laundry'],
              'restaurant'  => ['label' => 'Restaurant', 'icon' => 'food'],
              'school'      => ['label' => 'School', 'icon' => 'school'],
              'transport'   => ['label' => 'Transport', 'icon' => 'transport'],
              'other'       => ['label' => 'Other', 'icon' => 'pin'],
          ];
          $nearbyGroups = [];
          foreach ($nearby as $place) {
              $cat = strtolower(trim((string)($place['category'] ?? '')));
              if (!isset($nearbyCategoryMeta[$cat])) {
                  $cat = 'other';
              }
              $nearbyGroups[$cat][] = $place;
          }
          ?>
          <?php foreach ($nearbyGroups as $category => $places): ?>
            <?php $meta = $nearbyCategoryMeta[$category]; ?>
            <div class="room-nearby-group">
              <h3 class="room-nearby-category">
                <?= room_icon($meta['icon'], 'pin') ?>
                <span><?= h($meta['label']) ?></span>
              </h3>
              <ul class="room-nearby-list">
                <?php foreach ($places as $place): ?>
                  <li>
                    <span class="room-nearby-name"><?= h((string)($place['name'] ?? '')) ?></span>
                    <?php if (isset($place['walk_minutes']) && is_numeric($place['walk_minutes']) && (int)$place['walk_minutes'] > 0): ?>
                      <span class="room-nearby-walk"><?= icon('walk') ?><?= (int)$place['walk_minutes'] ?> min walk</span>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
              <?php endforeach; ?>
            </section>
          <?php endif; ?>

          <?php if ($address === '' && !$hasCoords && !($nearbyAvailable && count($nearby) > 0)): ?>
            <p class="room-tab-empty">No location listed yet.</p>
          <?php endif; ?>
        </section><!-- /panel-location -->
      </div><!-- /.room-tabs -->

    </div>

    <!-- ══════════ RIGHT COLUMN ══════════ -->
    <aside class="room-side">

      <!-- Sticky booking card -->
      <div class="room-pricing card" id="booking">
        <!-- a. Price per bed per month + whole-room price -->
        <p class="room-price"><strong><?= h($priceFormatted) ?></strong><?php if ($pricePerBed !== null): ?><span class="room-price-unit"> / bed / month</span><?php endif; ?></p>
        <?php if ($wholePrice > 0): ?>
          <p class="room-price-room"><?= h(format_room_price($wholePrice)) ?> per room</p>
        <?php endif; ?>

        <!-- b. Move-in date + beds (availability updates live) -->
        <form class="room-dates" id="roomBookingForm" method="get" action="room.php"
              data-room-id="<?= $id ?>" data-capacity="<?= $capacity ?>"
              data-price="<?= h((string)($pricePerBed ?? 0)) ?>" data-today="<?= h($today->format('Y-m-d')) ?>"
              data-max-move-in="<?= h($maxMoveInStr) ?>">
          <input type="hidden" name="id" value="<?= $id ?>">
          <div class="room-field">
            <label for="room-move-in">Move-in date</label>
            <input type="date" id="room-move-in" name="move_in" value="<?= h($effInStr) ?>"
                   min="<?= h($today->format('Y-m-d')) ?>" max="<?= h($maxMoveInStr) ?>" required>
          </div>
          <div class="room-field room-field-beds">
            <label for="room-beds">Beds</label>
            <select id="room-beds" name="beds">
              <?php if ($maxBeds < 1): ?>
                <option value="1" disabled selected>1</option>
              <?php else: ?>
                <?php for ($b = 1; $b <= $maxBeds; $b++): ?>
                  <option value="<?= $b ?>"<?= $b === $beds ? ' selected' : '' ?>><?= $b ?></option>
                <?php endfor; ?>
              <?php endif; ?>
            </select>
          </div>
        </form>

        <p class="room-error" data-card-error role="alert"><?= h($dateError !== '' ? $dateError : ($freeBeds !== null && $freeBeds <= 0 ? 'No beds are free from that move-in date.' : '')) ?></p>

        <p class="room-availability" role="status" data-card-availability>
          <?php if ($freeBeds !== null): ?>
            <strong><?= $freeBeds ?></strong> of <strong><?= $capacity ?></strong> beds free from <strong><?= h($effInFormatted) ?></strong>
          <?php else: ?>
            Beds availability couldn't be checked right now.
          <?php endif; ?>
        </p>

        <p class="room-price-estimate" data-card-estimate>
          <?= $beds ?> <?= $beds === 1 ? 'bed' : 'beds' ?> x <?= h($priceFormatted) ?> / month, paid to the owner directly
        </p>

        <!-- c. Book this room -->
        <?php if ($isOwner): ?>
          <p class="room-reserve room-owner-note">This is your listing</p>
        <?php elseif ($user): ?>
          <a class="btn btn-primary room-reserve" href="/room.php?id=<?= $id ?>&amp;book=1&amp;step=1" data-book-open>Book this room</a>
        <?php else: ?>
          <a class="btn btn-primary room-reserve" href="<?= h($loginBookUrl) ?>">Book this room</a>
        <?php endif; ?>

        <!-- d. Listed by -->
        <?php if ($ownerDisplay !== ''): ?>
          <p class="room-owner"><?= icon('users') ?><span>Listed by <strong><?= h($ownerDisplay) ?></strong></span></p>
        <?php endif; ?>
      </div>

    </aside>
  </div>

</div>

<!-- ══════════ BOOKING MODAL (3 steps; posts to reserve.php) ══════════ -->
<dialog class="booking-dialog" id="bookingDialog" aria-labelledby="bookingTitle"<?= $bookingOpen ? ' open' : '' ?>>
  <form class="booking-form" id="bookingForm" method="post" action="/reserve.php"
        data-room-id="<?= $id ?>" data-capacity="<?= $capacity ?>"
        data-price="<?= h((string)($pricePerBed ?? 0)) ?>" data-today="<?= h($today->format('Y-m-d')) ?>"
        data-open-step="<?= $bookingStep ?>">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="room_id" value="<?= $id ?>">

    <header class="booking-head">
      <div>
        <h2 id="bookingTitle">Book this room</h2>
        <p class="booking-room"><?= h($roomTitle) ?><span><?= h($priceFormatted) ?><?= $pricePerBed !== null ? ' / bed / month' : '' ?></span></p>
      </div>
      <a class="booking-close" href="/room.php?id=<?= $id ?>" data-book-close aria-label="Close booking dialog">&times;</a>
    </header>

    <ol class="booking-steps" data-book-progress>
      <li class="is-active" data-step-dot="1"><span>1</span> Move-in</li>
      <li data-step-dot="2"><span>2</span> Details</li>
      <li data-step-dot="3"><span>3</span> Confirm</li>
    </ol>
    <p class="booking-live" aria-live="polite" data-book-live></p>

    <?php if ($bookingFlash !== ''): ?>
      <p class="booking-flash <?= $bookingFlashType === 'ok' ? 'is-ok' : 'is-err' ?>" role="alert"><?= h($bookingFlash) ?></p>
    <?php endif; ?>

    <!-- Step 1: move-in date + beds (prefilled from the booking card) -->
    <section class="booking-step is-current" data-step="1" aria-labelledby="bookingStep1">
      <h3 class="booking-step-title" id="bookingStep1">Move-in date</h3>
      <div class="booking-field">
        <label for="book-move-in">Move-in date</label>
        <input type="date" id="book-move-in" name="move_in" value="<?= h($bookingMoveIn) ?>"
               min="<?= h($todayStr) ?>" max="<?= h($maxMoveInStr) ?>" required>
      </div>
      <div class="booking-field booking-field-beds">
        <label for="book-beds">Beds</label>
        <select id="book-beds" name="beds">
          <?php for ($b = 1; $b <= $capacity; $b++): ?>
            <option value="<?= $b ?>"<?= $b === $bookingBeds ? ' selected' : '' ?>><?= $b ?></option>
          <?php endfor; ?>
        </select>
      </div>

      <p class="booking-available" data-book-available role="status">
        <?php if ($bookingFreeBeds !== null): ?>
          <strong><?= $bookingFreeBeds ?></strong> of <strong><?= $capacity ?></strong> beds free from <strong><?= h(format_stay_date($bookingMoveIn)) ?></strong>
        <?php else: ?>
          Choose a move-in date to see how many beds are free.
        <?php endif; ?>
      </p>
      <p class="booking-error" data-book-error="1" role="alert"></p>
      <div class="booking-actions">
        <button type="button" class="btn btn-primary" data-book-next>Next</button>
      </div>
    </section>

    <!-- Step 2: details -->
    <section class="booking-step" data-step="2" aria-labelledby="bookingStep2">
      <h3 class="booking-step-title" id="bookingStep2">Your details</h3>
      <div class="booking-field">
        <label for="book-name">Full name</label>
        <input type="text" id="book-name" value="<?= h($accountName !== '' ? $accountName : 'Your account') ?>" readonly aria-readonly="true">
      </div>
      <div class="booking-field">
        <label for="book-phone">Phone number</label>
        <input type="tel" id="book-phone" name="phone" value="<?= h($bookingPhone) ?>"
               inputmode="tel" autocomplete="tel" placeholder="0917 123 4567"
               pattern="[0-9+\-\s]{7,30}" required>
        <p class="booking-hint">7 to 15 digits. The owner uses this to contact you.</p>
      </div>
      <div class="booking-field">
        <label for="book-note">Note <span class="booking-optional">(optional)</span></label>
        <textarea id="book-note" name="note" maxlength="255" rows="3"
                  placeholder="Anything the owner should know?"><?= h($bookingNote) ?></textarea>
        <p class="booking-count"><span data-note-count><?= mb_strlen($bookingNote) ?></span> / 255</p>
      </div>
      <p class="booking-error" data-book-error="2" role="alert"></p>
      <div class="booking-actions">
        <button type="button" class="btn btn-soft" data-book-back>Back</button>
        <button type="button" class="btn btn-primary" data-book-next>Next</button>
      </div>
    </section>

    <!-- Step 3: confirm -->
    <section class="booking-step" data-step="3" aria-labelledby="bookingStep3">
      <h3 class="booking-step-title" id="bookingStep3">Confirm</h3>
      <dl class="booking-summary">
        <div><dt>Room</dt><dd><?= h($roomTitle) ?></dd></div>
        <div><dt>Move-in date</dt><dd data-summary-move-in><?= h(format_stay_date($bookingMoveIn)) ?></dd></div>
        <div><dt>Beds</dt><dd data-summary-beds><?= (int)$bookingBeds ?></dd></div>
        <div><dt>Monthly price per bed</dt><dd data-summary-monthly><?= h($priceFormatted) ?> / bed / month</dd></div>
        <div><dt>Phone</dt><dd data-summary-phone><?= h($bookingPhone) ?></dd></div>
        <div><dt>Note</dt><dd data-summary-note><?= h($bookingNote !== '' ? $bookingNote : 'None') ?></dd></div>
      </dl>
      <p class="booking-open-note">Your booking stays open until you tell the owner you are leaving.</p>
      <label class="booking-agree">
        <input type="checkbox" name="agree" value="1" required>
        <span>I agree to the house rules.</span>
      </label>
      <p class="booking-error" data-book-error="3" role="alert"></p>
      <div class="booking-actions">
        <button type="button" class="btn btn-soft" data-book-back>Back</button>
        <button type="submit" class="btn btn-primary">Confirm booking</button>
      </div>
    </section>
  </form>
</dialog>

<script src="/tabs.js"></script>

<!-- Small vanilla-JS: photo carousel (arrows, keys, swipe, thumbnails) + read-more -->
<script>
(function () {
  'use strict';

  // ── Photo carousel (slide 0.9s; autoplay 7s; pauses; reduced-motion safe) ──
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  document.querySelectorAll('[data-carousel]').forEach(function (root) {
    var track = root.querySelector('[data-track]');
    if (!track) return; // no photos → placeholder, nothing to wire
    var slides = Array.prototype.slice.call(track.children);
    var total = slides.length;
    if (total < 1) return;

    var INTERVAL = 7000;    // autoplay advances every 7 seconds
    var USER_PAUSE = 12000; // after arrow/thumbnail click or swipe, pause 12s then resume

    var current = 0;
    var currentEl = root.querySelector('[data-current]');
    var totalEl = root.querySelector('[data-total]');
    var thumbs = Array.prototype.slice.call(root.querySelectorAll('[data-thumbs] .room-thumb'));
    var filterButtons = Array.prototype.slice.call(root.querySelectorAll('[data-area-filter]'));

    function visibleSlides() {
      return slides.filter(function (slide) { return !slide.hidden; });
    }
    function visibleThumbs() {
      return thumbs.filter(function (thumb) { return !thumb.hidden; });
    }

    var timer = null;
    var userPauseUntil = 0;
    var hovered = false;
    var focused = false;
    var touching = false;
    var hidden = document.hidden;

    var autoplay = total > 1 && !reduceMotion; // only autoplay with more than one photo

    function paused() {
      return hovered || focused || touching || hidden || Date.now() < userPauseUntil;
    }
    function clearTimer() { if (timer) { clearTimeout(timer); timer = null; } }
    function schedule(delay) {
      clearTimer();
      if (!autoplay) return;
      timer = setTimeout(onTick, typeof delay === 'number' ? delay : INTERVAL);
    }
    function onTick() {
      timer = null;
      if (paused()) { schedule(INTERVAL); return; } // stay paused, check again later
      show(current + 1);
      schedule(INTERVAL);
    }
    function userPause() { // user interacted: pause USER_PAUSE ms, then resume
      userPauseUntil = Date.now() + USER_PAUSE;
      clearTimer();
      schedule(USER_PAUSE);
    }

    function show(index) {
      var visible = visibleSlides();
      if (!visible.length) return;
      total = visible.length;
      current = (index + total) % total;
      track.style.transform = 'translateX(' + (-current * 100) + '%)';
      if (currentEl) currentEl.textContent = String(current + 1);
      if (totalEl) totalEl.textContent = String(total);
      var visibleThumbList = visibleThumbs();
      thumbs.forEach(function (thumb) { thumb.classList.remove('is-active'); });
      if (visibleThumbList[current]) visibleThumbList[current].classList.add('is-active');
    }

    var prev = root.querySelector('[data-prev]');
    var next = root.querySelector('[data-next]');
    if (prev) prev.addEventListener('click', function () { show(current - 1); userPause(); });
    if (next) next.addEventListener('click', function () { show(current + 1); userPause(); });

    thumbs.forEach(function (thumb) {
      thumb.addEventListener('click', function () {
        var index = visibleThumbs().indexOf(thumb);
        show(index < 0 ? 0 : index);
        userPause();
      });
    });

    // Area filter pills: show only photos of the chosen area (all by default).
    filterButtons.forEach(function (button) {
      button.addEventListener('click', function () {
        var area = button.dataset.areaFilter || 'all';
        var isAll = area === 'all';
        filterButtons.forEach(function (other) {
          var on = other === button;
          other.classList.toggle('is-active', on);
          other.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        slides.forEach(function (slide) {
          slide.hidden = !isAll && slide.dataset.area !== area;
        });
        thumbs.forEach(function (thumb) {
          var hide = !isAll && thumb.dataset.area !== area;
          thumb.hidden = hide;
          if (thumb.parentElement) thumb.parentElement.hidden = hide;
        });
        show(0);
        userPause();
      });
    });

    // Arrow keys
    root.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowLeft') { event.preventDefault(); show(current - 1); userPause(); }
      if (event.key === 'ArrowRight') { event.preventDefault(); show(current + 1); userPause(); }
    });

    // Pause on hover
    root.addEventListener('mouseenter', function () { hovered = true; clearTimer(); });
    root.addEventListener('mouseleave', function () { hovered = false; schedule(INTERVAL); });

    // Pause on keyboard focus inside the carousel (not on mouse-click focus)
    root.addEventListener('focusin', function (event) {
      var kb = event.target && event.target.matches ? event.target.matches(':focus-visible') : true;
      focused = kb;
      if (focused) clearTimer();
    });
    root.addEventListener('focusout', function (event) {
      if (!root.contains(event.relatedTarget)) { focused = false; schedule(INTERVAL); }
    });

    // Pause while touching or swiping; swipe still moves slides
    var startX = null;
    var startY = null;
    root.addEventListener('touchstart', function (event) {
      touching = true;
      clearTimer();
      var touch = event.changedTouches[0];
      startX = touch.clientX;
      startY = touch.clientY;
    }, { passive: true });
    root.addEventListener('touchend', function (event) {
      touching = false;
      var touch = event.changedTouches[0];
      var sx = startX;
      var sy = startY;
      startX = null;
      startY = null;
      var dx = (sx === null) ? 0 : touch.clientX - sx;
      var dy = (sy === null) ? 0 : touch.clientY - sy;
      if (sx !== null && Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
        show(dx < 0 ? current + 1 : current - 1); // swipe
        userPause();
      } else {
        schedule(INTERVAL);
      }
    }, { passive: true });
    root.addEventListener('touchcancel', function () { touching = false; schedule(INTERVAL); }, { passive: true });

    // Pause while the browser tab is hidden
    document.addEventListener('visibilitychange', function () {
      hidden = document.hidden;
      if (hidden) { clearTimer(); } else { schedule(INTERVAL); }
    });

    show(0);
    schedule(INTERVAL);
  });

  // ── Read more ──
  document.querySelectorAll('[data-readmore-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      var text = button.parentElement.querySelector('[data-readmore-text]');
      if (!text) return;
      var wasCollapsed = text.classList.contains('is-collapsed');
      text.classList.toggle('is-collapsed');
      button.setAttribute('aria-expanded', wasCollapsed ? 'true' : 'false');
      button.textContent = wasCollapsed ? 'Read less' : 'Read more';
    });
  });

  // ── Booking modal: 3 steps, client-side checks mirror reserve.php ──
  (function () {
    var dialog = document.getElementById('bookingDialog');
    var form = document.getElementById('bookingForm');
    if (!dialog || !form) return;

    var capacity = parseInt(form.dataset.capacity, 10) || 1;
    var pricePerBed = parseFloat(form.dataset.price) || 0;
    var todayStr = form.dataset.today || '';
    var openStep = parseInt(form.dataset.openStep, 10) || 1;

    var steps = Array.prototype.slice.call(form.querySelectorAll('[data-step]'));
    var dots = Array.prototype.slice.call(form.querySelectorAll('[data-step-dot]'));
    var live = form.querySelector('[data-book-live]');
    var availText = form.querySelector('[data-book-available]');
    var noteCount = form.querySelector('[data-note-count]');
    var moveIn = form.querySelector('#book-move-in');
    var bedsSel = form.querySelector('#book-beds');
    var phone = form.querySelector('#book-phone');
    var note = form.querySelector('#book-note');
    var agree = form.querySelector('input[name="agree"]');
    var nextButtons = Array.prototype.slice.call(form.querySelectorAll('[data-book-next]'));
    var cardForm = document.getElementById('roomBookingForm');
    var current = 1;
    var availToken = 0;

    form.classList.add('is-enhanced'); // without JS all three steps stay visible
    form.noValidate = true; // JS checks every step; native checks would target hidden fields

    function money(n) {
      return (Math.round(n * 100) / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
    function formatDate(dateStr) {
      // "Dec 14, 2026" — same format the server shows.
      if (!dateStr) return '—';
      var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      var p = dateStr.split('-');
      return months[+p[1] - 1] + ' ' + (+p[2]) + ', ' + p[0];
    }
    function addMonths(dateStr, months) {
      var p = dateStr.split('-');
      var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]));
      d.setUTCMonth(d.getUTCMonth() + months);
      return d.toISOString().slice(0, 10);
    }
    function setError(step, message) {
      var box = form.querySelector('[data-book-error="' + step + '"]');
      if (box) box.textContent = message || '';
    }
    function dateCheck() {
      var mi = moveIn.value;
      if (!mi) return { ok: false, message: 'Choose a move-in date.' };
      if (mi < todayStr) return { ok: false, message: 'Move-in date cannot be in the past.' };
      if (todayStr && mi > addMonths(todayStr, 12)) {
        return { ok: false, message: 'Move-in date can be at most 12 months ahead.' };
      }
      return { ok: true };
    }
    function stepOneValid() {
      var dates = dateCheck();
      if (!dates.ok) return false;
      var beds = parseInt(bedsSel.value, 10);
      return !!beds && beds >= 1 && beds <= capacity;
    }
    function refreshNextState() {
      nextButtons.forEach(function (button) {
        var section = button.closest('[data-step]');
        var step = section ? parseInt(section.dataset.step, 10) : 0;
        if (step === 1) button.disabled = !stepOneValid();
      });
    }
    function validateStep(step) {
      setError(step, '');
      if (step === 1) {
        var dates = dateCheck();
        if (!dates.ok) { setError(1, dates.message); return false; }
        var beds = parseInt(bedsSel.value, 10);
        if (!beds || beds < 1 || beds > capacity) {
          setError(1, 'Choose between 1 and ' + capacity + ' beds.');
          return false;
        }
        return true;
      }
      if (step === 2) {
        var digits = (phone.value || '').replace(/[\s+\-]/g, '');
        if (!/^\d{7,15}$/.test(digits)) {
          setError(2, 'Enter a phone number with 7 to 15 digits.');
          return false;
        }
        if (note.value.length > 255) {
          setError(2, 'The note must be 255 characters or fewer.');
          return false;
        }
        return true;
      }
      if (step === 3) {
        if (!agree || !agree.checked) {
          setError(3, 'Please agree to the house rules to confirm your booking.');
          return false;
        }
        return true;
      }
      return true;
    }
    function updateSummary() {
      var beds = parseInt(bedsSel.value, 10) || 0;
      var put = function (key, text) {
        var el = form.querySelector('[data-summary-' + key + ']');
        if (el) el.textContent = text;
      };
      put('move-in', formatDate(moveIn.value));
      put('beds', String(beds));
      put('monthly', pricePerBed > 0 ? '₱' + money(pricePerBed) + ' / bed / month' : 'Price not set');
      put('phone', (phone.value || '').trim() || '—');
      put('note', (note.value || '').trim() || 'None');
    }
    function syncFromCard() {
      // Step 1 is prefilled from the booking card on open, so the guest
      // never has to re-type the move-in date or beds (they can still edit).
      if (cardForm) {
        var cardMoveIn = cardForm.querySelector('#room-move-in');
        var cardBeds = cardForm.querySelector('#room-beds');
        if (cardMoveIn && cardMoveIn.value) moveIn.value = cardMoveIn.value;
        if (cardBeds && cardBeds.value) {
          var wanted = parseInt(cardBeds.value, 10);
          if (wanted >= 1 && wanted <= capacity) bedsSel.value = String(wanted);
        }
      }
      if (!moveIn.value) moveIn.value = todayStr;
      refreshNextState();
    }
    function setStep(step, focus) {
      current = Math.max(1, Math.min(3, step));
      steps.forEach(function (el) {
        el.classList.toggle('is-current', parseInt(el.dataset.step, 10) === current);
      });
      dots.forEach(function (el) {
        var n = parseInt(el.dataset.stepDot, 10);
        el.classList.toggle('is-active', n === current);
        el.classList.toggle('is-done', n < current);
      });
      if (current === 3) updateSummary();
      if (live) {
        live.textContent = 'Step ' + current + ' of 3: '
          + (current === 1 ? 'Move-in' : current === 2 ? 'Details' : 'Confirm');
      }
      if (focus) {
        var first = steps[current - 1].querySelector('input:not([type="hidden"]), select, textarea');
        if (first) first.focus();
      }
    }
    function refreshAvailability() {
      if (!availText) return;
      var mi = moveIn.value;
      if (!mi || (todayStr && mi < todayStr)) {
        availText.textContent = 'Choose a move-in date to see how many beds are free.';
        return;
      }
      var token = ++availToken;
      availText.textContent = 'Checking beds…';
      var query = new URLSearchParams({
        room_id: form.dataset.roomId,
        move_in: mi
      });
      fetch('/availability.php?' + query.toString(), { headers: { Accept: 'application/json' } })
        .then(function (response) {
          return response.json().then(function (data) {
            if (!response.ok) throw new Error((data && data.error) || 'unavailable');
            return data;
          });
        })
        .then(function (data) {
          if (token !== availToken) return;
          var free = parseInt(data.beds_free, 10);
          if (isNaN(free)) {
            availText.textContent = 'Beds free could not be checked right now.';
            return;
          }
          availText.textContent = free + ' of ' + capacity + ' beds free from ' + formatDate(mi);
          var wanted = parseInt(bedsSel.value, 10) || 1;
          if (free < wanted) {
            availText.textContent += ' — only ' + free + ' free for the beds you chose.';
          }
        })
        .catch(function () {
          if (token === availToken) {
            availText.textContent = 'Beds free could not be checked right now.';
          }
        });
    }
    function openDialog(step) {
      if (dialog.hasAttribute('open')) dialog.removeAttribute('open');
      if (typeof dialog.showModal === 'function') {
        try { dialog.showModal(); } catch (err) { dialog.setAttribute('open', ''); }
      } else {
        dialog.setAttribute('open', '');
      }
      setStep(step || 1, true);
      syncFromCard();
      refreshAvailability();
      refreshNextState();
    }
    function closeDialog() {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    }

    document.querySelectorAll('[data-book-open]').forEach(function (button) {
      button.addEventListener('click', function (event) {
        event.preventDefault();
        openDialog(openStep);
      });
    });
    var closeButton = form.querySelector('[data-book-close]');
    if (closeButton) {
      closeButton.addEventListener('click', function (event) {
        event.preventDefault();
        closeDialog();
      });
    }
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) closeDialog(); // backdrop click
    });

    form.querySelectorAll('[data-book-next]').forEach(function (button) {
      button.addEventListener('click', function () {
        if (validateStep(current)) setStep(current + 1, true);
      });
    });
    form.querySelectorAll('[data-book-back]').forEach(function (button) {
      button.addEventListener('click', function () { setStep(current - 1, true); });
    });
    form.addEventListener('submit', function (event) {
      for (var s = 1; s <= 3; s++) {
        if (!validateStep(s)) {
          event.preventDefault();
          setStep(s, true);
          return;
        }
      }
    });

    moveIn.addEventListener('change', function () {
      setError(1, '');
      refreshAvailability();
      refreshNextState();
      updateSummary();
    });
    bedsSel.addEventListener('change', function () {
      refreshAvailability();
      refreshNextState();
      updateSummary();
    });
    phone.addEventListener('input', updateSummary);
    note.addEventListener('input', function () {
      if (noteCount) noteCount.textContent = String(note.value.length);
      updateSummary();
    });

    if (dialog.hasAttribute('open')) {
      openDialog(openStep);
    } else {
      setStep(1, false);
    }
    refreshNextState();
  })();

  // ── Booking card: live availability, no "Check availability" button ──
  (function () {
    var cardForm = document.getElementById('roomBookingForm');
    if (!cardForm) return;
    var cardMoveIn = document.getElementById('room-move-in');
    var cardBeds = document.getElementById('room-beds');
    var avail = document.querySelector('[data-card-availability]');
    var estimate = document.querySelector('[data-card-estimate]');
    var errorBox = document.querySelector('[data-card-error]');
    var capacity = parseInt(cardForm.dataset.capacity, 10) || 1;
    var pricePerBed = parseFloat(cardForm.dataset.price) || 0;
    var todayStr = cardForm.dataset.today || '';
    var token = 0;

    function formatDate(dateStr) {
      if (!dateStr) return '—';
      var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      var p = dateStr.split('-');
      return months[+p[1] - 1] + ' ' + (+p[2]) + ', ' + p[0];
    }
    function addMonths(dateStr, months) {
      var p = dateStr.split('-');
      var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]));
      d.setUTCMonth(d.getUTCMonth() + months);
      return d.toISOString().slice(0, 10);
    }
    function money(n) {
      return (Math.round(n * 100) / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
    function dateProblem() {
      if (!cardMoveIn.value) return 'Choose a move-in date.';
      if (cardMoveIn.value < todayStr) return 'Move-in date cannot be in the past.';
      if (todayStr && cardMoveIn.value > addMonths(todayStr, 12)) {
        return 'Move-in date can be at most 12 months ahead.';
      }
      return '';
    }
    function setError(message) {
      if (errorBox) errorBox.textContent = message || '';
    }
    function updateEstimate() {
      if (!estimate) return;
      var wanted = parseInt(cardBeds.value, 10) || 1;
      var price = pricePerBed > 0 ? '₱' + money(pricePerBed) : 'the monthly price';
      estimate.textContent = wanted + (wanted === 1 ? ' bed' : ' beds')
        + ' x ' + price + ' / month, paid to the owner directly';
    }
    function refresh() {
      cardMoveIn.min = todayStr;
      if (cardMoveIn.value && cardMoveIn.value < todayStr) cardMoveIn.value = todayStr;
      updateEstimate();
      var problem = dateProblem();
      setError(problem);
      if (!avail) return;
      if (problem) {
        avail.textContent = 'Choose a move-in date to see how many beds are free.';
        return;
      }
      var current = ++token;
      avail.textContent = 'Checking beds…';
      var query = new URLSearchParams({
        room_id: cardForm.dataset.roomId,
        move_in: cardMoveIn.value
      });
      fetch('/availability.php?' + query.toString(), { headers: { Accept: 'application/json' } })
        .then(function (response) {
          return response.json().then(function (data) {
            if (!response.ok) throw new Error((data && data.error) || 'unavailable');
            return data;
          });
        })
        .then(function (data) {
          if (current !== token) return;
          var free = parseInt(data.beds_free, 10);
          if (isNaN(free)) {
            avail.textContent = 'Beds free could not be checked right now.';
            return;
          }
          avail.textContent = free + ' of ' + capacity + ' beds free from ' + formatDate(cardMoveIn.value);
          if (free <= 0) {
            setError('No beds are free from that move-in date.');
            return;
          }
          var wanted = parseInt(cardBeds.value, 10) || 1;
          if (free < wanted) {
            avail.textContent += ' — only ' + free + ' free for the beds you chose.';
          }
        })
        .catch(function () {
          if (current === token) avail.textContent = 'Beds free could not be checked right now.';
        });
    }
    [cardMoveIn, cardBeds].forEach(function (field) {
      if (field) field.addEventListener('change', refresh);
    });
    cardForm.addEventListener('submit', function (event) {
      var problem = dateProblem();
      if (problem) {
        event.preventDefault();
        setError(problem);
        if (cardMoveIn) cardMoveIn.focus();
      }
    });
  })();
})();
</script>

<?php if ($hasCoords): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
  'use strict';
  var mapEl = document.getElementById('room-map');
  if (!mapEl) return;
  var lat = parseFloat(mapEl.getAttribute('data-lat'));
  var lng = parseFloat(mapEl.getAttribute('data-lng'));
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

  var map = null;

  // Created on first show of the Location tab (a hidden container would
  // size the map to 0 and render gray); invalidateSize() after showing.
  function showLocation() {
    if (typeof L === 'undefined') return;
    if (!map) {
      map = L.map(mapEl, { scrollWheelZoom: false }).setView([lat, lng], 16);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
      }).addTo(map);
      L.marker([lat, lng], { draggable: false }).addTo(map);
    }
    // The panel just became visible: let Leaflet measure its real size.
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(function () { map.invalidateSize(); });
    } else {
      setTimeout(function () { map.invalidateSize(); }, 0);
    }
  }

  window.roomMapShowLocation = showLocation;
  // The tabs script runs first and may already have asked for the location
  // (e.g. the page was loaded with #location): show the map now.
  if (window.__roomLocationWanted) showLocation();
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
