<?php
// ─────────────────────────────────────────────────────────────
// Shared open-ended availability for reservations.
//
// Bookings have a move-in date (reservations.check_in) and no end date:
// check_out IS NULL means the stay is open-ended. A new booking starting
// on date S conflicts with every active booking (approved/checked_in)
// whose check_out IS NULL or check_out > S, so free beds are the room
// capacity minus the beds on those bookings.
//
// IMPORTANT: in SQL, NULL > date is never true, so every overlap query
// must use COALESCE(check_out, '9999-12-31') instead of check_out alone.
// ─────────────────────────────────────────────────────────────

/**
 * Beds held by active bookings for a room from a given start date.
 * $statuses is whitelisted internally; only pass known statuses.
 */
function reservation_beds_taken_from(PDO $pdo, int $roomId, string $fromDateYmd, array $statuses = ['approved', 'checked_in']): int
{
    $allowed = ['pending', 'approved', 'declined', 'cancelled', 'checked_in', 'completed'];
    $statuses = array_values(array_intersect($statuses, $allowed));
    if ($statuses === []) {
        return 0;
    }
    $in = implode(',', array_map(static fn(string $s): string => $pdo->quote($s), $statuses));
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(beds), 0) FROM reservations
         WHERE room_id = ?
           AND status IN ($in)
           AND COALESCE(check_out, '9999-12-31') > ?"
    );
    $stmt->execute([$roomId, $fromDateYmd]);
    return (int)$stmt->fetchColumn();
}

/** Free beds for a move-in on $fromDateYmd (never below zero). */
function reservation_beds_free_from(PDO $pdo, int $roomId, int $capacity, string $fromDateYmd): int
{
    return max(0, $capacity - reservation_beds_taken_from($pdo, $roomId, $fromDateYmd));
}

/** True when the user already holds a booking for this room that runs into $fromDateYmd. */
function user_has_booking_from(PDO $pdo, int $userId, int $roomId, string $fromDateYmd): bool
{
    $stmt = $pdo->prepare(
        "SELECT id FROM reservations
         WHERE user_id = ? AND room_id = ?
           AND status IN ('pending', 'approved', 'checked_in')
           AND COALESCE(check_out, '9999-12-31') > ?
         LIMIT 1"
    );
    $stmt->execute([$userId, $roomId, $fromDateYmd]);
    return $stmt->fetch() !== false;
}

/** "Dec 14, 2026" for a Y-m-d date; empty string for null/blank/invalid input. */
function format_stay_date(?string $date): string
{
    if ($date === null || trim($date) === '') {
        return '';
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($date));
    if (!$parsed || $parsed->format('Y-m-d') !== trim($date)) {
        return '';
    }
    return $parsed->format('M j, Y');
}
