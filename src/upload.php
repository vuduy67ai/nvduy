<?php
/**
 * =========================================================================
 * SRC/UPLOAD.PHP — TẠO SLUG TIẾNG VIỆT & XỬ LÝ TỆP ĐÍNH KÈM AN TOÀN
 * - Hỗ trợ tải lên: csv, xlsx, py, ipynb, pdf, png, jpg, jpeg, webp, txt, json
 * - Kiểm tra kích thước tối đa (10 MB), whitelist đuôi tệp, MIME thực tế (finfo)
 * - Ảnh kiểm tra thêm bằng getimagesize()
 * - Đổi tên tệp ngẫu nhiên trước khi lưu vào public/uploads/
 * =========================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

const UPLOAD_MAX_BYTES = 10485760; // 10 MB

const UPLOAD_ALLOWED_EXTENSIONS = [
    'csv', 'xlsx', 'py', 'ipynb', 'pdf',
    'png', 'jpg', 'jpeg', 'webp',
    'txt', 'json',
];

const UPLOAD_IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

/**
 * Chuyển chuỗi tiếng Việt có dấu thành slug URL sạch (a-z, 0-9, dấu gạch nối).
 */
function slugify(string $text): string
{
    $clean = normalize_vn($text);
    $clean = (string)preg_replace('/[^a-z0-9]+/', '-', $clean);
    $clean = trim($clean, '-');
    $clean = (string)preg_replace('/-+/', '-', $clean);
    return $clean !== '' ? substr($clean, 0, 180) : 'muc-' . date('Ymd-His');
}

/**
 * Đảm bảo slug duy nhất trong bảng posts hoặc categories (tự nối -2, -3 nếu trùng).
 */
function ensure_unique_slug(PDO $pdo, string $table, string $rawSlug, ?int $excludeId = null): string
{
    if (!in_array($table, ['posts', 'categories', 'series'], true)) {
        throw new InvalidArgumentException('Bảng không hợp lệ cho ensure_unique_slug.');
    }

    $base = slugify($rawSlug);
    $candidate = $base;
    $suffix = 2;

    while (true) {
        if ($excludeId !== null && $excludeId > 0) {
            $stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE slug = :slug AND id <> :id LIMIT 1");
            $stmt->execute([':slug' => $candidate, ':id' => $excludeId]);
        } else {
            $stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE slug = :slug LIMIT 1");
            $stmt->execute([':slug' => $candidate]);
        }

        if (!$stmt->fetch()) {
            return $candidate;
        }

        $candidate = $base . '-' . $suffix;
        $suffix++;
    }
}

/**
 * Ước lượng thời gian đọc bài viết (phút) dựa trên số từ (~200 từ/phút).
 */
function estimate_read_time(string $markdown): int
{
    $plain = (string)preg_replace('/```[\s\S]*?```/', ' ', $markdown);
    $plain = (string)preg_replace('/[#*`>\-\[\]\(\)|_]/', ' ', $plain);
    $words = preg_split('/\s+/u', trim($plain), -1, PREG_SPLIT_NO_EMPTY);
    $count = is_array($words) ? count($words) : 0;
    return max(1, (int)ceil($count / 200));
}

/**
 * Kiểm tra tên tệp có phải định dạng ảnh cho phép hiển thị trực tiếp hay không.
 */
function is_image_filename(string $filename): bool
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, UPLOAD_IMAGE_EXTENSIONS, true);
}

/**
 * Đường dẫn thư mục public/uploads/.
 */
function uploads_dir_path(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads';
}

/**
 * Giải quyết đường dẫn vật lý an toàn của một tệp đã lưu (chặn path traversal).
 */
function resolve_uploaded_file_path(string $storedName): ?string
{
    $baseDir = realpath(uploads_dir_path());
    if (!$baseDir) {
        return null;
    }
    $safeName = basename($storedName);
    if ($safeName === '' || $safeName === '.' || $safeName === '..') {
        return null;
    }
    $fullPath = realpath($baseDir . DIRECTORY_SEPARATOR . $safeName);
    if (!$fullPath || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
        return null;
    }
    return $fullPath;
}

/**
 * Tạo chuỗi Markdown gợi ý cho tệp (ảnh -> ![...], tài liệu -> [⬇ ...]).
 */
function build_file_markdown(array $fileRow): string
{
    $orig   = str_replace(['[', ']', "\r", "\n"], '', (string)($fileRow['original_name'] ?? 'tep'));
    $stored = basename((string)($fileRow['stored_name'] ?? ''));
    $id     = (int)($fileRow['id'] ?? 0);

    if (is_image_filename($stored)) {
        return '![' . $orig . '](' . url('uploads/' . rawurlencode($stored)) . ')';
    }
    return '[⬇ Tải ' . $orig . '](' . url('download.php?id=' . $id) . ')';
}

/**
 * Kiểm tra MIME thực tế có phù hợp với phần mở rộng hay không.
 */
function is_mime_allowed_for_ext(string $ext, string $mime): bool
{
    $mime = strtolower(trim($mime));
    $map = [
        'png'   => ['image/png'],
        'jpg'   => ['image/jpeg'],
        'jpeg'  => ['image/jpeg'],
        'webp'  => ['image/webp'],
        'pdf'   => ['application/pdf', 'application/x-pdf'],
        'xlsx'  => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'csv'   => [
            'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
            'text/x-csv', 'application/octet-stream',
        ],
        'py'    => [
            'text/x-python', 'text/x-script.python', 'text/plain',
            'application/x-python-code', 'application/octet-stream',
        ],
        'ipynb' => [
            'application/json', 'text/plain', 'application/x-ipynb+json',
            'application/octet-stream',
        ],
        'json'  => ['application/json', 'text/plain'],
        'txt'   => ['text/plain'],
    ];

    if (!isset($map[$ext])) {
        return false;
    }
    return in_array($mime, $map[$ext], true);
}

/**
 * Tải lên 1 tệp an toàn vào public/uploads/ và lưu bản ghi vào bảng files.
 * Trả về ['ok' => bool, 'message' => string, 'file' => ?array].
 */
function handle_file_upload(array $fileInput, PDO $pdo, ?int $postId = null): array
{
    $errCode = (int)($fileInput['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'message' => 'Bạn chưa chọn tệp nào để tải lên.', 'file' => null];
    }

    if ($errCode !== UPLOAD_ERR_OK) {
        $errMessages = [
            UPLOAD_ERR_INI_SIZE   => 'Tệp vượt quá giới hạn upload_max_filesize của máy chủ PHP.',
            UPLOAD_ERR_FORM_SIZE  => 'Tệp vượt quá dung lượng tối đa cho phép.',
            UPLOAD_ERR_PARTIAL    => 'Tệp chỉ được tải lên một phần. Vui lòng thử lại.',
            UPLOAD_ERR_NO_TMP_DIR => 'Máy chủ thiếu thư mục tạm để tải tệp.',
            UPLOAD_ERR_CANT_WRITE => 'Không thể ghi tệp tạm lên đĩa.',
            UPLOAD_ERR_EXTENSION  => 'Tiện ích PHP đã chặn việc tải tệp lên.',
        ];
        return [
            'ok'      => false,
            'message' => $errMessages[$errCode] ?? 'Lỗi không xác định khi tải tệp lên.',
            'file'    => null,
        ];
    }

    $tmpPath = (string)($fileInput['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'message' => 'Tệp tải lên không hợp lệ.', 'file' => null];
    }

    $size = (int)($fileInput['size'] ?? 0);
    if ($size <= 0) {
        return ['ok' => false, 'message' => 'Tệp rỗng (0 byte), không thể tải lên.', 'file' => null];
    }
    if ($size > UPLOAD_MAX_BYTES) {
        return ['ok' => false, 'message' => 'Tệp vượt quá giới hạn tối đa ' . format_file_size(UPLOAD_MAX_BYTES) . '.', 'file' => null];
    }

    // Làm sạch tên gốc & kiểm tra phần mở rộng theo whitelist
    $rawName      = basename((string)($fileInput['name'] ?? ''));
    $originalName = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', '', $rawName));
    if ($originalName === '') {
        return ['ok' => false, 'message' => 'Tên tệp không hợp lệ.', 'file' => null];
    }
    if (mb_strlen($originalName, 'UTF-8') > 200) {
        $originalName = mb_substr($originalName, 0, 200, 'UTF-8');
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, UPLOAD_ALLOWED_EXTENSIONS, true)) {
        return [
            'ok'      => false,
            'message' => 'Định dạng .' . $ext . ' không được phép. Chỉ hỗ trợ: ' . implode(', ', UPLOAD_ALLOWED_EXTENSIONS) . '.',
            'file'    => null,
        ];
    }

    // Kiểm tra MIME thực tế bằng finfo (nếu máy chủ có extension fileinfo)
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = (string)finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
            if ($detectedMime !== '' && !is_mime_allowed_for_ext($ext, $detectedMime)) {
                return [
                    'ok'      => false,
                    'message' => "Nội dung tệp không khớp với định dạng .{$ext} (MIME phát hiện: {$detectedMime}).",
                    'file'    => null,
                ];
            }
        }
    }

    // Nếu là ảnh: xác minh cấu trúc ảnh hợp lệ bằng getimagesize()
    if (in_array($ext, UPLOAD_IMAGE_EXTENSIONS, true)) {
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            return ['ok' => false, 'message' => 'Tệp ảnh bị lỗi hoặc không phải ảnh hợp lệ.', 'file' => null];
        }
    }

    // Nếu gắn với post_id: kiểm tra bài viết có tồn tại
    if ($postId !== null && $postId > 0) {
        $chk = $pdo->prepare('SELECT id FROM posts WHERE id = :id LIMIT 1');
        $chk->execute([':id' => $postId]);
        if (!$chk->fetch()) {
            $postId = null;
        }
    } else {
        $postId = null;
    }

    // Đảm bảo thư mục public/uploads/ tồn tại và ghi được
    $uploadsDir = uploads_dir_path();
    if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0755, true)) {
        return ['ok' => false, 'message' => 'Không thể tạo thư mục lưu tệp public/uploads/.', 'file' => null];
    }
    if (!is_writable($uploadsDir)) {
        return ['ok' => false, 'message' => 'Thư mục public/uploads/ chưa có quyền ghi.', 'file' => null];
    }

    // Tạo tên tệp ngẫu nhiên an toàn
    $storedName = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath   = $uploadsDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'message' => 'Không thể lưu tệp vào thư mục uploads/.', 'file' => null];
    }

    @chmod($destPath, 0644);

    // Tự động thu nhỏ ảnh lớn (> 1920px) để tối ưu tốc độ tải trang
    $resizeNote = '';
    if (in_array($ext, UPLOAD_IMAGE_EXTENSIONS, true)) {
        $resized = auto_resize_uploaded_image($destPath, $ext, 1920, 1920, 85);
        clearstatcache(true, $destPath);
        $size = (int)filesize($destPath);
        if ($resized !== null) {
            $resizeNote = ' (đã tối ưu kích thước còn ' . $resized['width'] . '×' . $resized['height'] . 'px)';
        }
    }

    try {
        $ins = $pdo->prepare(
            'INSERT INTO files (original_name, stored_name, size, post_id) VALUES (:orig, :stored, :size, :post_id)'
        );
        $ins->execute([
            ':orig'    => $originalName,
            ':stored'  => $storedName,
            ':size'    => $size,
            ':post_id' => $postId,
        ]);
        $newId = (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        @unlink($destPath);
        error_log('[NVDUY_UPLOAD] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Lỗi khi lưu thông tin tệp vào cơ sở dữ liệu.', 'file' => null];
    }

    return [
        'ok'      => true,
        'message' => 'Đã tải lên tệp "' . $originalName . '" thành công' . $resizeNote . '.',
        'file'    => [
            'id'            => $newId,
            'original_name' => $originalName,
            'stored_name'   => $storedName,
            'size'          => $size,
            'post_id'       => $postId,
        ],
    ];
}

/**
 * Xóa tệp khỏi bảng files và xóa tệp vật lý trong public/uploads/.
 */
function delete_uploaded_file(PDO $pdo, int $fileId): array
{
    $stmt = $pdo->prepare('SELECT id, original_name, stored_name FROM files WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $fileId]);
    $file = $stmt->fetch();

    if (!$file) {
        return ['ok' => false, 'message' => 'Không tìm thấy tệp cần xóa.'];
    }

    $del = $pdo->prepare('DELETE FROM files WHERE id = :id');
    $del->execute([':id' => $fileId]);

    $absPath = resolve_uploaded_file_path((string)$file['stored_name']);
    if ($absPath !== null && is_file($absPath)) {
        @unlink($absPath);
    }

    return ['ok' => true, 'message' => 'Đã xóa tệp "' . $file['original_name'] . '".'];
}

/**
 * Tải lên ảnh bìa dự án vào public/uploads/ (chỉ cho phép png, jpg, jpeg, webp; tối đa 5 MB).
 * Trả về ['ok' => bool, 'message' => string, 'filename' => ?string].
 */
function handle_cover_image_upload(array $fileInput): array
{
    $errCode = (int)($fileInput['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'message' => 'Không có ảnh bìa nào được chọn.', 'filename' => null];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'Lỗi khi tải ảnh bìa lên (mã lỗi: ' . $errCode . ').', 'filename' => null];
    }

    $tmpPath = (string)($fileInput['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'message' => 'Tệp ảnh bìa không hợp lệ.', 'filename' => null];
    }

    $maxCoverBytes = 5242880; // 5 MB
    $size = (int)($fileInput['size'] ?? 0);
    if ($size <= 0 || $size > $maxCoverBytes) {
        return ['ok' => false, 'message' => 'Ảnh bìa phải có dung lượng từ 1 byte đến tối đa 5 MB.', 'filename' => null];
    }

    $rawName = basename((string)($fileInput['name'] ?? ''));
    $ext     = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
    if (!in_array($ext, UPLOAD_IMAGE_EXTENSIONS, true)) {
        return ['ok' => false, 'message' => 'Ảnh bìa chỉ hỗ trợ định dạng: png, jpg, jpeg, webp.', 'filename' => null];
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string)finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
            if ($mime !== '' && !is_mime_allowed_for_ext($ext, $mime)) {
                return ['ok' => false, 'message' => "Tệp tải lên không đúng định dạng ảnh .{$ext} (MIME: {$mime}).", 'filename' => null];
            }
        }
    }

    $info = @getimagesize($tmpPath);
    $types = ['png'=>IMAGETYPE_PNG,'webp'=>IMAGETYPE_WEBP,'jpg'=>IMAGETYPE_JPEG,'jpeg'=>IMAGETYPE_JPEG];
    if (!$info || $info[2] !== $types[$ext] || !$info[0] || !$info[1]) {
        return ['ok' => false, 'message' => 'Tệp tải lên bị lỗi hoặc không phải ảnh hợp lệ.', 'filename' => null];
    }

    $uploadsDir = uploads_dir_path();
    if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0755, true)) {
        return ['ok' => false, 'message' => 'Không thể tạo thư mục public/uploads/.', 'filename' => null];
    }
    if (!is_writable($uploadsDir)) {
        return ['ok' => false, 'message' => 'Thư mục public/uploads/ chưa có quyền ghi.', 'filename' => null];
    }

    if ($info[0] * $info[1] > 16000000 || max($info[0], $info[1]) > 8192) {
        return ['ok'=>false, 'message'=>'Ảnh quá lớn. Hãy giảm xuống tối đa 16 triệu điểm ảnh và 8192 px mỗi cạnh.', 'filename'=>null];
    }
    $storedName = 'proj_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destPath   = $uploadsDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'message' => 'Không thể lưu ảnh bìa vào thư mục uploads/.', 'filename' => null];
    }

    @chmod($destPath, 0644);
    // Chỉ thay tệp gốc nếu GD ghi được bản tối ưu hoàn chỉnh, nhỏ hơn.
    $temp = $destPath.'.resize';
    $limit = trim((string)ini_get('memory_limit'));
    $bytes = (int)$limit * (['k'=>1024, 'm'=>1048576, 'g'=>1073741824][strtolower(substr($limit,-1))] ?? 1);
    $estimate = $info[0] * $info[1] * 11 + 20 * 1048576;
    if (function_exists('imagecreatetruecolor') && ($bytes <= 0 || memory_get_usage(true)+$estimate < $bytes)
        && max($info[0]/1600, $info[1]/1200) > 1 && @copy($destPath, $temp)) {
        try {
            auto_resize_uploaded_image($temp, $ext, 1600, 1200, 85);
            clearstatcache(true, $temp);
            if (@filesize($temp) < $size && @getimagesize($temp)) @rename($temp, $destPath);
        } catch (Throwable $e) {
            error_log('[NVDUY_MEDIA_RESIZE] '.$e->getMessage());
        } finally {
            if (is_file($temp)) @unlink($temp);
        }
    }
    return ['ok' => true, 'message' => 'Đã tải lên ảnh bìa thành công.', 'filename' => $storedName];
}

/**
 * Tự động thu nhỏ ảnh lớn (png, jpg, jpeg, webp) giữ nguyên tỷ lệ & độ trong suốt.
 * Trả về ['width' => int, 'height' => int] nếu có thu nhỏ, ngược lại null.
 */
function auto_resize_uploaded_image(
    string $filePath,
    string $ext,
    int $maxWidth = 1920,
    int $maxHeight = 1920,
    int $quality = 85
): ?array {
    if (!function_exists('getimagesize') || !function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
        return null;
    }

    $info = @getimagesize($filePath);
    if ($info === false) {
        return null;
    }

    $origW = (int)$info[0];
    $origH = (int)$info[1];
    $type  = (int)$info[2];

    if ($origW <= 0 || $origH <= 0) {
        return null;
    }

    $src = match ($type) {
        IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($filePath) : false,
        IMAGETYPE_PNG  => function_exists('imagecreatefrompng')  ? @imagecreatefrompng($filePath)  : false,
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filePath) : false,
        default        => false,
    };

    if ($src === false) {
        return null;
    }

    // Sửa hướng xoay EXIF cho ảnh chụp từ điện thoại (JPEG)
    $rotated = false;
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($filePath);
        $orientation = (int)($exif['Orientation'] ?? 1);
        if ($orientation === 3) {
            $tmp = @imagerotate($src, 180, 0);
            if ($tmp !== false) { imagedestroy($src); $src = $tmp; $rotated = true; }
        } elseif ($orientation === 6) {
            $tmp = @imagerotate($src, -90, 0);
            if ($tmp !== false) { imagedestroy($src); $src = $tmp; $rotated = true; }
        } elseif ($orientation === 8) {
            $tmp = @imagerotate($src, 90, 0);
            if ($tmp !== false) { imagedestroy($src); $src = $tmp; $rotated = true; }
        }
        if ($rotated) {
            $origW = imagesx($src);
            $origH = imagesy($src);
        }
    }

    // Nếu ảnh đã nhỏ hơn ngưỡng tối đa và không cần xoay EXIF -> giữ nguyên gốc
    if ($origW <= $maxWidth && $origH <= $maxHeight && !$rotated) {
        imagedestroy($src);
        return null;
    }

    $ratio = min($maxWidth / $origW, $maxHeight / $origH, 1.0);
    $newW  = max(1, (int)round($origW * $ratio));
    $newH  = max(1, (int)round($origH * $ratio));

    $dst = imagecreatetruecolor($newW, $newH);
    if ($dst === false) {
        imagedestroy($src);
        return null;
    }

    if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
    }

    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

    $saved = match ($type) {
        IMAGETYPE_JPEG => function_exists('imagejpeg') ? @imagejpeg($dst, $filePath, $quality) : false,
        IMAGETYPE_PNG  => function_exists('imagepng')  ? @imagepng($dst, $filePath, 6) : false,
        IMAGETYPE_WEBP => function_exists('imagewebp') ? @imagewebp($dst, $filePath, $quality) : false,
        default        => false,
    };

    imagedestroy($src);
    imagedestroy($dst);

    return $saved ? ['width' => $newW, 'height' => $newH] : null;
}

/**
 * Xóa an toàn tệp ảnh bìa dự án trong public/uploads/ (chỉ xóa tệp thật sự nằm trong uploads/).
 */
function delete_cover_image(?string $storedName): void
{
    $name = trim((string)($storedName ?? ''));
    if ($name === '') {
        return;
    }
    $absPath = resolve_uploaded_file_path($name);
    if ($absPath !== null && is_file($absPath)) {
        @unlink($absPath);
    }
}
