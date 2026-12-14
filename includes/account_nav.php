<?php
// Shared account navigation (profile, bookings, listings, create/edit room).
// Real links with icon + text; the current page gets aria-current="page".
// $isEdit (post-room.php edit mode) counts as My listings.
$accountNavScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
if ($accountNavScript === 'edit-room.php' || !empty($isEdit)) {
    $accountNavCurrent = 'my-listings.php';
} elseif ($accountNavScript === 'owner-bookings.php') {
    $accountNavCurrent = 'my-listings.php';
} else {
    $accountNavCurrent = $accountNavScript;
}
$accountNavItems = [
    ['profile.php', 'Profile & settings', 'users'],
    ['my-reservations.php', 'My bookings', 'calendar'],
    ['my-listings.php', 'My listings', 'list'],
    ['post-room.php', 'Create a room', 'plus'],
];
?>
<nav class="account-nav" aria-label="Account">
  <?php foreach ($accountNavItems as [$accountNavHref, $accountNavLabel, $accountNavIcon]): ?>
    <?php $accountNavIsCurrent = $accountNavCurrent === $accountNavHref; ?>
    <a class="account-nav-link<?= $accountNavIsCurrent ? ' is-current' : '' ?>"
       href="/<?= h($accountNavHref) ?>"<?= $accountNavIsCurrent ? ' aria-current="page"' : '' ?>><?= icon($accountNavIcon) ?><span><?= h($accountNavLabel) ?></span></a>
  <?php endforeach; ?>
</nav>
