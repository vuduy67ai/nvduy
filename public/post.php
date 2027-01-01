<?php
/**
 * TRANG CHI TIẾT BÀI VIẾT (/blog/<slug>)
 * - Chỉ hiển thị bài có trạng thái 'đăng'; bài 'nháp' hoặc không tồn tại trả về 404
 * - Tăng lượt xem (views), render Markdown an toàn (chống XSS), kèm mục lục & tệp đính kèm
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';

$pdo     = db();
$profile = get_profile_map($pdo);

require_once dirname(__DIR__).'/src/notebook.php';
$slug = is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '';

$stmt = $pdo->prepare(
    "SELECT p.*,
            c.name AS category_name, c.slug AS category_slug,
            s.id AS series_id_pub, s.title AS series_title, s.slug AS series_slug, s.status AS series_status
     FROM posts p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN series s ON s.id = p.series_id AND s.status <> 'Ẩn'
     WHERE p.slug = :slug AND p.status = 'đăng' AND (p.published_at IS NULL OR p.published_at<=NOW())
     LIMIT 1"
);
$stmt->execute([':slug' => $slug]);
$post = $stmt->fetch();

if (!$post) {
    require __DIR__ . '/404.php';
    exit;
}

// Tăng lượt xem có chống đếm lặp khi F5 (lưu danh sách bài đã xem trong Session công khai, TTL 6 giờ)
$shouldCountView = true;
$purpose = strtolower((string)($_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_MOZ'] ?? ''));
if (str_contains($purpose, 'prefetch')) {
    $shouldCountView = false;
}

if ($shouldCountView && !headers_sent()) {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        session_name('nvduy_pub_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        @session_start();
    }

    $postId = (int)$post['id'];
    $now    = time();
    if (!isset($_SESSION['viewed_posts']) || !is_array($_SESSION['viewed_posts'])) {
        $_SESSION['viewed_posts'] = [];
    }

    $lastViewed = (int)($_SESSION['viewed_posts'][$postId] ?? 0);
    if ($lastViewed > 0 && ($now - $lastViewed) < 21600) {
        $shouldCountView = false;
    } else {
        $_SESSION['viewed_posts'][$postId] = $now;
        if (count($_SESSION['viewed_posts']) > 200) {
            asort($_SESSION['viewed_posts']);
            $_SESSION['viewed_posts'] = array_slice($_SESSION['viewed_posts'], -200, null, true);
        }
    }
    session_write_close();
}

if ($shouldCountView) {
    $updateView = $pdo->prepare('UPDATE posts SET views = views + 1, updated_at = updated_at WHERE id = :id');
    $updateView->execute([':id' => (int)$post['id']]);
    $post['views'] = (int)$post['views'] + 1;
}

// Lấy các tệp dữ liệu đính kèm bài viết (nếu có)
$fileStmt = $pdo->prepare(
    'SELECT id, original_name, stored_name, size, uploaded_at FROM files WHERE post_id = :post_id ORDER BY uploaded_at DESC'
);
$fileStmt->execute([':post_id' => (int)$post['id']]);
$attachedFiles = $fileStmt->fetchAll();

// Lấy danh sách bài cùng Series & điều hướng Bài trước / Bài tiếp theo
$seriesChapters = [];
$prevPost       = null;
$nextPost       = null;

if (!empty($post['series_id_pub'])) {
    $srStmt = $pdo->prepare(
        "SELECT id, title, slug, series_order
         FROM posts
         WHERE series_id = :sid AND status = 'đăng' AND (published_at IS NULL OR published_at<=NOW())
         ORDER BY series_order ASC, COALESCE(published_at,updated_at) ASC, id ASC"
    );
    $srStmt->execute([':sid' => (int)$post['series_id_pub']]);
    $seriesChapters = $srStmt->fetchAll();

    foreach ($seriesChapters as $idx => $ch) {
        if ((int)$ch['id'] === (int)$post['id']) {
            $chapterNumber = $idx+1;
            $prevPost = $seriesChapters[$idx - 1] ?? null;
            $nextPost = $seriesChapters[$idx + 1] ?? null;
            break;
        }
    }
}

// Trích xuất mục lục (TOC) và render Markdown an toàn
$toc         = extract_markdown_toc((string)$post['content']);
$contentHtml = render_markdown((string)$post['content']);
$pubDate     = format_date_vn($post['published_at'] ?: $post['updated_at']);

// Chọn ảnh xem trước: ưu tiên ảnh đính kèm -> ảnh đầu tiên trong bài -> ảnh OG động
$postOgImage = null;
foreach ($attachedFiles as $af) {
    $stName = basename((string)($af['stored_name'] ?? ''));
    $ext    = strtolower(pathinfo($stName, PATHINFO_EXTENSION));
    if ($stName !== '' && in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && is_file(__DIR__ . '/uploads/' . $stName)) {
        $postOgImage = full_url('uploads/' . rawurlencode($stName));
        break;
    }
}
if ($postOgImage === null) {
    $firstMdImg = extract_first_markdown_image((string)$post['content']);
    if ($firstMdImg !== null) {
        $postOgImage = $firstMdImg;
    } else {
        $postOgImage = full_url('og-image.php?slug=' . rawurlencode((string)$post['slug']));
    }
}

$enableMath    = str_contains($contentHtml, 'class="math-inline"') || str_contains($contentHtml, 'class="math-block"');
$contentHtml = preg_replace('/(<h2 id="muc-\d+">\d{1,3}[.)])(?=\p{L})/u', '$1 ', $contentHtml) ?? $contentHtml;
$pageTitle     = (string)$post['title'];
$pageDesc      = (string)$post['summary'];
$activeNav     = 'blog';
$pageOgType    = 'article';
require_once dirname(__DIR__).'/src/media.php';
$postKey = 'post:'.$post['id'];
$keys = [$postKey];
if ($seriesChapters) $keys[] = 'series:'.$post['series_id_pub'];
$images = media_load($pdo,$keys) ?? [];
$cover = media_pair($images,$postKey);
[$part,$displayTitle,$translation] = notebook_title($post['title']);
$specificImage = media_primary($images, $postKey);
if (!$specificImage && str_starts_with($postOgImage, full_url('og-image.php?slug='))) {
    $specificImage = media_primary($images, 'share');
}
if ($specificImage) $postOgImage = full_url('uploads/'.rawurlencode($specificImage['stored_name']));
$pageImage     = $postOgImage;
$pageCanonical = full_url('blog/' . rawurlencode((string)$post['slug']));
$pageJsonLd    = [
    '@context'      => 'https://schema.org',
    '@type'         => 'BlogPosting',
    'headline'      => (string)$post['title'],
    'description'   => (string)$post['summary'],
    'image'         => $postOgImage,
    'url'           => $pageCanonical,
    'datePublished' => date('c', strtotime((string)($post['published_at'] ?: $post['updated_at']))),
    'dateModified'  => date('c', strtotime((string)($post['updated_at'] ?: $post['published_at']))),
    'author'        => [
        '@type' => 'Person',
        'name'  => profile_val($profile, 'name', 'Nguyễn Vũ Duy'),
        'url'   => full_url(''),
    ],
];

$seriesUrl = $seriesChapters ? url('blog') . '?series=' . rawurlencode((string)$post['series_slug']) : '';
$subjectUrl = $seriesUrl ?: url('blog') . '?cat=' . rawurlencode((string)($post['category_slug'] ?? ''));
$subject = $seriesUrl ? $post['series_title'] : ($post['category_name'] ?? '');
$hasGuide = count($toc) >= 2;

// Chỉ bỏ số thứ tự trong nhãn mục lục. Giữ nguyên nội dung và ID của từng mục.
$guideLabel = static function (string $title): string {
    $plain = trim(html_entity_decode(strip_tags(render_markdown_inline($title)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return preg_replace('/^(?:\d{1,3}(?:\.\d+)*[.)\-:–—]|\d{1,3}(?:\.\d+)*\s+)\s*(?=[\p{L}“"«(])/u', '', $plain) ?: $plain;
};
require dirname(__DIR__) . '/src/layout/header.php';
?>
<article class="container post-reader reader85" aria-labelledby="post-title">
  <header class="post-head" id="dau-bai">
    <div class="crumb85">
      <nav class="post-path" aria-label="Đường dẫn">
        <a href="<?= e(url('blog')) ?>"><span aria-hidden="true">←</span> Sổ tay</a>
        <?php if ($subject): ?>
          <span aria-hidden="true">/</span>
          <a href="<?= e($subjectUrl) ?>"><?= e($subject) ?></a>
        <?php endif; ?>
      </nav>
      <?php if ($prevPost || $nextPost): ?>
        <nav class="chapter-nav" aria-label="Đọc theo thứ tự trong chuỗi">
          <?php if ($prevPost): ?>
            <a href="<?= e(post_url($prevPost['slug'])) ?>" rel="prev" aria-label="<?= e('Bài trước · '.$prevPost['title']) ?>" title="<?= e($prevPost['title']) ?>">←</a>
          <?php endif; ?>
          <span class="chapter-n">Bài <?= (int)$chapterNumber ?> / <?= count($seriesChapters) ?></span>
          <?php if ($nextPost): ?>
            <a href="<?= e(post_url($nextPost['slug'])) ?>" rel="next" aria-label="<?= e('Bài tiếp theo · '.$nextPost['title']) ?>" title="<?= e($nextPost['title']) ?>">→</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    </div>
    <div class="lead85<?= $cover?' has-art85':($seriesChapters?' has-book85':'') ?>">
      <div>
        <h1 id="post-title">
          <?php if ($part): ?><span class="part85"><?= e($part) ?></span><?php endif; ?>
          <?= e($displayTitle) ?>
          <?php if ($translation): ?><span lang="en"><?= e($translation) ?></span><?php endif; ?>
        </h1>
        <?php if (trim((string)$post['summary']) !== ''): ?><p><?= e($post['summary']) ?></p><?php endif; ?>
        <div class="post-info">
          <a href="<?= e(url('gioi-thieu')) ?>"><?= e(profile_val($profile,'name')) ?></a>
          <time datetime="<?= e(substr((string)($post['published_at'] ?: $post['updated_at']),0,10)) ?>"><?= e($pubDate) ?></time>
          <?php if ($post['read_time']): ?><span><?= (int)$post['read_time'] ?> phút đọc</span><?php endif; ?>
          <span><?= number_format((int)$post['views'],0,',','.') ?> lượt xem</span>
        </div>
      </div>
      <?php if ($cover): ?>
        <div class="post-cover85"><?= media_html($cover,'post82',$post['title']) ?></div>
      <?php elseif ($seriesChapters): ?>
        <a class="book-cover85" href="<?= e($seriesUrl) ?>" aria-label="<?= e('Xem chuỗi '.$subject) ?>">
          <?php notebook_cover($images,(int)$post['series_id_pub'],$post['series_slug']); ?>
        </a>
      <?php endif; ?>
    </div>
  </header>
  <div class="post-layout<?= $hasGuide ? '' : ' no-guide' ?>">
    <?php if ($hasGuide): ?>
      <nav class="reading-guide" aria-label="Mục lục nhanh">
        <h2>Mục lục nhanh</h2>
        <button type="button" aria-expanded="false" aria-controls="post-index" class="guide-toggle">
          <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none" aria-hidden="true"><path d="M3 5h2m5 0h11M3 12h2m5 0h11M3 19h2m5 0h11"/></svg>
          Mục lục <span class="guide-current"></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </button>
        <div class="guide-index" id="post-index">
          <?php foreach ($toc as $item): ?>
            <a href="#<?= e($item['id']) ?>"><?= e($guideLabel($item['title'])) ?></a>
          <?php endforeach; ?>
        </div>
        <a class="guide-top" href="#dau-bai">Đầu bài <span aria-hidden="true">↑</span></a>
      </nav>
    <?php endif; ?>
    <div class="post-content">
      <div class="ev-article-body"><?= $contentHtml ?></div>

      <?php if ($attachedFiles): ?>
        <section class="post-files" aria-label="Tệp đính kèm">
          <h2>Tài liệu đính kèm</h2>
          <?php foreach ($attachedFiles as $file): ?>
            <a href="<?= e(url('download.php?id='.(int)$file['id'])) ?>" download>
              <span><?= e($file['original_name']) ?><small><?= e(format_file_size((int)$file['size'])) ?> · <?= e(format_date_vn($file['uploaded_at'])) ?></small></span>
              <span>Tải xuống ↓</span>
            </a>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>
    </div>
  </div>

  <footer class="post-end">
    <?php if ($seriesChapters): ?>
      <div class="related-series">
        <div>
          <span>Chuỗi bài · <?= count($seriesChapters) ?> bài</span>
          <h2><a href="<?= e($seriesUrl) ?>"><?= e($post['series_title']) ?> <span aria-hidden="true">↗</span></a></h2>
        </div>
        <ul>
          <?php foreach ($seriesChapters as $ch): ?>
            <li>
              <?php if ((int)$ch['id'] === (int)$post['id']): ?>
                <span aria-current="page"><?= e($ch['title']) ?><small>Đang đọc</small></span>
              <?php else: ?>
                <a href="<?= e(post_url((string)$ch['slug'])) ?>"><?= e($ch['title']) ?></a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <nav class="post-switch" aria-label="Đọc tiếp">
      <a <?= $prevPost?'rel="prev"':'' ?> href="<?= e($prevPost ? post_url($prevPost['slug']) : url('blog')) ?>">
        <span>← <?= $prevPost ? 'Bài trước' : 'Sổ tay' ?></span>
        <?= e($prevPost['title'] ?? 'Tất cả bài viết') ?>
      </a>
      <a <?= $nextPost?'rel="next"':'' ?> href="<?= e($nextPost ? post_url($nextPost['slug']) : ($seriesUrl ?: url('du-an'))) ?>">
        <span><?= $nextPost ? 'Bài tiếp theo' : ($seriesUrl ? 'Xem cả chuỗi' : 'Dự án') ?> →</span>
        <?= e($nextPost['title'] ?? ($seriesUrl ? $subject : 'Khám phá các dự án')) ?>
      </a>
    </nav>
    <?php if ($nextPost): ?><a class="post-projects" href="<?= e(url('du-an')) ?>">Xem các dự án →</a><?php endif; ?>
  </footer>
</article>
<?php require dirname(__DIR__).'/src/layout/footer.php'; ?>
