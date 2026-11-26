<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('post-room database error: ' . $e->getMessage());
}

$errors = [];
$success = isset($_GET['ok']);
$values = [
    'title' => '', 'description' => '', 'price_per_month' => '',
    'capacity' => '', 'address' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } else {
        foreach ($values as $key => $unused) {
            $values[$key] = trim((string)($_POST[$key] ?? ''));
        }

        if ($values['title'] === '' || strlen($values['title']) > 150) {
            $errors[] = 'Title is required and must be 150 characters or fewer.';
        }
        if ($values['description'] === '' || strlen($values['description']) > 2000) {
            $errors[] = 'Description is required and must be 2000 characters or fewer.';
        }
        $price = filter_var($values['price_per_month'], FILTER_VALIDATE_FLOAT);
        if ($price === false || $price <= 0 || $price > 99999999.99) {
            $errors[] = 'Enter a valid monthly price.';
        } else {
            $values['price_per_month'] = number_format($price, 2, '.', '');
        }
        $capacity = filter_var($values['capacity'], FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 10]]);
        if ($capacity === false) {
            $errors[] = 'Capacity must be between 1 and 10.';
        } else {
            $values['capacity'] = $capacity;
        }
        if ($values['address'] === '' || strlen($values['address']) > 255) {
            $errors[] = 'Address is required and must be 255 characters or fewer.';
        }

        $photos = $_FILES['photos'] ?? [];
        $names = $photos['name'] ?? [];
        if (count($names) > 4) {
            $errors[] = 'You can upload up to 4 photos.';
        }
        $uploads = [];
        if (!$errors) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $allowed = ['image/jpeg' => '.jpg', 'image/png' => '.png'];
            foreach ($names as $i => $name) {
                $errorNo = (int)($photos['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($errorNo === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $tmp = (string)($photos['tmp_name'][$i] ?? '');
                $size = (int)($photos['size'][$i] ?? 0);
                if ($errorNo !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                    $errors[] = 'One of the photos could not be uploaded.';
                    continue;
                }
                if ($size <= 0 || $size > 2 * 1024 * 1024) {
                    $errors[] = 'Each photo must be under 2 MB.';
                    continue;
                }
                $mime = finfo_file($finfo, $tmp);
                if (!isset($allowed[$mime])) {
                    $errors[] = 'Only JPG and PNG photos are allowed.';
                    continue;
                }
                $uploads[] = ['tmp' => $tmp, 'ext' => $allowed[$mime]];
            }
            finfo_close($finfo);
        }

        if (!$errors && !$pdo) {
            $errors[] = 'Posting is temporarily unavailable. Please try again later.';
        }

        if (!$errors) {
            $ownerId = (int)current_user()['id'];
            $roomNo = 'U' . bin2hex(random_bytes(4));
            $moved = [];
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    "INSERT INTO rooms (room_no, owner_id, title, description, price_per_month, capacity, address, listing_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
                );
                $stmt->execute([
                    $roomNo, $ownerId, $values['title'], $values['description'],
                    $values['price_per_month'], $values['capacity'], $values['address'],
                ]);
                $roomId = (int)$pdo->lastInsertId();

                $dir = __DIR__ . '/uploads';
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $photoStmt = $pdo->prepare(
                    'INSERT INTO room_photos (room_id, file_path, sort_order) VALUES (?, ?, ?)'
                );
                foreach ($uploads as $i => $upload) {
                    $name = bin2hex(random_bytes(16)) . $upload['ext'];
                    $path = $dir . '/' . $name;
                    if (!move_uploaded_file($upload['tmp'], $path)) {
                        throw new RuntimeException('photo move failed');
                    }
                    $moved[] = $path;
                    $photoStmt->execute([$roomId, 'uploads/' . $name, $i + 1]);
                }
                $pdo->commit();
                header('Location: post-room.php?ok=1');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($moved as $path) {
                    @unlink($path);
                }
                error_log('post-room failed: ' . $e->getMessage());
                $errors[] = 'Could not save your listing. Please try again.';
            }
        }
    }
}
$pageTitle = 'Post a room';
$pageSubtitle = 'List a room and send it to the admin for review.';
$activeNav = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

  <?php if ($success): ?>
    <div class="card"><?= icon('pending') ?> Your listing was submitted for admin review.</div>
  <?php endif; ?>

  <?php foreach ($errors as $error): ?>
    <div class="card"><?= h($error) ?></div>
  <?php endforeach; ?>

  <form class="card" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

    <label class="field">Title
      <input type="text" name="title" maxlength="150" required value="<?= h($values['title']) ?>">
    </label>
    <label class="field">Description
      <textarea name="description" maxlength="2000" rows="5" required><?= h($values['description']) ?></textarea>
    </label>
    <label class="field">Price per month
      <input type="number" name="price_per_month" min="1" step="0.01" required value="<?= h($values['price_per_month']) ?>">
    </label>
    <label class="field">Capacity
      <input type="number" name="capacity" min="1" max="10" required value="<?= h($values['capacity']) ?>">
    </label>
    <label class="field">Address
      <input type="text" name="address" maxlength="255" required value="<?= h($values['address']) ?>">
    </label>
    <label class="field">Photos (JPG or PNG, up to 4, 2 MB each)
      <input type="file" name="photos[]" accept="image/jpeg,image/png" multiple>
    </label>

    <button type="submit" class="btn btn-soft">Submit for review</button>
  </form>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
