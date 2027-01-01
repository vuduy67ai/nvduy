<?php
/**
 * BẢNG ĐIỀU KHIỂN QUẢN TRỊ (/admin/index.php)
 * - Thống kê trực tiếp từ MySQL: bài viết (đăng/nháp), lượt xem, dự án, danh mục, tệp đính kèm
 * - Liên kết nhanh đến tất cả phân hệ quản trị: Blog, Danh mục, Kho tệp, Dự án và Hồ sơ & CV
 */
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/portfolio.php';

require_once dirname(__DIR__, 2) . '/src/auth.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

$countLabs = $pdo->prepare("SELECT COUNT(*) AS total, COUNT(CASE WHEN status='published' THEN 1 END) AS online FROM ai_labs");
$countLabs->execute();
$labTotal=$countLabs->fetch();
$postStats = db_query($pdo,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'đăng' AND (published_at IS NULL OR published_at<=NOW()) THEN 1 ELSE 0 END) AS published,
        SUM(CASE WHEN status = 'nháp' THEN 1 ELSE 0 END) AS drafts,
        COALESCE(SUM(CASE WHEN status = 'đăng' AND (published_at IS NULL OR published_at<=NOW()) THEN views ELSE 0 END), 0) AS total_views
     FROM posts"
)->fetch() ?: ['total' => 0, 'published' => 0, 'drafts' => 0, 'total_views' => 0];

$projectCount = (int)db_query($pdo, 'SELECT COUNT(*) FROM projects WHERE is_public=1')->fetchColumn();
$categoryCount = (int)db_query($pdo, 'SELECT COUNT(*) FROM categories')->fetchColumn();
$seriesCount   = (int)db_query($pdo, 'SELECT COUNT(*) FROM series')->fetchColumn();
$fileCount     = (int)db_query($pdo, 'SELECT COUNT(*) FROM files')->fetchColumn();
$profileCount  = (int)db_query($pdo, 'SELECT COUNT(*) FROM `profile`')->fetchColumn();

// 2. Lấy 6 bài viết mới cập nhật
$recentPosts = db_query($pdo,
    "SELECT p.id, p.title, p.slug, p.status, p.views, p.published_at, p.updated_at, c.name AS category_name
     FROM posts p
     LEFT JOIN categories c ON c.id = p.category_id
     ORDER BY p.updated_at DESC, p.id DESC
     LIMIT 6"
)->fetchAll();

// 3. Lấy danh sách dự án theo thứ tự hiển thị
$projects = db_query($pdo,
    'SELECT *
     FROM projects
     WHERE is_public=1 ORDER BY is_featured DESC, sort_order, id LIMIT 3'
)->fetchAll();

$projects = array_map('portfolio_project', $projects);

// 4. Kiểm tra nhanh trạng thái hệ thống & bảo mật
$uploadsDir       = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
$uploadsWritable  = is_dir($uploadsDir) && is_writable($uploadsDir);
$uploadsProtected = is_file($uploadsDir . DIRECTORY_SEPARATOR . '.htaccess');
$debugEnabled     = is_debug();
$loginTimeStr     = !empty($admin['login_at']) ? date('H:i · d/m/Y', (int)$admin['login_at']) : 'Vừa xong';

$adminPageTitle = 'Bảng điều khiển';
$activeAdmin    = 'dashboard';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Tổng quan hệ thống</div>
    <h1>Xin chào, <?= e((string)$admin['username']) ?></h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Đăng nhập lúc <?= e($loginTimeStr) ?> · Phiên tự động hết hạn sau 30 phút không thao tác.
    </p>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(url('admin/post_edit.php')) ?>" class="btn btn-primary btn-sm">+ Viết bài mới</a>
    <a href="<?= e(url('admin/project_edit.php')) ?>" class="btn btn-secondary btn-sm">+ Thêm dự án</a>
    <a href="<?= e(url('admin/profile.php')) ?>" class="btn btn-secondary btn-sm admin-btn-icon"><?= ev_icon('profile', 15) ?><span>Sửa Hồ sơ &amp; CV</span></a>
  </div>
</div>


<nav class="overview-numbers" aria-label="Thống kê nội dung">
  <a href="<?= e(url('admin/posts.php')) ?>">
    <span>Sổ tay</span><strong><?= (int)$postStats['published'] ?></strong>
    <small>Đã đăng · <?= (int)$postStats['drafts'] ?> bản nháp</small>
  </a>
  <a href="<?= e(url('admin/posts.php')) ?>">
    <span>Lượt xem</span><strong><?= number_format((int)$postStats['total_views']) ?></strong>
    <small>Bài viết công khai</small>
  </a>
  <a href="<?= e(url('admin/projects.php')) ?>">
    <span>Dự án</span><strong><?= $projectCount ?></strong>
    <small>Công khai · <?= count($projects) ?> trên trang chủ</small>
  </a>
  <a href="<?= e(url('admin/labs.php')) ?>">
    <span>AI Lab</span><strong><?= (int)$labTotal['online'] ?></strong>
    <small>Đã đăng · <?= (int)$labTotal['total'] ?> tổng cộng</small>
  </a>
</nav>
<nav class="overview-links" aria-label="Sắp xếp nội dung">
  <a href="<?= e(url('admin/series.php')) ?>"><?= $seriesCount ?> chuỗi bài ↗</a>
  <a href="<?= e(url('admin/categories.php')) ?>"><?= $categoryCount ?> danh mục ↗</a>
  <a href="<?= e(url('admin/files.php')) ?>"><?= $fileCount ?> tệp ↗</a>
  <a href="<?= e(url('admin/system.php')) ?>">Sao lưu dữ liệu →</a>
</nav>

<!-- BÀI VIẾT GẦN ĐÂY -->
<section class="admin-panel">
  <div class="admin-panel-head">
    <h2>Bài viết gần đây</h2>
    <div style="display:flex; gap:10px; align-items:center;">
      <a href="<?= e(url('admin/posts.php')) ?>" style="font-size:0.86rem; font-weight:600;">Xem tất cả →</a>
      <a href="<?= e(url('admin/post_edit.php')) ?>" class="btn btn-primary btn-sm">+ Viết bài</a>
    </div>
  </div>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Tiêu đề</th>
          <th>Danh mục</th>
          <th>Trạng thái</th>
          <th>Lượt xem</th>
          <th>Cập nhật</th>
          <th style="text-align:right;">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentPosts)): ?>
          <tr><td colspan="6" class="muted">Chưa có bài viết nào trong cơ sở dữ liệu.</td></tr>
        <?php else: ?>
          <?php foreach ($recentPosts as $p): ?>
            <tr>
              <td>
                <a href="<?= e(url('admin/post_edit.php?id=' . (int)$p['id'])) ?>" style="font-weight:700; color:var(--text);">
                  <?= e($p['title']) ?>
                </a>
                <div class="muted" style="font-size:0.78rem; font-family:var(--font-mono);">/blog/<?= e($p['slug']) ?></div>
              </td>
              <td><?= e($p['category_name'] ?? 'Chưa phân loại') ?></td>
              <td>
                <?php if ($p['status'] === 'đăng'): ?>
                  <span class="badge badge-done">Đã đăng</span>
                <?php else: ?>
                  <span class="badge badge-upcoming">Bản nháp</span>
                <?php endif; ?>
              </td>
              <td><?= (int)$p['views'] ?></td>
              <td class="muted"><?= e(format_date_vn($p['updated_at'] ?: $p['published_at'])) ?></td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="action-btns" style="justify-content:flex-end;">
                  <a href="<?= e(url('admin/post_edit.php?id=' . (int)$p['id'])) ?>" class="btn btn-secondary btn-sm">Sửa</a>
                  <?php if ($p['status'] === 'đăng'): ?>
                    <a href="<?= e(post_url((string)$p['slug'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Mở ↗</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- DỰ ÁN & KIỂM TRA BẢO MẬT -->
<div class="grid-2">
  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2>Dự án trên trang chủ</h2>
      <div style="display:flex; gap:10px; align-items:center;">
        <a href="<?= e(url('admin/projects.php')) ?>" style="font-size:0.86rem; font-weight:600;">Quản lý →</a>
        <a href="<?= e(url('admin/project_edit.php')) ?>" class="btn btn-secondary btn-sm">+ Thêm</a>
      </div>
    </div>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Dự án</th>
            <th>Trạng thái</th>
            <th style="text-align:right;">Sửa</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$projects): ?><tr><td colspan="3" class="muted">Chưa có dự án công khai.</td></tr><?php endif; ?>
          <?php foreach ($projects as $pr): ?>
            <tr>
              <td>
                <a href="<?= e(url('admin/project_edit.php?id=' . (int)$pr['id'])) ?>" style="font-weight:700; color:var(--text);">
                  <?= e($pr['title']) ?>
                </a>
                <?php if ((int)$pr['is_featured'] === 1): ?>
                  <span class="badge badge-done" style="margin-left:6px;"><?= ev_icon('star', 12) ?><span>Tiêu biểu</span></span>
                <?php endif; ?>
                <div class="muted" style="font-size:0.78rem;"><?= $pr['sample'] ? 'Ý tưởng' : 'Dự án thực tế' ?> · <?= $pr['show_on_cv'] ? 'Có trên CV' : 'Ẩn trên CV' ?></div>
              </td>
              <td><span class="badge <?= e(status_badge_class((string)$pr['status'])) ?>"><?= e($pr['status']) ?></span></td>
              <td style="text-align:right;">
                <a href="<?= e(url('admin/project_edit.php?id=' . (int)$pr['id'])) ?>" class="btn btn-secondary btn-sm">Sửa</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2>Kiểm tra hệ thống &amp; Bảo mật</h2>
      <a href="<?= e(url('admin/system.php')) ?>" class="btn btn-secondary btn-sm admin-btn-icon"><?= ev_icon('system', 15) ?><span>Chi tiết &amp; Sao lưu →</span></a>
    </div>
    <div class="check-list">
      <div class="check-row">
        <span>Kết nối MySQL (PDO + utf8mb4)</span>
        <span class="badge badge-done">Hoạt động</span>
      </div>
      <div class="check-row">
        <span>Chống Brute-force (5 lần sai / khóa 15p)</span>
        <span class="badge badge-done">Đang bật</span>
      </div>
      <div class="check-row">
        <span>Bảo vệ CSRF &amp; Cookie HttpOnly</span>
        <span class="badge badge-done">Đang bật</span>
      </div>
      <div class="check-row">
        <span>Thư mục <code>public/uploads/</code> ghi được</span>
        <span class="badge <?= $uploadsWritable ? 'badge-done' : 'badge-upcoming' ?>">
          <?= $uploadsWritable ? 'Sẵn sàng' : 'Chưa có quyền ghi' ?>
        </span>
      </div>
      <div class="check-row">
        <span>Chặn thực thi PHP trong <code>uploads/</code></span>
        <span class="badge <?= $uploadsProtected ? 'badge-done' : 'badge-upcoming' ?>">
          <?= $uploadsProtected ? 'Đã có .htaccess' : 'Thiếu .htaccess' ?>
        </span>
      </div>
      <div class="check-row">
        <span>Chế độ gỡ lỗi</span>
        <span class="badge <?= $debugEnabled ? 'badge-progress' : 'badge-done' ?>">
          <?= $debugEnabled ? 'true (Chỉ dùng ở XAMPP)' : 'false (Chuẩn Hosting)' ?>
        </span>
      </div>
    </div>
  </section>
</div>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
