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

if (!function_exists('admin_format_datetime')) {
    function admin_format_datetime(?string $raw): string {
        $val = trim((string)$raw);
        if ($val === '') {
            return '—';
        }
        try {
            return (new DateTimeImmutable($val))->format('M j, Y, g:i A');
        } catch (Throwable $e) {
            return $val;
        }
    }
}

if (!function_exists('admin_or_not_set')) {
    function admin_or_not_set(?string $value): string {
        $trimmed = trim((string)$value);
        if ($trimmed === '') {
            return '<span class="muted">Not set</span>';
        }
        return htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8');
    }
}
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
<a class="skip-link" href="#main">Skip to content</a>
<div class="admin">
  <header class="topbar">
    <a class="brand" href="/admin/overview.php">EMVY</a>
    <button type="button" class="menu-btn" id="nav-toggle" aria-controls="admin-nav" aria-expanded="false">Menu</button>
  </header>

  <dialog class="side" id="admin-nav" aria-label="Admin navigation">
    <div class="side-head">
      <a class="brand" href="/admin/overview.php">EMVY</a>
      <button type="button" class="nav-close" id="nav-close">Close</button>
    </div>
    <nav class="side-nav">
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
      <a href="/index.php">
        <?= icon('arrow-left') ?><span>View site</span>
      </a>
      <form method="post" action="/admin/logout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit"><?= icon('back') ?><span>Log out</span></button>
      </form>
    </nav>
  </dialog>

  <script>
    (function () {
      var toggle = document.getElementById('nav-toggle');
      var nav = document.getElementById('admin-nav');
      var close = document.getElementById('nav-close');
      if (!toggle || !nav || !close) { return; }
      toggle.addEventListener('click', function () {
        if (typeof nav.showModal === 'function') {
          nav.showModal();
          toggle.setAttribute('aria-expanded', 'true');
        }
      });
      close.addEventListener('click', function () { nav.close(); });
      nav.addEventListener('close', function () {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
      });
    })();
  </script>

  <main class="main" id="main">
