<?php
/**
 * TẠO ẢNH XEM TRƯỚC MẠNG XÃ HỘI ĐỘNG (1200x630 PNG)
 * - Hỗ trợ: ?slug=<slug-bai-viet> hoặc mặc định thẻ giới thiệu Portfolio
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';

$pdo      = db();
$profile  = get_profile_map($pdo);
$siteName = profile_val($profile, 'name', 'Nguyễn Vũ Duy');
$logoText = profile_val($profile, 'logo_text', 'nvduy');
$roleText = profile_val($profile, 'role', 'Sinh viên Trí Tuệ Nhân Tạo Ứng Dụng');

$badgeText = strtoupper($logoText) . ' // SỔ TAY AI';
$mainTitle = $siteName . ' — ' . $roleText;
$subLine   = profile_val($profile, 'bio', 'Sổ tay học tập, Khai phá dữ liệu và Dự án AI thực hành.');

$slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
if ($slug !== '') {
    $stmt = $pdo->prepare(
        "SELECT p.title, p.summary, p.read_time, c.name AS category_name
         FROM posts p
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.slug = :slug AND p.status = 'đăng' AND (p.published_at IS NULL OR p.published_at<=NOW())
         LIMIT 1"
    );
    $stmt->execute([':slug' => $slug]);
    $post = $stmt->fetch();
    if ($post) {
        $cat       = trim((string)($post['category_name'] ?? 'SỔ TAY BLOG'));
        $badgeText = mb_strtoupper($cat, 'UTF-8') . ' · ' . (int)$post['read_time'] . ' PHÚT ĐỌC';
        $mainTitle = (string)$post['title'];
        $subLine   = (string)$post['summary'];
    }
}

header('Cache-Control: public, max-age=86400');

// Nếu máy chủ chưa bật GD thì xuất SVG dự phòng
if (!function_exists('imagecreatetruecolor')) {
    header('Content-Type: image/svg+xml; charset=UTF-8');
    $esc = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="630" viewBox="0 0 1200 630">'
        . '<rect width="1200" height="630" fill="#0A0A0A"/>'
        . '<circle cx="960" cy="140" r="260" fill="#34D399" fill-opacity="0.18"/>'
        . '<rect x="64" y="64" width="1072" height="502" rx="28" fill="#121212" stroke="#313131" stroke-width="2"/>'
        . '<text x="110" y="150" fill="#34D399" font-family="monospace" font-size="24" font-weight="700">' . $esc($badgeText) . '</text>'
        . '<text x="110" y="250" fill="#F4F4F4" font-family="sans-serif" font-size="44" font-weight="700">' . $esc(mb_substr($mainTitle, 0, 56, 'UTF-8')) . '</text>'
        . '<text x="110" y="510" fill="#B9B9B9" font-family="monospace" font-size="24">' . $esc($siteName . ' · ' . site_origin()) . '</text>'
        . '</svg>';
    exit;
}

$w = 1200;
$h = 630;
$im = imagecreatetruecolor($w, $h);
imagealphablending($im, true);
imagesavealpha($im, true);

// Bảng màu Emerald
$bgDark   = imagecolorallocate($im, 10, 10, 10);
$cardBg   = imagecolorallocate($im, 18, 18, 18);
$border   = imagecolorallocate($im, 49, 49, 49);
$ember    = imagecolorallocate($im, 52, 211, 153);
$emberDim = imagecolorallocatealpha($im, 52, 211, 153, 108);
$textMain = imagecolorallocate($im, 244, 244, 244);
$textMute = imagecolorallocate($im, 185, 185, 185);

imagefilledrectangle($im, 0, 0, $w, $h, $bgDark);
imagefilledellipse($im, 980, 130, 560, 560, $emberDim);
imagefilledrectangle($im, 56, 56, $w - 56, $h - 56, $cardBg);
imagerectangle($im, 56, 56, $w - 56, $h - 56, $border);
$guide = imagecolorallocate($im, 255, 59, 92);
imageline($im, 90, 100, 90, 177, $guide);
imageline($im, 74, 159, $w - 90, 159, $guide);

// Tìm font TrueType hỗ trợ tiếng Việt có dấu trên hệ thống (Windows XAMPP / Linux Hosting)
$fontCandidates = [
    __DIR__ . '/assets/fonts/700.ttf',
    'C:/Windows/Fonts/arialbd.ttf',
    'C:/Windows/Fonts/segoeui.ttf',
    'C:/Windows/Fonts/tahoma.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
];
$fontPath = null;
foreach ($fontCandidates as $cand) {
    if (@is_readable($cand)) {
        $fontPath = $cand;
        break;
    }
}

$wrapUtf8 = static function (string $str, int $maxChars, int $maxLines): array {
    $words = preg_split('/\s+/u', trim($str), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $lines = [];
    $cur   = '';
    foreach ($words as $word) {
        $test = $cur === '' ? $word : $cur . ' ' . $word;
        if (mb_strlen($test, 'UTF-8') <= $maxChars) {
            $cur = $test;
        } else {
            if ($cur !== '') {
                $lines[] = $cur;
            }
            $cur = $word;
            if (count($lines) >= $maxLines) {
                break;
            }
        }
    }
    if ($cur !== '' && count($lines) < $maxLines) {
        $lines[] = $cur;
    }
    if (count($lines) === $maxLines && count($words) > 0) {
        $last = $lines[$maxLines - 1];
        if (mb_strlen($last, 'UTF-8') > $maxChars - 3) {
            $lines[$maxLines - 1] = mb_substr($last, 0, $maxChars - 3, 'UTF-8') . '...';
        }
    }
    return $lines;
};

$titleLines = $wrapUtf8($mainTitle, 34, 3);
$subLines   = $wrapUtf8($subLine, 62, 2);

if ($fontPath !== null && function_exists('imagettftext')) {
    imagettftext($im, 16, 0, 108, 136, $ember, $fontPath, $badgeText);

    $y = 215;
    foreach ($titleLines as $ln) {
        imagettftext($im, 32, 0, 108, $y, $textMain, $fontPath, $ln);
        $y += 54;
    }

    $sy = 410;
    foreach ($subLines as $sln) {
        imagettftext($im, 17, 0, 108, $sy, $textMute, $fontPath, $sln);
        $sy += 30;
    }

    imagettftext($im, 16, 0, 108, 526, $textMain, $fontPath, $siteName . '  ·  ' . preg_replace('#^https?://#', '', full_url('')));
} else {
    imagestring($im, 5, 108, 120, normalize_vn($badgeText), $ember);
    $y = 200;
    foreach ($titleLines as $ln) {
        imagestring($im, 5, 108, $y, normalize_vn($ln), $textMain);
        $y += 32;
    }
    imagestring($im, 4, 108, 505, normalize_vn($siteName . ' - ' . full_url('')), $textMute);
}

header('Content-Type: image/png');
imagepng($im, null, 6);
imagedestroy($im);
exit;
