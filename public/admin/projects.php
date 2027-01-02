<?php
/**
 * QUẢN LÝ DỰ ÁN (/admin/projects.php)
 * - Xem danh sách dự án theo thứ tự hiển thị (sort_order ASC)
 * - Đổi thứ tự lên/xuống, chọn Dự án tiêu biểu trên Trang chủ, sửa và xóa dự án (POST + CSRF)
 */
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/src/media_admin.php';
require_once dirname(__DIR__, 2) . '/src/portfolio.php';

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);

    if (!verify_csrf($token)) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/projects.php');
    }

    if (in_array($action, ['set_featured','unfeature'], true) && $id > 0) {
        $chk = $pdo->prepare('SELECT * FROM projects WHERE id = :id LIMIT 1');
        $chk->execute([':id' => $id]);
        $row = $chk->fetch();
        if ($row) {
            $row = portfolio_project($row);
            $pdo->beginTransaction();
            try {

                $upd = $pdo->prepare('UPDATE projects SET is_featured = :flag WHERE id = :id');
                $upd->execute([':id' => $id, ':flag' => (int)($action === 'set_featured')]);
                $pdo->commit();
                set_flash('success', $action === 'set_featured' ? 'Đã ưu tiên dự án. Trang chủ hiển thị tối đa ba dự án công khai.' : 'Đã bỏ ưu tiên dự án.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log('[NVDUY_PROJECTS] ' . $e->getMessage());
                set_flash('error', 'Không thể cập nhật dự án tiêu biểu.');
            }
        }
        redirect_to('admin/projects.php');
    }

    if (($action === 'move_up' || $action === 'move_down') && $id > 0) {
        $rows = db_query($pdo, 'SELECT id, sort_order FROM projects ORDER BY sort_order ASC, id ASC')->fetchAll();
        $ids  = array_map(static fn(array $r): int => (int)$r['id'], $rows);
        $pos  = array_search($id, $ids, true);

        if ($pos !== false) {
            $swapPos = $action === 'move_up' ? $pos - 1 : $pos + 1;
            if (isset($ids[$swapPos])) {
                $tmp           = $ids[$pos];
                $ids[$pos]     = $ids[$swapPos];
                $ids[$swapPos] = $tmp;

                $pdo->beginTransaction();
                try {
                    $upd = $pdo->prepare('UPDATE projects SET sort_order = :ord WHERE id = :id');
                    foreach ($ids as $index => $pid) {
                        $upd->execute([':ord' => $index + 1, ':id' => $pid]);
                    }
                    $pdo->commit();
                    set_flash('success', 'Đã cập nhật thứ tự hiển thị dự án.');
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    set_flash('error', 'Không thể cập nhật thứ tự dự án.');
                }
            }
        }
        redirect_to('admin/projects.php');
    }

    if ($action === 'delete' && $id > 0) {
        $stmt = $pdo->prepare('SELECT id, title, cover_image FROM projects WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if ($row) {
            $pdo->beginTransaction();
            $del = $pdo->prepare('DELETE FROM projects WHERE id = :id');
            $del->execute([':id' => $id]);
            media_forget($pdo, 'project:'.$id);
            db_query($pdo, 'DELETE FROM profile WHERE `key`=?', [project_source_key($id)]);
            $pdo->commit();
            set_flash('success', 'Đã xóa dự án "' . $row['title'] . '".');
        } else {
            set_flash('error', 'Không tìm thấy dự án cần xóa.');
        }
        redirect_to('admin/projects.php');
    }
}

$projects = db_query($pdo, 'SELECT * FROM projects ORDER BY sort_order ASC, id ASC')->fetchAll();

$projects = array_map('portfolio_project', $projects);
$homeIds = db_query($pdo,'SELECT id FROM projects WHERE is_public=1 ORDER BY is_featured DESC,sort_order,id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
$adminPageTitle = 'Quản lý Dự án';
$activeAdmin    = 'projects';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Thực hành &amp; Sản phẩm</div>
    <h1>Quản lý Dự án (<?= count($projects) ?>)</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Mọi thay đổi ở đây sẽ cập nhật ngay lên <strong>Trang chủ</strong>, trang <strong>Dự án</strong> và <strong>CV trực tuyến</strong>.
    </p>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(url('du-an')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem trang Dự án ↗</a>
    <a href="<?= e(url('admin/project_edit.php')) ?>" class="btn btn-primary btn-sm">+ Thêm dự án mới</a>
  </div>
</div>

<section class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th style="width:74px;">Thứ tự</th>
          <th>Dự án</th>
          <th>Trạng thái</th>
          <th>Mẫu / tiến độ</th>
          <th>Nhóm lọc</th>
          <th style="text-align:right;">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($projects)): ?>
          <tr>
            <td colspan="6" class="muted" style="text-align:center; padding:28px 12px;">
              Chưa có dự án nào.
              <a href="<?= e(url('admin/project_edit.php')) ?>" style="font-weight:600; margin-left:6px;">Thêm dự án đầu tiên →</a>
            </td>
          </tr>
        <?php else: ?>
          <?php $totalProj = count($projects); ?>
          <?php foreach ($projects as $idx => $pr): ?>
            <?php
              $cats = json_list($pr['categories_json'] ?? null);
              $coverName = trim((string)($pr['cover_image'] ?? ''));
              $hasCover  = $coverName !== '' && resolve_uploaded_file_path($coverName) !== null;
              $coverUrl  = $hasCover ? project_thumbnail($pr) : '';
            ?>
            <tr>
              <td style="white-space:nowrap;">
                <div style="display:inline-flex; align-items:center; gap:4px;">
                  <strong style="min-width:20px; display:inline-block;">#<?= (int)$pr['sort_order'] ?></strong>
                  <form method="post" action="<?= e(url('admin/projects.php')) ?>" style="display:inline; margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="move_up" />
                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>" />
                    <button type="submit" class="btn btn-ghost btn-sm" style="padding:3px 6px;" title="Đưa lên trên" <?= $idx === 0 ? 'disabled' : '' ?>>↑</button>
                  </form>
                  <form method="post" action="<?= e(url('admin/projects.php')) ?>" style="display:inline; margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="move_down" />
                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>" />
                    <button type="submit" class="btn btn-ghost btn-sm" style="padding:3px 6px;" title="Đưa xuống dưới" <?= $idx === $totalProj - 1 ? 'disabled' : '' ?>>↓</button>
                  </form>
                </div>
              </td>
              <td>
                <div style="display:flex; align-items:center; gap:12px;">
                  <?php if ($hasCover): ?>
                    <img src="<?= e($coverUrl) ?>" alt="<?= e($pr['title']) ?>" class="file-thumb" />
                  <?php else: ?>
                    <div class="file-icon-box">PRJ</div>
                  <?php endif; ?>
                  <div>
                    <a href="<?= e(url('admin/project_edit.php?id=' . (int)$pr['id'])) ?>" style="font-weight:700; color:var(--text);">
                      <?= e($pr['title']) ?>
                    </a>
                    <?php $rank = array_search($pr['id'], $homeIds, true); ?>
                    <?php if ($rank !== false): ?><span class="tag">Trang chủ · <?= $rank+1 ?></span><?php endif; ?>
                    <?php if (!$pr['is_public']): ?><span class="tag">Đã ẩn</span><?php elseif (!$pr['show_on_cv']): ?><span class="tag">Không in CV</span><?php endif; ?>
                    <?php if ((int)$pr['is_featured'] === 1): ?>
                      <span class="badge badge-done" style="margin-left:6px;"><?= ev_icon('star', 12) ?><span>Tiêu biểu</span></span>
                    <?php endif; ?>
                    <div class="muted" style="font-size:0.8rem; margin-top:2px;">
                      <?= e($pr['time_range'] ?: 'Chưa ghi thời gian') ?> · <?= (int)$pr['is_group'] === 1 ? 'Dự án nhóm' : 'Cá nhân' ?>
                    </div>
                  </div>
                </div>
              </td>
              <td style="white-space:nowrap;">
                <span class="badge <?= e(status_badge_class((string)$pr['status'])) ?>"><?= e($pr['status']) ?></span>
              </td>
              <td style="white-space:nowrap;" class="muted"><?= $pr['sample'] ? 'Ý tưởng' : 'Bước '.(int)$pr['progress_step'].'/4' ?></td>
              <td>
                <div class="tag-list">
                  <?php foreach ($cats as $c): ?>
                    <span class="tag"><?= e((string)$c) ?></span>
                  <?php endforeach; ?>
                </div>
              </td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="action-btns" style="justify-content:flex-end;">
                  <a href="<?= e(url('admin/project_edit.php?id=' . (int)$pr['id'])) ?>" class="btn btn-secondary btn-sm">Sửa</a>

                  <?php if ((int)$pr['is_featured'] === 1): ?>
                    <form method="post" action="<?= e(url('admin/projects.php')) ?>" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="unfeature">
                      <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                      <button class="btn btn-ghost btn-sm" type="submit">Bỏ ưu tiên</button>
                    </form>
                  <?php elseif ($pr['is_public']): ?>
                    <form method="post" action="<?= e(url('admin/projects.php')) ?>" style="display:inline; margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="set_featured" />
                      <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>" />
                      <button type="submit" class="btn btn-ghost btn-sm admin-btn-icon" title="Hiển thị ở khối Dự án tiêu biểu trên Trang chủ"><?= ev_icon('star', 13) ?><span>Tiêu biểu</span></button>
                    </form>
                  <?php endif; ?>

                  <form method="post" action="<?= e(url('admin/projects.php')) ?>" style="display:inline; margin:0;" data-confirm="Bạn chắc chắn muốn xóa dự án '<?= e($pr['title']) ?>'?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>" />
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
