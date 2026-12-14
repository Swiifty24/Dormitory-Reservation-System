<?php
// Public, read-only availability endpoint for the room booking modal.
// Returns JSON only: { "beds_free": N } (plus a generic error on failure).

require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/availability.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function availability_json(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function availability_date(string $value): ?DateTimeImmutable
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

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    availability_json(405, ['beds_free' => 0, 'error' => 'Method not allowed.']);
}

$roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($roomId === false || $roomId === null) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Invalid room.']);
}
$roomId = (int)$roomId;

// Open-ended stays: only a move-in date. Any client-supplied check_out is
// ignored; check_in is still accepted as an alias for the move-in date.
$moveInRaw = is_string($_GET['move_in'] ?? null) ? trim($_GET['move_in']) : '';
if ($moveInRaw === '' && is_string($_GET['check_in'] ?? null)) {
    $moveInRaw = trim($_GET['check_in']);
}
$moveIn = availability_date($moveInRaw);
$today = new DateTimeImmutable('today');

if (!$moveIn) {
    availability_json(400, ['beds_free' => 0, 'error' => 'A valid move-in date is required.']);
}
if ($moveIn < $today) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Move-in date cannot be in the past.']);
}
if ($moveIn > $today->modify('+12 months')) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Move-in date can be at most 12 months ahead.']);
}

$pdo = null;
try {
    require __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log('availability database error: ' . get_class($e) . ': ' . $e->getMessage());
}
if (!$pdo) {
    availability_json(503, ['beds_free' => 0, 'error' => 'Availability is temporarily unavailable.']);
}

try {
    $roomStmt = $pdo->prepare("SELECT capacity FROM rooms WHERE id = ? AND listing_status = 'approved'");
    $roomStmt->execute([$roomId]);
    $capacity = $roomStmt->fetchColumn();
    if ($capacity === false) {
        availability_json(404, ['beds_free' => 0, 'error' => 'Room is not available.']);
    }

    $free = reservation_beds_free_from($pdo, $roomId, (int)$capacity, $moveInRaw);

    availability_json(200, ['beds_free' => $free]);
} catch (Throwable $e) {
    error_log('availability query failed: ' . $e->getMessage());
    availability_json(503, ['beds_free' => 0, 'error' => 'Availability is temporarily unavailable.']);
}
