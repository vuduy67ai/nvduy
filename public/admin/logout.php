<?php
/**
 * ĐĂNG XUẤT QUẢN TRỊ (/admin/logout.php)
 * - Chỉ chấp nhận phương thức POST kèm CSRF token để tránh bị đăng xuất ngoài ý muốn (CSRF logout)
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to(is_logged_in() ? 'admin/index.php' : 'admin/login.php');
}

$token = (string)($_POST['csrf_token'] ?? '');
if (!verify_csrf($token)) {
    set_flash('error', 'Yêu cầu đăng xuất không hợp lệ (sai mã bảo mật CSRF).');
    redirect_to('admin/index.php');
}

logout_admin();
set_flash('success', 'Bạn đã đăng xuất an toàn.');
redirect_to('admin/login.php');
