<?php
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

$where = ["r.listing_status = 'approved'"];
$params = [];
if ($q !== '') {
    $where[] = '(r.title LIKE ? OR r.address LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($maxPrice !== null) {
    $where[] = 'r.price_per_month <= ?';
    $params[] = $maxPrice;
}
if ($minCapacity !== null) {
    $where[] = 'r.capacity >= ?';
    $params[] = $minCapacity;
}
$whereSql = implode(' AND ', $where);
$orderSql = $sort === 'price' ? 'r.price_per_month ASC, r.id ASC' : 'r.created_at DESC, r.id DESC';

$rooms = [];
$pages = 1;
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
    } catch (Throwable $e) {
        error_log('rooms query failed: ' . $e->getMessage());
        $error = 'Could not load rooms. Please try again later.';
        $rooms = [];
    }
}

$badges = ['available' => 'b-available', 'full' => 'b-full', 'maintenance' => 'b-maintenance'];
$pageQuery = static function (int $target) use ($q, $maxPriceRaw, $minCapacityRaw, $sort): string {
    return http_build_query([
        'q' => $q, 'max_price' => $maxPriceRaw, 'min_capacity' => $minCapacityRaw,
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
