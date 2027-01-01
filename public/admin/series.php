<?php
/**
 * QUẢN LÝ SERIES BLOG (/admin/series.php)
 * - Thêm, sửa, xóa Series bài viết kèm tự động sinh slug không dấu
 * - Đổi trạng thái nhanh ngay trên danh sách (Đang viết / Hoàn thành / Sắp tới / Ẩn)
 * - Thống kê số bài đã đăng / tổng bài và liên kết nhanh sang danh sách bài viết thuộc Series
 */
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/src/media_admin.php';

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

$allowedStatuses = ['Đang viết', 'Hoàn thành', 'Sắp tới', 'Ẩn'];

$editId     = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editSeries = null;

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM series WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editSeries = $stmt->fetch() ?: null;
}

$errorMsg = '';
$form = [
    'title'       => (string)($editSeries['title'] ?? ''),
    'slug'        => (string)($editSeries['slug'] ?? ''),
    'description' => (string)($editSeries['description'] ?? ''),
    'status'      => (string)($editSeries['status'] ?? 'Đang viết'),
    'sort_order'  => isset($editSeries['sort_order']) ? (int)$editSeries['sort_order'] : 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? 'save');

    if (!verify_csrf($token)) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/series.php');
    }

    if ($action === 'change_status') {
        $targetId  = (int)($_POST['id'] ?? 0);
        $newStatus = trim((string)($_POST['status'] ?? ''));

        if ($targetId > 0 && in_array($newStatus, $allowedStatuses, true)) {
            $chk = $pdo->prepare('SELECT id, title FROM series WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $targetId]);
            $row = $chk->fetch();

            if ($row) {
                $upd = $pdo->prepare('UPDATE series SET status = :status WHERE id = :id');
                $upd->execute([':status' => $newStatus, ':id' => $targetId]);
                set_flash('success', 'Đã chuyển trạng thái series "' . $row['title'] . '" sang "' . $newStatus . '".');
            }
        }
        redirect_to('admin/series.php');
    }

    if ($action === 'delete') {
        $delId = (int)($_POST['id'] ?? 0);
        if ($delId > 0) {
            $chk = $pdo->prepare('SELECT id, title FROM series WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $delId]);
            $row = $chk->fetch();
            if ($row) {
                $pdo->beginTransaction();
                $del = $pdo->prepare('DELETE FROM series WHERE id = :id');
                $del->execute([':id' => $delId]);
                media_forget($pdo, 'series:'.$delId);
                $pdo->commit();
                set_flash('success', 'Đã xóa series "' . $row['title'] . '". Các bài viết bên trong vẫn được giữ nguyên.');
            }
        }
        redirect_to('admin/series.php');
    }

    $targetId            = (int)($_POST['id'] ?? 0);
    $form['title']       = trim((string)($_POST['title'] ?? ''));
    $form['slug']        = trim((string)($_POST['slug'] ?? ''));
    $form['description'] = trim((string)($_POST['description'] ?? ''));
    $form['status']      = trim((string)($_POST['status'] ?? 'Đang viết'));
    $form['sort_order']  = (int)($_POST['sort_order'] ?? 0);

    if (!in_array($form['status'], $allowedStatuses, true)) {
        $form['status'] = 'Đang viết';
    }

    if ($form['title'] === '') {
        $errorMsg = 'Vui lòng nhập tên series.';
    } else {
        $finalSlug = ensure_unique_slug(
            $pdo,
            'series',
            $form['slug'] !== '' ? $form['slug'] : $form['title'],
            $targetId > 0 ? $targetId : null
        );

        if ($targetId > 0) {
            $upd = $pdo->prepare(
                'UPDATE series
                 SET title = :title,
                     slug = :slug,
                     description = :description,
                     status = :status,
                     sort_order = :sort_order
                 WHERE id = :id'
            );
            $upd->execute([
                ':title'       => $form['title'],
                ':slug'        => $finalSlug,
                ':description' => $form['description'],
                ':status'      => $form['status'],
                ':sort_order'  => $form['sort_order'],
                ':id'          => $targetId,
            ]);
            set_flash('success', 'Đã cập nhật series "' . $form['title'] . '".');
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO series (title, slug, description, status, sort_order)
                 VALUES (:title, :slug, :description, :status, :sort_order)'
            );
            $ins->execute([
                ':title'       => $form['title'],
                ':slug'        => $finalSlug,
                ':description' => $form['description'],
                ':status'      => $form['status'],
                ':sort_order'  => $form['sort_order'],
            ]);
            set_flash('success', 'Đã tạo series mới "' . $form['title'] . '".');
        }
        redirect_to('admin/series.php');
    }
}

$seriesList = db_query($pdo,
    "SELECT s.*,
            COUNT(p.id) AS total_posts,
            SUM(CASE WHEN p.status = 'đăng' THEN 1 ELSE 0 END) AS pub_posts
     FROM series s
     LEFT JOIN posts p ON p.series_id = s.id
     GROUP BY s.id
     ORDER BY s.sort_order ASC, s.id ASC"
)->fetchAll();

$adminPageTitle = 'Series Blog';
$activeAdmin    = 'series';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Chuỗi bài viết</div>
    <h1>Quản lý Series Blog</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Tạo không giới hạn chuỗi bài, đổi trạng thái trực tiếp và tự động gom các chương trong trang Blog.
    </p>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(url('admin/posts.php')) ?>" class="btn btn-secondary btn-sm">← Bài viết Blog</a>
    <a href="<?= e(url('admin/post_edit.php')) ?>" class="btn btn-primary btn-sm">+ Viết bài mới</a>
  </div>
</div>

<div class="grid-2" style="align-items:start;">
  <!-- FORM THÊM / SỬA SERIES -->
  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2 class="admin-heading-icon"><?= ev_icon('series', 18) ?><span><?= $editSeries ? 'Chỉnh sửa Series' : 'Thêm Series mới' ?></span></h2>
      <?php if ($editSeries): ?>
        <a href="<?= e(url('admin/series.php')) ?>" class="btn btn-ghost btn-sm">Hủy sửa</a>
      <?php endif; ?>
    </div>

    <?php if ($errorMsg !== ''): ?>
      <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/series.php' . ($editSeries ? '?edit=' . (int)$editSeries['id'] : ''))) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save" />
      <?php if ($editSeries): ?>
        <input type="hidden" name="id" value="<?= (int)$editSeries['id'] ?>" />
      <?php endif; ?>

      <div class="form-group">
        <label class="form-label" for="seriesTitle">Tên Series *</label>
        <input
          id="seriesTitle"
          name="title"
          type="text"
          class="form-control"
          value="<?= e($form['title']) ?>"
          required
          maxlength="200"
          placeholder="Ví dụ: Cơ sở Trí Tuệ Nhân Tạo"
        />
      </div>

      <div class="form-group">
        <label class="form-label" for="seriesSlug">Đường dẫn (Slug)</label>
        <input
          id="seriesSlug"
          name="slug"
          type="text"
          class="form-control"
          value="<?= e($form['slug']) ?>"
          data-slug-source="seriesTitle"
          data-auto-slug="<?= $editSeries ? '0' : '1' ?>"
          maxlength="220"
          placeholder="tu-dong-tao-neu-bo-trong"
          style="font-family:var(--font-mono); font-size:0.88rem;"
        />
        <div class="form-help">Dùng cho tham số lọc <code>/blog?series=slug</code>.</div>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="seriesStatus">Trạng thái</label>
          <select id="seriesStatus" name="status" class="form-control">
            <?php foreach ($allowedStatuses as $st): ?>
              <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="seriesOrder">Thứ tự ưu tiên</label>
          <input
            id="seriesOrder"
            name="sort_order"
            type="number"
            class="form-control"
            value="<?= (int)$form['sort_order'] ?>"
            placeholder="0"
          />
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="seriesDesc">Mô tả ngắn</label>
        <textarea
          id="seriesDesc"
          name="description"
          rows="3"
          class="form-control"
          placeholder="Giới thiệu mục tiêu và nội dung chính của chuỗi bài..."
        ><?= e($form['description']) ?></textarea>
      </div>

      <button type="submit" class="btn btn-primary admin-btn-icon">
        <?php if ($editSeries): ?>
          <?= ev_icon('save', 15) ?><span>Cập nhật Series</span>
        <?php else: ?>
          <span>+ Thêm Series</span>
        <?php endif; ?>
      </button>
    </form>
  </section>

  <!-- DANH SÁCH SERIES -->
  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2>Danh sách hiện có (<?= count($seriesList) ?>)</h2>
    </div>

    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Series</th>
            <th>Trạng thái</th>
            <th>Tiến độ</th>
            <th style="text-align:right;">Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($seriesList)): ?>
            <tr><td colspan="4" class="muted">Chưa có series nào.</td></tr>
          <?php else: ?>
            <?php foreach ($seriesList as $s): ?>
              <tr>
                <td>
                  <strong><?= e($s['title']) ?></strong>
                  <div class="muted" style="font-size:0.78rem; font-family:var(--font-mono); margin-top:2px;">
                    /blog?series=<?= e($s['slug']) ?> · #<?= (int)$s['sort_order'] ?>
                  </div>
                </td>
                <td>
                  <form method="post" action="<?= e(url('admin/series.php')) ?>" style="display:flex; align-items:center; gap:6px; margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_status" />
                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>" />
                    <select name="status" class="form-control" style="padding:4px 8px; font-size:0.8rem; min-width:118px;" onchange="this.form.submit()" aria-label="Đổi trạng thái series">
                      <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $s['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                </td>
                <td style="white-space:nowrap;">
                  <a href="<?= e(url('admin/posts.php?series=' . (int)$s['id'])) ?>" class="tag" style="text-decoration:none; white-space:nowrap;" title="Xem danh sách bài trong series">
                    <?= (int)$s['pub_posts'] ?>/<?= (int)$s['total_posts'] ?> bài
                  </a>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <div class="action-btns" style="justify-content:flex-end;">
                    <a href="<?= e(url('admin/post_edit.php?series=' . (int)$s['id'])) ?>" class="btn btn-ghost btn-sm" title="Viết bài mới thuộc series này">+ Bài</a>
                    <a href="<?= e(url('admin/series.php?edit=' . (int)$s['id'])) ?>" class="btn btn-secondary btn-sm">Sửa</a>
                    <form method="post" action="<?= e(url('admin/series.php')) ?>" style="display:inline; margin:0;" data-confirm="Xóa series '<?= e($s['title']) ?>'? Các bài viết thuộc series này vẫn được giữ nguyên.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete" />
                      <input type="hidden" name="id" value="<?= (int)$s['id'] ?>" />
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
</div>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
