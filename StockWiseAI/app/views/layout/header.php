<?php
/** App shell: sidebar + top bar. Expects $pageTitle; optional $activeNav, $pageActions (HTML). */
$user = Auth::user();
$activeNav = $activeNav ?? basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
$unread = $user ? NotificationService::unreadCount((int) $user['id']) : 0;
$lowCount = (int) Database::value(
    'SELECT COUNT(*) FROM products p LEFT JOIN ' . StatsService::PRODUCT_TOTALS . ' t ON t.product_id = p.id WHERE p.is_active = 1 AND COALESCE(t.qty, 0) <= p.min_stock'
);
$nav = [
    'Overview' => [
        ['dashboard', 'Dashboard', 'dashboard', 'dashboard.php', null],
        ['assistant', 'AI Assistant', 'sparkles', 'assistant.php', 'ai.use'],
    ],
    'Inventory' => [
        ['products', 'Products', 'box', 'products.php', null],
        ['categories', 'Categories', 'tag', 'categories.php', null],
        ['suppliers', 'Suppliers', 'truck', 'suppliers.php', null],
        ['warehouses', 'Warehouses', 'warehouse', 'warehouses.php', null],
    ],
    'Operations' => [
        ['receiving', 'Stock Receiving', 'in', 'receiving.php', null],
        ['issuing', 'Stock Issuing', 'out', 'issuing.php', null],
        ['transfers', 'Transfers', 'transfer', 'transfers.php', null],
        ['movements', 'Movement History', 'history', 'movements.php', null],
    ],
    'Insights' => [
        ['alerts', 'Low-Stock Alerts', 'alert', 'alerts.php', null],
        ['reports', 'Reports & Analytics', 'chart', 'reports.php', 'reports.view'],
    ],
    'Administration' => [
        ['users', 'Users & Roles', 'users', 'users.php', 'users.manage'],
        ['settings', 'System Settings', 'settings', 'settings.php', 'settings.manage'],
    ],
];
$theme = $user['theme'] ?? 'system';
?><!DOCTYPE html>
<html lang="en" data-theme-pref="<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($pageTitle ?? 'Dashboard') . ' · ' . config('app.name')) ?></title>
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<meta name="base-url" content="<?= e(rtrim((string) config('app.base_url'), '/')) ?>">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('dashboard.php')) ?>">
      <span class="brand-logo"><?= icon('layers', 20) ?></span>
      <span class="brand-text"><strong>StockWise</strong><em>AI</em></span>
    </a>
    <div class="workspace">
      <span class="workspace-dot"></span>
      <div><small>Workspace</small><strong><?= e(config('app.demo_name')) ?></strong></div>
    </div>
    <nav class="nav">
      <?php foreach ($nav as $group => $items):
          $visible = array_filter($items, static fn($i) => $i[4] === null || Auth::can($i[4]));
          if (!$visible) continue; ?>
        <div class="nav-group"><?= e($group) ?></div>
        <?php foreach ($visible as [$key, $label, $ic, $href]): ?>
          <a class="nav-link<?= $activeNav === $key ? ' active' : '' ?>" href="<?= e(url($href)) ?>">
            <?= icon($ic) ?><span><?= e($label) ?></span>
            <?php if ($key === 'alerts' && $lowCount > 0): ?><span class="nav-count"><?= $lowCount ?></span><?php endif; ?>
            <?php if ($key === 'assistant'): ?><span class="nav-pill">Grok</span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <a class="sidebar-user" href="<?= e(url('profile.php')) ?>">
      <span class="avatar"><?= e(initials($user['full_name'] ?? '?')) ?></span>
      <span class="sidebar-user-text"><strong><?= e($user['full_name'] ?? '') ?></strong><small><?= e(Auth::roleLabel($user['role'] ?? '')) ?></small></span>
    </a>
  </aside>
  <div class="sidebar-backdrop" data-action="close-sidebar"></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn mobile-only" data-action="toggle-sidebar" aria-label="Open menu"><?= icon('menu') ?></button>
      <form class="global-search" action="<?= e(url('products.php')) ?>" method="get" role="search">
        <?= icon('search', 16) ?>
        <input type="search" name="q" placeholder="Search products by name, SKU or brand…" value="<?= e($activeNav === 'products' ? ($_GET['q'] ?? '') : '') ?>" aria-label="Search products">
        <kbd>/</kbd>
      </form>
      <div class="topbar-actions">
        <button class="icon-btn" data-action="toggle-theme" aria-label="Toggle dark mode" title="Toggle dark / light mode">
          <span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span>
        </button>
        <div class="dropdown" id="notif-dropdown">
          <button class="icon-btn" data-action="toggle-notifications" aria-label="Notifications">
            <?= icon('bell') ?><?php if ($unread > 0): ?><span class="icon-badge" id="notif-badge"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
          </button>
          <div class="dropdown-panel notif-panel">
            <div class="dropdown-head"><strong>Notifications</strong><button class="link-btn" data-action="mark-all-read">Mark all read</button></div>
            <div class="notif-list" id="notif-list"><div class="notif-empty">Loading…</div></div>
            <a class="dropdown-foot" href="<?= e(url('alerts.php')) ?>">View low-stock alerts</a>
          </div>
        </div>
        <div class="dropdown">
          <button class="user-btn" data-action="toggle-dropdown" aria-label="Account menu">
            <span class="avatar avatar-sm"><?= e(initials($user['full_name'] ?? '?')) ?></span>
          </button>
          <div class="dropdown-panel menu-panel">
            <div class="menu-user"><strong><?= e($user['full_name'] ?? '') ?></strong><small><?= e($user['email'] ?? '') ?></small><span class="badge badge-primary"><?= e(Auth::roleLabel($user['role'] ?? '')) ?></span></div>
            <a href="<?= e(url('profile.php')) ?>"><?= icon('user', 16) ?> Profile &amp; settings</a>
            <?php if (Auth::can('settings.manage')): ?><a href="<?= e(url('settings.php')) ?>"><?= icon('settings', 16) ?> System settings</a><?php endif; ?>
            <form method="post" action="<?= e(url('logout.php')) ?>"><?= Csrf::field() ?><button type="submit"><?= icon('logout', 16) ?> Sign out</button></form>
          </div>
        </div>
      </div>
    </header>

    <main class="content">
      <div class="page-head">
        <div>
          <?php if (!empty($breadcrumb)): ?><div class="breadcrumb"><?= $breadcrumb ?></div><?php endif; ?>
          <h1><?= e($pageTitle ?? '') ?></h1>
          <?php if (!empty($pageSubtitle)): ?><p class="page-sub"><?= e($pageSubtitle) ?></p><?php endif; ?>
        </div>
        <?php if (!empty($pageActions)): ?><div class="page-actions"><?= $pageActions ?></div><?php endif; ?>
      </div>
      <?php foreach (take_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="status"><?= icon($f['type'] === 'success' ? 'check' : ($f['type'] === 'error' ? 'alert' : 'info'), 18) ?><span><?= e($f['message']) ?></span><button class="alert-close" data-action="dismiss" aria-label="Dismiss"><?= icon('x', 14) ?></button></div>
      <?php endforeach; ?>
