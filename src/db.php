<?php
/**
 * =========================================================================
 * SRC/DB.PHP — ĐỌC CẤU HÌNH .ENV, BẢO MẬT HEADER & KẾT NỐI MYSQL QUA PDO
 * - Không ghi cứng mật khẩu trong mã nguồn
 * - Dùng Prepared Statements thật (ATTR_EMULATE_PREPARES => false)
 * - Tự tắt hiển thị lỗi PHP khi APP_DEBUG=false (chuẩn Hosting thật)
 * - Gửi đầy đủ Security Headers (CSP, X-Frame-Options, nosniff, Referrer, Permissions)
 * =========================================================================
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

/**
 * Đọc tệp .env nằm ở thư mục gốc dự án (nvduy/.env) một lần duy nhất.
 */
function env_all(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    // Bản hosting dùng PHP trả về mảng. Bản chạy cục bộ vẫn đọc .env.
    $hostFile = __DIR__ . '/config.php';
    if (is_readable($hostFile)) {
        ini_set('display_errors', '0');
        $values = require $hostFile;
        if (is_array($values)) {
            foreach ($values as $key => $value) {
                if (is_string($key) && is_scalar($value)) $cache[$key] = (string)$value;
            }
        }
        return $cache;
    }
    $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($envFile)) {
        return $cache;
    }

    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $cache;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));

        $len = strlen($val);
        if (
            $len >= 2 &&
            (($val[0] === '"' && $val[$len - 1] === '"') ||
             ($val[0] === "'" && $val[$len - 1] === "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        $cache[$key] = $val;
    }

    return $cache;
}

/**
 * Lấy một biến cấu hình từ .env.
 */
function env(string $key, string $default = ''): string
{
    $all = env_all();
    return array_key_exists($key, $all) ? $all[$key] : $default;
}

/**
 * Kiểm tra có đang bật chế độ gỡ lỗi hay không.
 */
function is_debug(): bool
{
    return strtolower(env('APP_DEBUG', 'false')) === 'true';
}

// Thiết lập hiển thị/ghi log lỗi theo APP_DEBUG
if (is_debug()) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

// Gửi các HTTP Security Headers trước khi xuất nội dung
if (!headers_sent()) {
    @header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; " .
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net; " .
        "font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net data:; " .
        "img-src 'self' data: https:; " .
        "connect-src 'self'; " .
        "frame-ancestors 'self'; " .
        "base-uri 'self'; " .
        "form-action 'self'"
    );
}

/**
 * Trả về đối tượng kết nối PDO dùng chung (Singleton).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (env('DB_NAME') === '' || env('DB_USER') === '' || env('DB_HOST') === '') {
        http_response_code(503);
        exit('Chưa cấu hình kết nối dữ liệu. Xem hướng dẫn cài đặt đi kèm bản phát hành.');
    }
    $host = env('DB_HOST', '127.0.0.1');
    $port = env('DB_PORT', '3306');
    $name = env('DB_NAME', 'nvduy_portfolio');
    $user = env('DB_USER', 'root');
    $pass = env('DB_PASS', '');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->prepare("SET time_zone = '+07:00'")->execute();
        return $pdo;
    } catch (PDOException $ex) {
        error_log('[NVDUY_DB_ERROR] ' . $ex->getMessage());
        http_response_code(500);
        if (is_debug()) {
            exit('Không thể kết nối cơ sở dữ liệu: ' . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
        exit('Hệ thống đang tạm gián đoạn kết nối cơ sở dữ liệu. Vui lòng thử lại sau.');
    }
}

function db_query(PDO $pdo, string $sql, array $params = []): PDOStatement
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

