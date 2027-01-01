<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/helpers.php';

http_response_code(404);
$pdo        = db();
$profile    = get_profile_map($pdo);
$pageTitle  = 'Không tìm thấy trang (404)';
$pageDesc   = 'Đường dẫn không tồn tại hoặc nội dung chưa được công bố.';
$pageRobots = 'noindex, nofollow';
$activeNav  = '';
$isLostPage = true;
// Chỉ hiển thị phần đường dẫn, bỏ các tham số riêng tư sau dấu hỏi.
$lostPath = rawurldecode(explode('?', (string)($_SERVER['REQUEST_URI'] ?? '/'), 2)[0]);
$lostPath = mb_strimwidth($lostPath, 0, 120, '…', 'UTF-8');
require dirname(__DIR__) . '/src/layout/header.php';
?>
<section class="missing81 container" aria-labelledby="lost-title">
  <div class="error-code" aria-hidden="true">4<mark>0</mark>4</div>
  <h1 id="lost-title">Không tìm thấy trang</h1>
  <p>Liên kết có thể đã thay đổi hoặc trang này chưa được công bố.</p>
  <code><?= e($lostPath) ?></code>
  <div class="cover-actions">
    <a class="action81 solid" href="<?= e(url('')) ?>">Về trang chủ <span aria-hidden="true">↗</span></a>
    <a class="action81" href="<?= e(url('blog')) ?>">Mở sổ tay</a>
  </div>
</section>
<?php require dirname(__DIR__).'/src/layout/footer.php'; ?>
