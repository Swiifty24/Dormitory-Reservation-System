<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/price.php';
$pageTitle = 'Rooms';
$pageSubtitle = 'Browse approved rooms that fit your needs and budget.';
$activeNav = 'rooms';
$hidePageTitleBand = true; // slim heading row in the page body replaces the tall banner

$perPage = 9;
$pdo = null;
$error = '';
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('rooms database error: ' . $e->getMessage());
    $error = 'Room browsing is temporarily unavailable. Please try again later.';
}

$q = trim((string)($_GET['q'] ?? ''));
$maxPriceRaw = trim((string)($_GET['max_price'] ?? ''));
$minCapacityRaw = trim((string)($_GET['min_capacity'] ?? ''));
$sort = $_GET['sort'] ?? 'newest';
$sort = $sort === 'price' ? 'price' : 'newest';
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

$maxPrice = is_numeric($maxPriceRaw) && (float)$maxPriceRaw > 0 ? (float)$maxPriceRaw : null;
$minCapacity = filter_var($minCapacityRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

$allAmenities = [];
$selectedAmenityIds = [];
if ($pdo && !$error) {
    try {
        $stmt = $pdo->prepare('SELECT id, code, label, icon FROM amenities ORDER BY id');
        $stmt->execute();
        $allAmenities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('rooms amenities load failed: ' . $e->getMessage());
        $allAmenities = [];
    }
    $allowedAmenityIds = [];
    foreach ($allAmenities as $amenity) {
        $allowedAmenityIds[(int)$amenity['id']] = true;
    }
    $rawAmenities = $_GET['amenities'] ?? [];
    if (is_array($rawAmenities)) {
        foreach ($rawAmenities as $amenityId) {
            $amenityId = filter_var($amenityId, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]);
            if ($amenityId !== false && isset($allowedAmenityIds[(int)$amenityId])) {
                $selectedAmenityIds[] = (int)$amenityId;
            }
        }
    }
    $selectedAmenityIds = array_values(array_unique($selectedAmenityIds));
}

$where = ["r.listing_status = 'approved'"];
$params = [];
if ($q !== '') {
    $qEscaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
    $where[] = "(r.title LIKE ? ESCAPE '!' OR r.address LIKE ? ESCAPE '!')";
    $params[] = '%' . $qEscaped . '%';
    $params[] = '%' . $qEscaped . '%';
}
if ($maxPrice !== null) {
    $where[] = 'r.price_per_month <= ?';
    $params[] = $maxPrice;
}
if ($minCapacity !== null) {
    $where[] = 'r.capacity >= ?';
    $params[] = $minCapacity;
}
// AND logic: every ticked amenity must be linked to the room.
foreach ($selectedAmenityIds as $index => $amenityId) {
    $where[] = 'EXISTS (SELECT 1 FROM room_amenities ra' . $index
        . ' WHERE ra' . $index . '.room_id = r.id AND ra' . $index . '.amenity_id = ?)';
    $params[] = $amenityId;
}
$whereSql = implode(' AND ', $where);
$orderSql = $sort === 'price' ? 'r.price_per_month ASC, r.id ASC' : 'r.created_at DESC, r.id DESC';

$rooms = [];
$total = 0;
$pages = 1;
$cardAmenities = [];
if ($pdo && !$error) {
    try {
        $count = $pdo->prepare("SELECT COUNT(*) FROM rooms r WHERE $whereSql");
        foreach ($params as $i => $value) {
            $count->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $count->execute();
        $total = (int)$count->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT r.id, r.title, r.address, r.price_per_month, r.capacity, r.status,
                       (SELECT rp.file_path FROM room_photos rp WHERE rp.room_id = r.id
                        ORDER BY rp.sort_order, rp.id LIMIT 1) AS cover
                FROM rooms r
                WHERE $whereSql
                ORDER BY $orderSql
                LIMIT ? OFFSET ?";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $i => $value) {
            $stmt->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($rooms) {
            try {
                $roomIds = array_map('intval', array_column($rooms, 'id'));
                $placeholders = implode(',', array_fill(0, count($roomIds), '?'));
                $amenityStmt = $pdo->prepare(
                    "SELECT ra.room_id, a.label, a.icon
                     FROM room_amenities ra
                     JOIN amenities a ON a.id = ra.amenity_id
                     WHERE ra.room_id IN ($placeholders)
                     ORDER BY a.label"
                );
                $amenityStmt->execute($roomIds);
                foreach ($amenityStmt->fetchAll(PDO::FETCH_ASSOC) as $amenity) {
                    $cardAmenities[(int)$amenity['room_id']][] = $amenity;
                }
            } catch (Throwable $e) {
                error_log('rooms card amenities failed: ' . $e->getMessage());
                $cardAmenities = [];
            }
        }
    } catch (Throwable $e) {
        error_log('rooms query failed: ' . $e->getMessage());
        $error = 'Could not load rooms. Please try again later.';
        $rooms = [];
    }
}

$badges = ['available' => 'b-available', 'full' => 'b-full', 'maintenance' => 'b-maintenance'];
$pageQuery = static function (int $target) use ($q, $maxPriceRaw, $minCapacityRaw, $sort, $selectedAmenityIds): string {
    return http_build_query([
        'q' => $q, 'max_price' => $maxPriceRaw, 'min_capacity' => $minCapacityRaw,
        'amenities' => $selectedAmenityIds,
        'sort' => $sort, 'page' => $target,
    ]);
};

// Presentation only: Wi-Fi / Aircon / Kitchen pills live in the main filter
// bar; every other amenity goes into the "More filters" panel. Filtering
// itself is unchanged (same amenities[] field names and selection logic).
$mainAmenityCodes = ['wifi', 'aircon', 'kitchen'];
$mainAmenities = [];
$moreAmenities = [];
foreach ($allAmenities as $amenity) {
    $code = strtolower(trim((string)($amenity['code'] ?? '')));
    $label = strtolower(trim((string)($amenity['label'] ?? '')));
    $isMain = in_array($code, $mainAmenityCodes, true)
        || $label === 'wi-fi' || $label === 'aircon' || $label === 'kitchen';
    if ($isMain) {
        $mainAmenities[$code !== '' ? $code : $label] = $amenity;
    } else {
        $moreAmenities[] = $amenity;
    }
}
$orderedMainAmenities = [];
foreach ($mainAmenityCodes as $code) {
    if (isset($mainAmenities[$code])) {
        $orderedMainAmenities[] = $mainAmenities[$code];
    }
}
foreach ($mainAmenities as $amenity) {
    if (!in_array($amenity, $orderedMainAmenities, true)) {
        $orderedMainAmenities[] = $amenity;
    }
}
$mainAmenities = $orderedMainAmenities;
$moreSelectedCount = count(array_intersect(
    array_map('intval', array_column($moreAmenities, 'id')),
    $selectedAmenityIds
));
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

  <div class="rooms-wrap">
    <div class="rooms-heading">
      <h1>Rooms</h1>
      <p class="rooms-count" role="status"><?= (int)$total ?> <?= (int)$total === 1 ? 'room' : 'rooms' ?> found</p>
    </div>

  <?php if ($error): ?><div class="card"><?= h($error) ?></div><?php endif; ?>

  <form class="rooms-filters" method="get" action="rooms.php">
    <div class="rooms-filter-row">
      <label class="rooms-field rooms-field-search">
        <span class="sr-only">Search by name or address</span>
        <input type="search" name="q" placeholder="Search by name or address"
               value="<?= h($q) ?>" aria-label="Search by name or address">
      </label>
      <label class="rooms-field rooms-field-price">
        <span class="rooms-peso" aria-hidden="true">₱</span>
        <span class="sr-only">Max price</span>
        <input type="number" name="max_price" min="1" step="0.01" placeholder="Max price"
               value="<?= h($maxPriceRaw) ?>" aria-label="Max price">
      </label>
      <label class="rooms-field">
        <span class="sr-only">Min guests</span>
        <input type="number" name="min_capacity" min="1" max="10" placeholder="Min guests"
               value="<?= h($minCapacityRaw) ?>" aria-label="Min guests">
      </label>
      <label class="rooms-field">
        <span class="sr-only">Sort</span>
        <select name="sort" aria-label="Sort">
          <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
          <option value="price" <?= $sort === 'price' ? 'selected' : '' ?>>Price</option>
        </select>
      </label>
      <button type="submit" class="btn btn-primary rooms-search-btn">Search</button>
      <a class="rooms-clear" href="rooms.php">Clear filters</a>
    </div>

    <?php if ($mainAmenities): ?>
      <div class="rooms-amenity-row" role="group" aria-label="Popular amenities">
        <?php foreach ($mainAmenities as $amenity): ?>
          <label class="amenity-pill">
            <input type="checkbox" name="amenities[]" value="<?= (int)$amenity['id'] ?>"
              <?= in_array((int)$amenity['id'], $selectedAmenityIds, true) ? 'checked' : '' ?>>
            <?= icon((string)$amenity['icon']) ?>
            <span><?= h((string)$amenity['label']) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($moreAmenities): ?>
      <details class="rooms-more"<?= $moreSelectedCount > 0 ? ' open' : '' ?>>
        <summary>More filters (<?= $moreSelectedCount ?> selected)</summary>
        <div class="rooms-more-grid">
          <?php foreach ($moreAmenities as $amenity): ?>
            <label class="amenity-pill">
              <input type="checkbox" name="amenities[]" value="<?= (int)$amenity['id'] ?>"
                <?= in_array((int)$amenity['id'], $selectedAmenityIds, true) ? 'checked' : '' ?>>
              <?= icon((string)$amenity['icon']) ?>
              <span><?= h((string)$amenity['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </details>
    <?php endif; ?>
  </form>

  <?php if (!$error && !$rooms): ?>
    <div class="rooms-empty">
      <span class="rooms-empty-icon"><?= icon('rooms') ?></span>
      <h3>No rooms match your search</h3>
      <p>Try a different search, or clear the filters to see every room.</p>
      <a class="btn btn-primary" href="rooms.php">Clear filters</a>
    </div>
  <?php endif; ?>

  <?php if ($rooms): ?>
    <div class="rooms-grid">
      <?php foreach ($rooms as $room): ?>
        <?php
        $id = (int)$room['id'];
        $roomTitle = trim((string)$room['title']) !== '' ? trim((string)$room['title']) : 'Room ' . $id;
        $roomAddress = trim((string)$room['address']);
        $roomAmenities = $cardAmenities[$id] ?? [];
        $shownAmenities = array_slice($roomAmenities, 0, 3);
        $extraAmenities = count($roomAmenities) - count($shownAmenities);
        $beds = max(0, (int)$room['capacity']);
        $pricePerBed = room_price_per_bed($room, $beds);
        $wholePrice = (float)($room['price_per_month'] ?? 0);
        ?>
        <a class="room-card-link" href="room.php?id=<?= $id ?>" aria-label="<?= h($roomTitle) ?>">
          <article class="card room-card">
            <div class="room-card-media">
              <span class="room-card-placeholder" aria-hidden="true"><?= icon('rooms') ?></span>
              <?php if (!empty($room['cover'])): ?>
                <img src="<?= h($room['cover']) ?>" alt="<?= h($roomTitle) ?>" width="800" height="600"
                     loading="lazy" onerror="this.hidden=true">
              <?php endif; ?>
            </div>
            <div class="room-card-body">
              <h2><?= h($roomTitle) ?></h2>
              <p class="room-card-address"><?= icon('pin') ?><?php if ($roomAddress !== ''): ?><span><?= h($roomAddress) ?></span><?php else: ?><span class="room-card-address-empty">Address not set</span><?php endif; ?></p>
              <p class="room-card-price">
                <strong><?= h(format_room_price($pricePerBed)) ?></strong>
                <?php if ($pricePerBed !== null): ?><span class="room-card-price-unit">/ bed / month</span><?php endif; ?>
              </p>
              <?php if ($wholePrice > 0): ?>
                <p class="room-card-price-room"><?= h(format_room_price($wholePrice)) ?> per room</p>
              <?php endif; ?>
              <p class="room-card-beds"><?= icon('bed') ?><span><?= $beds ?> <?= $beds === 1 ? 'bed' : 'beds' ?></span></p>
              <?php if ($shownAmenities): ?>
                <ul class="room-card-amenities" aria-label="Amenities">
                  <?php foreach ($shownAmenities as $amenity): ?>
                    <li class="room-card-amenity">
                      <?= icon((string)$amenity['icon']) ?>
                      <span><?= h((string)$amenity['label']) ?></span>
                    </li>
                  <?php endforeach; ?>
                  <?php if ($extraAmenities > 0): ?>
                    <li class="room-card-amenity-more">+<?= $extraAmenities ?> more</li>
                  <?php endif; ?>
                </ul>
              <?php endif; ?>
              <p class="room-card-approved"><?= icon('approve') ?><span>Approved by admin</span></p>
              <span class="btn btn-primary room-card-view">View room</span>
            </div>
          </article>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
      <nav class="pager" aria-label="Pages">
        <?php for ($p = 1; $p <= $pages; $p++): ?>
          <a class="btn btn-soft" href="?<?= h($pageQuery($p)) ?>"><?= $p ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
  </div><!-- /.rooms-wrap -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
