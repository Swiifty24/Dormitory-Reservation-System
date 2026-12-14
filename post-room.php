<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_once __DIR__ . '/includes/photo_areas.php';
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

        try {
            $stmt = $pdo->prepare(
                'SELECT id, file_path, area FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
            );
            $stmt->execute([(int)$editRoom['id']]);
            $editPhotos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $areaError) {
            // Before the area migration runs, fall back to the old columns.
            $stmt = $pdo->prepare(
                'SELECT id, file_path FROM room_photos WHERE room_id = ? ORDER BY sort_order, id'
            );
            $stmt->execute([(int)$editRoom['id']]);
            $editPhotos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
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
        $existingAreaUpdates = []; // photo id => whitelisted area
        $postedAreas = $_POST['area'] ?? [];
        if (!is_array($postedAreas)) {
            $postedAreas = [];
        }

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
            $postedExistingAreas = $_POST['existing_area'] ?? [];
            if (!is_array($postedExistingAreas)) {
                $postedExistingAreas = [];
            }
            foreach ($editPhotos as $photo) {
                if (in_array((int)$photo['id'], $removePhotoIds, true)) {
                    $removePhotos[] = $photo;
                } else {
                    $keepPhotos[] = $photo;
                    // Anything outside the whitelist is saved as 'other'.
                    $existingAreaUpdates[(int)$photo['id']] = normalize_photo_area(
                        $postedExistingAreas[(int)$photo['id']] ?? ($photo['area'] ?? 'other')
                    );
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
        if (count($names) > 10) {
            $errors[] = 'You can upload up to 10 new photos.';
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
                // area[] is submitted in the same order as the files.
                $uploads[] = [
                    'tmp' => $tmp,
                    'ext' => $allowed[$mime],
                    'area' => normalize_photo_area($postedAreas[$i] ?? 'other'),
                ];
            }
            if ($finfo !== false) {
                finfo_close($finfo);
            }
        }
        if ($isEdit && count($keepPhotos) + count($uploads) > 10) {
            $errors[] = 'A listing can have at most 10 photos.';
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
                        'INSERT INTO room_photos (room_id, file_path, sort_order, area) VALUES (?, ?, ?, ?)'
                    );
                    foreach ($uploads as $i => $upload) {
                        $name = bin2hex(random_bytes(16)) . $upload['ext'];
                        $path = $dir . '/' . $name;
                        if (!move_uploaded_file($upload['tmp'], $path)) {
                            throw new RuntimeException('photo move failed');
                        }
                        $moved[] = $path;
                        $photoStmt->execute([$roomId, 'uploads/' . $name, $i + 1, $upload['area']]);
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
                        'INSERT INTO room_photos (room_id, file_path, sort_order, area) VALUES (?, ?, ?, ?)'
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
                        $insertPhoto->execute([$roomId, 'uploads/' . $name, $sortOrder, $upload['area']]);
                    }

                    // Area changes on photos that stay.
                    $updateArea = $pdo->prepare(
                        'UPDATE room_photos SET area = ? WHERE id = ? AND room_id = ?'
                    );
                    foreach ($existingAreaUpdates as $photoId => $areaValue) {
                        $updateArea->execute([$areaValue, $photoId, $roomId]);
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
// On a server error, reopen the step that owns the problem (client steps only).
$activeStep = 1;
if ($errors) {
    foreach ($errors as $stepError) {
        $stepMessage = strtolower((string)$stepError);
        if (str_contains($stepMessage, 'photo') || str_contains($stepMessage, 'security token')) {
            $activeStep = 4;
        } elseif (str_contains($stepMessage, 'nearby') || str_contains($stepMessage, 'amenit')
            || str_contains($stepMessage, 'walk')) {
            $activeStep = 3;
        } elseif (str_contains($stepMessage, 'address') || str_contains($stepMessage, 'map')
            || str_contains($stepMessage, 'location') || str_contains($stepMessage, 'coordinates')
            || str_contains($stepMessage, 'philippines')) {
            $activeStep = 2;
        } elseif (str_contains($stepMessage, 'title') || str_contains($stepMessage, 'description')
            || str_contains($stepMessage, 'price') || str_contains($stepMessage, 'capacity')) {
            $activeStep = 1;
        } else {
            continue;
        }
        break;
    }
}
$pageTitle = $isEdit ? 'Edit listing' : 'Post a room';
$pageSubtitle = $isEdit
    ? 'Update your room details and photos.'
    : 'List a room and send it to the admin for review.';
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
  <form class="card post-room-form" id="postRoomForm" method="post" enctype="multipart/form-data" data-default-step="<?= $activeStep ?>"
        data-photo-areas="<?= h((string)json_encode(photo_areas(), JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="room_id" value="<?= (int)$editRoom['id'] ?>">
    <?php endif; ?>

    <div class="post-steps-head">
      <p class="post-step-count" data-step-count>Step <?= $activeStep ?> of 4</p>
      <ol class="post-step-dots" aria-hidden="true">
        <li data-step-dot="1">1</li><li data-step-dot="2">2</li><li data-step-dot="3">3</li><li data-step-dot="4">4</li>
      </ol>
    </div>
    <p class="visually-hidden" aria-live="polite" data-step-live></p>

    <!-- Step 1: Basics -->
    <section class="post-step" data-step="1" aria-labelledby="postStep1Title">
      <h2 id="postStep1Title">Basics</h2>
      <div class="field">
        <label for="room-title">Title</label>
        <input type="text" id="room-title" name="title" maxlength="150" required
               value="<?= h($values['title']) ?>" aria-describedby="err-title">
        <p class="field-error" id="err-title" role="alert" hidden></p>
      </div>
      <div class="field">
        <label for="room-description">Description</label>
        <textarea id="room-description" name="description" maxlength="2000" rows="5" required
                  aria-describedby="err-description"><?= h($values['description']) ?></textarea>
        <p class="field-error" id="err-description" role="alert" hidden></p>
      </div>
      <div class="field">
        <label for="room-price">Monthly price for the whole room (₱)</label>
        <input type="number" id="room-price" name="price_per_month" min="1" step="0.01" required
               value="<?= h($values['price_per_month']) ?>" aria-describedby="err-price">
        <p class="field-error" id="err-price" role="alert" hidden></p>
      </div>
      <div class="field">
        <label for="room-capacity">Capacity (beds)</label>
        <input type="number" id="room-capacity" name="capacity" min="1" max="10" required
               value="<?= h($values['capacity']) ?>" aria-describedby="err-capacity">
        <p class="field-error" id="err-capacity" role="alert" hidden></p>
        <p class="post-price-per-bed" data-price-per-bed><?= (is_numeric($values['price_per_month'] ?? null) && (float)$values['price_per_month'] >= 1 && (int)($values['capacity'] ?? 0) >= 1) ? '= ₱' . h(number_format(((float)$values['price_per_month']) / max(1, (int)$values['capacity']), floor(((float)$values['price_per_month']) / max(1, (int)$values['capacity'])) === ((float)$values['price_per_month'] / max(1, (int)$values['capacity'])) ? 0 : 2)) . ' per bed' : '' ?></p>
      </div>
      <div class="post-step-actions">
        <button type="button" class="btn btn-primary" data-step-next>Next</button>
      </div>
    </section>

    <!-- Step 2: Location -->
    <section class="post-step" data-step="2" aria-labelledby="postStep2Title">
      <h2 id="postStep2Title">Location</h2>
      <div class="field">
        <label for="room-address">Address</label>
        <input type="text" id="room-address" name="address" maxlength="255" required
               value="<?= h($values['address']) ?>" aria-describedby="err-address">
        <button type="button" class="btn btn-soft address-find-btn" id="find-address-btn">Find address on map</button>
        <p class="field-hint" id="address-find-status" role="status"></p>
        <p class="field-error" id="err-address" role="alert" hidden></p>
      </div>
      <div class="field">
        <span id="post-map-label">Location on map (click or drag the marker)</span>
        <div class="map-box post-room-map" id="post-room-map"
             data-default-lat="<?= h((string)DEFAULT_MAP_LAT) ?>"
             data-default-lng="<?= h((string)DEFAULT_MAP_LNG) ?>"
             data-default-zoom="<?= (int)DEFAULT_MAP_ZOOM ?>"
             aria-labelledby="post-map-label" aria-label="Room location picker"></div>
        <input type="hidden" name="latitude" id="room-lat" value="<?= h($values['latitude']) ?>">
        <input type="hidden" name="longitude" id="room-lng" value="<?= h($values['longitude']) ?>">
        <p class="field-hint" id="room-coords-status" aria-describedby="err-location">
          <?= ($values['latitude'] !== '' && $values['longitude'] !== '')
              ? 'Pin set at ' . h($values['latitude']) . ', ' . h($values['longitude']) . '.'
              : 'Click anywhere on the map to place the pin.' ?>
        </p>
        <p class="field-error" id="err-location" role="alert" hidden></p>
      </div>
      <div class="post-step-actions">
        <button type="button" class="btn btn-soft" data-step-back>Back</button>
        <button type="button" class="btn btn-primary" data-step-next>Next</button>
      </div>
    </section>

    <!-- Step 3: Features -->
    <section class="post-step" data-step="3" aria-labelledby="postStep3Title">
      <h2 id="postStep3Title">Features</h2>
      <fieldset class="field amenity-field">
        <legend>Amenities</legend>
        <div class="amenity-options">
          <?php foreach ($allAmenities as $amenity): ?>
            <label class="amenity-pill">
              <input type="checkbox" name="amenities[]" value="<?= (int)$amenity['id'] ?>"
                <?= in_array((int)$amenity['id'], $selectedAmenities, true) ? 'checked' : '' ?>>
              <?= icon((string)$amenity['icon']) ?>
              <span><?= h((string)$amenity['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <div class="field">
        <label for="room-other-amenities">Other amenities (optional)</label>
        <input type="text" id="room-other-amenities" name="other_amenities" maxlength="255" value="<?= h($otherAmenities) ?>" aria-describedby="err-other-amenities">
        <p class="field-error" id="err-other-amenities" role="alert" hidden></p>
      </div>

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
              <p class="field-error nearby-error" role="alert" hidden></p>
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
            <p class="field-error nearby-error" role="alert" hidden></p>
          </div>
        </template>
        <button type="button" class="btn btn-soft" data-nearby-add>Add nearby place</button>
      </fieldset>
      <div class="post-step-actions">
        <button type="button" class="btn btn-soft" data-step-back>Back</button>
        <button type="button" class="btn btn-primary" data-step-next>Next</button>
      </div>
    </section>

    <!-- Step 4: Photos & review -->
    <section class="post-step" data-step="4" aria-labelledby="postStep4Title">
      <h2 id="postStep4Title">Photos &amp; review</h2>

      <?php if ($isEdit && $editPhotos): ?>
        <section class="photo-block" aria-labelledby="currentPhotosTitle">
          <h3 class="photo-block-title" id="currentPhotosTitle">Current photos (<?= count($editPhotos) ?>)</h3>
          <p class="field-hint">The first photo is the cover. Choose an area for each photo.</p>
          <div class="listing-photo-grid">
            <?php foreach ($editPhotos as $photoIndex => $photo): ?>
              <div class="listing-photo">
                <div class="listing-photo-media">
                  <img src="<?= h('/' . ltrim((string)$photo['file_path'], '/')) ?>" alt="Room photo" loading="lazy">
                  <?php if ($photoIndex === 0): ?><span class="photo-cover-badge">Cover</span><?php endif; ?>
                </div>
                <label class="photo-area-field" for="existing-area-<?= (int)$photo['id'] ?>">Area
                  <select id="existing-area-<?= (int)$photo['id'] ?>" name="existing_area[<?= (int)$photo['id'] ?>]">
                    <?php foreach (photo_areas() as $areaValue => $areaLabel): ?>
                      <option value="<?= h($areaValue) ?>"<?= normalize_photo_area($photo['area'] ?? 'other') === $areaValue ? ' selected' : '' ?>><?= h($areaLabel) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label class="photo-remove-toggle">
                  <input type="checkbox" name="remove_photos[]" value="<?= (int)$photo['id'] ?>" data-existing-photo-remove>
                  <span class="photo-remove-button"><?= icon('decline') ?><span class="photo-remove-text">Remove</span><span class="photo-remove-undo">Will be removed - tap to undo</span></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <div class="field photo-block">
        <label for="room-photos"><?= $isEdit ? 'Add photos' : 'Photos' ?> (JPG or PNG, up to 10 total, 2 MB each)</label>
        <label class="photo-upload" for="room-photos">
          <?= icon('plus') ?>
          <span><strong>Choose photos</strong><br>or drop them here — first photo is the cover</span>
        </label>
        <input type="file" id="room-photos" class="photo-upload-input" name="photos[]" accept="image/jpeg,image/png" multiple aria-describedby="err-photos photo-count">
        <div class="listing-photo-grid" data-photo-previews></div>
        <template id="photo-remove-icon-template"><?= icon('decline') ?></template>
        <template id="photo-add-icon-template"><?= icon('plus') ?></template>
        <p class="field-hint" id="photo-count" data-photo-count></p>
        <p class="field-error" id="err-photos" role="alert" hidden></p>
      </div>

      <div class="post-review">
        <h3>Review your listing</h3>
        <dl class="post-review-summary" data-review-summary>
          <div><dt>Title</dt><dd data-review="title"><?= h($values['title'] !== '' ? $values['title'] : '—') ?></dd></div>
          <div><dt>Whole-room price</dt><dd data-review="price"><?= $values['price_per_month'] !== '' ? '₱' . h(number_format((float)$values['price_per_month'], 2)) . ' / month' : '—' ?></dd></div>
          <div><dt>Per bed</dt><dd data-review="per-bed" data-price-per-bed></dd></div>
          <div><dt>Beds</dt><dd data-review="capacity"><?= h((string)$values['capacity'] !== '' ? (string)$values['capacity'] : '—') ?></dd></div>
          <div><dt>Address</dt><dd data-review="address"><?= h($values['address'] !== '' ? $values['address'] : '—') ?></dd></div>
          <div><dt>Amenities</dt><dd data-review="amenities"></dd></div>
          <div><dt>Nearby places</dt><dd data-review="nearby"></dd></div>
          <div><dt>Photos</dt><dd data-review="photos"></dd></div>
        </dl>
      </div>

      <div class="post-step-actions">
        <button type="button" class="btn btn-soft" data-step-back>Back</button>
        <button type="submit" class="btn btn-primary post-submit">Submit for review</button>
      </div>
    </section>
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

<script>
(function () {
  'use strict';
  var form = document.getElementById('postRoomForm');
  if (!form) return;

  form.classList.add('is-enhanced'); // without JS every step stays visible
  form.noValidate = true; // JS validates per step; server checks run again on POST

  var sections = Array.prototype.slice.call(form.querySelectorAll('[data-step]'));
  var dots = Array.prototype.slice.call(form.querySelectorAll('[data-step-dot]'));
  var countEl = form.querySelector('[data-step-count]');
  var liveEl = form.querySelector('[data-step-live]');
  var stepNames = ['', 'Basics', 'Location', 'Features', 'Photos & review'];
  var current = 1;

  var titleInput = document.getElementById('room-title');
  var descInput = document.getElementById('room-description');
  var priceInput = document.getElementById('room-price');
  var capacityInput = document.getElementById('room-capacity');
  var addressInput = document.getElementById('room-address');
  var latInput = document.getElementById('room-lat');
  var lngInput = document.getElementById('room-lng');
  var otherInput = document.getElementById('room-other-amenities');
  var photoInput = document.getElementById('room-photos');
  var previewsEl = form.querySelector('[data-photo-previews]');
  var photoCountEl = form.querySelector('[data-photo-count]');

  function fmtPeso(n) {
    var rounded = Math.round(n * 100) / 100;
    var text = rounded.toFixed(Math.abs(rounded - Math.round(rounded)) < 0.005 ? 0 : 2)
      .replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return '₱' + text;
  }
  function perBedText() {
    var price = parseFloat(priceInput.value);
    var beds = parseInt(capacityInput.value, 10);
    if (!price || price < 1 || !beds || beds < 1) return '';
    return fmtPeso(price / beds);
  }
  function updatePricePerBed() {
    var text = perBedText();
    form.querySelectorAll('[data-price-per-bed]').forEach(function (el) {
      el.textContent = text ? '= ' + text + ' per bed' : '';
    });
  }
  function setError(id, message) {
    var el = document.getElementById(id);
    var input = el && id === 'err-photos' ? photoInput
      : form.querySelector('[aria-describedby~="' + id + '"]');
    if (el) {
      el.textContent = message || '';
      el.hidden = !message;
    }
    if (input) {
      if (message) input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
    }
    return !message;
  }
  function keptPhotoCount() {
    var kept = 0;
    form.querySelectorAll('[data-existing-photo-remove]').forEach(function (box) {
      if (!box.checked) kept++;
    });
    return kept;
  }
  // Address check reads the field's CURRENT value (autofill, paste, blur all
  // count) and only complains when it is really empty or too long.
  function addressIsValid() {
    var value = addressInput.value.trim();
    return value !== '' && value.length <= 255;
  }
  function updateAddressError() {
    setError('err-address', addressIsValid()
      ? '' : 'Address is required and must be 255 characters or fewer.');
  }
  function validateStep(step) {
    var ok = true;
    if (step === 1) {
      ok = setError('err-title', !titleInput.value.trim()
        ? 'Title is required and must be 150 characters or fewer.' : '') && ok;
      ok = setError('err-description', !descInput.value.trim()
        ? 'Description is required and must be 2000 characters or fewer.' : '') && ok;
      var price = parseFloat(priceInput.value);
      ok = setError('err-price', !(price >= 1 && price <= 99999999.99)
        ? 'Enter a valid monthly price of at least 1.' : '') && ok;
      var cap = parseInt(capacityInput.value, 10);
      ok = setError('err-capacity', !(cap >= 1 && cap <= 10 && String(cap) === capacityInput.value.trim())
        ? 'Capacity must be between 1 and 10.' : '') && ok;
    } else if (step === 2) {
      updateAddressError();
      ok = addressIsValid() && ok;
      ok = setError('err-location', !(latInput.value.trim() && lngInput.value.trim())
        ? 'Click the map to set the room location.' : '') && ok;
    } else if (step === 3) {
      ok = setError('err-other-amenities', otherInput.value.length > 255
        ? 'Other amenities must be 255 characters or fewer.' : '') && ok;
      form.querySelectorAll('[data-nearby-row]').forEach(function (row) {
        var name = row.querySelector('[name="nearby_name[]"]');
        var minutes = row.querySelector('[name="nearby_minutes[]"]');
        var errEl = row.querySelector('.nearby-error');
        var message = '';
        if (name && minutes && (name.value.trim() !== '' || minutes.value.trim() !== '')) {
          if (name.value.trim() === '' || name.value.length > 80) {
            message = 'Each nearby place needs a name of 80 characters or fewer.';
          } else {
            var mins = parseInt(minutes.value, 10);
            if (!(mins >= 1 && mins <= 120 && String(mins) === minutes.value.trim())) {
              message = 'Walking minutes must be a number from 1 to 120.';
            }
          }
        }
        if (errEl) {
          errEl.textContent = message;
          errEl.hidden = !message;
        }
        if (message) ok = false;
      });
    } else if (step === 4) {
      var files = pendingFiles;
      var total = keptPhotoCount() + files.length;
      var msg = '';
      if (total > 10) {
        msg = 'A listing can have at most 10 photos.';
      } else {
        for (var i = 0; i < files.length; i++) {
          if (files[i].type !== 'image/jpeg' && files[i].type !== 'image/png') {
            msg = 'Only JPG and PNG photos are allowed.';
            break;
          }
          if (files[i].size <= 0 || files[i].size > 2 * 1024 * 1024) {
            msg = 'Each photo must be under 2 MB.';
            break;
          }
        }
      }
      ok = setError('err-photos', msg) && ok;
    }
    return ok;
  }
  function showStep(step, focus) {
    current = Math.max(1, Math.min(4, step));
    sections.forEach(function (section) {
      section.classList.toggle('is-current', parseInt(section.dataset.step, 10) === current);
    });
    dots.forEach(function (dot) {
      var n = parseInt(dot.dataset.stepDot, 10);
      dot.classList.toggle('is-active', n === current);
      dot.classList.toggle('is-done', n < current);
    });
    if (countEl) countEl.textContent = 'Step ' + current + ' of 4';
    if (liveEl) liveEl.textContent = 'Step ' + current + ' of 4: ' + stepNames[current];
    if (current === 2) {
      window.__postRoomWantedMap = true;
      if (typeof window.postRoomInitMap === 'function') window.postRoomInitMap();
    }
    if (current === 4) updateReview();
    if (focus !== false) {
      var first = sections[current - 1].querySelector('input:not([type="hidden"]), select, textarea');
      if (first) first.focus();
    }
  }
  function updateReview() {
    var put = function (key, text) {
      var el = form.querySelector('[data-review="' + key + '"]');
      if (el) el.textContent = text || '—';
    };
    put('title', titleInput.value.trim());
    var price = parseFloat(priceInput.value);
    put('price', price >= 1 ? fmtPeso(price) + ' / month' : '');
    put('capacity', capacityInput.value.trim());
    var perBed = perBedText();
    put('per-bed', perBed ? perBed + ' / bed' : '');
    put('address', addressInput.value.trim());
    var labels = [];
    form.querySelectorAll('[name="amenities[]"]:checked').forEach(function (box) {
      var label = box.closest('label');
      var span = label ? label.querySelector('span') : null;
      labels.push(span ? span.textContent.trim() : '');
    });
    put('amenities', labels.filter(Boolean).join(', '));
    var nearbyNames = [];
    form.querySelectorAll('[name="nearby_name[]"]').forEach(function (input) {
      if (input.value.trim() !== '') nearbyNames.push(input.value.trim());
    });
    put('nearby', nearbyNames.join(', '));
    updatePhotoCount();
  }
  function updatePhotoCount() {
    if (!photoCountEl) return;
    var total = keptPhotoCount() + pendingFiles.length;
    photoCountEl.textContent = total + ' of 10 photos (first photo is the cover)';
  }
  var pendingFiles = []; // chosen new files, appended (never replaced)
  var pendingAreas = []; // area[] value per pending file, same order
  var photoAreaOptions = [];
  try { photoAreaOptions = JSON.parse(form.dataset.photoAreas || '{}'); } catch (err) { photoAreaOptions = {}; }
  var existingPhotoCards = form.querySelectorAll('[data-existing-photo-remove]').length;
  var dropZone = form.querySelector('.photo-upload');

  // Rebuild the input's FileList from the pending array, so the single form
  // submission carries every file in the order shown.
  function rebuildPhotoInput() {
    if (!photoInput || typeof DataTransfer !== 'function') return;
    var transfer = new DataTransfer();
    pendingFiles.forEach(function (file) { transfer.items.add(file); });
    photoInput.files = transfer.files;
  }
  function addFiles(fileList) {
    if (!fileList || !fileList.length) return;
    var rejected = [];
    Array.prototype.slice.call(fileList).forEach(function (file) {
      var duplicate = pendingFiles.some(function (kept) {
        return kept.name === file.name && kept.size === file.size && kept.lastModified === file.lastModified;
      });
      if (duplicate) return; // already chosen
      if (file.type !== 'image/jpeg' && file.type !== 'image/png') {
        rejected.push(file.name + ' was skipped: only JPG and PNG photos are allowed.');
        return;
      }
      if (file.size <= 0 || file.size > 2 * 1024 * 1024) {
        rejected.push(file.name + ' was skipped: each photo must be under 2 MB.');
        return;
      }
      var allowed = 10 - (keptPhotoCount() + pendingFiles.length);
      if (allowed <= 0) {
        rejected.push(file.name + ' was skipped: you can add 0 more photos (10 maximum).');
        return;
      }
      pendingFiles.push(file);
      pendingAreas.push('other');
    });
    rebuildPhotoInput();
    renderPreviews();
    updateReview();
    setError('err-photos', rejected.join(' '));
  }
  function renderPreviews() {
    if (!previewsEl) return;
    previewsEl.innerHTML = '';
    var hasCards = existingPhotoCards > 0 || pendingFiles.length > 0;
    var total = keptPhotoCount() + pendingFiles.length;
    previewsEl.hidden = !hasCards;
    if (dropZone) dropZone.hidden = hasCards;

    pendingFiles.forEach(function (file, index) {
      var figure = document.createElement('figure');
      figure.className = 'listing-photo photo-preview';
      var media = document.createElement('div');
      media.className = 'listing-photo-media';
      var img = document.createElement('img');
      img.src = URL.createObjectURL(file);
      img.alt = '';
      img.loading = 'lazy';
      media.appendChild(img);
      figure.appendChild(media);
      var areaField = document.createElement('label');
      areaField.className = 'photo-area-field';
      areaField.textContent = 'Area';
      var areaSelect = document.createElement('select');
      areaSelect.name = 'area[]';
      Object.keys(photoAreaOptions).forEach(function (areaValue) {
        var option = document.createElement('option');
        option.value = areaValue;
        option.textContent = photoAreaOptions[areaValue];
        areaSelect.appendChild(option);
      });
      areaSelect.value = pendingAreas[index] || 'other';
      areaSelect.addEventListener('change', function () {
        pendingAreas[index] = areaSelect.value;
      });
      areaField.appendChild(areaSelect);
      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'photo-remove-button';
      var iconTemplate = document.getElementById('photo-remove-icon-template');
      if (iconTemplate && iconTemplate.content) {
        remove.appendChild(iconTemplate.content.cloneNode(true));
      }
      var removeText = document.createElement('span');
      removeText.textContent = 'Remove';
      remove.appendChild(removeText);
      remove.setAttribute('aria-label', 'Remove photo ' + file.name);
      remove.addEventListener('click', function () {
        pendingFiles.splice(index, 1);
        pendingAreas.splice(index, 1);
        rebuildPhotoInput();
        renderPreviews();
        updateReview();
      });
      figure.appendChild(areaField);
      figure.appendChild(remove);
      previewsEl.appendChild(figure);
    });

    // Dashed "+ Add photo" card after the previews, until 10 photos.
    if (hasCards && total < 10) {
      var addCard = document.createElement('label');
      addCard.className = 'listing-photo photo-add-card';
      addCard.setAttribute('for', 'room-photos');
      var addIcon = document.getElementById('photo-add-icon-template');
      if (addIcon && addIcon.content) {
        addCard.appendChild(addIcon.content.cloneNode(true));
      }
      var addText = document.createElement('span');
      addText.textContent = 'Add photo';
      addCard.appendChild(addText);
      previewsEl.appendChild(addCard);
    }
    updatePhotoCount();
  }

  form.querySelectorAll('[data-step-next]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (validateStep(current)) showStep(current + 1);
    });
  });
  form.querySelectorAll('[data-step-back]').forEach(function (button) {
    button.addEventListener('click', function () { showStep(current - 1); });
  });
  form.addEventListener('submit', function (event) {
    for (var s = 1; s <= 4; s++) {
      if (!validateStep(s)) {
        event.preventDefault();
        showStep(s);
        return;
      }
    }
  });
  [priceInput, capacityInput].forEach(function (input) {
    input.addEventListener('input', function () { updatePricePerBed(); updateReview(); });
  });
  [titleInput, descInput, otherInput].forEach(function (input) {
    input.addEventListener('input', updateReview);
  });
  ['input', 'change', 'blur'].forEach(function (eventName) {
    addressInput.addEventListener(eventName, function () {
      updateAddressError();
      updateReview();
      if (eventName === 'blur' || eventName === 'change') autoLookupAddress();
    });
  });
  updateAddressError(); // once on load, so autofilled values count
  form.addEventListener('change', function (event) {
    if (event.target.name === 'amenities[]' || event.target.name === 'nearby_name[]') {
      updateReview();
    } else if (event.target.hasAttribute('data-existing-photo-remove')) {
      renderPreviews(); // refresh the "N of 10" counter and the Add photo card
      updateReview();
    }
  });
  if (photoInput) {
    photoInput.addEventListener('change', function () {
      setError('err-photos', '');
      addFiles(photoInput.files); // append; never replaces earlier choices
    });
    if (dropZone) {
      ['dragenter', 'dragover'].forEach(function (name) {
        dropZone.addEventListener(name, function (event) {
          event.preventDefault();
          dropZone.classList.add('is-dragging');
        });
      });
      ['dragleave', 'drop'].forEach(function (name) {
        dropZone.addEventListener(name, function (event) {
          event.preventDefault();
          dropZone.classList.remove('is-dragging');
        });
      });
      dropZone.addEventListener('drop', function (event) {
        if (event.dataTransfer && event.dataTransfer.files.length) {
          addFiles(event.dataTransfer.files);
        }
      });
    }
    // Dropping onto the photo grid adds to the same list.
    form.querySelectorAll('.listing-photo-grid').forEach(function (grid) {
      grid.addEventListener('dragover', function (event) { event.preventDefault(); });
      grid.addEventListener('drop', function (event) {
        event.preventDefault();
        if (event.dataTransfer && event.dataTransfer.files.length) {
          addFiles(event.dataTransfer.files);
        }
      });
    });
    renderPreviews(); // initial state: big drop zone or cards + "Add photo"
  }

  // ── Find the address on the map (Nominatim, one request per action) ──
  var findAddressBtn = document.getElementById('find-address-btn');
  var addressStatusEl = document.getElementById('address-find-status');
  var userPlacedPin = latInput.value.trim() !== '' && lngInput.value.trim() !== '';
  var autoLookupDone = false;
  var lookupToken = 0;

  // The map script calls this after a click or drag, so the automatic
  // address lookup never fights an owner-placed pin (the button still works).
  window.postRoomPinPlaced = function () { userPlacedPin = true; };
  function setAddressStatus(message) {
    if (addressStatusEl) addressStatusEl.textContent = message;
  }
  // Simpler queries to retry with: street prefixes/house numbers removed,
  // then only the last 2-3 comma-separated parts.
  function simplifiedQueries(address) {
    var parts = address.split(',').map(function (part) { return part.trim(); })
      .filter(function (part) { return part !== ''; });
    var cleaned = parts.map(function (part) {
      return part
        .replace(/^(blk\.?|block|lot|unit|bldg\.?|building|purok|phase|house|hs\.?)\s*[#\w-]*/i, '')
        .replace(/\b(blk\.?|lot|unit)\s*[#\w-]*/gi, '')
        .replace(/^#?\d+[a-z]?\s+/i, '')
        .trim();
    }).filter(function (part) { return part !== ''; });
    var queries = [];
    var lessSpecific = cleaned.length < parts.length
      || cleaned.join(', ') !== parts.join(', ');
    if (lessSpecific) queries.push(cleaned.join(', '));
    if (parts.length > 3) queries.push(parts.slice(-3).join(', '));
    if (parts.length > 2) queries.push(parts.slice(-2).join(', '));
    // De-duplicate and skip the original address.
    var original = address.trim().toLowerCase();
    return queries.filter(function (query, index) {
      return query.trim() !== '' && query.toLowerCase() !== original
        && queries.indexOf(query) === index;
    });
  }
  function searchNominatim(query) {
    var url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=ph&q='
      + encodeURIComponent(query);
    return fetch(url, { headers: { Accept: 'application/json' } })
      .then(function (response) {
        if (!response.ok) throw new Error('lookup failed');
        return response.json();
      })
      .then(function (data) {
        return Array.isArray(data) && data.length ? data[0] : null;
      });
  }
  function lookupAddress() {
    var address = addressInput.value.trim();
    if (!address || typeof window.postRoomInitMap !== 'function') return;
    // The map must exist to move a marker on it; step 2 is visible here.
    window.postRoomInitMap();
    var token = ++lookupToken;
    if (findAddressBtn) findAddressBtn.disabled = true;
    setAddressStatus('Searching for your address…');

    var queries = [address].concat(simplifiedQueries(address));
    var index = 0;
    function attempt() {
      if (index >= queries.length) return null;
      var query = queries[index];
      return searchNominatim(query).then(function (result) {
        if (result) return { result: result, index: index };
        index++;
        return attempt();
      });
    }

    attempt()
      .then(function (found) {
        if (token !== lookupToken) return;
        if (!found) {
          setAddressStatus('We could not find that address. Click the map or drag the pin to the right spot.');
          return;
        }
        var lat = parseFloat(found.result.lat);
        var lng = parseFloat(found.result.lon);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
          setAddressStatus('We could not find that address. Click the map or drag the pin to the right spot.');
          return;
        }
        if (window.postRoomSetPin) {
          // Simplified query matched → zoom 15, exact query → zoom 17.
          window.postRoomSetPin({ lat: lat, lng: lng }, found.index === 0 ? 17 : 15);
        }
        setAddressStatus('Pin placed near your address. Drag it to the exact spot.');
      })
      .catch(function () {
        if (token === lookupToken) {
          setAddressStatus('We could not find that address. Click the map or drag the pin to the right spot.');
        }
      })
      .then(function () {
        if (findAddressBtn) findAddressBtn.disabled = false;
      });
  }
  function autoLookupAddress() {
    // Once per visit, and only if the owner has not placed the pin themselves.
    if (autoLookupDone || userPlacedPin) return;
    if (!addressIsValid()) return;
    autoLookupDone = true;
    lookupAddress();
  }
  if (findAddressBtn) {
    findAddressBtn.addEventListener('click', function () {
      autoLookupDone = true;
      lookupAddress(); // the button always overrides
    });
  }

  updatePricePerBed();
  updateReview();
  var initial = parseInt(form.dataset.defaultStep, 10) || 1;
  showStep(initial, false);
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

  var map = null;
  var marker = null;
  function setPin(latlng, zoom) {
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
        if (window.postRoomPinPlaced) window.postRoomPinPlaced();
        setPin(marker.getLatLng());
      });
    } else {
      marker.setLatLng(latlng);
    }
    if (map) {
      map.setView([latlng.lat, latlng.lng], zoom || map.getZoom() || 15);
    }
  }

  // Created the first time step 2 is shown (a hidden container would size
  // the map to 0); invalidateSize() once visible so it never renders gray.
  function initPostRoomMap() {
    if (typeof L === 'undefined') return;
    if (!map) {
      map = L.map(mapEl).setView(
        hasPin ? [initialLat, initialLng] : [defaultLat, defaultLng],
        hasPin ? 15 : defaultZoom
      );
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
      }).addTo(map);
      if (hasPin) {
        setPin({ lat: initialLat, lng: initialLng });
      }
      map.on('click', function (event) {
        if (window.postRoomPinPlaced) window.postRoomPinPlaced();
        setPin(event.latlng);
      });
    }
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(function () { map.invalidateSize(); });
    } else {
      setTimeout(function () { map.invalidateSize(); }, 0);
    }
  }

  window.postRoomInitMap = initPostRoomMap;
  // Entry point for the address lookup (steps script): move the pin + zoom.
  window.postRoomSetPin = function (latlng, zoom) {
    initPostRoomMap();
    setPin(latlng, zoom);
  };
  // The steps script runs first and may already be on step 2 (server error).
  if (window.__postRoomWantedMap) initPostRoomMap();
})();
</script>

  </div><!-- /.account-wrap -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
