<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

require_role('admin');

$active = $active ?? '';
$pageTitle = $title ?? 'Admin — Emvy Dorm';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="/style.css">
  <link rel="stylesheet" href="/admin.css">
</head>
<body>
<div class="admin">
  <nav class="side">
    <a href="/admin/overview.php" class="<?= in_array($active, ['overview', 'index'], true) ? 'on' : '' ?>">
      <?= icon('overview') ?><span>Overview</span>
    </a>
    <a href="/admin/pending.php" class="<?= $active === 'pending' ? 'on' : '' ?>">
      <?= icon('pending') ?><span>Pending</span>
    </a>
    <a href="/admin/rooms.php" class="<?= $active === 'rooms' ? 'on' : '' ?>">
      <?= icon('rooms') ?><span>Rooms</span>
    </a>
    <a href="/admin/capacity.php" class="<?= $active === 'capacity' ? 'on' : '' ?>">
      <?= icon('capacity') ?><span>Capacity</span>
    </a>
    <a href="/admin/reservations.php" class="<?= $active === 'reservations' ? 'on' : '' ?>">
      <?= icon('reservations') ?><span>Reservations</span>
    </a>
    <a href="/admin/activity.php" class="<?= in_array($active, ['log', 'activity'], true) ? 'on' : '' ?>">
      <?= icon('log') ?><span>Activity</span>
    </a>
  </nav>
  <main class="main">
