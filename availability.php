<?php
// Public, read-only availability endpoint for the room booking modal.
// Returns JSON only: { "beds_free": N } (plus a generic error on failure).

require_once __DIR__ . '/includes/security.php';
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

$checkInRaw = is_string($_GET['check_in'] ?? null) ? trim($_GET['check_in']) : '';
$checkOutRaw = is_string($_GET['check_out'] ?? null) ? trim($_GET['check_out']) : '';
$checkIn = availability_date($checkInRaw);
$checkOut = availability_date($checkOutRaw);
$today = new DateTimeImmutable('today');

if (!$checkIn || !$checkOut) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Valid check-in and check-out dates are required.']);
}
if ($checkIn < $today) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Check-in cannot be in the past.']);
}
if ($checkOut <= $checkIn) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Check-out must be after check-in.']);
}
if ((int)$checkIn->diff($checkOut)->days > 365) {
    availability_json(400, ['beds_free' => 0, 'error' => 'Stays are limited to 365 nights.']);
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

    $busyStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(beds), 0) FROM reservations
         WHERE room_id = ? AND status = 'approved'
           AND check_in < ? AND check_out > ?"
    );
    $busyStmt->execute([$roomId, $checkOutRaw, $checkInRaw]);
    $taken = (int)$busyStmt->fetchColumn();

    availability_json(200, ['beds_free' => max(0, (int)$capacity - $taken)]);
} catch (Throwable $e) {
    error_log('availability query failed: ' . $e->getMessage());
    availability_json(503, ['beds_free' => 0, 'error' => 'Availability is temporarily unavailable.']);
}
