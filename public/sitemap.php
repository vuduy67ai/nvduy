<?php
/**
 * SITEMAP XML ĐỘNG (/sitemap.xml -> sitemap.php)
 * - Tự động liệt kê 5 trang chính, các trang Series công khai và toàn bộ bài viết Blog ở trạng thái 'đăng'
 * - Không bao giờ lộ bài 'nháp', series 'Ẩn' hay khu vực /admin/
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/lab.php';

$pdo = db();

// Lấy ngày cập nhật mới nhất của bài viết và Series công khai
$latestPostDate = db_query($pdo,
    "SELECT MAX(COALESCE(updated_at, published_at)) FROM posts WHERE status = 'đăng' AND (published_at IS NULL OR published_at<=NOW())"
)->fetchColumn();

$latestSeriesDate = db_query($pdo,
    "SELECT MAX(updated_at) FROM series WHERE status <> 'Ẩn'"
)->fetchColumn();

$todayIso    = date('Y-m-d');
$latestTs    = max(
    $latestPostDate ? strtotime((string)$latestPostDate) : 0,
    $latestSeriesDate ? strtotime((string)$latestSeriesDate) : 0
);
$blogLastMod = $latestTs > 0 ? date('Y-m-d', $latestTs) : $todayIso;

$staticPages = [
    ['loc' => full_url(''),           'lastmod' => $blogLastMod, 'changefreq' => 'weekly',  'priority' => '1.0'],
    ['loc' => full_url('cv'),         'lastmod' => $todayIso,    'changefreq' => 'monthly', 'priority' => '0.9'],
    ['loc' => full_url('du-an'),      'lastmod' => $todayIso,    'changefreq' => 'weekly',  'priority' => '0.9'],
    ['loc' => full_url('blog'),       'lastmod' => $blogLastMod, 'changefreq' => 'weekly',  'priority' => '0.9'],
    ['loc' => full_url('gioi-thieu'), 'lastmod' => $todayIso,    'changefreq' => 'monthly', 'priority' => '0.7'],
];

$labStmt = $pdo->prepare("SELECT slug,updated_at FROM ai_labs WHERE status='published' ORDER BY updated_at DESC,id");
$labStmt->execute();
$publicLabs=$labStmt->fetchAll();
if (lab_needs_astar($pdo)) { $publicLabs[]=['slug'=>'a-star','updated_at'=>date('Y-m-d',filemtime(dirname(__DIR__).'/src/lab_bridge.php'))]; }
$labDate=substr(max(array_column($publicLabs,'updated_at') ?: [$todayIso]) ?: $todayIso,0,10);
$staticPages[0]['lastmod']=max($blogLastMod,$labDate);
$staticPages[]=['loc'=>full_url('ai-lab'),'lastmod'=>$labDate,'changefreq'=>'weekly','priority'=>'0.8'];
foreach ($publicLabs as $row) {
    $staticPages[]=['loc'=>full_url('ai-lab/'.rawurlencode($row['slug'])),'lastmod'=>substr($row['updated_at'],0,10),'changefreq'=>'weekly','priority'=>'0.7'];
}

// Lấy danh sách Series công khai kèm mốc cập nhật mới nhất của bài trong Series
$seriesRows = db_query($pdo,
    "SELECT s.slug,
            GREATEST(
                COALESCE(UNIX_TIMESTAMP(s.updated_at), 0),
                COALESCE((
                    SELECT MAX(UNIX_TIMESTAMP(COALESCE(p.updated_at, p.published_at)))
                    FROM posts p
                    WHERE p.series_id = s.id AND p.status = 'đăng' AND (p.published_at IS NULL OR p.published_at<=NOW())
                ), 0)
            ) AS last_ts
     FROM series s
     WHERE s.status <> 'Ẩn'
     ORDER BY s.sort_order ASC, s.id ASC"
)->fetchAll();

$posts = db_query($pdo,
    "SELECT slug, published_at, updated_at
     FROM posts
     WHERE status = 'đăng' AND (published_at IS NULL OR published_at<=NOW())
     ORDER BY COALESCE(published_at, updated_at) DESC, id DESC"
)->fetchAll();

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: no-cache');

$xmlEsc = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

foreach ($staticPages as $pg) {
    echo "  <url>\n";
    echo '    <loc>' . $xmlEsc($pg['loc']) . "</loc>\n";
    echo '    <lastmod>' . $xmlEsc($pg['lastmod']) . "</lastmod>\n";
    echo '    <changefreq>' . $xmlEsc($pg['changefreq']) . "</changefreq>\n";
    echo '    <priority>' . $xmlEsc($pg['priority']) . "</priority>\n";
    echo "  </url>\n";
}

foreach ($seriesRows as $sr) {
    $ts      = (int)($sr['last_ts'] ?? 0);
    $lastmod = $ts > 0 ? date('Y-m-d', $ts) : $todayIso;
    $loc     = full_url('blog?series=' . rawurlencode((string)$sr['slug']));

    echo "  <url>\n";
    echo '    <loc>' . $xmlEsc($loc) . "</loc>\n";
    echo '    <lastmod>' . $xmlEsc($lastmod) . "</lastmod>\n";
    echo "    <changefreq>weekly</changefreq>\n";
    echo "    <priority>0.85</priority>\n";
    echo "  </url>\n";
}

foreach ($posts as $p) {
    $rawDate = (string)($p['updated_at'] ?: $p['published_at']);
    $lastmod = $rawDate !== '' ? date('Y-m-d', strtotime($rawDate)) : $todayIso;
    $loc     = full_url('blog/' . rawurlencode((string)$p['slug']));

    echo "  <url>\n";
    echo '    <loc>' . $xmlEsc($loc) . "</loc>\n";
    echo '    <lastmod>' . $xmlEsc($lastmod) . "</lastmod>\n";
    echo "    <changefreq>monthly</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    echo "  </url>\n";
}

echo "</urlset>\n";
