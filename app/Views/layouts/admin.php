<?php
/**
 * New shared administration shell. Existing controllers keep their protected
 * routes and render their page content into this layout.
 */
$adminPath = mta_admin_path();
$currentUser = \App\Core\Session::get('admin_user', []);
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$userName = trim((string)($currentUser['name'] ?? $currentUser['email'] ?? 'Administrator'));
$userEmail = (string)($currentUser['email'] ?? '');
$nameParts = preg_split('/\s+/', $userName) ?: ['A'];
$userInitials = strtoupper(substr($nameParts[0] ?? 'A', 0, 1) . substr($nameParts[1] ?? '', 0, 1));
$isActive = static function (string $route) use ($currentPath, $adminPath): bool {
    $target = rtrim($adminPath . '/' . ltrim($route, '/'), '/');
    return $route === '' ? ($currentPath === $adminPath || $currentPath === $adminPath . '/') : str_starts_with($currentPath, $target);
};
$menuGroups = [
    'MAIN MENU' => [
        ['label' => 'My Dashboard', 'route' => '', 'icon' => 'grid', 'active' => ['']],
        ['label' => 'My Orders', 'route' => 'orders', 'icon' => 'bag', 'active' => ['orders', 'whatsapp-orders'], 'children' => [['WhatsApp orders', 'whatsapp-orders']]],
        ['label' => 'My Products', 'route' => 'products', 'icon' => 'box', 'active' => ['products', 'categories', 'brands', 'seo-audit'], 'children' => [['Categories & mapping', 'categories'], ['Brands & logos', 'brands'], ['SEO & redirects', 'seo-audit'], ['Sitemaps', 'seo-audit/sitemaps']]],
        ['label' => 'My Banners and Promos', 'route' => 'banners', 'icon' => 'image', 'active' => ['banners']],
        ['label' => 'My Articles', 'route' => 'guides', 'icon' => 'book', 'active' => ['guides', 'queue'], 'children' => [['Content review queue', 'queue']]],
    ],
    'IMPORT / EXPORT' => [
        ['label' => 'Export Data', 'route' => 'export', 'icon' => 'download', 'active' => ['export']],
        ['label' => 'Upload Data', 'route' => 'import', 'icon' => 'upload', 'active' => ['import']],
    ],
    'SETTINGS' => [
        ['label' => 'My Settings', 'route' => 'settings', 'icon' => 'settings', 'active' => ['settings']],
        ['label' => 'My Supplier Sync', 'route' => 'sync', 'icon' => 'sync', 'active' => ['sync']],
    ],
];
$icons = [
    'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    'bag' => '<path d="M5 8h14l1 13H4L5 8Z"/><path d="M9 8a3 3 0 0 1 6 0"/>',
    'box' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="M3 8v9l9 5 9-5V8M12 13v9"/>',
    'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="m21 15-5-5L5 20"/>',
    'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v18H6.5A2.5 2.5 0 0 1 4 18.5v-13Z"/><path d="M4 17h16M8 7h8"/>',
    'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/>',
    'upload' => '<path d="M12 16V4m-5 5 5-5 5 5M4 17v4h16v-4"/>',
    'settings' => '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.5 2.6-1.7-.6a8 8 0 0 1-1.5.9l-.3 1.8h-3l-.3-1.8a8 8 0 0 1-1.5-.9l-1.7.6-1.5-2.6 1.4-1.1a7 7 0 0 1 0-1.8l-1.4-1.1 1.5-2.6 1.7.6a8 8 0 0 1 1.5-.9l.3-1.8h3l.3 1.8a8 8 0 0 1 1.5.9l1.7-.6 1.5 2.6-1.4 1.1a7 7 0 0 1 0 1.7Z"/>',
    'sync' => '<path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.6 9a7 7 0 0 1 11.8-2L20 12M4 12l2.6 5a7 7 0 0 0 11.8-2"/>',
];
$buildVersion = defined('MTA_BUILD_VERSION') ? MTA_BUILD_VERSION : '1';
$adminDesignVersion = (string)@filemtime(MTA_ROOT . '/assets/css/admin-v2.css');
?>
<!doctype html>
<html lang="en-PK">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <meta name="csrf-token" content="<?= e(\App\Core\Session::csrfToken()) ?>">
  <title><?= e($meta_title ?? 'Admin · MultanTech.pk') ?></title>
  <link rel="icon" href="/favicon.ico">
  <link rel="stylesheet" href="/assets/css/admin.css?v=<?= e($buildVersion) ?>">
  <link rel="stylesheet" href="/assets/css/admin-v2.css?v=<?= e($adminDesignVersion !== '' ? $adminDesignVersion : $buildVersion) ?>">
  <script>
    try {
      const theme = localStorage.getItem('mta_admin_theme');
      if (theme === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
      if (localStorage.getItem('mta_admin_sidebar_collapsed') === '1' && innerWidth >= 1024) document.documentElement.classList.add('sidebar-collapsed-init');
    } catch (_) {}
    window.mtaConfirmTwice = (a, b) => window.confirm(a || 'Are you sure you want to continue?') && window.confirm(b || 'Please confirm this action a second time.');
  </script>
</head>
<body>
  <div id="sidebar-backdrop" class="sidebar-backdrop" aria-hidden="true"></div>
  <div class="admin-shell">
    <aside id="admin-sidebar" class="admin-sidebar" aria-label="Admin navigation">
      <div class="sidebar-header">
        <a href="<?= e($adminPath) ?>" class="brand-link" aria-label="MultanTech admin home"><img src="/assets/images/admin-logo.jpg" alt="MultanTech" class="admin-sidebar-logo"></a>
        <button type="button" id="sidebar-collapse-toggle" class="sidebar-collapse-btn" aria-label="Collapse navigation" title="Collapse navigation"><span aria-hidden="true">⇔</span></button>
        <button type="button" id="sidebar-close-btn" class="sidebar-close-btn" aria-label="Close navigation"><span aria-hidden="true">×</span></button>
      </div>
      <nav class="sidebar-nav" aria-label="Primary">
        <?php foreach ($menuGroups as $groupTitle => $items): ?>
          <div class="nav-section-title"><?= e($groupTitle) ?></div>
          <?php foreach ($items as $item): $itemActive = false; foreach ($item['active'] as $activeRoute) { if ($isActive($activeRoute)) { $itemActive = true; break; } } ?>
            <a href="<?= e($adminPath . ($item['route'] === '' ? '' : '/' . $item['route'])) ?>" class="nav-item <?= $itemActive ? 'active' : '' ?>" <?= $itemActive ? 'aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$item['icon']] ?></svg>
              <span><?= e($item['label']) ?></span>
            </a>
            <?php if (!empty($item['children'])): ?><div class="nav-subgroup <?= $itemActive ? 'is-current' : '' ?>"><?php foreach ($item['children'] as [$childLabel, $childRoute]): ?><a class="nav-subitem <?= $isActive($childRoute) ? 'active' : '' ?>" href="<?= e($adminPath . '/' . $childRoute) ?>"><?= e($childLabel) ?></a><?php endforeach; ?></div><?php endif; ?>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>
      <div class="sidebar-footer">
        <div class="sidebar-user-card" title="<?= e($userName) ?><?= $userEmail !== '' ? ' · ' . e($userEmail) : '' ?>">
          <span class="sidebar-avatar-initials" aria-hidden="true"><?= e($userInitials) ?></span>
          <div class="sidebar-user-info"><div class="sidebar-user-name"><?= e($userName) ?></div><div class="sidebar-user-role"><span class="role-dot"></span><span><?= e(ucfirst((string)($currentUser['role'] ?? 'Administrator'))) ?></span></div></div>
        </div>
        <button type="button" id="sidebar-theme-toggle" class="sidebar-action-btn sidebar-theme-toggle" aria-label="Switch to dark mode"><span class="icon-moon" aria-hidden="true">◐</span><span class="theme-toggle-label">Dark mode</span></button>
        <a href="/" target="_blank" rel="noopener noreferrer" class="sidebar-action-btn sidebar-live-store-link"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 4h6v6M20 4l-9 9"/><path d="M18 13v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h6"/></svg><span>View storefront</span></a>
        <form action="<?= e($adminPath) ?>/logout" method="POST"><?= mta_csrf_field() ?><button type="submit" class="sidebar-action-btn sidebar-signout-btn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg><span>Sign out</span></button></form>
      </div>
    </aside>

    <div class="admin-main">
      <header class="admin-topbar">
        <div class="topbar-left">
          <button type="button" id="sidebar-toggle-btn" class="topbar-menu-btn" aria-label="Open navigation"><span aria-hidden="true">☰</span></button>
          <div class="topbar-title-wrap"><div class="topbar-breadcrumbs"><span>Store management</span><span class="sep">/</span><span class="current"><?= e($page_title ?? 'Dashboard') ?></span></div><h1 class="topbar-heading"><?= e($page_title ?? 'Dashboard') ?></h1></div>
        </div>
        <div class="topbar-right">
          <form action="<?= e($adminPath) ?>/products" method="GET" class="topbar-search-form"><label class="sr-only" for="admin-global-search">Search products</label><input id="admin-global-search" type="search" name="q" placeholder="Search products…" class="form-control"></form>
          <button type="button" id="quick-export-btn" class="btn btn-secondary btn-sm">Export</button>
          <div class="topbar-profile" aria-label="Signed in as <?= e($userName) ?>"><span class="topbar-profile-initials"><?= e($userInitials) ?></span><span class="topbar-profile-copy"><strong><?= e($userName) ?></strong><small><?= e(ucfirst((string)($currentUser['role'] ?? 'Administrator'))) ?></small></span></div>
        </div>
      </header>
      <main class="admin-content-canvas">
        <?php foreach (['success' => 'admin-alert-success', 'error' => 'admin-alert-error', 'warning' => 'admin-alert-warning'] as $flashKey => $flashClass): if (\App\Core\Session::hasFlash($flashKey)): ?><div class="admin-alert <?= e($flashClass) ?>" role="status"><?= e(\App\Core\Session::getFlash($flashKey)) ?></div><?php endif; endforeach; ?>
        <?= $content ?? '' ?>
      </main>
    </div>
  </div>

  <div id="exportModal" class="admin-modal-overlay" aria-hidden="true">
    <div class="modal-backdrop"></div>
    <section class="admin-modal-box" role="dialog" aria-modal="true" aria-labelledby="export-title">
      <div class="admin-modal-header"><h2 id="export-title" class="admin-modal-title">Export store data</h2><button type="button" class="modal-close" aria-label="Close export dialog">×</button></div>
      <form action="<?= e($adminPath) ?>/export/download" method="POST">
        <?= mta_csrf_field() ?>
        <div class="admin-modal-body"><p>Choose a dataset and a file format. Exports are recorded in the security audit log.</p>
          <div class="form-group"><label class="form-label" for="export-dataset">Dataset</label><select id="export-dataset" name="dataset" class="form-control" required><option value="products">Products and inventory</option><option value="orders">Customer orders</option><option value="customers">Customers</option><option value="inquiries">WhatsApp inquiries</option></select></div>
          <div class="form-group"><label class="form-label" for="export-format">File format</label><select id="export-format" name="format" class="form-control" required><option value="csv">CSV spreadsheet</option><option value="json">JSON data</option></select></div>
        </div>
        <div class="admin-modal-footer"><button type="button" class="btn btn-secondary modal-close">Cancel</button><button type="submit" class="btn btn-primary">Create export</button></div>
      </form>
    </section>
  </div>
  <script src="/assets/js/admin.js?v=<?= e($buildVersion) ?>" defer></script>
</body>
</html>
