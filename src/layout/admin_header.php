<?php
/**
 * KHUNG ĐẦU TRANG DÙNG CHUNG CHO KHU VỰC QUẢN TRỊ (ADMIN)
 * - Đồng bộ hệ thiết kế Geist và Emerald với trang công khai
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/media.php';
$adminIcon = media_primary(media_load($pdo ?? db(), []) ?? [], 'favicon');

/** @var array $admin */
/** @var array $profile */
$adminTitle   = isset($adminPageTitle) && $adminPageTitle !== '' ? $adminPageTitle . ' · Quản trị' : 'Quản trị hệ thống';
$activeAdmin  = $activeAdmin ?? 'dashboard';
$logoText     = profile_val($profile, 'logo_text', 'nvduy');
$flashes      = get_flashes();
$userInitials = strtoupper(substr((string)($admin['username'] ?? 'AD'), 0, 2));

$adminDir    = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'admin';
$hasPosts    = is_file($adminDir . DIRECTORY_SEPARATOR . 'posts.php');
$hasCats     = is_file($adminDir . DIRECTORY_SEPARATOR . 'categories.php');
$hasSeries   = is_file($adminDir . DIRECTORY_SEPARATOR . 'series.php');
$hasProjects = is_file($adminDir . DIRECTORY_SEPARATOR . 'projects.php');
$hasFiles    = is_file($adminDir . DIRECTORY_SEPARATOR . 'files.php');
$hasProfile  = is_file($adminDir . DIRECTORY_SEPARATOR . 'profile.php');
$hasSystem   = is_file($adminDir . DIRECTORY_SEPARATOR . 'system.php');
?>
<!DOCTYPE html>
<html lang="vi" data-theme="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, nofollow" />
  <meta name="theme-color" content="#090909" />
  <title><?= e($adminTitle) ?> — <?= e($logoText) ?></title>
  <?php if ($adminIcon): ?>
    <link rel="icon" href="<?= e($adminIcon['src']) ?>">
    <link rel="apple-touch-icon" href="<?= e($adminIcon['src']) ?>">
  <?php else: ?>
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('apple-touch-icon.png?v=8.8.0')) ?>">
  <link rel="icon" type="image/svg+xml" sizes="any" href="<?= e(url('favicon.svg?v=8.8.0')) ?>" />
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(asset('css/admin.881.min.css')) ?>" />
  <?php if (($activeAdmin === 'labs' && !empty($edit)) || ($activeAdmin === 'posts' && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'post_edit.php')): ?>
  <link rel="stylesheet" href="<?= e(asset('katex/katex.min.css?v=0.16.22')) ?>" crossorigin="anonymous" media="print" onload="this.media='all'" />
  <script defer src="<?= e(asset('katex/katex.min.js?v=0.16.22')) ?>" crossorigin="anonymous"></script>
  <script defer src="<?= e(asset('katex/contrib/auto-render.min.js?v=0.16.22')) ?>" crossorigin="anonymous"></script>
  <?php endif; ?>
  <script>
    (function () {
      try {
        var saved = localStorage.getItem("vuduy_theme");
        var theme = (saved === "light" || saved === "dark") ? saved : "dark";
        document.documentElement.setAttribute("data-theme", theme);
      } catch (e) {}
    })();
  </script>
  <?php if ($activeAdmin === 'labs'): ?>
  <link rel="stylesheet" href="<?= e(asset('css/lab.css?v=7.1.0')) ?>">
  <?php endif; ?>
</head>
<body class="admin-body">
  <div id="adminBackdrop" class="admin-backdrop"></div>

  <div class="admin-shell">
    <aside id="adminSidebar" class="admin-sidebar" aria-label="Menu quản trị">
      <div>
        <div class="admin-brand-row">
          <a href="<?= e(url('admin/index.php')) ?>" class="brand-logo">
            <span><?= e(rtrim($logoText,'.')) ?></span>
          </a>
          <span class="admin-console-tag">8.8.1</span>
        </div>

        <div class="admin-nav-group-label">Tổng quan</div>
        <nav class="admin-nav">
          <a href="<?= e(url('admin/index.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'dashboard' ? 'active' : '' ?>">
            <span class="admin-nav-item"><?= ev_icon('dashboard', 16) ?><span>Bảng điều khiển</span></span>
          </a>
        </nav>

        <div class="admin-nav-group-label">Nội dung</div>
        <nav class="admin-nav">
          <a href="<?= e(url('admin/labs.php')) ?>" class="admin-nav-link <?= $activeAdmin==='labs'?'active':'' ?>">
            <span class="admin-nav-item"><?= ev_icon('star',16) ?><span>AI Lab</span></span>
          </a>
          <?php if ($hasPosts): ?>
            <a href="<?= e(url('admin/posts.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'posts' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('posts', 16) ?><span>Bài viết</span></span>
            </a>
          <?php endif; ?>
          <?php if ($hasSeries): ?>
            <a href="<?= e(url('admin/series.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'series' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('series', 16) ?><span>Chuỗi bài</span></span>
            </a>
          <?php endif; ?>
          <?php if ($hasCats): ?>
            <a href="<?= e(url('admin/categories.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'categories' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('categories', 16) ?><span>Danh mục</span></span>
            </a>
          <?php endif; ?>
          <?php if ($hasFiles): ?>
            <a href="<?= e(url('admin/files.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'files' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('files', 16) ?><span>Tệp đính kèm</span></span>
            </a>
          <?php endif; ?>
          <?php if ($hasProjects): ?>
            <a href="<?= e(url('admin/projects.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'projects' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('projects', 16) ?><span>Dự án</span></span>
            </a>
          <?php endif; ?>
          <a href="<?= e(url('admin/media.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'media' ? 'active' : '' ?>">
            <span class="admin-nav-item"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8" cy="9" r="1.5"/><path d="m4 18 5-5 3 3 4-5 5 5"/></svg><span>Giao diện &amp; Hình ảnh</span></span>
          </a>
          <?php if ($hasProfile): ?>
            <a href="<?= e(url('admin/profile.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'profile' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('profile', 16) ?><span>Hồ sơ &amp; CV</span></span>
            </a>
          <?php endif; ?>
        </nav>

        <div class="admin-nav-group-label">Hệ thống</div>
        <nav class="admin-nav">
          <?php if ($hasSystem): ?>
            <a href="<?= e(url('admin/system.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'system' ? 'active' : '' ?>">
              <span class="admin-nav-item"><?= ev_icon('system', 16) ?><span>Hệ thống và sao lưu</span></span>
            </a>
          <?php endif; ?>
          <a href="<?= e(url('admin/password.php')) ?>" class="admin-nav-link <?= $activeAdmin === 'password' ? 'active' : '' ?>">
            <span class="admin-nav-item"><?= ev_icon('password', 16) ?><span>Đổi mật khẩu</span></span>
          </a>
          <a href="<?= e(url('')) ?>" target="_blank" rel="noopener noreferrer" class="admin-nav-link">
            <span class="admin-nav-item"><?= ev_icon('globe', 16) ?><span>Trang công khai ↗</span></span>
          </a>
        </nav>
      </div>

      <div class="admin-sidebar-foot">
        <div class="admin-user-chip">
          <div class="admin-user-avatar"><?= e($userInitials) ?></div>
          <div style="min-width:0;">
            <div style="font-weight:700; font-size:0.9rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
              <?= e((string)($admin['username'] ?? '')) ?>
            </div>
            <div class="muted" style="font-size:0.75rem; font-family:var(--font-mono);">Quản trị viên</div>
          </div>
        </div>

        <form method="post" action="<?= e(url('admin/logout.php')) ?>" style="margin:0;">
          <?= csrf_field() ?>
          <button type="submit" class="btn-danger" style="width:100%;">Đăng xuất</button>
        </form>
      </div>
    </aside>

    <div class="admin-main-wrap">
      <header class="admin-topbar">
        <div class="admin-topbar-left">
          <button id="adminMenuBtn" class="icon-btn admin-menu-btn" type="button" aria-label="Mở menu quản trị">☰</button>
          <div class="admin-topbar-title">
            <strong><?= e($adminPageTitle ?? 'Bảng điều khiển') ?></strong>
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:10px;">
          <a href="<?= e(url('')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem web ↗</a>
          <button class="icon-btn theme-toggle-btn" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối" title="Đổi giao diện">
            <span class="theme-icon-stack" aria-hidden="true">
              <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" width="18" height="18" fill="none">
                <circle cx="12" cy="12" r="4.2" stroke="currentColor" stroke-width="1.8"/>
                <path d="M12 2.5v2.3M12 19.2v2.3M4.93 4.93l1.63 1.63M17.44 17.44l1.63 1.63M2.5 12h2.3M19.2 12h2.3M4.93 19.07l1.63-1.63M17.44 6.56l1.63-1.63" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
              </svg>
              <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" width="18" height="18" fill="none">
                <path d="M20.2 14.6A8.4 8.4 0 0 1 9.4 3.8a8.5 8.5 0 1 0 10.8 10.8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                <circle cx="17.5" cy="6.2" r="1.25" fill="currentColor"/>
              </svg>
            </span>
          </button>
        </div>
      </header>

      <main class="admin-content">
        <?php foreach ($flashes as $fl): ?>
          <?php
            $t = in_array($fl['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $fl['type'] : 'info';
          ?>
          <div class="alert alert-<?= e($t) ?>" role="alert">
            <span><?= e((string)($fl['message'] ?? '')) ?></span>
          </div>
        <?php endforeach; ?>
