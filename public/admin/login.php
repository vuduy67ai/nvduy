<?php
/**
 * TRANG ĐĂNG NHẬP QUẢN TRỊ (/admin/login.php)
 * - Đồng bộ Geist và Emerald, CSRF token & chống brute-force
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';

start_secure_session();

if (is_logged_in()) {
    redirect_to('admin/index.php');
}

$pdo      = db();
$profile  = get_profile_map($pdo);
$logoText = profile_val($profile, 'logo_text', 'nvduy');
$errorMsg = '';
$oldUser  = '';
$setupHash = env('ADMIN_SETUP_HASH');
$firstRun = (bool)preg_match('/^[a-f0-9]{64}$/D', $setupHash)
    && !(bool)db_query($pdo, 'SELECT 1 FROM users LIMIT 1')->fetchColumn();
$heading = $firstRun ? 'Tạo tài khoản quản trị' : 'Đăng nhập';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldUser = trim((string)($_POST['username'] ?? ''));
    $pass    = (string)($_POST['password'] ?? '');
    $token   = (string)($_POST['csrf_token'] ?? '');

    if (!verify_csrf($token)) {
        $errorMsg = 'Phiên biểu mẫu không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.';
    } elseif ($firstRun) {
        $code = trim((string)($_POST['setup_code'] ?? ''));
        if (!is_https_request() && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
            $errorMsg = 'Hãy mở đường dẫn HTTPS để tạo tài khoản.';
        } elseif (!preg_match('/^[a-f0-9]{48}$/D', $code) || !hash_equals($setupHash, hash('sha256', $code))) {
            $errorMsg = 'Mã kích hoạt không khớp với cấu hình đã tải lên.';
        } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $oldUser)) {
            $errorMsg = 'Dùng 3–50 chữ cái không dấu, chữ số, dấu chấm, gạch nối hoặc gạch dưới.';
        } elseif (mb_strlen(trim($pass), 'UTF-8') < 12 || strlen($pass) > 72 || str_contains($pass, "\0")) {
            $errorMsg = 'Mật khẩu cần từ 12 ký tự và tối đa 72 byte.';
        } elseif ($pass !== ($_POST['confirm'] ?? '')) {
            $errorMsg = 'Hai mật khẩu chưa khớp.';
        } else {
            try {
                // Khóa chính cố định để hai yêu cầu đồng thời không thể tạo hai tài khoản.
                $insert = db_query($pdo, 'INSERT INTO users (id, username, password_hash)
                    SELECT 1, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM users)',
                    [$oldUser, password_hash($pass, PASSWORD_DEFAULT)]);
                if ($insert->rowCount() === 1) {
                    session_regenerate_id(true);
                    unset($_SESSION['csrf_token']);
                    set_flash('success','Đã tạo quản trị viên. Hãy đăng nhập bằng tài khoản vừa tạo.');
                    redirect_to('admin/login.php');
                }
                $errorMsg = 'Tài khoản đã được tạo. Hãy tải lại trang.';
            } catch (PDOException $exception) {
                $errorMsg = 'Chưa tạo được tài khoản. Tải lại trang và kiểm tra cấu hình MySQL.';
            }
        }
    } elseif (isset($_POST['setup_code'])) {
        $errorMsg = 'Phiên khởi tạo đã đóng. Vui lòng đăng nhập.';
    } else {
        $res = attempt_login($pdo, $oldUser, $pass);
        if ($res['ok']) {
            set_flash('success', 'Chào mừng ' . $oldUser . ' quay lại trang quản trị!');
            redirect_to('admin/index.php');
        }
        $errorMsg = $res['message'];
    }
}

$flashes = get_flashes();
require_once dirname(__DIR__,2).'/src/media.php';
$adminIcon = media_primary(media_load($pdo,[]) ?? [],'favicon');
?>
<!DOCTYPE html>
<html lang="vi" data-theme="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, nofollow" />
  <meta name="theme-color" content="#090909" />
  <title>Đăng nhập quản trị — <?= e($logoText) ?></title>
  <?php if ($adminIcon): ?>
    <link rel="icon" href="<?= e($adminIcon['src']) ?>">
    <link rel="apple-touch-icon" href="<?= e($adminIcon['src']) ?>">
  <?php else: ?>
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('apple-touch-icon.png?v=8.8.0')) ?>">
  <link rel="icon" type="image/svg+xml" sizes="any" href="<?= e(url('favicon.svg?v=8.8.0')) ?>" />
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(asset('css/admin.881.min.css')) ?>" />
  <script>
    (function () {
      try {
        var saved = localStorage.getItem("vuduy_theme");
        var theme = (saved === "light" || saved === "dark") ? saved : "dark";
        document.documentElement.setAttribute("data-theme", theme);
      } catch (e) {}
    })();
  </script>
</head>
<body class="admin-body">
  <div class="admin-login-page">
    <div class="admin-login-card">
      <div class="admin-login-top">
        <a href="<?= e(url('')) ?>" class="brand-logo">
          <span><?= e(rtrim($logoText,'.')) ?></span>
        </a>
        <button class="icon-btn theme-toggle-btn" type="button" data-theme-toggle aria-label="Đổi giao diện sáng tối" title="Đổi giao diện">
          <span class="theme-icon-stack" aria-hidden="true">
            <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" width="18" height="18" fill="none">
              <circle cx="12" cy="12" r="4.2" stroke="currentColor" stroke-width="1.8"/>
              <path d="M12 2.5v2.3M12 19.2v2.3M4.93 4.93l1.63 1.63M17.44 17.44l1.63 1.63M2.5 12h2.3M19.2 12h2.3M4.93 19.07l1.63-1.63M17.44 6.56l1.63-1.63" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
            <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" width="18" height="18" fill="none">
              <path d="M20.2 14.6A8.4 8.4 0 0 1 9.4 3.8a8.5 8.5 0 1 0 10.8 10.8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
              <circle cx="17.5" cy="6.2" r="1.25" fill="currentColor"/>
            </svg>
          </span>
        </button>
      </div>

      <div class="section-kicker" style="margin-bottom:6px;">Quản trị website</div>
      <h1 style="font-size:1.55rem; margin-bottom:16px;"><?= e($heading) ?></h1>

      <?php foreach ($flashes as $fl): ?>
        <?php $t = in_array($fl['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $fl['type'] : 'info'; ?>
        <div class="alert alert-<?= e($t) ?>" role="alert"><?= e((string)($fl['message'] ?? '')) ?></div>
      <?php endforeach; ?>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('admin/login.php')) ?>" autocomplete="on">
        <?= csrf_field() ?>
        <?php if ($firstRun): ?>
          <div class="form-group">
            <label class="form-label" for="setupCode">Mã kích hoạt</label>
            <input class="form-control" id="setupCode" name="setup_code" type="password" required autocomplete="off">
            <p class="form-help">Lấy mã từ công cụ tạo cấu hình trên máy của bạn. Mỗi cấu hình có mã riêng.</p>
          </div>
        <?php endif; ?>

        <div class="form-group">
          <label class="form-label" for="username">Tên đăng nhập</label>
          <input
            id="username"
            name="username"
            type="text"
            class="form-control"
            value="<?= e($oldUser) ?>"
            required
            autofocus
            autocomplete="username"
            placeholder="Tên đăng nhập"
          />
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Mật khẩu</label>
          <div class="password-field">
            <input
              id="password"
              name="password"
              type="password"
              class="form-control"
              required
              autocomplete="<?= $firstRun ? 'new-password' : 'current-password' ?>"
              placeholder="Nhập mật khẩu"
            />
            <button type="button" class="password-toggle-btn" data-toggle-password="password">Hiện</button>
          </div>
        </div>

        <?php if ($firstRun): ?>
          <div class="form-group">
            <label class="form-label" for="confirm">Nhập lại mật khẩu</label>
            <input id="confirm" class="form-control" name="confirm" type="password" required autocomplete="new-password">
            <p class="form-help">Chọn mật khẩu riêng từ 12 ký tự, khác mật khẩu hosting.</p>
          </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary" style="width:100%; margin-top:6px;"><?= e($heading) ?> →</button>
      </form>

      <div class="admin-login-footer">
        <a href="<?= e(url('')) ?>">← Quay về Trang chủ</a>
        <span class="muted"><?= $firstRun ? 'Chỉ tạo một lần' : 'Khóa 15 phút sau 5 lần sai' ?></span>
      </div>
    </div>
  </div>

  <script src="<?= e(asset('js/admin.js?v=8.8.0')) ?>"></script>
</body>
</html>
