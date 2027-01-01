<?php
/**
 * ĐỔI MẬT KHẨU QUẢN TRỊ (/admin/password.php)
 * - Bắt buộc đăng nhập, kiểm tra CSRF token, xác minh mật khẩu cũ trước khi đổi
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token   = (string)($_POST['csrf_token'] ?? '');
    $current = (string)($_POST['current_password'] ?? '');
    $newPass = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!verify_csrf($token)) {
        $errorMsg = 'Mã bảo mật CSRF không hợp lệ. Vui lòng tải lại trang và thử lại.';
    } else {
        $res = change_admin_password($pdo, (int)$admin['id'], $current, $newPass, $confirm);
        if ($res['ok']) {
            set_flash('success', $res['message']);
            redirect_to('admin/password.php');
        }
        $errorMsg = $res['message'];
    }
}

$adminPageTitle = 'Đổi mật khẩu';
$activeAdmin    = 'password';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Bảo mật tài khoản</div>
    <h1>Đổi mật khẩu quản trị</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Tài khoản đang đăng nhập: <strong><?= e((string)$admin['username']) ?></strong>
    </p>
  </div>
  <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">← Quay lại Bảng điều khiển</a>
</div>

<section class="admin-panel" style="max-width:560px;">
  <?php if ($errorMsg !== ''): ?>
    <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
  <?php endif; ?>

  <form method="post" action="<?= e(url('admin/password.php')) ?>">
    <?= csrf_field() ?>

    <div class="form-group">
      <label class="form-label" for="current_password">Mật khẩu hiện tại</label>
      <div class="password-field">
        <input
          id="current_password"
          name="current_password"
          type="password"
          class="form-control"
          required
          autocomplete="current-password"
        />
        <button type="button" class="password-toggle-btn" data-toggle-password="current_password">Hiện</button>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label" for="new_password">Mật khẩu mới</label>
      <div class="password-field">
        <input
          id="new_password"
          name="new_password"
          type="password"
          class="form-control"
          required
          minlength="8"
          autocomplete="new-password"
        />
        <button type="button" class="password-toggle-btn" data-toggle-password="new_password">Hiện</button>
      </div>
      <div class="form-help">Tối thiểu 8 ký tự, nên kết hợp chữ hoa, chữ thường, số và ký tự đặc biệt.</div>
    </div>

    <div class="form-group">
      <label class="form-label" for="confirm_password">Nhập lại mật khẩu mới</label>
      <div class="password-field">
        <input
          id="confirm_password"
          name="confirm_password"
          type="password"
          class="form-control"
          required
          minlength="8"
          autocomplete="new-password"
        />
        <button type="button" class="password-toggle-btn" data-toggle-password="confirm_password">Hiện</button>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Lưu mật khẩu mới</button>
  </form>
</section>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
