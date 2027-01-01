<?php
/**
 * TẢI TỆP ĐÍNH KÈM AN TOÀN
 * - Chỉ cho tải tệp gắn với bài viết ở trạng thái 'đăng'
 * - Chặn path traversal bằng basename() và realpath()
 * - Ép tải xuống (attachment), không cho trình duyệt tự thực thi tệp
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(404);
    exit('Không tìm thấy tệp.');
}

$pdo = db();
$stmt = $pdo->prepare(
    "SELECT f.original_name, f.stored_name
     FROM files f
     INNER JOIN posts p ON p.id = f.post_id
     WHERE f.id = :id AND p.status = 'đăng' AND (p.published_at IS NULL OR p.published_at<=NOW())
     LIMIT 1"
);
$stmt->execute([':id' => $id]);
$file = $stmt->fetch();

if (!$file) {
    http_response_code(404);
    exit('Tệp không tồn tại hoặc không thuộc bài viết công khai.');
}

$uploadsDir = realpath(__DIR__ . '/uploads');
$storedName = basename((string)$file['stored_name']);
$fullPath   = $uploadsDir ? realpath($uploadsDir . DIRECTORY_SEPARATOR . $storedName) : false;

if (!$uploadsDir || !$fullPath || !str_starts_with($fullPath, $uploadsDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
    http_response_code(404);
    exit('Không tìm thấy tệp trên máy chủ.');
}

// Làm sạch tên gốc khi đưa vào header Content-Disposition
$downloadName = preg_replace('/[^\w.\-\p{L} ]+/u', '_', (string)$file['original_name']);
$downloadName = trim((string)$downloadName) !== '' ? $downloadName : $storedName;

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($fullPath);
exit;
