<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_login();

const PH_LAT_MIN = 4.5;
const PH_LAT_MAX = 21.5;
const PH_LNG_MIN = 116.0;
const PH_LNG_MAX = 127.0;
const DEFAULT_MAP_LAT = 14.5995;
const DEFAULT_MAP_LNG = 120.9842;
const DEFAULT_MAP_ZOOM = 12;

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('post-room database error: ' . $e->getMessage());
}

$userId = (int)current_user()['id'];
$errors = [];
$success = isset($_GET['ok']);

// Values allowed by nearby_places.category.
$nearbyCategories = [
    'grocery'     => 'Grocery',
    'convenience' => 'Convenience store',
    'pharmacy'    => 'Pharmacy',
    'laundry'     => 'Laundry',
    'restaurant'  => 'Restaurant',
    'school'      => 'School',
    'transport'   => 'Transport',
    'other'       => 'Other',
];

// All amenities for the checkboxes.
$allAmenities = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare('SELECT id, code, label, icon FROM amenities ORDER BY id');
        $stmt->execute();
        $allAmenities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('amenities load failed: ' . $e->getMessage());
    }
}
$allowedAmenityIds = [];
foreach ($allAmenities as $amenity) {
    $allowedAmenityIds[(int)$amenity['id']] = true;
}

// Edit mode: ?edit=ID or a posted room_id. Owners may edit any of their listings.
$editIdRaw = $_GET['edit'] ?? ($_POST['room_id'] ?? 0);
$editId = filter_var($editIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$editRoom = null;
if ($editId && $pdo) {
    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM rooms
             WHERE id = ? AND owner_id = ? AND listing_status IN ('declined', 'pending', 'approved')"
        );
        $stmt->execute([$editId, $userId]);
        $editRoom = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        error_log('edit room load failed: ' . $e->getMessage());
    }
}
$isEdit = $editRoom !== null;
if ($editId && !$isEdit) {
    $errors[] = 'That listing is not available for editing.';
}

// Prefill from the listing being edited.
$values = [
    'title'           => (string)($editRoom['title'] ?? ''),
    'description'     => (string)($editRoom['description'] ?? ''),
    'price_per_month' => isset($editRoom['price_per_month']) ? (string)$editRoom['price_per_month'] : '',
    'capacity'        => isset($editRoom['capacity']) ? (string)$editRoom['capacity'] : '',
    'address'         => (string)($editRoom['address'] ?? ''),
    'latitude'        => isset($editRoom['latitude']) && is_numeric($editRoom['latitude'])
        ? number_format((float)$editRoom['latitude'], 6, '.', '') : '',
    'longitude'       => isset($editRoom['longitude']) && is_numeric($editRoom['longitude'])
        ? number_format((float)$editRoom['longitude'], 6, '.', '') : '',
];
$otherAmenities = trim((string)($editRoom['other_amenities'] ?? ''));
$selectedAmenities = [];
$nearbyRows = [];
$editPhotos = [];

if ($isEdit) {
    try {
        $stmt = $pdo->prepare('SELECT amenity_id FROM room_amenities WHERE room_id = ?');
        $stmt->execute([(int)$editRoom['id']]);
        $selectedAmenities = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $stmt = $pdo->prepare(
            'SELECT name, category, walk_minutes FROM nearby_places WHERE room_id = ? ORDER BY id'
        );
        $stmt->execute([(int)$editRoom['id']]);
        $nearbyRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare(
            'SELECT id, file_path FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
        );
        $stmt->execute([(int)$editRoom['id']]);
        $editPhotos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('edit extras load failed: ' . $e->getMessage());
    }
}
if (!$nearbyRows) {
    $nearbyRows = [['name' => '', 'category' => 'grocery', 'walk_minutes' => '']];
}

$canSubmit = !$editId || $isEdit;
if ($canSubmit && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid request security token. Please try again.';
    } else {
        foreach ($values as $key => $unused) {
            $values[$key] = is_scalar($_POST[$key] ?? '') ? trim((string)$_POST[$key]) : '';
        }
        $otherAmenities = is_scalar($_POST['other_amenities'] ?? '')
            ? trim((string)$_POST['other_amenities']) : '';

        // Amenities: only ids that exist in the amenities table.
        $selectedAmenities = [];
        $postedAmenities = $_POST['amenities'] ?? [];
        $badAmenity = false;
        if ($postedAmenities !== []) {
            if (!is_array($postedAmenities)) {
                $badAmenity = true;
            } else {
                foreach ($postedAmenities as $amenityId) {
                    $amenityId = filter_var($amenityId, FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]);
                    if ($amenityId === false || !isset($allowedAmenityIds[(int)$amenityId])) {
                        $badAmenity = true;
                        break;
                    }
                    $selectedAmenities[] = (int)$amenityId;
                }
            }
        }
        if ($badAmenity) {
            $errors[] = 'Choose only the amenities listed on the form.';
        }
        $selectedAmenities = array_values(array_unique($selectedAmenities));

        if (mb_strlen($otherAmenities) > 255) {
            $errors[] = 'Other amenities must be 255 characters or fewer.';
        }

        // Listing fields.
        if ($values['title'] === '' || strlen($values['title']) > 150) {
            $errors[] = 'Title is required and must be 150 characters or fewer.';
        }
        if ($values['description'] === '' || strlen($values['description']) > 2000) {
            $errors[] = 'Description is required and must be 2000 characters or fewer.';
        }
        $price = filter_var($values['price_per_month'], FILTER_VALIDATE_FLOAT);
        if ($price === false || $price < 1 || $price > 99999999.99) {
            $errors[] = 'Enter a valid monthly price of at least 1.';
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
        if ($values['latitude'] === '' || $values['longitude'] === '') {
            $errors[] = 'Click the map to set the room location.';
        } elseif (!is_numeric($values['latitude']) || !is_numeric($values['longitude'])) {
            $errors[] = 'Choose a valid location on the map.';
        } else {
            $lat = (float)$values['latitude'];
            $lng = (float)$values['longitude'];
            if (!is_finite($lat) || !is_finite($lng)
                || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                $errors[] = 'Choose valid map coordinates.';
            } elseif ($lat < PH_LAT_MIN || $lat > PH_LAT_MAX
                || $lng < PH_LNG_MIN || $lng > PH_LNG_MAX) {
                $errors[] = 'Location must be inside the Philippines.';
            } else {
                $values['latitude'] = number_format($lat, 6, '.', '');
                $values['longitude'] = number_format($lng, 6, '.', '');
            }
        }

        // Nearby places: at most 8 rows, each with a name, category and walk time.
        $nearbyRows = [];
        $nearNames = $_POST['nearby_name'] ?? [];
        $nearCategories = $_POST['nearby_category'] ?? [];
        $nearMinutes = $_POST['nearby_minutes'] ?? [];
        if (!is_array($nearNames)) {
            $nearNames = [];
        }
        if (!is_array($nearCategories)) {
            $nearCategories = [];
        }
        if (!is_array($nearMinutes)) {
            $nearMinutes = [];
        }
        $rowCount = max(count($nearNames), count($nearCategories), count($nearMinutes));
        if ($rowCount > 8) {
            $errors[] = 'You can add up to 8 nearby places.';
            $rowCount = 8;
        }
        for ($i = 0; $i < $rowCount; $i++) {
            $name = is_scalar($nearNames[$i] ?? '') ? trim((string)$nearNames[$i]) : '';
            $category = is_scalar($nearCategories[$i] ?? '') ? (string)$nearCategories[$i] : '';
            $minutesRaw = is_scalar($nearMinutes[$i] ?? '') ? trim((string)$nearMinutes[$i]) : '';
            if ($name === '' && $minutesRaw === '') {
                continue; // empty row
            }
            if ($name === '' || mb_strlen($name) > 80) {
                $errors[] = 'Each nearby place needs a name of 80 characters or fewer.';
            }
            if (!isset($nearbyCategories[$category])) {
                $errors[] = 'Choose a valid category for each nearby place.';
                $category = 'other';
            }
            $minutes = filter_var($minutesRaw, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 120]]);
            if ($minutes === false) {
                $errors[] = 'Walking minutes must be a number from 1 to 120.';
            }
            $nearbyRows[] = [
                'name'         => $name,
                'category'     => $category,
                'walk_minutes' => $minutes === false ? $minutesRaw : (string)$minutes,
            ];
        }
        if (!$nearbyRows) {
            $nearbyRows = [['name' => '', 'category' => 'grocery', 'walk_minutes' => '']];
        }

        // Photos: owners can remove existing photos and/or upload new ones.
        $uploads = [];
        $removePhotoIds = [];
        $keepPhotos = [];
        $removePhotos = [];

        if ($isEdit) {
            $existingPhotoById = [];
            foreach ($editPhotos as $photo) {
                $existingPhotoById[(int)$photo['id']] = $photo;
            }
            $postedRemovals = $_POST['remove_photos'] ?? [];
            if (is_array($postedRemovals)) {
                foreach ($postedRemovals as $photoId) {
                    $photoId = filter_var($photoId, FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]);
                    if ($photoId !== false && isset($existingPhotoById[(int)$photoId])) {
                        $removePhotoIds[] = (int)$photoId;
                    }
                }
            }
            $removePhotoIds = array_values(array_unique($removePhotoIds));
            foreach ($editPhotos as $photo) {
                if (in_array((int)$photo['id'], $removePhotoIds, true)) {
                    $removePhotos[] = $photo;
                } else {
                    $keepPhotos[] = $photo;
                }
            }
        }

        $photos = $_FILES['photos'] ?? [];
        if (!is_array($photos)) {
            $photos = [];
        }
        $names = $photos['name'] ?? [];
        if (!is_array($names)) {
            $names = [];
        }
        if (count($names) > 4) {
            $errors[] = 'You can upload up to 4 new photos.';
        }
        if (!$errors) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $allowed = ['image/jpeg' => '.jpg', 'image/png' => '.png'];
            foreach ($names as $i => $name) {
                $errorNo = (int)($photos['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($errorNo === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $tmp = (string)($photos['tmp_name'][$i] ?? '');
                $size = is_file($tmp) ? (int)filesize($tmp) : (int)($photos['size'][$i] ?? 0);
                if ($errorNo !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                    $errors[] = 'One of the photos could not be uploaded.';
                    continue;
                }
                if ($size <= 0 || $size > 2 * 1024 * 1024) {
                    $errors[] = 'Each photo must be under 2 MB.';
                    continue;
                }
                $mime = $finfo !== false ? finfo_file($finfo, $tmp) : false;
                if (!isset($allowed[$mime]) || @getimagesize($tmp) === false) {
                    $errors[] = 'Only JPG and PNG photos are allowed.';
                    continue;
                }
                $uploads[] = ['tmp' => $tmp, 'ext' => $allowed[$mime]];
            }
            if ($finfo !== false) {
                finfo_close($finfo);
            }
        }
        if ($isEdit && count($keepPhotos) + count($uploads) > 4) {
            $errors[] = 'A listing can have at most 4 photos.';
        }

        if (!$errors && !$pdo) {
            $errors[] = 'Posting is temporarily unavailable. Please try again later.';
        }

        if (!$errors) {
            $moved = [];
            try {
                $pdo->beginTransaction();
                $otherValue = $otherAmenities !== '' ? $otherAmenities : null;

                if ($isEdit) {
                    $roomId = (int)$editRoom['id'];
                    $lock = $pdo->prepare(
                        "SELECT listing_status, title, description, price_per_month, capacity, address,
                                latitude, longitude
                         FROM rooms
                         WHERE id = ? AND owner_id = ?
                           AND listing_status IN ('declined', 'pending', 'approved')
                         FOR UPDATE"
                    );
                    $lock->execute([$roomId, $userId]);
                    $currentRoom = $lock->fetch(PDO::FETCH_ASSOC);
                    if (!$currentRoom) {
                        throw new RuntimeException('listing is no longer editable');
                    }

                    // An approved listing goes back for review only when public
                    // content (text, price, capacity, address, coordinates or photos) changes.
                    $contentChanged = false;
                    $newStatus = 'pending';
                    if (($currentRoom['listing_status'] ?? '') === 'approved') {
                        $latChanged = $currentRoom['latitude'] === null
                            || abs((float)$values['latitude'] - (float)$currentRoom['latitude']) > 0.000001;
                        $lngChanged = $currentRoom['longitude'] === null
                            || abs((float)$values['longitude'] - (float)$currentRoom['longitude']) > 0.000001;
                        $contentChanged = $values['title'] !== (string)($currentRoom['title'] ?? '')
                            || $values['description'] !== (string)($currentRoom['description'] ?? '')
                            || (float)$values['price_per_month'] !== (float)($currentRoom['price_per_month'] ?? 0)
                            || (int)$values['capacity'] !== (int)($currentRoom['capacity'] ?? 0)
                            || $values['address'] !== (string)($currentRoom['address'] ?? '')
                            || $latChanged
                            || $lngChanged
                            || $removePhotos !== []
                            || $uploads !== [];
                        $newStatus = $contentChanged ? 'pending' : 'approved';
                    }

                    if ($newStatus === 'pending') {
                        $stmt = $pdo->prepare(
                            "UPDATE rooms
                             SET title = ?, description = ?, price_per_month = ?, capacity = ?,
                                 address = ?, latitude = ?, longitude = ?, other_amenities = ?,
                                 listing_status = 'pending',
                                 decline_reason = NULL, reviewed_by = NULL, reviewed_at = NULL
                             WHERE id = ? AND owner_id = ?"
                        );
                    } else {
                        $stmt = $pdo->prepare(
                            "UPDATE rooms
                             SET title = ?, description = ?, price_per_month = ?, capacity = ?,
                                 address = ?, latitude = ?, longitude = ?, other_amenities = ?,
                                 listing_status = 'approved'
                             WHERE id = ? AND owner_id = ?"
                        );
                    }
                    $stmt->execute([
                        $values['title'], $values['description'], $values['price_per_month'],
                        $values['capacity'], $values['address'], $values['latitude'],
                        $values['longitude'], $otherValue, $roomId, $userId,
                    ]);

                    // Replace the old extras with the submitted ones.
                    $pdo->prepare('DELETE FROM room_amenities WHERE room_id = ?')->execute([$roomId]);
                    $pdo->prepare('DELETE FROM nearby_places WHERE room_id = ?')->execute([$roomId]);
                } else {
                    $roomNo = 'U' . bin2hex(random_bytes(4));
                    $stmt = $pdo->prepare(
                        "INSERT INTO rooms (room_no, owner_id, title, description, price_per_month, capacity, address, latitude, longitude, other_amenities, listing_status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
                    );
                    $stmt->execute([
                        $roomNo, $userId, $values['title'], $values['description'],
                        $values['price_per_month'], $values['capacity'], $values['address'],
                        $values['latitude'], $values['longitude'], $otherValue,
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
                }

                $amenityStmt = $pdo->prepare(
                    'INSERT INTO room_amenities (room_id, amenity_id) VALUES (?, ?)'
                );
                foreach ($selectedAmenities as $amenityId) {
                    $amenityStmt->execute([$roomId, $amenityId]);
                }
                $nearbyStmt = $pdo->prepare(
                    'INSERT INTO nearby_places (room_id, name, category, walk_minutes) VALUES (?, ?, ?, ?)'
                );
                foreach ($nearbyRows as $place) {
                    if ($place['name'] === '') {
                        continue; // empty placeholder row
                    }
                    $nearbyStmt->execute([
                        $roomId, $place['name'], $place['category'], (int)$place['walk_minutes'],
                    ]);
                }

                // Apply photo removals and new uploads for an existing listing.
                if ($isEdit) {
                    if ($removePhotos) {
                        $deletePhoto = $pdo->prepare(
                            'DELETE FROM room_photos WHERE id = ? AND room_id = ?'
                        );
                        foreach ($removePhotos as $photo) {
                            $deletePhoto->execute([(int)$photo['id'], $roomId]);
                        }
                    }
                    $sortOrder = count($keepPhotos);
                    $insertPhoto = $pdo->prepare(
                        'INSERT INTO room_photos (room_id, file_path, sort_order) VALUES (?, ?, ?)'
                    );
                    foreach ($uploads as $upload) {
                        $name = bin2hex(random_bytes(16)) . $upload['ext'];
                        $path = __DIR__ . '/uploads/' . $name;
                        if (!is_dir(__DIR__ . '/uploads')) {
                            mkdir(__DIR__ . '/uploads', 0755, true);
                        }
                        if (!move_uploaded_file($upload['tmp'], $path)) {
                            throw new RuntimeException('photo move failed');
                        }
                        $moved[] = $path;
                        $sortOrder++;
                        $insertPhoto->execute([$roomId, 'uploads/' . $name, $sortOrder]);
                    }
                }

                $pdo->commit();

                // Only delete files after the database change is committed.
                foreach ($removePhotos as $photo) {
                    $path = __DIR__ . '/uploads/' . basename((string)$photo['file_path']);
                    if (is_file($path)) {
                        @unlink($path);
                    }
                }

                if ($isEdit) {
                    if (($currentRoom['listing_status'] ?? '') === 'declined') {
                        log_activity($pdo, $userId, 'user', 'room_resubmitted', 'room', $roomId, $values['title']);
                    } else {
                        log_activity($pdo, $userId, 'user', 'room_updated', 'room', $roomId, $values['title']);
                    }
                    if ($newStatus === 'pending' && $contentChanged) {
                        $message = 'Your changes were saved. This listing needs admin review again.';
                    } elseif ($newStatus === 'pending') {
                        $message = 'Your listing was resubmitted for admin review.';
                    } else {
                        $message = 'Listing updated.';
                    }
                    $_SESSION['listing_flash'] = ['type' => 'ok', 'message' => $message];
                    header('Location: my-listings.php');
                } else {
                    log_activity($pdo, $userId, 'user', 'room_created', 'room', $roomId, $values['title']);
                    header('Location: post-room.php?ok=1');
                }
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
$pageTitle = $isEdit ? 'Edit listing' : 'Post a room';
$pageSubtitle = $isEdit
    ? 'Update your room details and photos.'
    : 'List a room and send it to the admin for review.';
$activeNav = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

  <?php if ($success): ?>
    <div class="card"><?= icon('pending') ?> Your listing was submitted for admin review.</div>
  <?php endif; ?>

  <?php if ($isEdit && ($editRoom['listing_status'] ?? '') === 'declined' && !empty($editRoom['decline_reason'])): ?>
    <div class="card flash-err"><?= icon('decline') ?> Admin reason: <?= h((string)$editRoom['decline_reason']) ?></div>
  <?php endif; ?>

  <?php foreach ($errors as $error): ?>
    <div class="card"><?= h($error) ?></div>
  <?php endforeach; ?>

  <?php if (!$canSubmit): ?>
    <div class="card"><a class="btn btn-soft" href="my-listings.php">Back to my listings</a></div>
  <?php else: ?>
  <form class="card" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="room_id" value="<?= (int)$editRoom['id'] ?>">
    <?php endif; ?>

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

    <div class="field">
      <span>Location on map (click or drag the marker)</span>
      <div class="map-box" id="post-room-map"
           data-default-lat="<?= h((string)DEFAULT_MAP_LAT) ?>"
           data-default-lng="<?= h((string)DEFAULT_MAP_LNG) ?>"
           data-default-zoom="<?= (int)DEFAULT_MAP_ZOOM ?>"
           aria-label="Room location picker"></div>
      <input type="hidden" name="latitude" id="room-lat" value="<?= h($values['latitude']) ?>">
      <input type="hidden" name="longitude" id="room-lng" value="<?= h($values['longitude']) ?>">
      <p class="field-hint" id="room-coords-status">
        <?= ($values['latitude'] !== '' && $values['longitude'] !== '')
            ? 'Pin set at ' . h($values['latitude']) . ', ' . h($values['longitude']) . '.'
            : 'Click anywhere on the map to place the pin.' ?>
      </p>
    </div>

    <fieldset class="field amenity-field">
      <legend>Amenities</legend>
      <div class="amenity-options">
        <?php foreach ($allAmenities as $amenity): ?>
          <label class="amenity-option">
            <input type="checkbox" name="amenities[]" value="<?= (int)$amenity['id'] ?>"
              <?= in_array((int)$amenity['id'], $selectedAmenities, true) ? 'checked' : '' ?>>
            <?= icon((string)$amenity['icon']) ?>
            <span><?= h((string)$amenity['label']) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <label class="field">Other amenities (optional)
      <input type="text" name="other_amenities" maxlength="255" value="<?= h($otherAmenities) ?>">
    </label>

    <fieldset class="field nearby-field">
      <legend>Nearby places (up to 8)</legend>
      <div class="nearby-rows" data-nearby-rows>
        <?php foreach (array_slice($nearbyRows, 0, 8) as $place): ?>
          <div class="nearby-row" data-nearby-row>
            <label class="field">Name
              <input type="text" name="nearby_name[]" maxlength="80" value="<?= h((string)($place['name'] ?? '')) ?>">
            </label>
            <label class="field">Category
              <select name="nearby_category[]">
                <?php foreach ($nearbyCategories as $value => $label): ?>
                  <option value="<?= h($value) ?>" <?= ($place['category'] ?? '') === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="field">Walk (min)
              <input type="number" name="nearby_minutes[]" min="1" max="120" value="<?= h((string)($place['walk_minutes'] ?? '')) ?>">
            </label>
            <button type="button" class="btn btn-soft nearby-remove" data-nearby-remove>Remove</button>
          </div>
        <?php endforeach; ?>
      </div>
      <template id="nearby-row-template">
        <div class="nearby-row" data-nearby-row>
          <label class="field">Name
            <input type="text" name="nearby_name[]" maxlength="80">
          </label>
          <label class="field">Category
            <select name="nearby_category[]">
              <?php foreach ($nearbyCategories as $value => $label): ?>
                <option value="<?= h($value) ?>"><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">Walk (min)
            <input type="number" name="nearby_minutes[]" min="1" max="120">
          </label>
          <button type="button" class="btn btn-soft nearby-remove" data-nearby-remove>Remove</button>
        </div>
      </template>
      <button type="button" class="btn btn-soft" data-nearby-add>Add nearby place</button>
    </fieldset>

    <?php if ($isEdit && $editPhotos): ?>
      <fieldset class="field">
        <legend>Current photos</legend>
        <div class="listing-photo-grid">
          <?php foreach ($editPhotos as $photo): ?>
            <label class="listing-photo">
              <img src="<?= h('/' . ltrim((string)$photo['file_path'], '/')) ?>" alt="Room photo" loading="lazy">
              <span>
                <input type="checkbox" name="remove_photos[]" value="<?= (int)$photo['id'] ?>">
                Remove
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endif; ?>

    <label class="field">
      <?= $isEdit ? 'Add photos' : 'Photos' ?> (JPG or PNG, up to 4 total, 2 MB each)
      <input type="file" name="photos[]" accept="image/jpeg,image/png" multiple>
    </label>

    <button type="submit" class="btn btn-soft"><?= $isEdit ? 'Save changes' : 'Submit for review' ?></button>
  </form>
  <?php endif; ?>

<script>
(function () {
  'use strict';
  var rows = document.querySelector('[data-nearby-rows]');
  var template = document.getElementById('nearby-row-template');
  var addButton = document.querySelector('[data-nearby-add]');
  if (!rows || !template || !addButton) return;

  var MAX = 8;
  function countRows() {
    return rows.querySelectorAll('[data-nearby-row]').length;
  }
  function refresh() {
    addButton.disabled = countRows() >= MAX;
  }

  addButton.addEventListener('click', function () {
    if (countRows() >= MAX) return;
    rows.appendChild(template.content.cloneNode(true));
    refresh();
  });

  rows.addEventListener('click', function (event) {
    var button = event.target.closest('[data-nearby-remove]');
    if (!button) return;
    var row = button.closest('[data-nearby-row]');
    if (!row) return;
    if (countRows() > 1) {
      row.remove();
    } else {
      row.querySelectorAll('input').forEach(function (input) { input.value = ''; });
      var select = row.querySelector('select');
      if (select) select.selectedIndex = 0;
    }
    refresh();
  });

  refresh();
})();
</script>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
  'use strict';
  var mapEl = document.getElementById('post-room-map');
  var latInput = document.getElementById('room-lat');
  var lngInput = document.getElementById('room-lng');
  var statusEl = document.getElementById('room-coords-status');
  if (!mapEl || !latInput || !lngInput || typeof L === 'undefined') return;

  var defaultLat = parseFloat(mapEl.getAttribute('data-default-lat')) || 14.5995;
  var defaultLng = parseFloat(mapEl.getAttribute('data-default-lng')) || 120.9842;
  var defaultZoom = parseInt(mapEl.getAttribute('data-default-zoom'), 10) || 12;

  var initialLat = parseFloat(latInput.value);
  var initialLng = parseFloat(lngInput.value);
  var hasPin = Number.isFinite(initialLat) && Number.isFinite(initialLng)
    && latInput.value.trim() !== '' && lngInput.value.trim() !== '';

  var map = L.map(mapEl).setView(
    hasPin ? [initialLat, initialLng] : [defaultLat, defaultLng],
    hasPin ? 15 : defaultZoom
  );

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  var marker = null;
  function setPin(latlng) {
    var lat = latlng.lat.toFixed(6);
    var lng = latlng.lng.toFixed(6);
    latInput.value = lat;
    lngInput.value = lng;
    if (statusEl) {
      statusEl.textContent = 'Pin set at ' + lat + ', ' + lng + '.';
    }
    if (!marker) {
      marker = L.marker([latlng.lat, latlng.lng], { draggable: true }).addTo(map);
      marker.on('dragend', function () {
        setPin(marker.getLatLng());
      });
    } else {
      marker.setLatLng(latlng);
    }
  }

  if (hasPin) {
    setPin({ lat: initialLat, lng: initialLng });
  }

  map.on('click', function (event) {
    setPin(event.latlng);
  });

  var form = mapEl.closest('form');
  if (form) {
    form.addEventListener('submit', function (event) {
      if (latInput.value.trim() === '' || lngInput.value.trim() === '') {
        event.preventDefault();
        if (statusEl) {
          statusEl.textContent = 'Please click the map to set the room location before submitting.';
        }
        mapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
