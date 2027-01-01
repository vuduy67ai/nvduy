<?php
/**
 * QUẢN LÝ TỆP ĐÍNH KÈM & ẢNH (/admin/files.php)
 * - Tải lên an toàn (whitelist đuôi tệp, kiểm tra MIME, đổi tên ngẫu nhiên, giới hạn 10 MB)
 * - Gắn / đổi bài viết cho từng tệp, chép mã Markdown, tải về kiểm tra, xóa sạch DB + ổ đĩa
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

// Cho phép Admin tải về kiểm tra bất kỳ tệp nào (kể cả tệp chưa gắn bài hoặc gắn bài nháp)
if (isset($_GET['download'])) {
    $dlId = (int)$_GET['download'];
    if ($dlId > 0) {
        $stmt = $pdo->prepare('SELECT original_name, stored_name FROM files WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $dlId]);
        $file = $stmt->fetch();

        if ($file) {
            $fullPath = resolve_uploaded_file_path((string)$file['stored_name']);
            if ($fullPath !== null) {
                $downloadName = preg_replace('/[^\w.\-\p{L} ]+/u', '_', (string)$file['original_name']);
                $downloadName = trim((string)$downloadName) !== '' ? $downloadName : basename($fullPath);

                header('Content-Description: File Transfer');
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
                header('Content-Length: ' . (string)filesize($fullPath));
                header('X-Content-Type-Options: nosniff');
                readfile($fullPath);
                exit;
            }
        }
    }
    set_flash('error', 'Không tìm thấy tệp trên máy chủ.');
    redirect_to('admin/files.php');
}

// Xử lý POST (Upload / Gắn bài viết / Xóa tệp)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? '');

    if (!verify_csrf($token)) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/files.php');
    }

    if ($action === 'upload') {
        $targetPostId = isset($_POST['post_id']) && (int)$_POST['post_id'] > 0 ? (int)$_POST['post_id'] : null;
        $res = handle_file_upload($_FILES['file'] ?? [], $pdo, $targetPostId);
        set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect_to('admin/files.php');
    }

    if ($action === 'reassign') {
        $fileId       = (int)($_POST['id'] ?? 0);
        $targetPostId = isset($_POST['post_id']) && (int)$_POST['post_id'] > 0 ? (int)$_POST['post_id'] : null;
        if ($fileId > 0) {
            if ($targetPostId !== null) {
                $chk = $pdo->prepare('SELECT id FROM posts WHERE id = :id LIMIT 1');
                $chk->execute([':id' => $targetPostId]);
                if (!$chk->fetch()) {
                    $targetPostId = null;
                }
            }
            $upd = $pdo->prepare('UPDATE files SET post_id = :pid WHERE id = :id');
            $upd->execute([':pid' => $targetPostId, ':id' => $fileId]);
            set_flash('success', 'Đã cập nhật bài viết gắn kèm cho tệp.');
        }
        redirect_to('admin/files.php');
    }

    if ($action === 'delete') {
        $fileId = (int)($_POST['id'] ?? 0);
        if ($fileId > 0) {
            $res = delete_uploaded_file($pdo, $fileId);
            set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        }
        redirect_to('admin/files.php');
    }
}

// Danh sách bài viết (để gắn tệp và lọc)
$allPosts = db_query($pdo, 'SELECT id, title, status FROM posts ORDER BY updated_at DESC, id DESC')->fetchAll();

// Bộ lọc GET
$filterPost = isset($_GET['post']) ? trim((string)$_GET['post']) : 'all';

$sql = 'SELECT f.*, p.title AS post_title, p.status AS post_status
        FROM files f
        LEFT JOIN posts p ON p.id = f.post_id';
$params = [];

if ($filterPost === 'unassigned') {
    $sql .= ' WHERE f.post_id IS NULL';
} elseif (ctype_digit($filterPost) && (int)$filterPost > 0) {
    $sql .= ' WHERE f.post_id = :pid';
    $params[':pid'] = (int)$filterPost;
}
$sql .= ' ORDER BY f.uploaded_at DESC, f.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$files = $stmt->fetchAll();

$totalBytes = 0;
foreach ($files as $f) {
    $totalBytes += (int)$f['size'];
}

$adminPageTitle = 'Tệp đính kèm';
$activeAdmin    = 'files';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Kho dữ liệu &amp; hình ảnh</div>
    <h1>Tệp đính kèm</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Đang hiển thị <strong><?= count($files) ?></strong> tệp · Tổng dung lượng <strong><?= e(format_file_size($totalBytes)) ?></strong>
    </p>
  </div>
  <a href="<?= e(url('admin/posts.php')) ?>" class="btn btn-secondary btn-sm">← Quản lý bài viết</a>
</div>

<!-- FORM TẢI TỆP LÊN -->
<section class="admin-panel">
  <div class="admin-panel-head">
    <h2>⬆ Tải tệp mới lên máy chủ</h2>
    <span class="muted" style="font-size:0.82rem;">Tối đa 10 MB · Đổi tên ngẫu nhiên an toàn</span>
  </div>

  <form method="post" action="<?= e(url('admin/files.php')) ?>" enctype="multipart/form-data" class="admin-filter-bar">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload" />

    <input
      type="file"
      name="file"
      class="form-control"
      required
      accept=".csv,.xlsx,.py,.ipynb,.pdf,.png,.jpg,.jpeg,.webp,.txt,.json"
      style="flex:1; min-width:230px;"
    />

    <select name="post_id" class="form-control" style="width:auto; min-width:220px;" aria-label="Gắn vào bài viết">
      <option value="0">-- Chưa gắn bài viết --</option>
      <?php foreach ($allPosts as $p): ?>
        <option value="<?= (int)$p['id'] ?>">
          <?= e($p['title']) ?> (<?= e($p['status']) ?>)
        </option>
      <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn-primary btn-sm">Tải lên</button>
  </form>

  <div class="form-help" style="margin-top:10px;">
    Định dạng hỗ trợ: <code>csv, xlsx, py, ipynb, pdf, png, jpg, jpeg, webp, txt, json</code>.
    Lưu ý: Khách chỉ tải được tệp dữ liệu qua <code>download.php</code> khi tệp đã gắn vào một bài viết ở trạng thái <strong>Đã đăng</strong>.
  </div>
</section>

<!-- DANH SÁCH TỆP -->
<section class="admin-panel">
  <div class="admin-panel-head">
    <h2>Danh sách tệp đã tải lên</h2>
    <form method="get" action="<?= e(url('admin/files.php')) ?>" style="display:flex; gap:8px; align-items:center;">
      <select name="post" class="form-control" style="width:auto; min-width:210px; padding:7px 10px; font-size:0.86rem;" onchange="this.form.submit()">
        <option value="all" <?= $filterPost === 'all' ? 'selected' : '' ?>>Tất cả tệp</option>
        <option value="unassigned" <?= $filterPost === 'unassigned' ? 'selected' : '' ?>>Chưa gắn bài viết</option>
        <?php foreach ($allPosts as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= $filterPost === (string)$p['id'] ? 'selected' : '' ?>>
            Bài: <?= e($p['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Tệp tin</th>
          <th>Kích thước</th>
          <th>Gắn vào bài viết</th>
          <th>Ngày tải</th>
          <th style="text-align:right;">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($files)): ?>
          <tr>
            <td colspan="5" class="muted" style="text-align:center; padding:26px 12px;">
              Chưa có tệp nào trong mục này. Hãy chọn tệp ở khung phía trên để tải lên.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($files as $f): ?>
            <?php
              $isImg  = is_image_filename((string)$f['stored_name']);
              $mdCode = build_file_markdown($f);
              $imgUrl = url('uploads/' . rawurlencode((string)$f['stored_name']));
            ?>
            <tr>
              <td>
                <div style="display:flex; align-items:center; gap:12px;">
                  <?php if ($isImg): ?>
                    <a href="<?= e($imgUrl) ?>" target="_blank" rel="noopener noreferrer">
                      <img src="<?= e($imgUrl) ?>" alt="<?= e($f['original_name']) ?>" class="file-thumb" />
                    </a>
                  <?php else: ?>
                    <div class="file-icon-box"><?= e(strtoupper(pathinfo((string)$f['original_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></div>
                  <?php endif; ?>
                  <div>
                    <strong style="word-break:break-word;"><?= e($f['original_name']) ?></strong>
                    <div class="muted" style="font-size:0.75rem; font-family:var(--font-mono);">
                      <?= e($f['stored_name']) ?>
                    </div>
                  </div>
                </div>
              </td>
              <td style="white-space:nowrap;"><?= e(format_file_size((int)$f['size'])) ?></td>
              <td>
                <form method="post" action="<?= e(url('admin/files.php')) ?>" style="display:flex; gap:6px; align-items:center; margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reassign" />
                  <input type="hidden" name="id" value="<?= (int)$f['id'] ?>" />
                  <select name="post_id" class="form-control" style="min-width:170px; max-width:230px; padding:6px 8px; font-size:0.84rem;" aria-label="Đổi bài viết gắn kèm">
                    <option value="0">-- Chưa gắn --</option>
                    <?php foreach ($allPosts as $p): ?>
                      <option value="<?= (int)$p['id'] ?>" <?= (int)($f['post_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
                        <?= e($p['title']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn btn-secondary btn-sm">Lưu</button>
                </form>
              </td>
              <td class="muted" style="white-space:nowrap;"><?= e(format_date_vn($f['uploaded_at'])) ?></td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="action-btns" style="justify-content:flex-end;">
                  <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($mdCode) ?>" title="Sao chép cú pháp Markdown để dán vào bài viết">Chép MD</button>
                  <a href="<?= e(url('admin/files.php?download=' . (int)$f['id'])) ?>" class="btn btn-secondary btn-sm">Tải</a>
                  <form method="post" action="<?= e(url('admin/files.php')) ?>" style="display:inline; margin:0;" data-confirm="Xóa vĩnh viễn tệp '<?= e($f['original_name']) ?>' khỏi máy chủ?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="id" value="<?= (int)$f['id'] ?>" />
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
