<?php
// delete-room.php — POST-only owner action. Deletes a listing and its photos.
// Refuses while the room still has approved bookings that have not checked out.

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
require_login();

function delete_room_not_found(): void
{
    http_response_code(404);
    $pageTitle = 'Listing not found';
    $pageSubtitle = '';
    $activeNav = 'rooms';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="card">
      <h1>Listing not found</h1>
      <p>This listing does not exist or does not belong to you.</p>
      <a class="btn btn-soft" href="/my-listings.php">Back to my listings</a>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

function delete_room_flash(string $message, string $type = 'err'): void
{
    $_SESSION['listing_flash'] = ['type' => $type, 'message' => $message];
    header('Location: /my-listings.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: /my-listings.php');
    exit;
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    delete_room_flash('Invalid request security token. Please try again.');
}

$roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
if ($roomId === false || $roomId === null) {
    delete_room_flash('Invalid listing.');
}
$roomId = (int)$roomId;
$userId = (int)current_user()['id'];

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('delete-room database error: ' . get_class($e) . ': ' . $e->getMessage());
}
if (!$pdo) {
    delete_room_flash('Listings are temporarily unavailable. Please try again later.');
}

$photoFiles = [];
$roomTitle = '';
try {
    $pdo->beginTransaction();

    // The room lock keeps this in step with reserve.php's booking transaction.
    $lock = $pdo->prepare('SELECT id, title FROM rooms WHERE id = ? AND owner_id = ? FOR UPDATE');
    $lock->execute([$roomId, $userId]);
    $lockedRoom = $lock->fetch(PDO::FETCH_ASSOC);
    if (!$lockedRoom) {
        $pdo->rollBack();
        delete_room_not_found();
    }
    $roomTitle = trim((string)($lockedRoom['title'] ?? ''));

    $active = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations
         WHERE room_id = ? AND status = 'approved' AND COALESCE(check_out, '9999-12-31') >= CURDATE()"
    );
    $active->execute([$roomId]);
    if ((int)$active->fetchColumn() > 0) {
        $pdo->rollBack();
        delete_room_flash('This room still has approved bookings. Wait until the guests have moved out before deleting it.');
    }

    // Photo files are removed from disk only after the commit succeeds.
    $photos = $pdo->prepare('SELECT file_path FROM room_photos WHERE room_id = ?');
    $photos->execute([$roomId]);
    $photoFiles = $photos->fetchAll(PDO::FETCH_COLUMN);

    // Reservations do not cascade in the original schema, so clear them first.
    $pdo->prepare('DELETE FROM reservations WHERE room_id = ?')->execute([$roomId]);
    $pdo->prepare('DELETE FROM room_photos WHERE room_id = ?')->execute([$roomId]);
    $pdo->prepare('DELETE FROM room_amenities WHERE room_id = ?')->execute([$roomId]);
    $pdo->prepare('DELETE FROM nearby_places WHERE room_id = ?')->execute([$roomId]);
    $pdo->prepare('DELETE FROM rooms WHERE id = ? AND owner_id = ?')->execute([$roomId, $userId]);

    $pdo->commit();
    log_activity($pdo, $userId, 'user', 'room_deleted', 'room', $roomId, $roomTitle !== '' ? $roomTitle : null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('delete-room failed: ' . $e->getMessage());
    delete_room_flash('Could not delete the listing. Please try again.');
}

foreach ($photoFiles as $filePath) {
    // basename() keeps the unlink inside uploads/ even if the row is malformed.
    $path = __DIR__ . '/uploads/' . basename((string)$filePath);
    if (is_file($path)) {
        @unlink($path);
    }
}

delete_room_flash('Listing deleted.', 'ok');
