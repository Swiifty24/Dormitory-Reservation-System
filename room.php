<?php
// ─────────────────────────────────────────────────────────────
// room.php — room detail page (redesign per wireframe).
// Only listing_status = 'approved' rooms are shown; anything else → 404.
// Prepared statements only; id is cast to int; all output is escaped with h().
// ─────────────────────────────────────────────────────────────

require_once __DIR__ . '/includes/auth.php';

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

/** Split a full name into [first name, last initial]. */
function room_owner_name(string $full): array
{
    $name = trim($full);
    if ($name === '') {
        return ['[TODO]', ''];
    }
    $parts = preg_split('/\s+/', $name) ?: [$name];
    $first = (string)$parts[0];
    $initial = count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '';
    return [$first, $initial];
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
            $photoStmt = $pdo->prepare(
                'SELECT file_path FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
            );
            $photoStmt->execute([$id]);
            $photos = array_values(array_filter(
                $photoStmt->fetchAll(PDO::FETCH_COLUMN),
                static fn($p) => is_string($p) && trim($p) !== ''
            ));
        } catch (Throwable $e) {
            error_log('room photos query failed: ' . $e->getMessage());
            $photos = [];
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

// ── Dates + availability ──
// Existing availability query:
//   overlap = existing.check_in < new_out AND existing.check_out > new_in
//   counting pending + approved reservations; cancelled/others excluded.
$today = new DateTimeImmutable('today');
$tomorrow = $today->modify('+1 day');

$inRaw = trim((string)($_GET['check_in'] ?? ''));
$outRaw = trim((string)($_GET['check_out'] ?? ''));
$checkIn = room_parse_date($inRaw);
$checkOut = room_parse_date($outRaw);
$dateError = '';

if ($inRaw !== '' || $outRaw !== '') {
    if (!$checkIn || !$checkOut) {
        $dateError = 'Enter valid check-in and check-out dates.';
    } elseif ($checkIn < $today) {
        $dateError = 'Check-in cannot be in the past.';
    } elseif ($checkOut <= $checkIn) {
        $dateError = 'Check-out must be after check-in.';
    }
}

$effIn = $today;
$effOut = $tomorrow;
if (!$dateError && $checkIn && $checkOut) {
    $effIn = $checkIn;
    $effOut = $checkOut;
}
$effInStr = $effIn->format('Y-m-d');
$effOutStr = $effOut->format('Y-m-d');

$freeBeds = null;
if ($pdo) {
    try {
        $busy = $pdo->prepare(
            "SELECT COALESCE(SUM(beds), 0) FROM reservations
             WHERE room_id = ? AND status IN ('approved', 'pending')
               AND check_in < ? AND check_out > ?"
        );
        $busy->execute([$id, $effOutStr, $effInStr]);
        $freeBeds = max(0, $capacity - (int)$busy->fetchColumn());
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

// ── Reserve URL (reserve.php with room_id, check_in, check_out, beds) ──
$reserveUrl = 'reserve.php?' . http_build_query([
    'room_id'   => $id,
    'check_in'  => $effInStr,
    'check_out' => $effOutStr,
    'beds'      => $beds,
]);

// ── Title row data ──
$roomTitle = trim((string)$room['title']) !== '' ? trim((string)$room['title']) : 'Room ' . trim((string)($room['room_no'] ?? ''));
$address = trim((string)($room['address'] ?? ''));
$walkToCampus = $room['walk_to_campus'] ?? ($room['walk_to_campus_minutes'] ?? null);
$walkToCampus = is_scalar($walkToCampus) && trim((string)$walkToCampus) !== '' ? trim((string)$walkToCampus) : null;

$roomType = trim((string)($room['room_type'] ?? $room['type'] ?? ''));
$bathroom = trim((string)($room['bathroom'] ?? ''));

$ownerName = trim((string)($room['owner_name'] ?? ''));
[$ownerFirst, $ownerInitial] = room_owner_name($ownerName);
$ownerShort = $ownerFirst . ($ownerInitial !== '' ? ' ' . $ownerInitial . '.' : '');
$ownerDisplay = $ownerName !== '' ? $ownerName : '[TODO]';

// ── Price per bed per month ──
$pricePerBed = null;
if (is_numeric($room['price_per_bed_month'] ?? null)) {
    $pricePerBed = (float)$room['price_per_bed_month'];
} elseif (is_numeric($room['price_per_bed'] ?? null)) {
    $pricePerBed = (float)$room['price_per_bed'];
} elseif (is_numeric($room['price_per_month'] ?? null)) {
    // price_per_month is the whole-room price → derive per-bed price
    $pricePerBed = ((float)$room['price_per_month']) / $capacity;
}
$priceFormatted = $pricePerBed !== null ? number_format($pricePerBed, 2) : '[TODO]';

$description = (string)($room['description'] ?? '');
$readMore = mb_strlen($description) > 600;

$pageTitle = $roomTitle;

require_once __DIR__ . '/includes/header.php';
?>

<div class="room-wrap">

  <!-- ── TITLE ROW ── -->
  <header class="room-title-row">
    <h1><?= h($roomTitle) ?></h1>
    <p class="room-address">
      <?= icon('pin') ?>
      <span><?= $address !== '' ? h($address) : '[TODO]' ?></span>
      <?php if ($walkToCampus !== null): ?>
        <span class="room-walk"><?= icon('walk') ?>Walk to campus: <?= h($walkToCampus) ?></span>
      <?php endif; ?>
    </p>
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
                <li class="room-carousel-slide">
                  <img src="<?= h(room_photo_src($photo)) ?>"
                       alt="<?= h($roomTitle) ?> — photo <?= $i + 1 ?>"
                       <?= $i === 0 ? '' : 'loading="lazy"' ?>>
                </li>
              <?php endforeach; ?>
            </ul>
            <?php if (count($photos) > 1): ?>
              <button type="button" class="room-carousel-btn room-carousel-prev" data-prev aria-label="Previous photo"><?= icon('arrow-left') ?></button>
              <button type="button" class="room-carousel-btn room-carousel-next" data-next aria-label="Next photo"><?= icon('arrow-right') ?></button>
            <?php endif; ?>
          </div>
          <p class="room-carousel-counter" aria-live="polite"><span data-current>1</span> / <span data-total><?= count($photos) ?></span></p>
          <?php if (count($photos) > 1): ?>
            <ul class="room-thumbs" data-thumbs>
              <?php foreach ($photos as $i => $photo): ?>
                <li>
                  <button type="button" class="room-thumb<?= $i === 0 ? ' is-active' : '' ?>" data-index="<?= $i ?>" aria-label="Show photo <?= $i + 1 ?>">
                    <img src="<?= h(room_photo_src($photo)) ?>" alt="" loading="lazy">
                  </button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <!-- b. Quick facts -->
      <section class="room-card card room-facts-card" aria-label="Quick facts">
        <h2 class="room-card-title">Quick facts</h2>
        <ul class="room-facts">
          <li><?= icon('capacity') ?><span><strong><?= $capacity ?></strong> <?= $capacity === 1 ? 'bed' : 'beds' ?></span></li>
          <li><?= icon('rooms') ?><span><?= $roomType !== '' ? h($roomType) : '[TODO]' ?></span></li>
          <li><?= icon('bath') ?><span><?= $bathroom !== '' ? h($bathroom) : '[TODO]' ?></span></li>
          <li><?= icon('users') ?><span><?= h($ownerShort) ?></span></li>
        </ul>
      </section>

      <!-- c. Amenities -->
      <?php if ($amenitiesAvailable && (count($amenities) > 0 || $otherAmenities !== '')): ?>
        <section class="room-card card room-amenities" aria-label="Amenities">
          <h2 class="room-card-title">Amenities</h2>
          <ul class="room-chips">
            <?php foreach ($amenities as $amenity): ?>
              <li class="room-chip">
                <?= room_icon((string)($amenity['icon'] ?? ''), 'approve') ?>
                <span><?= h((string)($amenity['label'] ?? '')) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if ($otherAmenities !== ''): ?>
            <p class="room-other-amenities"><?= h($otherAmenities) ?></p>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <!-- d. Nearby -->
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

    </div>

    <!-- ══════════ RIGHT COLUMN ══════════ -->
    <aside class="room-side">

      <!-- Sticky card -->
      <div class="room-pricing card">
        <!-- a. Price per bed per month -->
        <p class="room-price"><strong><?= h($priceFormatted) ?></strong><span class="room-price-unit"> PHP / bed / month</span></p>

        <!-- b. Dates + beds + availability -->
        <form class="room-dates" method="get" action="room.php">
          <input type="hidden" name="id" value="<?= $id ?>">
          <div class="room-field">
            <label for="room-check-in">Check-in</label>
            <input type="date" id="room-check-in" name="check_in" value="<?= h($effInStr) ?>"
                   min="<?= h($today->format('Y-m-d')) ?>" required>
          </div>
          <div class="room-field">
            <label for="room-check-out">Check-out</label>
            <input type="date" id="room-check-out" name="check_out" value="<?= h($effOutStr) ?>"
                   min="<?= h($effIn->modify('+1 day')->format('Y-m-d')) ?>" required>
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
          <button type="submit" class="btn btn-soft room-check-btn">Check availability</button>
        </form>

        <?php if ($dateError !== ''): ?>
          <p class="room-error"><?= h($dateError) ?></p>
        <?php endif; ?>

        <p class="room-availability" role="status">
          <?php if ($freeBeds !== null): ?>
            <strong><?= $freeBeds ?></strong> of <strong><?= $capacity ?></strong> beds free for these dates
          <?php else: ?>
            Beds availability couldn't be checked right now.
          <?php endif; ?>
        </p>
        <?php if ($freeBeds !== null && $freeBeds <= 0): ?>
          <p class="room-error">No beds are free for those dates.</p>
        <?php endif; ?>

        <!-- c. Reserve -->
        <?php if ($isOwner): ?>
          <p class="room-reserve room-owner-note">This is your listing</p>
        <?php else: ?>
          <a class="btn btn-primary room-reserve" href="<?= h($reserveUrl) ?>">Reserve</a>
        <?php endif; ?>

        <!-- d. Listed by -->
        <p class="room-owner"><?= icon('users') ?><span>Listed by <strong><?= h($ownerDisplay) ?></strong></span></p>
      </div>

      <!-- e. Location card -->
      <section class="room-location card" aria-label="Location">
        <h2 class="room-card-title">Location</h2>
        <p class="room-location-address"><?= icon('pin') ?><span><?= $address !== '' ? h($address) : '[TODO]' ?></span></p>
        <!-- TODO: render map pin here later -->
        <div class="room-map-pin" id="room-map-pin" data-map-pin aria-label="Map location"></div>
      </section>

    </aside>
  </div>

  <!-- ══════════ FULL-WIDTH DESCRIPTION ══════════ -->
  <section class="room-description card" aria-label="About this place">
    <h2>About this place</h2>
    <div class="room-description-text<?= $readMore ? ' is-collapsed' : '' ?>" data-readmore-text>
      <?= nl2br(h($description)) ?>
    </div>
    <?php if ($readMore): ?>
      <button type="button" class="room-readmore" data-readmore-toggle aria-expanded="false">Read more</button>
    <?php endif; ?>
  </section>

</div>

<!-- Mobile fixed bottom bar: price + Reserve -->
<div class="room-mobile-bar" role="region" aria-label="Booking">
  <span class="room-mobile-price"><strong><?= h($priceFormatted) ?></strong> PHP / bed / month</span>
  <?php if ($isOwner): ?>
    <span class="room-owner-note">This is your listing</span>
  <?php else: ?>
    <a class="btn btn-primary" href="<?= h($reserveUrl) ?>">Reserve</a>
  <?php endif; ?>
</div>

<!-- Small vanilla-JS: photo carousel (arrows, keys, swipe, thumbnails) + read-more -->
<script>
(function () {
  'use strict';

  // ── Photo carousel (slide 0.9s; autoplay 7s; pauses; reduced-motion safe) ──
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  document.querySelectorAll('[data-carousel]').forEach(function (root) {
    var track = root.querySelector('[data-track]');
    if (!track) return; // no photos → placeholder, nothing to wire
    var slides = track.children;
    var total = slides.length;
    if (total < 1) return;

    var INTERVAL = 7000;    // autoplay advances every 7 seconds
    var USER_PAUSE = 12000; // after arrow/thumbnail click or swipe, pause 12s then resume

    var current = 0;
    var currentEl = root.querySelector('[data-current]');
    var thumbs = root.querySelectorAll('[data-thumbs] .room-thumb');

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
      current = (index + total) % total;
      track.style.transform = 'translateX(' + (-current * 100) + '%)';
      if (currentEl) currentEl.textContent = String(current + 1);
      thumbs.forEach(function (thumb, i) { thumb.classList.toggle('is-active', i === current); });
    }

    var prev = root.querySelector('[data-prev]');
    var next = root.querySelector('[data-next]');
    if (prev) prev.addEventListener('click', function () { show(current - 1); userPause(); });
    if (next) next.addEventListener('click', function () { show(current + 1); userPause(); });

    thumbs.forEach(function (thumb) {
      thumb.addEventListener('click', function () { show(parseInt(thumb.dataset.index, 10) || 0); userPause(); });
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
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
