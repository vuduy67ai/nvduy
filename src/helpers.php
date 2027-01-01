<?php
/**
 * =========================================================================
 * SRC/HELPERS.PHP — HÀM TIỆN ÍCH, CHỐNG XSS & TRÌNH RENDER MARKDOWN AN TOÀN
 * =========================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Thoát HTML bắt buộc cho mọi dữ liệu in ra màn hình (chống XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Hiển thị văn bản an toàn, làm nổi bật [CẦN ĐIỀN: ...] nếu còn tồn tại.
 */
function render_text(?string $value): string
{
    $safe = e($value);
    return (string)preg_replace(
        '/(\[CẦN ĐIỀN[^\]]*\])/u',
        '<span class="placeholder-mark">$1</span>',
        $safe
    );
}

/**
 * Chuẩn hóa tiếng Việt về chữ thường không dấu để phục vụ tìm kiếm không dấu.
 */
function normalize_vn(string $str): string
{
    $str = mb_strtolower(trim($str), 'UTF-8');
    $map = [
        'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
        'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
        'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
        'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
        'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
        'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
        'đ'=>'d',
    ];
    return strtr($str, $map);
}

/**
 * Đường dẫn gốc website đọc từ .env (VD: /nvduy/public hoặc rỗng trên hosting).
 */
function base_url(): string
{
    return rtrim(env('APP_BASE_URL', '/nvduy/public'), '/');
}

function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return $clean === '' ? base_url() . '/' : base_url() . '/' . $clean;
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function post_url(string $slug): string
{
    return url('blog/' . rawurlencode($slug));
}

/**
 * Kiểm tra giao thức liên kết an toàn (chặn javascript:, data:, vbscript:).
 */
function safe_href(?string $href): string
{
    $href = trim((string)($href ?? ''));
    if ($href === '') {
        return '#';
    }
    if (
        str_starts_with($href, '/') ||
        str_starts_with($href, '#') ||
        preg_match('/^https?:\/\//i', $href) === 1 ||
        preg_match('/^mailto:/i', $href) === 1
    ) {
        return $href;
    }
    return '#';
}

/**
 * Quy đổi các đường dẫn nội bộ (từ bảng profile/skills) sang URL PHP thật.
 */
function resolve_internal_link(?string $link): string
{
    $link = trim((string)($link ?? ''));
    if ($link === '' || $link === '#trang-chu' || $link === 'home') {
        return url('');
    }
    if ($link === '#cv' || $link === 'cv') {
        return url('cv');
    }
    if ($link === '#du-an' || $link === 'du-an' || $link === 'projects') {
        return url('du-an');
    }
    if ($link === 'ai-lab' || preg_match('~^ai-lab/[a-z0-9-]+$~D', $link)) {
        return url($link);
    }
    if ($link === '#blog' || $link === 'blog') {
        return url('blog');
    }
    if ($link === '#gioi-thieu' || $link === 'gioi-thieu' || $link === 'about') {
        return url('gioi-thieu');
    }
    if (str_starts_with($link, '#bai-')) {
        return post_url(substr($link, 5));
    }
    if (str_starts_with($link, 'blog/')) {
        return post_url(substr($link, 5));
    }
    return safe_href($link);
}

function format_date_vn(?string $dateStr): string
{
    if (!$dateStr) {
        return 'Đang cập nhật';
    }
    $ts = strtotime($dateStr);
    return $ts ? date('d/m/Y', $ts) : $dateStr;
}

function format_file_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function status_badge_class(string $status): string
{
    if ($status === 'Đã viết' || $status === 'Hoàn thành') {
        return 'badge-done';
    }
    if ($status === 'Đang học' || $status === 'Đang làm' || $status === 'Đang viết') {
        return 'badge-progress';
    }
    if ($status === 'Ẩn') {
        return 'badge-hidden';
    }
    return 'badge-upcoming';
}

/**
 * Icon SVG tối giản đồng bộ chủ đề Eventide (dùng cho Series Blog & khu vực Admin)
 */
function ev_icon(string $name, int $size = 16): string
{
    $s = max(12, min(32, $size));
    $base = 'class="ev-ui-icon" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" aria-hidden="true"';

    $icons = [
        // Series Blog: các chương xếp tầng kèm dấu trang Ember
        'series' => '<svg ' . $base . '>'
            . '<path d="M5 4.5h11a2 2 0 0 1 2 2V19l-5.5-3.1L7 19V6.5a2 2 0 0 0-2-2Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<path d="M9 4.5V3.8A1.8 1.8 0 0 1 10.8 2h7.4A1.8 1.8 0 0 1 20 3.8V16" stroke="#FF5A1F" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg>',

        // Bảng điều khiển
        'dashboard' => '<svg ' . $base . '>'
            . '<rect x="3.5" y="3.5" width="7" height="7" rx="1.8" stroke="currentColor" stroke-width="1.8"/>'
            . '<rect x="13.5" y="3.5" width="7" height="7" rx="1.8" stroke="#FF5A1F" stroke-width="1.8"/>'
            . '<rect x="3.5" y="13.5" width="7" height="7" rx="1.8" stroke="currentColor" stroke-width="1.8"/>'
            . '<rect x="13.5" y="13.5" width="7" height="7" rx="1.8" stroke="currentColor" stroke-width="1.8"/>'
            . '</svg>',

        // Bài viết Blog
        'posts' => '<svg ' . $base . '>'
            . '<path d="M6.5 3.5H15L19 7.5V20a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 20V5A1.5 1.5 0 0 1 6.5 3.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<path d="M8.5 12h7M8.5 16h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'
            . '<circle cx="15" cy="7.5" r="1.3" fill="#FF5A1F"/>'
            . '</svg>',

        // Danh mục
        'categories' => '<svg ' . $base . '>'
            . '<path d="M3.5 11.2V5.3A1.8 1.8 0 0 1 5.3 3.5h5.9a1.8 1.8 0 0 1 1.27.53l7.5 7.5a1.8 1.8 0 0 1 0 2.54l-5.9 5.9a1.8 1.8 0 0 1-2.54 0l-7.5-7.5a1.8 1.8 0 0 1-.53-1.27Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<circle cx="8" cy="8" r="1.4" fill="#FF5A1F"/>'
            . '</svg>',

        // Tệp đính kèm
        'files' => '<svg ' . $base . '>'
            . '<path d="M19.5 11.2 11.6 19.1a5 5 0 0 1-7.07-7.07l8.49-8.49a3.3 3.3 0 0 1 4.67 4.67l-8.49 8.48a1.65 1.65 0 0 1-2.33-2.33l7.78-7.78" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>',

        // Dự án
        'projects' => '<svg ' . $base . '>'
            . '<rect x="3" y="4.5" width="18" height="15" rx="2.4" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="m8 10 2.5 2.2L8 14.4M12.5 14.5H16" stroke="#FF5A1F" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>',

        // Hồ sơ & CV
        'profile' => '<svg ' . $base . '>'
            . '<circle cx="12" cy="8.2" r="3.5" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="M5 19.5c1.4-3.2 4-4.8 7-4.8s5.6 1.6 7 4.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg>',

        // Hệ thống & Triển khai
        'system' => '<svg ' . $base . '>'
            . '<path d="M12 3 4.5 6.2v5.6c0 4.7 3.2 8.9 7.5 10.2 4.3-1.3 7.5-5.5 7.5-10.2V6.2L12 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<path d="m9.2 12.2 2 2 3.8-4" stroke="#FF5A1F" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>',

        // Đổi mật khẩu
        'password' => '<svg ' . $base . '>'
            . '<circle cx="8.5" cy="14.5" r="4" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="M11.5 11.5 19.5 3.5M16.5 6.5l2.5 2.5" stroke="#FF5A1F" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg>',

        // Trang công khai
        'globe' => '<svg ' . $base . '>'
            . '<circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.8"/>'
            . '<ellipse cx="12" cy="12" rx="3.8" ry="8.5" stroke="currentColor" stroke-width="1.6"/>'
            . '<path d="M4 12h16" stroke="#FF5A1F" stroke-width="1.6" stroke-linecap="round"/>'
            . '</svg>',

        // Lưu / Cập nhật
        'save' => '<svg ' . $base . '>'
            . '<path d="m5 12.5 4.5 4.5L19 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>',

        // Soạn thảo
        'edit' => '<svg ' . $base . '>'
            . '<path d="M4 20h4.2L19 9.2a2.1 2.1 0 0 0-3-3L5.2 17v3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<path d="m13.8 7.4 2.8 2.8" stroke="#FF5A1F" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg>',

        // Xem trước
        'eye' => '<svg ' . $base . '>'
            . '<path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<circle cx="12" cy="12" r="2.6" stroke="#FF5A1F" stroke-width="1.8"/>'
            . '</svg>',

        // Tiêu biểu (ngôi sao)
        'star' => '<svg ' . $base . '>'
            . '<path d="m12 3.5 2.6 5.3 5.9.8-4.2 4.1 1 5.8L12 16.8l-5.3 2.7 1-5.8-4.2-4.1 5.9-.8L12 3.5Z" stroke="#FF5A1F" stroke-width="1.8" stroke-linejoin="round"/>'
            . '</svg>',

        // CV & Học vấn
        'cv' => '<svg ' . $base . '>'
            . '<rect x="4.5" y="3.5" width="15" height="17" rx="2" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="M8 8.5h8M8 12.5h8M8 16.5h5" stroke="#FF5A1F" stroke-width="1.8" stroke-linecap="round"/>'
            . '</svg>',

        // Kỹ năng
        'skills' => '<svg ' . $base . '>'
            . '<path d="M13 2.5 5.5 13h6l-1 8.5L18.5 11h-6L13 2.5Z" stroke="#FF5A1F" stroke-width="1.8" stroke-linejoin="round"/>'
            . '</svg>',

        // Kinh nghiệm
        'briefcase' => '<svg ' . $base . '>'
            . '<rect x="3.5" y="7" width="17" height="12.5" rx="2.2" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="M9 7V5.3A1.8 1.8 0 0 1 10.8 3.5h2.4A1.8 1.8 0 0 1 15 5.3V7" stroke="currentColor" stroke-width="1.8"/>'
            . '<path d="M3.5 12.2h17" stroke="#FF5A1F" stroke-width="1.7"/>'
            . '</svg>',

        // Giới thiệu
        'compass' => '<svg ' . $base . '>'
            . '<circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.8"/>'
            . '<polygon points="15.4,8.6 13.6,13.6 8.6,15.4 10.4,10.4" stroke="#FF5A1F" stroke-width="1.7" stroke-linejoin="round"/>'
            . '</svg>',
    ];

    return $icons[$name] ?? '';
}

function skill_level_class(string $level): string
{
    if ($level === 'Dùng thường xuyên') {
        return 'level-frequent';
    }
    if ($level === 'Đã làm dự án') {
        return 'level-project';
    }
    return 'level-learning';
}

/**
 * Tải toàn bộ bảng profile thành mảng [key => value].
 */
function get_profile_map(PDO $pdo): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }

    // Truy vấn cố định, chỉ cần một lượt lấy dữ liệu cho cả trang.
    $map = $pdo->query('SELECT `key`, `value` FROM `profile`')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $map;
}

function profile_val(array $profile, string $key, string $default = ''): string
{
    return array_key_exists($key, $profile) ? (string)$profile[$key] : $default;
}

function profile_json(array $profile, string $key, array $default = []): array
{
    if (!isset($profile[$key]) || $profile[$key] === '') {
        return $default;
    }
    $decoded = json_decode($profile[$key], true);
    return is_array($decoded) ? $decoded : $default;
}

function json_list(?string $json): array
{
    if (!$json) {
        return [];
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Tách email thành 3 phần để JS ghép khi hiển thị (hạn chế bot thu thập email).
 */
function split_email_parts(string $email): array
{
    $parts = explode('@', trim($email), 2);
    if (count($parts) !== 2) {
        return ['user' => '', 'domain' => '', 'tld' => ''];
    }
    $hostParts = explode('.', $parts[1]);
    $tld = count($hostParts) > 1 ? array_pop($hostParts) : '';
    return [
        'user'   => $parts[0],
        'domain' => implode('.', $hostParts),
        'tld'    => $tld,
    ];
}

/**
 * Vẽ biểu đồ cột SVG giữ nguyên phong cách Giai đoạn 1 từ khối ```chart.
 */
function render_bar_chart_svg(array $chart): string
{
    $title  = (string)($chart['title'] ?? 'Biểu đồ');
    $unit   = (string)($chart['unit'] ?? '');
    $labels = is_array($chart['labels'] ?? null) ? $chart['labels'] : [];
    $values = is_array($chart['values'] ?? null) ? $chart['values'] : [];

    $count = min(count($labels), count($values));
    if ($count === 0) {
        return '';
    }

    $w = 640;
    $h = 230;
    $padL = 42;
    $padR = 20;
    $padT = 26;
    $padB = 38;
    $innerW = $w - $padL - $padR;
    $innerH = $h - $padT - $padB;

    $numVals = array_map('floatval', array_slice($values, 0, $count));
    $maxVal = max(array_merge($numVals, [1.0]));
    $gap = $innerW / $count;
    $barW = min(48.0, $gap * 0.56);
    $gradId = 'vuduyChartGrad_' . substr(md5($title . implode(',', $labels)), 0, 8);

    $bars = '';
    for ($i = 0; $i < $count; $i++) {
        $val = $numVals[$i];
        $bh = ($val / $maxVal) * $innerH;
        $x = $padL + $i * $gap + ($gap - $barW) / 2;
        $y = $padT + ($innerH - $bh);
        $cx = $x + $barW / 2;
        $bars .= sprintf(
            '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="6" fill="url(#%s)" />' .
            '<text x="%.1f" y="%.1f" text-anchor="middle" font-size="12" font-weight="700" fill="currentColor">%s</text>' .
            '<text x="%.1f" y="%d" text-anchor="middle" font-size="11.5" fill="currentColor" opacity="0.75">%s</text>',
            $x, $y, $barW, $bh, $gradId,
            $cx, $y - 6, e((string)$values[$i]),
            $cx, $h - 14, e((string)$labels[$i])
        );
    }

    $heading = $unit !== '' ? e($title) . ' (' . e($unit) . ')' : e($title);

    return '<div class="chart-box">'
        . '<div style="font-weight:700; font-size:0.92rem; margin-bottom:10px;">' . $heading . '</div>'
        . '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($title) . '">'
        . '<defs><linearGradient id="' . $gradId . '" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0%" style="stop-color: var(--chart-1, #329DD2);"/>'
        . '<stop offset="100%" style="stop-color: var(--chart-2, #EB2F33);"/>'
        . '</linearGradient></defs>'
        . '<line x1="' . $padL . '" y1="' . ($padT + $innerH) . '" x2="' . ($w - $padR) . '" y2="' . ($padT + $innerH) . '" stroke="currentColor" stroke-opacity="0.25"/>'
        . $bars
        . '</svg></div>';
}

/**
 * Gửi các HTTP Security Headers ở tầng PHP (dự phòng khi hosting dùng Nginx hoặc tắt mod_headers).
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
}
send_security_headers();

/**
 * Lấy URL ảnh đầu tiên xuất hiện trong nội dung Markdown (dùng làm og:image fallback).
 */
function extract_first_markdown_image(string $markdown): ?string
{
    $noCode = (string)preg_replace('/```[\s\S]*?```/', '', $markdown);
    if (preg_match('/!\[[^\]]*\]\(([^)\s]+)\)/', $noCode, $m) === 1) {
        $src = safe_href(trim($m[1]));
        if ($src !== '' && $src !== '#') {
            return $src;
        }
    }
    return null;
}

/**
 * Định dạng nội tuyến Markdown SAU KHI đã escape toàn bộ HTML (chống XSS tuyệt đối).
 * Bảo vệ cả inline code (`...`) và công thức toán học ($...$, $$...$$) trước khi xử lý in đậm/nghiêng.
 */
function render_markdown_inline(string $text): string
{
    $safe = e($text);

    // 1. Tách inline code `...` trước để tránh bị định dạng nhầm bên trong
    $codeTokens = [];
    $safe = (string)preg_replace_callback('/`([^`]+)`/', static function (array $m) use (&$codeTokens): string {
        $idx = count($codeTokens);
        $codeTokens[$idx] = '<code>' . $m[1] . '</code>';
        return "\x00CODE{$idx}\x00";
    }, $safe);

    // 2. Tách công thức toán học KaTeX ($$...$$ và $...$) để dấu * nhân không bị hiểu nhầm là chữ nghiêng
    $mathTokens = [];
    $safe = (string)preg_replace_callback('/(?<!\\\\)\$\$(.+?)(?<!\\\\)\$\$/s', static function (array $m) use (&$mathTokens): string {
        $idx = count($mathTokens);
        $mathTokens[$idx] = '<span class="math-inline">$$' . $m[1] . '$$</span>';
        return "\x00MATH{$idx}\x00";
    }, $safe);

    $safe = (string)preg_replace_callback('/(?<!\\\\)\$([^\s$](?:[^$\n]*[^\s$])?)(?<!\\\\)\$(?!\d)/', static function (array $m) use (&$mathTokens): string {
        $idx = count($mathTokens);
        $mathTokens[$idx] = '<span class="math-inline">$' . $m[1] . '$</span>';
        return "\x00MATH{$idx}\x00";
    }, $safe);

    // 3. Ảnh ![alt](url) — kiểm tra safe_href
    $safe = (string)preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', static function (array $m): string {
        $src = safe_href(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
        if ($src === '#') {
            return $m[1];
        }
        return '<img src="' . e($src) . '" alt="' . $m[1] . '" style="max-width:100%; border-radius:10px; margin:10px 0;" loading="lazy" />';
    }, $safe);

    // 4. Liên kết [nhãn](url) — kiểm tra safe_href (chặn javascript:)
    $safe = (string)preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function (array $m): string {
        $rawHref = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        $href = safe_href($rawHref);
        $isExternal = preg_match('/^https?:\/\//i', $href) === 1;
        $extra = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
        return '<a href="' . e($href) . '"' . $extra . '>' . $m[1] . '</a>';
    }, $safe);

    // 5. In đậm **...** và in nghiêng *...*
    $safe = (string)preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $safe);
    $safe = (string)preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $safe);

    foreach ($mathTokens as $idx => $html) {
        $safe = str_replace("\x00MATH{$idx}\x00", $html, $safe);
    }
    foreach ($codeTokens as $idx => $html) {
        $safe = str_replace("\x00CODE{$idx}\x00", $html, $safe);
    }

    return $safe;
}

/**
 * Chuyển đổi Markdown sang HTML an toàn (PHP thuần, không cho phép HTML thô).
 * Tự nhóm mỗi phần ## vào thẻ <div class="article-section"> đúng chuẩn CSS GĐ1.
 */
function render_markdown(string $markdown): string
{
    $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
    $lines = explode("\n", $markdown);
    $total = count($lines);
    $html = '';
    $i = 0;
    $secIndex = 0;
    $inSection = false;

    while ($i < $total) {
        $line = $lines[$i];
        $trimmed = trim($line);

        if ($trimmed === '') {
            $i++;
            continue;
        }

        // 1. Tiêu đề cấp 2 (##) -> mở một .article-section mới
        if (preg_match('/^##\s+(.+)$/', $trimmed, $m)) {
            if ($inSection) {
                $html .= '</div>';
            }
            $secIndex++;
            $inSection = true;
            $html .= '<div class="article-section">';
            $html .= '<h2 id="muc-' . $secIndex . '">' . render_markdown_inline(trim($m[1])) . '</h2>';
            $i++;
            continue;
        }

        // Nếu bài viết có đoạn nội dung trước tiêu đề ## đầu tiên
        if (!$inSection) {
            $inSection = true;
            $html .= '<div class="article-section">';
        }

        // 2. Tiêu đề cấp 3 (###)
        if (preg_match('/^###\s+(.+)$/', $trimmed, $m)) {
            $html .= '<h3>' . render_markdown_inline(trim($m[1])) . '</h3>';
            $i++;
            continue;
        }

        // 2b. Khối công thức toán học KaTeX: $$ ... $$
        if (str_starts_with($trimmed, '$$')) {
            if ($trimmed !== '$$' && str_ends_with($trimmed, '$$') && strlen($trimmed) > 4) {
                $expr = trim(substr($trimmed, 2, -2));
                $html .= '<div class="math-block">$$' . e($expr) . '$$</div>';
                $i++;
                continue;
            }
            if ($trimmed === '$$') {
                $i++;
                $mathBuf = [];
                while ($i < $total && trim($lines[$i]) !== '$$') {
                    $mathBuf[] = $lines[$i];
                    $i++;
                }
                if ($i < $total && trim($lines[$i]) === '$$') {
                    $i++;
                }
                $html .= '<div class="math-block">$$' . "\n" . e(implode("\n", $mathBuf)) . "\n" . '$$</div>';
                continue;
            }
        }

        // 3. Khối mã nguồn / output / chart: ```lang
        if (preg_match('/^```([a-zA-Z0-9_-]*)\s*$/', $trimmed, $m)) {
            $lang = strtolower($m[1]);
            $i++;
            $buf = [];
            while ($i < $total && trim($lines[$i]) !== '```') {
                $buf[] = $lines[$i];
                $i++;
            }
            if ($i < $total && trim($lines[$i]) === '```') {
                $i++;
            }
            $codeText = implode("\n", $buf);

            if ($lang === 'chart') {
                $chartData = json_decode($codeText, true);
                if (is_array($chartData)) {
                    $html .= render_bar_chart_svg($chartData);
                }
            } elseif ($lang === 'output') {
                $html .= '<div class="code-card output-card">'
                    . '<div class="code-head"><span>Kết quả in ra (Output)</span></div>'
                    . '<pre><code>' . e($codeText) . '</code></pre>'
                    . '</div>';
            } else {
                $label = $lang !== '' ? 'Mã nguồn (' . strtoupper($lang) . ')' : 'Mã nguồn';
                $langAttr = $lang !== '' ? ' class="language-' . e($lang) . '" data-lang="' . e($lang) . '"' : ' data-lang="plaintext"';
                $html .= '<div class="code-card">'
                    . '<div class="code-head">'
                    . '<span>' . e($label) . '</span>'
                    . '<button class="copy-btn" type="button" data-copy-code>Sao chép</button>'
                    . '</div>'
                    . '<pre><code' . $langAttr . '>' . e($codeText) . '</code></pre>'
                    . '</div>';
            }
            continue;
        }

        // 4. Bảng Markdown (dòng hiện tại chứa | và dòng kế tiếp là | --- |)
        if (
            str_contains($trimmed, '|') &&
            $i + 1 < $total &&
            preg_match('/^\|?[\s:\-\|]+\|?$/', trim($lines[$i + 1])) &&
            str_contains($lines[$i + 1], '-')
        ) {
            $parseRow = static function (string $row): array {
                $row = trim(trim($row), '|');
                return array_map('trim', explode('|', $row));
            };

            $headers = $parseRow($trimmed);
            $i += 2;
            $rows = [];
            while ($i < $total && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                $rows[] = $parseRow($lines[$i]);
                $i++;
            }

            $html .= '<div class="data-table-wrap"><table class="data-table"><thead><tr>';
            foreach ($headers as $h) {
                $html .= '<th>' . render_markdown_inline($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($r as $cell) {
                    $html .= '<td>' . render_markdown_inline($cell) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></div>';
            continue;
        }

        // 5. Ghi chú / trích dẫn (> ...)
        if (str_starts_with($trimmed, '>')) {
            $quoteLines = [];
            while ($i < $total && str_starts_with(trim($lines[$i]), '>')) {
                $quoteLines[] = ltrim(substr(trim($lines[$i]), 1));
                $i++;
            }
            $html .= '<div class="note-box">' . render_markdown_inline(implode(' ', $quoteLines)) . '</div>';
            continue;
        }

        // 6. Danh sách không thứ tự (- hoặc *)
        if (preg_match('/^[-*]\s+(.+)$/', $trimmed)) {
            $html .= '<ul>';
            while ($i < $total && preg_match('/^[-*]\s+(.+)$/', trim($lines[$i]), $m)) {
                $html .= '<li>' . render_markdown_inline($m[1]) . '</li>';
                $i++;
            }
            $html .= '</ul>';
            continue;
        }

        // 7. Danh sách có thứ tự (1. 2. ...)
        if (preg_match('/^\d+\.\s+(.+)$/', $trimmed)) {
            $html .= '<ol>';
            while ($i < $total && preg_match('/^\d+\.\s+(.+)$/', trim($lines[$i]), $m)) {
                $html .= '<li>' . render_markdown_inline($m[1]) . '</li>';
                $i++;
            }
            $html .= '</ol>';
            continue;
        }

        // 8. Đoạn văn thông thường
        $paraLines = [];
        while ($i < $total) {
            $cur = trim($lines[$i]);
            if (
                $cur === '' ||
                str_starts_with($cur, '```') ||
                str_starts_with($cur, '$$') ||
                preg_match('/^#{2,3}\s+/', $cur) ||
                str_starts_with($cur, '>') ||
                preg_match('/^[-*]\s+/', $cur) ||
                preg_match('/^\d+\.\s+/', $cur)
            ) {
                break;
            }
            $paraLines[] = $cur;
            $i++;
        }
        // Dòng mở khối đang viết dở: luôn tiêu thụ ít nhất một dòng.
        if (!$paraLines) {
            $paraLines[] = $trimmed;
            $i++;
        }
        $html .= '<p>' . render_markdown_inline(implode(' ', $paraLines)) . '</p>';
    }

    if ($inSection) {
        $html .= '</div>';
    }

    return $html;
}

/**
 * Trích xuất mục lục (TOC) từ các tiêu đề cấp 2 (##) trong Markdown.
 */
function extract_markdown_toc(string $markdown): array
{
    $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
    $lines = explode("\n", $markdown);
    $inCode = false;
    $toc = [];
    $secIndex = 0;

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (str_starts_with($trimmed, '```')) {
            $inCode = !$inCode;
            continue;
        }
        if (!$inCode && preg_match('/^##\s+(.+)$/', $trimmed, $m)) {
            $secIndex++;
            $toc[] = [
                'id'    => 'muc-' . $secIndex,
                'title' => trim($m[1]),
            ];
        }
    }
    return $toc;
}

/**
 * Trả về tên miền gốc kèm giao thức (ưu tiên APP_URL trong .env, nếu trống sẽ tự phát hiện).
 * Ví dụ: http://localhost hoặc https://nvduy.id.vn
 */
function site_origin(): string
{
    $configured = rtrim(trim(env('APP_URL', '')), '/');
    if ($configured !== '' && preg_match('/^https?:\/\/[^\/\s]+/i', $configured, $m) === 1) {
        return $m[0];
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );

    $rawHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $host    = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $rawHost);
    if ($host === '' || $host === null) {
        $host = 'localhost';
    }

    return ($isHttps ? 'https://' : 'http://') . $host;
}

/**
 * Tạo đường dẫn tuyệt đối (https://domain/...) cho Canonical, Open Graph, Sitemap và robots.txt.
 */
function full_url(string $path = ''): string
{
    $configured = rtrim(trim(env('APP_URL', '')), '/');
    $clean      = ltrim($path, '/');

    // Nếu người dùng đã khai báo APP_URL đầy đủ trong .env (VD: https://nvduy.id.vn hoặc http://localhost/nvduy/public)
    if ($configured !== '' && preg_match('/^https?:\/\//i', $configured) === 1) {
        return $clean === '' ? $configured . '/' : $configured . '/' . $clean;
    }

    return site_origin() . url($path);
}

/**
 * Trả về URL chuẩn (canonical) cho trang hiện tại.
 */
function current_canonical_url(): string
{
    $uri  = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $path = parse_url($uri, PHP_URL_PATH);
    $path = is_string($path) && $path !== '' ? $path : '/';
    return site_origin() . $path;
}

// Dữ liệu cũ chưa có tên nhóm vẫn hiển thị, không ghi đè JSON trong migration.
function skill_group(array $skill): string
{
    $group = trim((string)($skill['group']??''));
    if ($group !== '') { return $group; }
    $name = normalize_vn((string)($skill['name']??''));
    if (preg_match('/\b(ai|agent|ml)\b|khai pha/', $name)) { return 'AI & dữ liệu'; }
    if (preg_match('/html|php|sql|web/', $name)) { return 'Web & CSDL'; }
    return 'Lập trình';
}
