<?php
/**
 * ENDPOINT XEM TRƯỚC MARKDOWN (/admin/preview.php)
 * - Nhận POST (kèm CSRF) và trả về HTML đã render bằng đúng hàm render_markdown()
 * - Đảm bảo kết quả xem trước giống 100% bài viết công khai (kể cả code, bảng, biểu đồ SVG)
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';

start_secure_session();
header('Content-Type: application/json; charset=UTF-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$token = (string)($_POST['csrf_token'] ?? '');
if (!verify_csrf($token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Mã bảo mật CSRF không hợp lệ. Vui lòng tải lại trang.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$markdown = (string)($_POST['content'] ?? '');
if (strlen($markdown)>1600000) {
    http_response_code(413);
    echo json_encode(['ok'=>false,'message'=>'Nội dung quá dài để xem trước.']);
    exit;
}
$html     = trim($markdown) !== ''
    ? render_markdown($markdown)
    : '<p class="muted">Chưa có nội dung Markdown để xem trước.</p>';
$toc      = extract_markdown_toc($markdown);

echo json_encode([
    'ok'   => true,
    'html' => $html,
    'toc'  => $toc,
], JSON_UNESCAPED_UNICODE);
