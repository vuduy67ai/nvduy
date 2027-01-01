<?php
/**
 * QUẢN LÝ DANH MỤC BLOG (/admin/categories.php)
 * - Thêm, sửa, xóa danh mục bài viết kèm tự động sinh slug không dấu & đếm số bài
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editCat = null;

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT id, name, slug FROM categories WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $editCat = $stmt->fetch() ?: null;
}

$errorMsg = '';
$formName = (string)($editCat['name'] ?? '');
$formSlug = (string)($editCat['slug'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? 'save');

    if (!verify_csrf($token)) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/categories.php');
    }

    if ($action === 'delete') {
        $delId = (int)($_POST['id'] ?? 0);
        if ($delId > 0) {
            $chk = $pdo->prepare('SELECT id, name FROM categories WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $delId]);
            $row = $chk->fetch();
            if ($row) {
                $del = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                $del->execute([':id' => $delId]);
                set_flash('success', 'Đã xóa danh mục "' . $row['name'] . '". Các bài viết thuộc danh mục này vẫn được giữ nguyên.');
            }
        }
        redirect_to('admin/categories.php');
    }

    // Thêm mới hoặc cập nhật danh mục
    $targetId = (int)($_POST['id'] ?? 0);
    $formName = trim((string)($_POST['name'] ?? ''));
    $formSlug = trim((string)($_POST['slug'] ?? ''));

    if ($formName === '') {
        $errorMsg = 'Vui lòng nhập tên danh mục.';
    } else {
        $finalSlug = ensure_unique_slug($pdo, 'categories', $formSlug !== '' ? $formSlug : $formName, $targetId > 0 ? $targetId : null);

        if ($targetId > 0) {
            $upd = $pdo->prepare('UPDATE categories SET name = :name, slug = :slug WHERE id = :id');
            $upd->execute([
                ':name' => $formName,
                ':slug' => $finalSlug,
                ':id'   => $targetId,
            ]);
            set_flash('success', 'Đã cập nhật danh mục "' . $formName . '".');
        } else {
            $ins = $pdo->prepare('INSERT INTO categories (name, slug) VALUES (:name, :slug)');
            $ins->execute([
                ':name' => $formName,
                ':slug' => $finalSlug,
            ]);
            set_flash('success', 'Đã thêm danh mục mới "' . $formName . '".');
        }
        redirect_to('admin/categories.php');
    }
}

$categories = db_query($pdo,
    'SELECT c.id, c.name, c.slug, COUNT(p.id) AS post_count
     FROM categories c
     LEFT JOIN posts p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.slug
     ORDER BY c.id ASC'
)->fetchAll();

$adminPageTitle = 'Danh mục Blog';
$activeAdmin    = 'categories';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Phân loại bài viết</div>
    <h1>Danh mục Blog</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Quản lý các nhóm chủ đề hiển thị ở bộ lọc trên trang Blog công khai.
    </p>
  </div>
  <a href="<?= e(url('admin/posts.php')) ?>" class="btn btn-secondary btn-sm">← Quản lý bài viết</a>
</div>

<div class="grid-2" style="align-items:start;">
  <!-- FORM THÊM / SỬA DANH MỤC -->
  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2><?= $editCat ? 'Sửa danh mục' : 'Thêm danh mục mới' ?></h2>
      <?php if ($editCat): ?>
        <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-ghost btn-sm">Hủy sửa</a>
      <?php endif; ?>
    </div>

    <?php if ($errorMsg !== ''): ?>
      <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/categories.php' . ($editCat ? '?edit=' . (int)$editCat['id'] : ''))) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save" />
      <?php if ($editCat): ?>
        <input type="hidden" name="id" value="<?= (int)$editCat['id'] ?>" />
      <?php endif; ?>

      <div class="form-group">
        <label class="form-label" for="catName">Tên danh mục *</label>
        <input
          id="catName"
          name="name"
          type="text"
          class="form-control"
          value="<?= e($formName) ?>"
          required
          maxlength="100"
          placeholder="Ví dụ: Học máy (Machine Learning)"
        />
      </div>

      <div class="form-group">
        <label class="form-label" for="catSlug">Đường dẫn (Slug)</label>
        <input
          id="catSlug"
          name="slug"
          type="text"
          class="form-control"
          value="<?= e($formSlug) ?>"
          data-slug-source="catName"
          data-auto-slug="<?= $editCat ? '0' : '1' ?>"
          maxlength="120"
          placeholder="tu-dong-tao-neu-bo-trong"
          style="font-family:var(--font-mono); font-size:0.88rem;"
        />
        <div class="form-help">Dùng cho tham số lọc <code>/blog?cat=slug</code>.</div>
      </div>

      <button type="submit" class="btn btn-primary">
        <?php if ($editCat): ?><span class="admin-btn-icon"><?= ev_icon('save', 15) ?><span>Cập nhật danh mục</span></span><?php else: ?>+ Thêm danh mục<?php endif; ?>
      </button>
    </form>
  </section>

  <!-- DANH SÁCH DANH MỤC -->
  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2>Danh sách hiện có (<?= count($categories) ?>)</h2>
    </div>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Tên danh mục</th>
            <th>Slug</th>
            <th>Bài viết</th>
            <th style="text-align:right;">Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($categories)): ?>
            <tr><td colspan="4" class="muted">Chưa có danh mục nào.</td></tr>
          <?php else: ?>
            <?php foreach ($categories as $c): ?>
              <tr>
                <td><strong><?= e($c['name']) ?></strong></td>
                <td class="muted" style="font-family:var(--font-mono); font-size:0.82rem;"><?= e($c['slug']) ?></td>
                <td>
                  <a href="<?= e(url('admin/posts.php?cat=' . (int)$c['id'])) ?>" class="tag" style="text-decoration:none;">
                    <?= (int)$c['post_count'] ?> bài
                  </a>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <div class="action-btns" style="justify-content:flex-end;">
                    <a href="<?= e(url('admin/categories.php?edit=' . (int)$c['id'])) ?>" class="btn btn-secondary btn-sm">Sửa</a>
                    <form method="post" action="<?= e(url('admin/categories.php')) ?>" style="display:inline; margin:0;" data-confirm="Xóa danh mục '<?= e($c['name']) ?>'? Các bài viết thuộc danh mục này sẽ chuyển sang Chưa phân loại.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete" />
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>" />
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
