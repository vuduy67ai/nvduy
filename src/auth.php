<?php
/**
 * =========================================================================
 * SRC/AUTH.PHP — XÁC THỰC QUẢN TRỊ, SESSION AN TOÀN, CSRF & CHỐNG BRUTE-FORCE
 * - Dùng password_verify() / password_hash() chuẩn PHP
 * - Khóa tạm thời 15 phút sau 5 lần đăng nhập sai liên tiếp
 * - Chống Session Fixation (session_regenerate_id), hết phiên sau 30 phút rảnh
 * - Chống CSRF cho mọi form POST quản trị (kể cả Đăng xuất)
 * =========================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

const ADMIN_MAX_FAILED_ATTEMPTS = 5;
const ADMIN_LOCK_MINUTES        = 15;
const ADMIN_IDLE_TIMEOUT        = 1800; // 30 phút không thao tác

/**
 * Kiểm tra kết nối hiện tại có đang dùng HTTPS hay không.
 */
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

/**
 * Gửi header cấm cache và cấm công cụ tìm kiếm lập chỉ mục cho khu vực quản trị.
 */
function send_admin_headers(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
    }
}

/**
 * Khởi tạo Session với cấu hình cookie bảo mật chặt chẽ.
 */
function start_secure_session(): void
{
    send_admin_headers();

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    session_name('nvduy_admin_sid');
    session_set_cookie_params([
        'lifetime' => 0, // Hết hạn khi đóng trình duyệt
        'path'     => '/',
        'domain'   => '',
        'secure'   => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Kiểm tra hết thời gian chờ (idle timeout) nếu đang đăng nhập
    if (!empty($_SESSION['admin_user'])) {
        $last = (int)($_SESSION['last_activity'] ?? 0);
        if ($last > 0 && (time() - $last) > ADMIN_IDLE_TIMEOUT) {
            unset($_SESSION['admin_user'], $_SESSION['last_activity']);
            session_regenerate_id(true);
            set_flash('warning', 'Phiên đăng nhập đã hết hạn sau 30 phút không thao tác. Vui lòng đăng nhập lại.');
            return;
        }
        $_SESSION['last_activity'] = time();
    }
}

/**
 * Lưu thông báo tạm thời (hiển thị 1 lần sau khi chuyển hướng - PRG).
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    if (!isset($_SESSION['flashes']) || !is_array($_SESSION['flashes'])) {
        $_SESSION['flashes'] = [];
    }
    $_SESSION['flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Lấy toàn bộ thông báo tạm thời và xóa khỏi session ngay lập tức.
 */
function get_flashes(): array
{
    start_secure_session();
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Tạo hoặc lấy CSRF token trong phiên hiện tại.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Tạo thẻ input ẩn chứa CSRF token để đặt trong mọi form POST.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '" />';
}

/**
 * Xác minh CSRF token từ request POST bằng so sánh an toàn thời gian hằng (hash_equals).
 */
function verify_csrf(?string $token): bool
{
    start_secure_session();
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '' || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($expected, $token);
}

/**
 * Lấy thông tin tài khoản quản trị đang đăng nhập (hoặc null nếu chưa đăng nhập).
 */
function current_admin(): ?array
{
    start_secure_session();
    if (!empty($_SESSION['admin_user']) && is_array($_SESSION['admin_user'])) {
        return $_SESSION['admin_user'];
    }
    return null;
}

function is_logged_in(): bool
{
    return current_admin() !== null;
}

/**
 * Chuyển hướng an toàn nội bộ (tương thích PHP 8.0+).
 */
function redirect_to(string $relativePath): void
{
    header('Location: ' . url($relativePath));
    exit;
}

/**
 * Bắt buộc đăng nhập ở đầu mọi trang quản trị.
 */
function require_admin(): array
{
    $admin = current_admin();
    if ($admin === null) {
        set_flash('info', 'Vui lòng đăng nhập để truy cập trang quản trị.');
        redirect_to('admin/login.php');
    }
    return $admin;
}

/**
 * Xử lý đăng nhập + đếm số lần sai + khóa tạm thời chống brute-force.
 * Trả về ['ok' => bool, 'message' => string].
 */
function attempt_login(PDO $pdo, string $username, string $password): array
{
    start_secure_session();

    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['ok' => false, 'message' => 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, password_hash, failed_attempts, locked_until FROM users WHERE username = :username LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    // Nếu không tìm thấy user, vẫn chạy password_verify giả để hạn chế đo thời gian phản hồi
    if (!$user) {
        password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        return ['ok' => false, 'message' => 'Tên đăng nhập hoặc mật khẩu không đúng.'];
    }

    // Kiểm tra tài khoản có đang bị khóa tạm thời không
    $prevAttempts = (int)$user['failed_attempts'];
    if (!empty($user['locked_until'])) {
        $lockedTs = strtotime((string)$user['locked_until']);
        if ($lockedTs !== false && $lockedTs > time()) {
            $remainMin = (int)ceil(($lockedTs - time()) / 60);
            return [
                'ok'      => false,
                'message' => "Tài khoản đang tạm khóa do nhập sai nhiều lần. Vui lòng thử lại sau khoảng {$remainMin} phút.",
            ];
        }
        // Thời gian khóa trước đó đã hết -> đặt lại lượt đếm về 0 cho chu kỳ mới
        $prevAttempts = 0;
    }

    // Kiểm tra mật khẩu bằng password_verify
    if (!password_verify($password, (string)$user['password_hash'])) {
        $attempts = $prevAttempts + 1;

        if ($attempts >= ADMIN_MAX_FAILED_ATTEMPTS) {
            $lockedUntil = date('Y-m-d H:i:s', time() + (ADMIN_LOCK_MINUTES * 60));
            $upd = $pdo->prepare(
                'UPDATE users SET failed_attempts = :attempts, locked_until = :locked_until WHERE id = :id'
            );
            $upd->execute([
                ':attempts'     => $attempts,
                ':locked_until' => $lockedUntil,
                ':id'           => (int)$user['id'],
            ]);
            error_log("[NVDUY_AUTH] Locked account '{$username}' for " . ADMIN_LOCK_MINUTES . ' minutes.');
            return [
                'ok'      => false,
                'message' => 'Bạn đã nhập sai ' . ADMIN_MAX_FAILED_ATTEMPTS . ' lần liên tiếp. Tài khoản bị tạm khóa trong ' . ADMIN_LOCK_MINUTES . ' phút.',
            ];
        }

        $upd = $pdo->prepare(
            'UPDATE users SET failed_attempts = :attempts, locked_until = NULL WHERE id = :id'
        );
        $upd->execute([
            ':attempts' => $attempts,
            ':id'       => (int)$user['id'],
        ]);

        $left = ADMIN_MAX_FAILED_ATTEMPTS - $attempts;
        return [
            'ok'      => false,
            'message' => "Tên đăng nhập hoặc mật khẩu không đúng (còn {$left} lần thử trước khi tạm khóa).",
        ];
    }

    // Đăng nhập thành công: đặt lại bộ đếm sai & tự nâng cấp hash nếu PHP có thuật toán mới hơn
    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL, password_hash = :hash WHERE id = :id'
        );
        $upd->execute([':hash' => $newHash, ':id' => (int)$user['id']]);
    } else {
        $upd = $pdo->prepare(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = :id'
        );
        $upd->execute([':id' => (int)$user['id']]);
    }

    // Tái tạo Session ID để chống Session Fixation và làm mới CSRF token
    session_regenerate_id(true);
    $_SESSION['admin_user'] = [
        'id'       => (int)$user['id'],
        'username' => (string)$user['username'],
        'login_at' => time(),
    ];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token']    = bin2hex(random_bytes(32));

    return ['ok' => true, 'message' => 'Đăng nhập thành công.'];
}

/**
 * Đăng xuất và hủy sạch session + cookie trên trình duyệt.
 */
function logout_admin(): void
{
    start_secure_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool)$params['secure'],
                'httponly' => (bool)$params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    session_destroy();
}

/**
 * Đổi mật khẩu quản trị với kiểm tra mật khẩu cũ & độ mạnh tối thiểu.
 */
function change_admin_password(
    PDO $pdo,
    int $userId,
    string $currentPassword,
    string $newPassword,
    string $confirmPassword
): array {
    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        return ['ok' => false, 'message' => 'Vui lòng điền đầy đủ các ô mật khẩu.'];
    }

    if ($newPassword !== $confirmPassword) {
        return ['ok' => false, 'message' => 'Mật khẩu mới và mật khẩu xác nhận không khớp.'];
    }

    $weakList = ['admin', 'admin123', '12345678', '123456789', 'password', 'password123', 'qwerty123'];
    if (strlen($newPassword) < 8 || in_array(strtolower($newPassword), $weakList, true)) {
        return ['ok' => false, 'message' => 'Mật khẩu mới phải có ít nhất 8 ký tự và không thuộc danh sách mật khẩu yếu phổ biến.'];
    }

    if ($currentPassword === $newPassword) {
        return ['ok' => false, 'message' => 'Mật khẩu mới không được trùng với mật khẩu hiện tại.'];
    }

    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($currentPassword, (string)$row['password_hash'])) {
        return ['ok' => false, 'message' => 'Mật khẩu hiện tại không chính xác.'];
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
    $upd->execute([
        ':hash' => $newHash,
        ':id'   => $userId,
    ]);

    session_regenerate_id(true);
    return ['ok' => true, 'message' => 'Đã đổi mật khẩu thành công.'];
}
