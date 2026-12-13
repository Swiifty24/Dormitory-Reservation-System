<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

require_role('admin');

$pendingListings = 0;
try {
    require_once __DIR__ . '/../db.php';
    if (isset($pdo) && $pdo instanceof PDO) {
        $pendingStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE listing_status = ?');
        $pendingStmt->execute(['pending']);
        $pendingListings = (int)$pendingStmt->fetchColumn();
    }
} catch (Throwable $e) {
    error_log('admin counts failed: ' . $e->getMessage());
}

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
      <?= icon('pending') ?><span>Pending rooms</span>
      <span class="badge b-pending"><?= htmlspecialchars((string)$pendingListings, ENT_QUOTES, 'UTF-8') ?></span>
    </a>
    <a href="/admin/rooms.php" class="<?= $active === 'rooms' ? 'on' : '' ?>">
      <?= icon('rooms') ?><span>All rooms</span>
    </a>
    <a href="/admin/activity-log.php" class="<?= in_array($active, ['log', 'activity', 'activity-log'], true) ? 'on' : '' ?>">
      <?= icon('log') ?><span>Activity log</span>
    </a>
  </nav>
  <main class="main">
