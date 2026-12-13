<?php
require_once __DIR__ . '/includes/security.php';
$pageTitle = 'Rooms';
$pageSubtitle = 'Browse approved rooms that fit your needs and budget.';
$activeNav = 'rooms';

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
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

  <?php if ($error): ?><div class="card"><?= h($error) ?></div><?php endif; ?>

  <form class="card actions" method="get">
    <label class="field">Search title or address
      <input type="search" name="q" value="<?= h($q) ?>">
    </label>
    <label class="field">Max price
      <input type="number" name="max_price" min="1" step="0.01" value="<?= h($maxPriceRaw) ?>">
    </label>
    <label class="field">Min capacity
      <input type="number" name="min_capacity" min="1" max="10" value="<?= h($minCapacityRaw) ?>">
    </label>
    <?php if ($allAmenities): ?>
      <fieldset class="field amenity-filter">
        <legend>Amenities (must have all selected)</legend>
        <div class="amenity-options">
          <?php foreach ($allAmenities as $amenity): ?>
            <label class="amenity-option">
              <input type="checkbox" name="amenities[]" value="<?= (int)$amenity['id'] ?>"
                <?= in_array((int)$amenity['id'], $selectedAmenityIds, true) ? 'checked' : '' ?>>
              <?= icon((string)$amenity['icon']) ?>
              <span><?= h((string)$amenity['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endif; ?>
    <label class="field">Sort
      <select name="sort">
        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
        <option value="price" <?= $sort === 'price' ? 'selected' : '' ?>>Price</option>
      </select>
    </label>
    <button type="submit" class="btn btn-soft">Apply</button>
  </form>

  <?php if (!$error && !$rooms): ?>
    <div class="card">No rooms match your search.</div>
  <?php endif; ?>

  <?php if ($rooms): ?>
    <div class="room-grid">
      <?php foreach ($rooms as $room): ?>
        <?php
        $id = (int)$room['id'];
        $status = in_array($room['status'], ['available', 'full', 'maintenance'], true)
            ? $room['status'] : 'available';
        $roomAmenities = $cardAmenities[$id] ?? [];
        $shownAmenities = array_slice($roomAmenities, 0, 3);
        $extraAmenities = count($roomAmenities) - count($shownAmenities);
        ?>
        <article class="card room-card">
          <?php if (!empty($room['cover'])): ?>
            <a href="room.php?id=<?= $id ?>">
              <img src="<?= h($room['cover']) ?>" alt="<?= h($room['title']) ?>" loading="lazy">
            </a>
          <?php endif; ?>
          <h2><a href="room.php?id=<?= $id ?>"><?= h($room['title'] !== '' ? $room['title'] : 'Room ' . $id) ?></a></h2>
          <p><?= icon('pin') ?><?= h($room['address']) ?></p>
          <p>PHP <?= h(number_format((float)$room['price_per_month'], 2)) ?>/month ·
             <?= icon('users') ?><?= (int)$room['capacity'] ?> guests</p>
          <?php if ($shownAmenities): ?>
            <ul class="room-card-amenities" aria-label="Amenities">
              <?php foreach ($shownAmenities as $amenity): ?>
                <li class="room-card-amenity" title="<?= h((string)$amenity['label']) ?>" aria-label="<?= h((string)$amenity['label']) ?>">
                  <?= icon((string)$amenity['icon']) ?>
                </li>
              <?php endforeach; ?>
              <?php if ($extraAmenities > 0): ?>
                <li class="room-card-amenity-more">+<?= $extraAmenities ?></li>
              <?php endif; ?>
            </ul>
          <?php endif; ?>
          <span class="badge <?= h($badges[$status]) ?>"><?= h(ucfirst($status)) ?></span>
        </article>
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
<?php require_once __DIR__ . '/includes/footer.php'; ?>
