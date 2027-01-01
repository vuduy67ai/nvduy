<?php
/**
 * TRANG BLOG — Hiển thị Series động từ MySQL, lọc theo danh mục / series & tìm không dấu
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';

require_once dirname(__DIR__).'/src/notebook.php';
$pdo     = db();
$profile = get_profile_map($pdo);

$categories = db_query($pdo, "SELECT c.id,c.name,c.slug FROM categories c
    WHERE EXISTS (SELECT 1 FROM posts p WHERE p.category_id=c.id AND p.status='đăng'
    AND (p.published_at IS NULL OR p.published_at<=NOW())) ORDER BY c.id")->fetchAll();

// Lấy danh sách Series công khai (trừ trạng thái 'Ẩn')
$allSeries = db_query($pdo,
    "SELECT s.id, s.title, s.slug, s.description, s.status, s.sort_order, COALESCE(c.total,0) AS chapter_count
     FROM series s
     LEFT JOIN (
        SELECT series_id, COUNT(*) AS total FROM posts
        WHERE series_id IS NOT NULL AND status='đăng' AND (published_at IS NULL OR published_at<=NOW())
        GROUP BY series_id
     ) c ON c.series_id=s.id
     WHERE s.status <> 'Ẩn'
     ORDER BY s.sort_order ASC, s.id ASC"
)->fetchAll();

$activeSeriesCards   = [];
$upcomingSeriesCards = [];
$seriesBySlug        = [];

foreach ($allSeries as $sr) {
    $sr['chapter_count'] = (int)$sr['chapter_count'];
    $seriesBySlug[(string)$sr['slug']] = $sr;
    if ($sr['status'] === 'Sắp tới') {
        $upcomingSeriesCards[] = $sr;
    } else {
        $activeSeriesCards[] = $sr;
    }
}

$param = static fn(string $key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$activeCat = $param('cat');
if (!in_array($activeCat,array_column($categories,'slug'),true)) $activeCat = '';
$activeSeries = $param('series');
$query = mb_substr($param('q'),0,120,'UTF-8');
$selectedSer  = ($activeSeries !== '' && isset($seriesBySlug[$activeSeries])) ? $seriesBySlug[$activeSeries] : null;

// Luôn CHỈ lấy bài viết có trạng thái 'đăng'
$sql = "SELECT p.id, p.title, p.slug, p.summary, p.read_time, p.views, p.published_at, p.updated_at,
               p.series_order,
               c.name AS category_name, c.slug AS category_slug,
               s.title AS series_title, s.slug AS series_slug, s.status AS series_status
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN series s ON s.id = p.series_id AND s.status <> 'Ẩn'
        WHERE p.status = 'đăng' AND (p.published_at IS NULL OR p.published_at<=NOW())";
$params = [];

if ($activeCat !== '') {
    $sql .= ' AND c.slug = :cat_slug';
    $params[':cat_slug'] = $activeCat;
}
if ($selectedSer !== null) {
    $sql .= ' AND p.series_id = :series_id';
    $params[':series_id'] = (int)$selectedSer['id'];
    $sql .= ' ORDER BY p.series_order ASC, COALESCE(p.published_at, p.updated_at) ASC, p.id ASC';
} else {
    $sql .= ' ORDER BY COALESCE(p.published_at, p.updated_at) DESC, p.id DESC';
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

// Giữ các bài công khai cùng chủ đề để có thể đổi từ khóa ngay trên trang.
$terms = array_unique(explode(' ',notebook_terms($query)));
$totalVisible = 0;
foreach ($posts as $i=>$post) {
    $index = notebook_terms(implode(' ',[
        $post['title'],$post['category_name'],$post['series_title'],$post['summary']
    ]));
    $visible = true;
    foreach ($terms as $term) {
        if ($term !== '' && !str_contains($index,$term)) { $visible=false; break; }
    }
    $posts[$i]['search'] = $index;
    $posts[$i]['visible'] = $visible;
    if ($visible) ++$totalVisible;
}
$heading = $selectedSer['title'] ?? ($activeCat!==''?'Bài viết theo chủ đề':'Bài viết mới nhất');
$pageTitle = $selectedSer ? ('Chuỗi bài · ' . (string)$selectedSer['title']) : 'Sổ tay';
$pageDesc  = 'Sổ tay học tập, ghi chép Khai phá dữ liệu và nghiên cứu AI của ' . profile_val($profile, 'name');
$activeNav = 'blog';

$mediaKeys = array_merge(array_map(fn($s) => 'series:'.$s['id'], $allSeries),
    array_map(fn($p) => 'post:'.$p['id'], $posts));
require dirname(__DIR__) . '/src/layout/header.php';

$blogPath = static function(string $cat, string $series) use ($query): string {
    $params = array_filter(['cat'=>$cat,'series'=>$series,'q'=>$query],static fn($v)=>$v!=='');
    return url('blog').($params?'?'.http_build_query($params):'');
};
$hasShelf = $activeSeriesCards || $upcomingSeriesCards;
?>
<section class="notebook journal85" aria-labelledby="journal-title">
  <div class="container">
    <header class="mast85">
      <h1 id="journal-title">Sổ tay<span aria-hidden="true">.</span></h1>
      <p>Ghi chép của mình về trí tuệ nhân tạo và khai phá dữ liệu.</p>
      <form method="get" class="search-row" action="<?= e(url('blog')) ?>" role="search">
        <?php if ($activeCat!==''): ?><input type="hidden" name="cat" value="<?= e($activeCat) ?>"><?php endif; ?>
        <?php if ($selectedSer): ?><input type="hidden" name="series" value="<?= e($activeSeries) ?>"><?php endif; ?>
        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/></svg>
        <input id="blogSearchInput" type="search" name="q" maxlength="120" enterkeyhint="search" autocomplete="off"
          value="<?= e($query) ?>" placeholder="Tìm bài viết…" aria-label="Tìm bài viết, có dấu hoặc không dấu" aria-controls="blogListContainer">
        <button type="submit" aria-label="Tìm bài viết"><svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" fill="none" aria-hidden="true"><path d="M20 5v10H4m6-6-6 6 6 6"/></svg></button>
      </form>
    </header>
    <nav class="topics" aria-label="Lọc bài theo chủ đề">
      <a data-filter href="<?= e($blogPath('',$selectedSer['slug'] ?? '')) ?>" <?= $activeCat===''?'aria-current="page"':'' ?>>Tất cả</a>
      <?php foreach ($categories as $cat): ?>
        <a data-filter href="<?= e($blogPath($cat['slug'],$selectedSer['slug'] ?? '')) ?>" <?= $activeCat===$cat['slug']?'aria-current="page"':'' ?>><?= e($cat['name']) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="book-body<?= $hasShelf?'':' solo85' ?>">
      <?php if ($hasShelf): ?>
        <aside class="shelf85" aria-label="Chuỗi bài">
          <?php if ($activeSeriesCards): ?>
          <h2>Chuỗi bài</h2>
          <div class="series-links">
            <?php foreach ($activeSeriesCards as $item):
              $on = $activeSeries === $item['slug']; ?>
              <a data-filter href="<?= e($blogPath($activeCat,$on?'':$item['slug'])) ?>" <?= $on?'aria-current="page" title="Bỏ lọc chuỗi bài"':'' ?>>
                <?php notebook_cover($images,(int)$item['id'],$item['slug']); ?>
                <span class="caption85">
                  <strong><?= e($item['title']) ?></strong>
                  <small><?= (int)$item['chapter_count'] ?> bài <span>·</span> <?= e($item['status']) ?></small>
                </span>
                <span aria-hidden="true" class="select85"></span>
              </a>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php if ($upcomingSeriesCards): ?>
            <h2>Sắp tới</h2>
            <?php foreach ($upcomingSeriesCards as $up): ?>
              <details>
                <summary><?= media_html(media_pair($images, 'series:'.$up['id']), 'series82') ?><?= e($up['title']) ?></summary>
                <p class="muted"><?= e($up['description'] ?: 'Đang chuẩn bị nội dung.') ?></p>
              </details>
            <?php endforeach; ?>
          <?php endif; ?>
        </aside>
      <?php endif; ?>
      <div id="blogListContainer" class="book-list<?= $selectedSer ? ' tree89' : '' ?>" tabindex="-1">
        <div class="book-heading">
          <h2 data-default="<?= e($heading) ?>"><?= $query!=='' && !$selectedSer?'Kết quả tìm kiếm':e($heading) ?></h2>
          <span class="total85" role="status" aria-live="polite" aria-atomic="true"><?= $totalVisible ?> bài</span>
          <a class="reset85" href="<?= e(url('blog')) ?>" <?= !$selectedSer && $activeCat==='' && $query===''?'hidden':'' ?>>Xóa bộ lọc</a>
        </div>
        <?php if ($selectedSer && $selectedSer['description']): ?>
          <p class="book-description"><?= e($selectedSer['description']) ?></p>
        <?php endif; ?>
        <?php foreach ($posts as $post):
          $date = $post['published_at'] ?: $post['updated_at'];
          [$part,$title,$translation] = notebook_title($post['title']);
          $art = media_pair($images,'post:'.$post['id']); ?>
          <article class="book-row<?= $art?' illustrated85':'' ?>" data-blog-card data-search="<?= e($post['search']) ?>"<?= $post['visible']?'':' hidden' ?>>
            <?php if ($art): ?><div class="thumb85"><?= media_html($art,'thumb82') ?></div><?php endif; ?>
            <div class="copy85">
              <div class="meta85">
                <?php if ($part): ?><span class="part85"><?= e($part) ?></span>
                <?php elseif ($post['category_name']): ?><span class="part85"><?= e($post['category_name']) ?></span><?php endif; ?>
                <time datetime="<?= e(substr((string)$date,0,10)) ?>"><?= format_date_vn($date) ?></time>
                <?php if ($post['read_time']): ?><span><?= (int)$post['read_time'] ?> phút đọc</span><?php endif; ?>
              </div>
              <h3><a href="<?= e(post_url($post['slug'])) ?>" aria-label="<?= e($post['title']) ?>"><?= e($title) ?></a></h3>
              <?php if ($translation): ?><p lang="en"><?= e($translation) ?></p><?php endif; ?>
              <?php if ($post['series_slug'] && !$selectedSer): ?>
                <a data-filter class="entry-subject" href="<?= e($blogPath($activeCat,$post['series_slug'])) ?>"><?= e($post['series_title']) ?></a>
              <?php elseif (!$part && $post['summary']): ?><p><?= e($post['summary']) ?></p><?php endif; ?>
            </div>
            <span class="open85" aria-hidden="true">↗</span>
          </article>
        <?php endforeach; ?>
        <div id="blogEmptyLive" <?= $totalVisible?'hidden':'' ?>>
          <h3>Chưa tìm thấy bài viết</h3>
          <p>Thử một từ khóa ngắn hơn hoặc <a href="<?= e(url('blog')) ?>">xem tất cả bài viết</a>.</p>
        </div>
      </div>
    </div>
  </div>
</section>
<?php require dirname(__DIR__) . '/src/layout/footer.php'; ?>
