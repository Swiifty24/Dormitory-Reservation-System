<?php
// Shared photo-area whitelist for room photos (post-room.php, room.php).
// Anything outside this list is stored as 'other'.

function photo_areas(): array
{
    return [
        'bedroom'  => 'Bedroom',
        'bathroom' => 'Bathroom',
        'kitchen'  => 'Kitchen',
        'living'   => 'Living room',
        'exterior' => 'Outside',
        'other'    => 'Other',
    ];
}

/** Whitelist a posted area value; unknown or missing values become 'other'. */
function normalize_photo_area($value): string
{
    $value = is_string($value) ? strtolower(trim($value)) : '';
    return array_key_exists($value, photo_areas()) ? $value : 'other';
}

/** Human label for a stored area value. */
function photo_area_label(?string $area): string
{
    $areas = photo_areas();
    return $areas[normalize_photo_area($area)];
}
