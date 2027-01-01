<?php
/**
 * ROBOTS.TXT ĐỘNG (/robots.txt -> robots.php)
 * - Chặn máy tìm kiếm thu thập khu vực /admin/ và các tệp tải về trực tiếp
 * - Tự động khai báo đường dẫn Sitemap chính xác cho cả XAMPP lẫn Hosting thật
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: public, max-age=86400');

$base = base_url();
$adminDisallow = $base !== '' ? $base . '/admin/' : '/admin/';
$dlDisallow    = $base !== '' ? $base . '/download.php' : '/download.php';

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: {$adminDisallow}\n";
if ($adminDisallow !== '/admin/') {
    echo "Disallow: /admin/\n";
}
echo "Disallow: {$dlDisallow}\n";
echo "\n";
echo 'Sitemap: ' . full_url('sitemap.xml') . "\n";
