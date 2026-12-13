<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$activeNav = $activeNav ?? 'home';
$pageTitle = $pageTitle ?? 'Emvy Dorm';
$pageSubtitle = $pageSubtitle ?? '';
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/style.css">
</head>
<body data-page="<?= h($activeNav) ?>">

    <!--  NAVBAR  -->
    <nav class="navbar">
        <a href="/index.php" class="nav-brand">
            <span class="brand-accent">EMVY</span>
        </a>
        <ul class="nav-links" id="navLinks">
            <li><a href="/index.php"   class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>" data-i18n="nav.home">Home</a></li>
            <li><a href="/rooms.php"   class="nav-link <?= $activeNav === 'rooms' ? 'active' : '' ?>" data-i18n="nav.rooms">Rooms</a></li>
            <li><a href="/reserve.php" class="nav-link <?= $activeNav === 'reserve' ? 'active' : '' ?>" data-i18n="nav.reserve">Reserve</a></li>
            <li><a href="/contact.php" class="nav-link <?= $activeNav === 'contact' ? 'active' : '' ?>" data-i18n="nav.contact">Contact</a></li>
            <?php if (!$user): ?>
              <li><a href="/login.php" class="nav-link">Login</a></li>
            <?php endif; ?>
        </ul>

        <!-- Language Changer -->
        <div class="lang-switcher" id="langSwitcher">
            <button class="lang-btn" id="langBtn" aria-haspopup="true" aria-expanded="false">
                <svg class="lang-globe" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>
                </svg>
                <span class="lang-flag" id="langFlag">🇺🇸</span>
                <span class="lang-label" id="langLabel">EN</span>
                <svg class="lang-caret" viewBox="0 0 10 6" width="10" height="6" aria-hidden="true">
                    <path d="M0 0l5 6 5-6z" fill="currentColor"/>
                </svg>
            </button>
            <ul class="lang-dropdown" id="langDropdown" role="menu">
                <li role="menuitem"><button class="lang-option active" data-lang="en">🇺🇸 English</button></li>
                <li role="menuitem"><button class="lang-option" data-lang="tl">🇵🇭 Tagalog</button></li>
                <li role="menuitem"><button class="lang-option" data-lang="cbk">🇵🇭 Chavacano</button></li>
            </ul>
        </div>

        <?php if ($user): ?>
          <!-- Signed-in users get the account control in the old Book Now slot. -->
          <div class="nav-account nav-account-cta">
            <a href="/profile.php" class="account-avatar" aria-label="My profile" title="My profile">
              <?= icon('users') ?>
            </a>
            <details class="account-menu">
              <summary class="account-menu-toggle" aria-label="Account menu" title="Account menu"></summary>
              <ul class="account-dropdown">
                <li class="account-book">
                  <a href="/reserve.php" class="btn btn-primary" data-i18n="nav.bookNow">Book Now</a>
                </li>
                <li><a href="/profile.php"><?= icon('users') ?>My Profile</a></li>
                <li><a href="/profile.php#settings"><?= icon('overview') ?>Settings</a></li>
                <li><a href="/my-reservations.php"><?= icon('reservations') ?>My Reservations</a></li>
                <li><a href="/my-listings.php"><?= icon('rooms') ?>My Listings</a></li>
                <li class="account-create">
                  <a href="/post-room.php" class="create-room-btn"><?= icon('rooms') ?>Create a room</a>
                </li>
                <?php if ($user['role'] === 'admin'): ?>
                  <li><a href="/admin/overview.php"><?= icon('overview') ?>Admin</a></li>
                <?php endif; ?>
                <li>
                  <form method="post" action="/admin/logout.php">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <button type="submit"><?= icon('back') ?>Logout</button>
                  </form>
                </li>
              </ul>
            </details>
          </div>
        <?php else: ?>
          <a href="/reserve.php" class="btn btn-primary nav-cta" data-i18n="nav.bookNow">Book Now</a>
        <?php endif; ?>
        <button class="hamburger" id="hamburger" aria-label="Toggle menu" aria-expanded="false" aria-controls="navLinks">
            <span></span><span></span><span></span>
        </button>
    </nav>

    <main class="page-main">
      <?php if ($activeNav !== 'home' && empty($hidePageTitleBand)): ?>
        <section class="page-title-band">
          <div class="container">
            <h1><?= h($pageTitle) ?></h1>
            <?php if ($pageSubtitle !== ''): ?><p><?= h($pageSubtitle) ?></p><?php endif; ?>
          </div>
        </section>
      <?php endif; ?>
