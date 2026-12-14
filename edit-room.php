<?php
// edit-room.php — owner-only edit screen for one listing.
// The shared listing form lives in post-room.php; this file checks ownership
// first (404 for everyone else) and then loads that form in edit mode.

require_once __DIR__ . '/includes/auth.php';
require_login();

/** 404 page for missing listings or listings owned by someone else. */
function edit_room_not_found(): void
{
    http_response_code(404);
    $pageTitle = 'Listing not found';
    $pageSubtitle = '';
    $activeNav = 'rooms';
    $hidePageTitleBand = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="account-wrap">
      <div class="card">
        <h1>Listing not found</h1>
        <p>This listing does not exist or does not belong to you.</p>
        <a class="btn btn-soft" href="/my-listings.php">Back to my listings</a>
      </div>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$userId = (int)current_user()['id'];

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    edit_room_not_found();
}
$id = (int)$id;

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('edit-room database error: ' . get_class($e) . ': ' . $e->getMessage());
}

$owned = false;
if ($pdo) {
    try {
        $stmt = $pdo->prepare('SELECT id FROM rooms WHERE id = ? AND owner_id = ?');
        $stmt->execute([$id, $userId]);
        $owned = (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('edit-room owner check failed: ' . $e->getMessage());
    }
}
if (!$owned) {
    edit_room_not_found();
}

// post-room.php reads ?edit=ID and renders the full shared form.
$_GET['edit'] = $id;
require __DIR__ . '/post-room.php';
