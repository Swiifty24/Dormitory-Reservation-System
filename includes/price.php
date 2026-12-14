<?php
// ─────────────────────────────────────────────────────────────
// Shared room price helpers (rooms.php + room.php).
// Keep the per-bed rule in one place so both pages agree.
// ─────────────────────────────────────────────────────────────

/**
 * Per-bed monthly price for a room.
 * Explicit per-bed columns win; otherwise the whole-room price is
 * divided by the bed capacity (the rule room.php always used).
 */
function room_price_per_bed(array $room, ?int $capacity = null): ?float
{
    foreach (['price_per_bed_month', 'price_per_bed'] as $column) {
        if (isset($room[$column]) && is_numeric($room[$column]) && (float)$room[$column] > 0) {
            return (float)$room[$column];
        }
    }

    $beds = $capacity ?? (int)($room['capacity'] ?? 0);
    $beds = max(1, $beds);
    $whole = isset($room['price_per_month']) && is_numeric($room['price_per_month'])
        ? (float)$room['price_per_month']
        : 0.0;

    return $whole > 0 ? $whole / $beds : null;
}

/** "₱750", "₱3,000.50" or "Price not set" when the price is missing or zero. */
function format_room_price(?float $amount): string
{
    if ($amount === null || $amount <= 0) {
        return 'Price not set';
    }
    $decimals = abs($amount - round($amount)) < 0.005 ? 0 : 2;
    return '₱' . number_format($amount, $decimals);
}
