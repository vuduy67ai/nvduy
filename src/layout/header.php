<?php
/**
 * KHUNG ĐẦU TRANG DÙNG CHUNG CHO TẤT CẢ TRANG CÔNG KHAI
 * - Tích hợp SEO cơ bản: Canonical, Open Graph, Twitter Card, Favicon SVG, JSON-LD
 * - Giao diện NVDUY · điều hướng, chủ đề sáng/tối và liên hệ
 */
declare(strict_types=1);
require_once dirname(__DIR__).'/media.php';
$images = $images ?? media_load($pdo, $mediaKeys ?? []) ?? [];
$siteIcon = media_primary($images,'favicon');
$shareImage = media_primary($images,'share');

/** @var array $profile */
$siteName   = profile_val($profile, 'name', 'Nguyễn Vũ Duy');
$logoText   = profile_val($profile, 'logo_text', 'nvduy');
$fullTitle  = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' — ' . $siteName
    : $siteName . ' — Sổ tay học tập & Portfolio AI';
$metaDesc   = trim((string)($pageDesc ?? 'Sổ tay học tập, dự án và CV trực tuyến của ' . $siteName));
$activeNav  = $activeNav ?? 'home';
$robotsMeta = $pageRobots ?? 'index, follow';
$ogType     = $pageOgType ?? 'website';
$canonical  = $pageCanonical ?? current_canonical_url();
$enableMath = !empty($enableMath);

// Xác định ảnh xem trước mạng xã hội (og:image)
$ogImage = trim((string)($pageImage ?? ''));
$socialImage = $specificImage ?? ($ogType === 'article' ? null : $shareImage);
if ($socialImage) $ogImage = full_url('uploads/'.rawurlencode($socialImage['stored_name']));
$socialSize = $socialImage ? @getimagesize($socialImage['path']) : false;
if ($ogImage !== '') {
    if (preg_match('/^https?:\/\//i', $ogImage) !== 1) {
        $ogImage = site_origin() . '/' . ltrim($ogImage, '/');
    }
} elseif (is_file(dirname(__DIR__, 2) . '/public/assets/og-default.png')) {
    $ogImage = full_url('assets/og-default.png');
} else {
    $ogImage = full_url('og-image.php');
}

if (!isset($pageJsonLd) || !is_array($pageJsonLd)) {
    $githubUrl = trim(profile_val($profile, 'github_url', ''));
    $pageJsonLd = [
        '@context'    => 'https://schema.org',
        '@type'       => 'Person',
        'name'        => $siteName,
        'url'         => full_url(''),
        'jobTitle'    => profile_val($profile, 'role', 'Sinh viên Trí Tuệ Nhân Tạo Ứng Dụng'),
        'description' => profile_val($profile, 'bio', $metaDesc),
    ];
    if ($githubUrl !== '' && preg_match('/^https?:\/\//i', $githubUrl) === 1) {
        $pageJsonLd['sameAs'] = [$githubUrl];
    }
}

$jsonLdString = json_encode(
    $pageJsonLd,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);

$navItems = [
    ['key' => 'home',     'href' => url(''),           'label' => 'Trang chủ'],
    ['key' => 'projects', 'href' => url('du-an'),      'label' => 'Dự án'],
    ['key' => 'blog',     'href' => url('blog'),       'label' => 'Sổ tay'],
    ['key' => 'lab',      'href' => url('ai-lab'),     'label' => 'AI Lab'],
    ['key' => 'about',    'href' => url('gioi-thieu'), 'label' => 'Giới thiệu'],
    ['key' => 'cv',       'href' => url('cv'),         'label' => 'CV'],
];

// Chỉ sáu màn hình danh sách và hồ sơ dùng chung khung điều hướng.
$fastPage = $ogType === 'website' && !$enableMath && empty($isLostPage)
    && in_array($activeNav, array_column($navItems, 'key'), true);
$shellId = hash('sha256', serialize(['8.9.Last R3', $siteIcon['src'] ?? '', $navItems, $siteName, $logoText,
    profile_val($profile, 'email'), profile_val($profile, 'github_url'), date('Y')]));
$emailParts = split_email_parts(profile_val($profile, 'email', ''));
?>
<!DOCTYPE html>
<html lang="vi" data-theme="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($fullTitle) ?></title>
  <meta name="description" content="<?= e($metaDesc) ?>" />
  <meta name="robots" content="<?= e($robotsMeta) ?>" />
  <meta name="author" content="<?= e($siteName) ?>" />
  <meta name="theme-color" content="#0a0a0a" />
  <link rel="canonical" href="<?= e($canonical) ?>" />
  <?php if ($siteIcon): ?>
    <link rel="icon" href="<?= e($siteIcon['src']) ?>">
    <link rel="apple-touch-icon" href="<?= e($siteIcon['src']) ?>">
  <?php else: ?>
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('apple-touch-icon.png?v=8.8.0')) ?>">
  <link rel="icon" type="image/svg+xml" sizes="any" href="<?= e(url('favicon.svg?v=8.8.0')) ?>" />
  <?php endif; ?>

  <!-- Open Graph / Chia sẻ mạng xã hội -->
  <meta property="og:locale" content="vi_VN" />
  <meta property="og:type" content="<?= e($ogType) ?>" />
  <meta property="og:site_name" content="<?= e($logoText) ?> — <?= e($siteName) ?>" />
  <meta property="og:title" content="<?= e($fullTitle) ?>" />
  <meta property="og:description" content="<?= e($metaDesc) ?>" />
  <meta property="og:url" content="<?= e($canonical) ?>" />
  <meta property="og:image" content="<?= e($ogImage) ?>" />
  <?php if ($socialSize): ?>
    <meta property="og:image:width" content="<?= (int)$socialSize[0] ?>" />
    <meta property="og:image:height" content="<?= (int)$socialSize[1] ?>" />
  <?php endif; ?>
  <meta property="og:image:alt" content="<?= e(trim($socialImage['alt_text'] ?? '') ?: $fullTitle) ?>" />

  <!-- Twitter Card -->
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?= e($fullTitle) ?>" />
  <meta name="twitter:description" content="<?= e($metaDesc) ?>" />
  <meta name="twitter:image" content="<?= e($ogImage) ?>" />

  <script>
    (function () {
      try {
        var saved = localStorage.getItem("vuduy_theme");
        var theme = (saved === "light" || saved === "dark") ? saved : "dark";
        document.documentElement.setAttribute("data-theme", theme);
        document.querySelector('meta[name="theme-color"]').content = theme === "dark" ? "#0a0a0a" : "#f4f4f4";
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="<?= e(asset('css/site.89f.min.css')) ?>" />
  <?php foreach (['latin','vietnamese'] as $set): ?>
    <link rel="preload" as="font" type="font/woff2" crossorigin href="<?= e(asset('fonts/geist/geist-'.$set.'-wght-normal.woff2')) ?>">
  <?php endforeach; ?>
  <?php if ($enableMath): ?>
  <link rel="stylesheet" href="<?= e(asset('katex/katex.min.css?v=0.16.22')) ?>" crossorigin="anonymous" media="print" onload="this.media='all'" />
  <script defer src="<?= e(asset('katex/katex.min.js?v=0.16.22')) ?>" crossorigin="anonymous"></script>
  <script defer src="<?= e(asset('katex/contrib/auto-render.min.js?v=0.16.22')) ?>" crossorigin="anonymous"></script>
  <?php endif; ?>
  <?php if ($jsonLdString !== false): ?>
  <script type="application/ld+json"><?= $jsonLdString ?></script>
  <?php endif; ?>
  <?php if ($ogType === 'article' && $activeNav === 'blog'): ?>
    <link rel="stylesheet" href="<?= e(asset('css/reader.89f.min.css')) ?>">
  <?php endif; ?>
  <?php if ($activeNav === 'home'): ?>
    <link rel="stylesheet" href="<?= e(asset('css/home.89f.min.css')) ?>">
  <?php elseif ($activeNav === 'projects'): ?>
    <link rel="stylesheet" href="<?= e(asset('css/projects.89f.min.css')) ?>">
  <?php elseif ($activeNav === 'blog'): ?>
    <link rel="stylesheet" href="<?= e(asset('css/notebook.89f.min.css')) ?>">
  <?php elseif ($activeNav === 'lab'): ?>
    <link rel="stylesheet" href="<?= e(asset('css/studio.89r3.min.css')) ?>">
  <?php elseif (in_array($activeNav, ['about', 'cv'], true)): ?>
    <link rel="stylesheet" href="<?= e(asset('css/profile.89f.min.css')) ?>">
    <?php if ($activeNav === 'cv'): ?>
      <script defer src="<?= e(asset('js/cv.89f.min.js')) ?>"></script>
    <?php endif; ?>
  <?php endif; ?>
</head>
<body
  <?php if ($fastPage): ?>data-orbit-page="<?= e($activeNav) ?>" data-shell="<?= e($shellId) ?>"<?php endif; ?>
  class="ev-body<?= $activeNav === 'home' ? ' orbit-home' : '' ?>"
  data-email-user="<?= e($emailParts['user']) ?>"
  data-email-domain="<?= e($emailParts['domain']) ?>"
  data-email-tld="<?= e($emailParts['tld']) ?>"
>
  <a class="jump81" href="#app">Đến nội dung</a>
  <header id="site-header" class="top81 no-print">
    <div class="container top-row">
      <a href="<?= e(url('')) ?>" class="word81" aria-label="<?= e($siteName) ?> · Trang chủ" <?= $activeNav==='home'?'aria-current="page"':'' ?>><?= e(rtrim($logoText,'.')) ?>.</a>
      <nav class="top-links" aria-label="Điều hướng chính">
        <?php foreach ($navItems as $item): ?>
          <?php if ($item['key']==='home') continue; ?>
          <a data-section="<?= e($item['key']) ?>" href="<?= e($item['href']) ?>" <?= $activeNav === $item['key'] ? 'class="active" aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="top-actions">
        <button class="switch81" type="button" data-theme-toggle
                aria-label="Chuyển sang chế độ sáng" title="Chuyển sang chế độ sáng">
          <span class="theme-icon-stack" aria-hidden="true">
            <svg class="theme-icon theme-icon-sun" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round">
              <circle cx="12" cy="12" r="4.3"/>
              <path d="M12 1.6v2.3M12 20.1v2.3M1.6 12h2.3M20.1 12h2.3M4.65 4.65l1.63 1.63M17.72 17.72l1.63 1.63M19.35 4.65l-1.63 1.63M6.28 17.72l-1.63 1.63"/>
            </svg>
            <svg class="theme-icon theme-icon-moon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linejoin="round">
              <path d="M20.9 14.4A9.2 9.2 0 0 1 9.6 3.1a9.2 9.2 0 1 0 11.3 11.3Z"/>
              <path fill="currentColor" stroke="none" d="M17.3 2.3c.4 2.9.9 3.5 3.8 3.9-2.9.4-3.4 1-3.8 3.9-.4-2.9-.9-3.5-3.8-3.9 2.9-.4 3.4-1 3.8-3.9Z"/>
            </svg>
          </span>
        </button>
        <a href="#lien-he" class="contact81">Liên hệ <span aria-hidden="true">↗</span></a>
        <button id="menuToggleBtn" class="menu81" type="button" aria-controls="mobileDrawer" aria-label="Mở menu" aria-expanded="false">Menu</button>
      </div>
    </div>
    <nav id="mobileDrawer" class="drawer81" aria-label="Menu điện thoại">
      <?php foreach ($navItems as $item): ?>
        <?php if ($item['key']==='home') continue; ?>
        <a data-section="<?= e($item['key']) ?>" href="<?= e($item['href']) ?>" <?= $activeNav === $item['key'] ? 'class="active" aria-current="page"' : '' ?>><span><?= e($item['label']) ?></span></a>
      <?php endforeach; ?>
      <a href="#lien-he" class="drawer81-cta">Liên hệ</a>
    </nav>
  </header>

  <main id="app" class="app-main" tabindex="-1">
