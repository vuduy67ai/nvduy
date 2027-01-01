<?php
/**
 * QUẢN LÝ BÀI VIẾT BLOG (/admin/posts.php)
 * - Lọc theo trạng thái (đăng/nháp), danh mục, từ khóa (hỗ trợ tìm tiếng Việt không dấu)
 * - Đổi trạng thái đăng/nháp nhanh, sửa bài viết, xóa bài viết (POST + CSRF)
 */
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/src/media_admin.php';

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

// Xử lý hành động POST (đổi trạng thái nhanh / xóa bài)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $postId = (int)($_POST['id'] ?? 0);

    if (!verify_csrf($token)) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/posts.php');
    }

    if ($action === 'toggle_status' && $postId > 0) {
        $stmt = $pdo->prepare('SELECT id, title, status, published_at FROM posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $postId]);
        $row = $stmt->fetch();

        if ($row) {
            $nextStatus = $row['status'] === 'đăng' ? 'nháp' : 'đăng';
            if ($nextStatus === 'đăng' && empty($row['published_at'])) {
                $upd = $pdo->prepare('UPDATE posts SET status = :status, published_at = NOW() WHERE id = :id');
            } else {
                $upd = $pdo->prepare('UPDATE posts SET status = :status WHERE id = :id');
            }
            $upd->execute([':status' => $nextStatus, ':id' => $postId]);

            $label = $nextStatus === 'đăng' ? 'đã đăng công khai' : 'đã chuyển về bản nháp';
            set_flash('success', 'Bài viết "' . $row['title'] . '" ' . $label . '.');
        }
        redirect_to('admin/posts.php');
    }

    if ($action === 'delete' && $postId > 0) {
        $stmt = $pdo->prepare('SELECT id, title, slug FROM posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $postId]);
        $row = $stmt->fetch();

        if ($row) {
            $pdo->beginTransaction();
            db_query($pdo,'UPDATE projects SET post_slug=NULL WHERE post_slug=?',[$row['slug']]);
            $del = $pdo->prepare('DELETE FROM posts WHERE id = :id');
            $del->execute([':id' => $postId]);
            media_forget($pdo, 'post:'.$postId);
            $pdo->commit();
            set_flash('success', 'Đã xóa bài viết "' . $row['title'] . '". Các tệp đính kèm (nếu có) vẫn được giữ trong mục Tệp đính kèm.');
        } else {
            set_flash('error', 'Không tìm thấy bài viết cần xóa.');
        }
        redirect_to('admin/posts.php');
    }
}

// Bộ lọc GET
$filterStatus = isset($_GET['status']) ? trim((string)$_GET['status']) : 'all';
if (!in_array($filterStatus, ['all', 'đăng', 'nháp'], true)) {
    $filterStatus = 'all';
}
$filterCat    = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$filterSeries = isset($_GET['series']) ? (int)$_GET['series'] : 0;
$filterQ      = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

// Danh sách danh mục & series cho bộ lọc
$categories = db_query($pdo, 'SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$seriesList = db_query($pdo, 'SELECT id, title FROM series ORDER BY sort_order ASC, id ASC')->fetchAll();

// Truy vấn bài viết kèm tên danh mục & số tệp đính kèm
$where  = [];
$params = [];

if ($filterStatus !== 'all') {
    $where[]           = 'p.status = :status';
    $params[':status'] = $filterStatus;
}
if ($filterCat > 0) {
    $where[]           = 'p.category_id = :cat_id';
    $params[':cat_id'] = $filterCat;
}
if ($filterSeries > 0) {
    $where[]              = 'p.series_id = :series_id';
    $params[':series_id'] = $filterSeries;
}

$sql = 'SELECT p.id, p.title, p.slug, p.status, p.is_featured, p.views, p.read_time, p.published_at, p.updated_at,
               p.series_order,
               c.name AS category_name,
               s.title AS series_title,
               (SELECT COUNT(*) FROM files f WHERE f.post_id = p.id) AS file_count
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN series s ON s.id = p.series_id';

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= $filterSeries > 0 ? ' ORDER BY p.series_order ASC, p.id ASC' : ' ORDER BY p.updated_at DESC, p.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

// Lọc thêm theo từ khóa tiếng Việt không dấu
if ($filterQ !== '') {
    $needle = normalize_vn($filterQ);
    $posts = array_values(array_filter($posts, static function (array $p) use ($needle): bool {
        $hay = normalize_vn(($p['title'] ?? '') . ' ' . ($p['slug'] ?? '') . ' ' . ($p['category_name'] ?? '') . ' ' . ($p['series_title'] ?? ''));
        return str_contains($hay, $needle);
    }));
}

// Thống kê nhanh
$counts = db_query($pdo,
    "SELECT
        COUNT(*) AS all_cnt,
        SUM(CASE WHEN status = 'đăng' THEN 1 ELSE 0 END) AS pub_cnt,
        SUM(CASE WHEN status = 'nháp' THEN 1 ELSE 0 END) AS draft_cnt
     FROM posts"
)->fetch() ?: ['all_cnt' => 0, 'pub_cnt' => 0, 'draft_cnt' => 0];

$adminPageTitle = 'Bài viết';
$activeAdmin    = 'posts';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Sổ tay</div>
    <h1>Bài viết</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Tổng cộng <strong><?= (int)$counts['all_cnt'] ?></strong> bài ·
      <strong><?= (int)$counts['pub_cnt'] ?></strong> đã đăng ·
      <strong><?= (int)$counts['draft_cnt'] ?></strong> bản nháp
    </p>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(url('admin/series.php')) ?>" class="btn btn-secondary btn-sm admin-btn-icon"><?= ev_icon('series', 15) ?><span>Series</span></a>
    <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-secondary btn-sm admin-btn-icon"><?= ev_icon('categories', 15) ?><span>Danh mục</span></a>
    <a href="<?= e(url('admin/post_edit.php')) ?>" class="btn btn-primary btn-sm">+ Viết bài mới</a>
  </div>
</div>

<!-- THANH LỌC & TÌM KIẾM -->
<section class="admin-panel" style="padding:16px 20px;">
  <form method="get" action="<?= e(url('admin/posts.php')) ?>" class="admin-filter-bar">
    <input
      type="text"
      name="q"
      class="form-control"
      value="<?= e($filterQ) ?>"
      placeholder="Tìm theo tiêu đề, slug (không dấu vẫn tìm được)..."
      style="flex:1; min-width:220px;"
    />

    <select name="status" class="form-control" style="width:auto; min-width:155px;" aria-label="Lọc theo trạng thái">
      <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>Tất cả trạng thái</option>
      <option value="đăng" <?= $filterStatus === 'đăng' ? 'selected' : '' ?>>Đã đăng</option>
      <option value="nháp" <?= $filterStatus === 'nháp' ? 'selected' : '' ?>>Bản nháp</option>
    </select>

    <select name="cat" class="form-control" style="width:auto; min-width:175px;" aria-label="Lọc theo danh mục">
      <option value="0">Tất cả danh mục</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $filterCat === (int)$c['id'] ? 'selected' : '' ?>>
          <?= e($c['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <select name="series" class="form-control" style="width:auto; min-width:175px;" aria-label="Lọc theo Series">
      <option value="0">Tất cả Series</option>
      <?php foreach ($seriesList as $sr): ?>
        <option value="<?= (int)$sr['id'] ?>" <?= $filterSeries === (int)$sr['id'] ? 'selected' : '' ?>>
          <?= e($sr['title']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn-primary btn-sm">Lọc</button>
    <?php if ($filterQ !== '' || $filterStatus !== 'all' || $filterCat > 0 || $filterSeries > 0): ?>
      <a href="<?= e(url('admin/posts.php')) ?>" class="btn btn-secondary btn-sm">Xóa lọc</a>
    <?php endif; ?>
  </form>
</section>

<!-- BẢNG DANH SÁCH BÀI VIẾT -->
<section class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Tiêu đề &amp; Đường dẫn</th>
          <th>Danh mục</th>
          <th>Trạng thái</th>
          <th>Tệp</th>
          <th>Lượt xem</th>
          <th>Cập nhật</th>
          <th style="text-align:right;">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($posts)): ?>
          <tr>
            <td colspan="7" class="muted" style="text-align:center; padding:28px 12px;">
              Không tìm thấy bài viết nào phù hợp.
              <a href="<?= e(url('admin/post_edit.php')) ?>" style="font-weight:600; margin-left:6px;">Viết bài mới →</a>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($posts as $p): ?>
            <tr>
              <td>
                <a href="<?= e(url('admin/post_edit.php?id=' . (int)$p['id'])) ?>" style="font-weight:700; color:var(--text);">
                  <?= $p['is_featured']?'★ ':'' ?><?= e($p['title']) ?>
                </a>
                <div class="muted" style="font-size:0.78rem; font-family:var(--font-mono); margin-top:2px;">
                  /blog/<?= e($p['slug']) ?> · <?= (int)$p['read_time'] ?> phút đọc
                </div>
                <?php if (!empty($p['series_title'])): ?>
                  <span class="tag admin-btn-icon" style="margin-top:4px; font-size:0.74rem;">
                    <?= ev_icon('series', 13) ?><span><?= e($p['series_title']) ?><?= (int)$p['series_order'] > 0 ? ' · #' . (int)$p['series_order'] : '' ?></span>
                  </span>
                <?php endif; ?>
              </td>
              <td><?= e($p['category_name'] ?? 'Chưa phân loại') ?></td>
              <td>
                <?php if ($p['status'] === 'đăng'): ?>
                  <span class="badge badge-done">Đã đăng</span>
                <?php else: ?>
                  <span class="badge badge-upcoming">Bản nháp</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ((int)$p['file_count'] > 0): ?>
                  <span class="tag admin-btn-icon"><?= ev_icon('files', 13) ?><span><?= (int)$p['file_count'] ?></span></span>
                <?php else: ?>
                  <span class="muted">0</span>
                <?php endif; ?>
              </td>
              <td><?= number_format((int)$p['views']) ?></td>
              <td class="muted" style="white-space:nowrap;">
                <?= e(format_date_vn($p['updated_at'] ?: $p['published_at'])) ?>
              </td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="action-btns" style="justify-content:flex-end;">
                  <a href="<?= e(url('admin/post_edit.php?id=' . (int)$p['id'])) ?>" class="btn btn-secondary btn-sm">Sửa</a>

                  <form method="post" action="<?= e(url('admin/posts.php')) ?>" style="display:inline; margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_status" />
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                    <button type="submit" class="btn btn-ghost btn-sm" title="<?= $p['status'] === 'đăng' ? 'Chuyển sang bản nháp' : 'Đăng bài công khai' ?>">
                      <?= $p['status'] === 'đăng' ? 'Ẩn' : 'Đăng' ?>
                    </button>
                  </form>

                  <?php if ($p['status'] === 'đăng'): ?>
                    <a href="<?= e(post_url((string)$p['slug'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm" title="Xem trên web công khai">↗</a>
                  <?php endif; ?>

                  <form method="post" action="<?= e(url('admin/posts.php')) ?>" style="display:inline; margin:0;" data-confirm="Bạn chắc chắn muốn xóa bài viết '<?= $p['is_featured']?'★ ':'' ?><?= e($p['title']) ?>'? Hành động này không thể hoàn tác.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                    <button type="submit" class="btn-danger btn-sm">Xóa</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
