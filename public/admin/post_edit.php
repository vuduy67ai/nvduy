<?php
/**
 * THÊM / CHỈNH SỬA BÀI VIẾT BLOG (/admin/post_edit.php)
 * - Soạn thảo Markdown có thanh công cụ chèn nhanh (tiêu đề, code Python, Output, Chart JSON, bảng)
 * - Xem trước trực tiếp qua preview.php (render bằng chính hàm PHP của trang công khai)
 * - Tải lên và chèn nhanh tệp đính kèm / ảnh ngay trong trình soạn thảo
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

$postId = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$isEdit = $postId > 0;
$post   = null;

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $post = $stmt->fetch();
    if (!$post) {
        set_flash('error', 'Không tìm thấy bài viết cần chỉnh sửa.');
        redirect_to('admin/posts.php');
    }
}

$categories  = db_query($pdo, 'SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$seriesList  = db_query($pdo, 'SELECT id, title, status FROM series ORDER BY sort_order ASC, id ASC')->fetchAll();
$preSeriesId = (!$isEdit && isset($_GET['series'])) ? max(0, (int)$_GET['series']) : 0;
$errorMsg    = '';

// Dữ liệu hiển thị trên form
$form = [
    'title'        => (string)($post['title'] ?? ''),
    'slug'         => (string)($post['slug'] ?? ''),
    'category_id'  => isset($post['category_id']) && $post['category_id'] !== null ? (int)$post['category_id'] : 0,
    'series_id'    => isset($post['series_id']) && $post['series_id'] !== null ? (int)$post['series_id'] : $preSeriesId,
    'series_order' => isset($post['series_order']) ? (int)$post['series_order'] : 0,
    'status'       => (string)($post['status'] ?? 'nháp'),
    'is_featured' => (int)($post['is_featured']??0),
    'read_time'    => isset($post['read_time']) ? (int)$post['read_time'] : 0,
    'published_at' => !empty($post['published_at']) ? date('Y-m-d\TH:i', strtotime((string)$post['published_at'])) : '',
    'summary'      => (string)($post['summary'] ?? ''),
    'content'      => (string)($post['content'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? 'save_post');

    if (!verify_csrf($token)) {
        $errorMsg = 'Mã bảo mật CSRF không hợp lệ hoặc phiên đã hết hạn. Vui lòng tải lại trang.';
    } elseif ($action === 'upload_file' && $isEdit) {
        // Tải lên tệp gắn trực tiếp vào bài viết đang sửa
        $res = handle_file_upload($_FILES['attachment'] ?? [], $pdo, $postId);
        set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect_to('admin/post_edit.php?id=' . $postId . '#attachments');
    } elseif ($action === 'detach_file' && $isEdit) {
        $fileId = (int)($_POST['file_id'] ?? 0);
        if ($fileId > 0) {
            $upd = $pdo->prepare('UPDATE files SET post_id = NULL WHERE id = :fid AND post_id = :pid');
            $upd->execute([':fid' => $fileId, ':pid' => $postId]);
            set_flash('success', 'Đã gỡ tệp khỏi bài viết (tệp vẫn được lưu ở mục Tệp đính kèm).');
        }
        redirect_to('admin/post_edit.php?id=' . $postId . '#attachments');
    } elseif ($action === 'delete_file' && $isEdit) {
        $fileId = (int)($_POST['file_id'] ?? 0);
        if ($fileId > 0) {
            $res = delete_uploaded_file($pdo, $fileId);
            set_flash($res['ok'] ? 'success' : 'error', $res['message']);
        }
        redirect_to('admin/post_edit.php?id=' . $postId . '#attachments');
    } else {
        // Lưu bài viết (Tạo mới hoặc Cập nhật)
        $form['title']        = trim((string)($_POST['title'] ?? ''));
        $form['slug']         = trim((string)($_POST['slug'] ?? ''));
        $form['category_id']  = (int)($_POST['category_id'] ?? 0);
        $form['series_id']    = (int)($_POST['series_id'] ?? 0);
        $form['series_order'] = max(0, min(999, (int)($_POST['series_order'] ?? 0)));
        $form['status']       = (string)($_POST['status'] ?? 'nháp');
        $form['is_featured'] = isset($_POST['is_featured'])?1:0;
        $form['read_time']    = (int)($_POST['read_time'] ?? 0);
        $form['published_at'] = trim((string)($_POST['published_at'] ?? ''));
        $form['summary']      = trim((string)($_POST['summary'] ?? ''));
        $form['content']      = (string)($_POST['content'] ?? '');

        if (!in_array($form['status'], ['nháp', 'đăng'], true)) {
            $form['status'] = 'nháp';
        }

        if ($form['title'] === '') {
            $errorMsg = 'Vui lòng nhập tiêu đề bài viết.';
        } elseif ($form['summary'] === '') {
            $errorMsg = 'Vui lòng nhập đoạn tóm tắt ngắn cho bài viết.';
        } elseif (trim($form['content']) === '') {
            $errorMsg = 'Vui lòng nhập nội dung bài viết (Markdown).';
        } else {
            // Kiểm tra danh mục hợp lệ
            $catId = null;
            if ($form['category_id'] > 0) {
                $chkCat = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
                $chkCat->execute([':id' => $form['category_id']]);
                if ($chkCat->fetch()) {
                    $catId = $form['category_id'];
                }
            }

            // Kiểm tra Series hợp lệ
            $seriesId = null;
            if ($form['series_id'] > 0) {
                $chkSer = $pdo->prepare('SELECT id FROM series WHERE id = :id LIMIT 1');
                $chkSer->execute([':id' => $form['series_id']]);
                if ($chkSer->fetch()) {
                    $seriesId = $form['series_id'];
                }
            }
            $seriesOrder = $seriesId !== null ? $form['series_order'] : 0;

            // Chuẩn hóa & đảm bảo slug duy nhất
            $rawSlug   = $form['slug'] !== '' ? $form['slug'] : $form['title'];
            $finalSlug = ensure_unique_slug($pdo, 'posts', $rawSlug, $isEdit ? $postId : null);

            // Tự tính thời gian đọc nếu bỏ trống hoặc <= 0
            $readTime = $form['read_time'] > 0 ? min(180, $form['read_time']) : estimate_read_time($form['content']);

            // Xử lý ngày đăng (published_at)
            $publishedAtSql = null;
            if ($form['published_at'] !== '') {
                $ts = strtotime($form['published_at']);
                if ($ts !== false) {
                    $publishedAtSql = date('Y-m-d H:i:s', $ts);
                }
            }
            if ($form['status'] === 'đăng' && $publishedAtSql === null) {
                $publishedAtSql = !empty($post['published_at']) ? (string)$post['published_at'] : date('Y-m-d H:i:s');
            }

            if ($isEdit) {
                $pdo->beginTransaction();
                $upd = $pdo->prepare(
                    'UPDATE posts
                     SET title = :title,
                         slug = :slug,
                         category_id = :category_id,
                         series_id = :series_id,
                         series_order = :series_order,
                         summary = :summary,
                         content = :content,
                         status = :status,
                         is_featured = :is_featured, read_time = :read_time,
                         published_at = :published_at
                     WHERE id = :id'
                );
                $upd->execute([
                    ':title'        => $form['title'],
                    ':slug'         => $finalSlug,
                    ':category_id'  => $catId,
                    ':series_id'    => $seriesId,
                    ':series_order' => $seriesOrder,
                    ':summary'      => $form['summary'],
                    ':content'      => $form['content'],
                    ':status'       => $form['status'],
                    ':is_featured' => $form['is_featured'],
                    ':read_time'    => $readTime,
                    ':published_at' => $publishedAtSql,
                    ':id'           => $postId,
                ]);
                if ($post['slug'] !== $finalSlug) {
                    $pdo->prepare('UPDATE projects SET post_slug=? WHERE post_slug=?')->execute([$finalSlug,$post['slug']]);
                }
                $pdo->commit();
                $savedId = $postId;
                $msg     = 'Đã cập nhật bài viết "' . $form['title'] . '".';
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO posts (title, slug, category_id, series_id, series_order, summary, content, status, is_featured, read_time, published_at)
                     VALUES (:title, :slug, :category_id, :series_id, :series_order, :summary, :content, :status, :is_featured, :read_time, :published_at)'
                );
                $ins->execute([
                    ':title'        => $form['title'],
                    ':slug'         => $finalSlug,
                    ':category_id'  => $catId,
                    ':series_id'    => $seriesId,
                    ':series_order' => $seriesOrder,
                    ':summary'      => $form['summary'],
                    ':content'      => $form['content'],
                    ':status'       => $form['status'],
                    ':is_featured' => $form['is_featured'],
                    ':read_time'    => $readTime,
                    ':published_at' => $publishedAtSql,
                ]);
                $savedId = (int)$pdo->lastInsertId();
                $msg     = 'Đã tạo bài viết mới "' . $form['title'] . '".';
            }

            // Nếu người dùng có đính kèm tệp ngay trong lúc lưu bài mới
            if (!empty($_FILES['initial_attachment']) && (int)($_FILES['initial_attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upRes = handle_file_upload($_FILES['initial_attachment'], $pdo, $savedId);
                if ($upRes['ok']) {
                    set_flash('success', $msg . ' ' . $upRes['message']);
                } else {
                    set_flash('success', $msg);
                    set_flash('warning', 'Bài đã lưu nhưng tệp đính kèm chưa tải lên được: ' . $upRes['message']);
                }
            } else {
                set_flash('success', $msg);
            }

            redirect_to('admin/post_edit.php?id=' . $savedId);
        }
    }
}

// Lấy danh sách tệp đang gắn với bài viết (khi sửa)
$attachedFiles = [];
if ($isEdit) {
    $fStmt = $pdo->prepare('SELECT * FROM files WHERE post_id = :pid ORDER BY uploaded_at DESC');
    $fStmt->execute([':pid' => $postId]);
    $attachedFiles = $fStmt->fetchAll();
}

$adminPageTitle = $isEdit ? 'Chỉnh sửa bài viết' : 'Viết bài mới';
$activeAdmin    = 'posts';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker"><?= $isEdit ? 'Chỉnh sửa bài viết #' . $postId : 'Bài viết mới' ?></div>
    <h1><?= $isEdit ? e($form['title']) : 'Soạn bài viết mới' ?></h1>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <?php if ($isEdit && ($post['status'] ?? '') === 'đăng'): ?>
      <a href="<?= e(post_url((string)$post['slug'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem bài công khai ↗</a>
    <?php endif; ?>
    <a href="<?= e(url('admin/posts.php')) ?>" class="btn btn-secondary btn-sm">← Danh sách bài viết</a>
  </div>
</div>

<?php if ($errorMsg !== ''): ?>
  <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
<?php endif; ?>

<div id="draftRestoreBanner" class="alert alert-info" hidden style="display:none; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
  <span id="draftRestoreText">Phát hiện bản nháp tự động lưu trên trình duyệt.</span>
  <div style="display:flex; gap:8px;">
    <button type="button" id="restoreDraftBtn" class="btn btn-primary btn-sm">Khôi phục bản nháp</button>
    <button type="button" id="discardDraftBtn" class="btn btn-ghost btn-sm">Xóa nháp tạm</button>
  </div>
</div>

<form id="postEditorForm" data-draft-key="nvduy_post_draft_<?= $isEdit ? 'edit_' . $postId : 'new' ?>" method="post" action="<?= e(url('admin/post_edit.php' . ($isEdit ? '?id=' . $postId : ''))) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_post" />
  <?php if ($isEdit): ?>
    <input type="hidden" name="id" value="<?= $postId ?>" />
  <?php endif; ?>

  <div class="editor-grid">
    <!-- CỘT TRÁI: TIÊU ĐỀ, TÓM TẮT, MARKDOWN EDITOR -->
    <div class="editor-main">
      <section class="admin-panel">
        <div class="form-group">
          <label class="form-label" for="postTitle">Tiêu đề bài viết *</label>
          <input
            id="postTitle"
            name="title"
            type="text"
            class="form-control"
            value="<?= e($form['title']) ?>"
            required
            maxlength="255"
            placeholder="Ví dụ: Làm sạch dữ liệu đơn hàng bằng Pandas trong 10 phút"
          />
        </div>

        <div class="form-group">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
            <label class="form-label" for="postSlug" style="margin:0;">Đường dẫn (Slug)</label>
            <button type="button" id="genSlugBtn" class="btn btn-ghost btn-sm" style="padding:3px 9px; font-size:0.78rem;">↻ Tạo từ tiêu đề</button>
          </div>
          <div class="slug-input-wrap">
            <span class="slug-prefix">/blog/</span>
            <input
              id="postSlug"
              name="slug"
              type="text"
              class="form-control"
              value="<?= e($form['slug']) ?>"
              data-auto-slug="<?= $isEdit ? '0' : '1' ?>"
              placeholder="tu-dong-tao-tu-tieu-de"
              style="font-family:var(--font-mono); font-size:0.88rem;"
            />
          </div>
          <div class="form-help">Bỏ trống để hệ thống tự tạo không dấu, tự thêm số nếu bị trùng.</div>
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="postSummary">Tóm tắt ngắn (hiển thị ở danh sách Blog &amp; SEO) *</label>
          <textarea
            id="postSummary"
            name="summary"
            rows="3"
            class="form-control"
            required
            placeholder="Tóm tắt 1–2 câu về nội dung chính và giá trị bài viết mang lại..."
          ><?= e($form['summary']) ?></textarea>
        </div>
      </section>

      <?php require dirname(__DIR__,2).'/src/layout/md_editor.php'; ?>
    </div>

    <!-- CỘT PHẢI: THIẾT LẬP XUẤT BẢN -->
    <div class="editor-side">
      <section class="admin-panel">
        <h2 style="font-size:1.05rem; margin-bottom:14px;">Xuất bản</h2>

        <div class="form-group">
          <label class="form-label" for="postStatus">Trạng thái</label>
          <select id="postStatus" name="status" class="form-control">
            <option value="nháp" <?= $form['status'] === 'nháp' ? 'selected' : '' ?>>Bản nháp (chỉ Admin thấy)</option>
            <option value="đăng" <?= $form['status'] === 'đăng' ? 'selected' : '' ?>>Đăng công khai</option>
          </select>
        </div>

        <div class="form-group">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
            <label class="form-label" for="postCategory" style="margin:0;">Danh mục</label>
            <a href="<?= e(url('admin/categories.php')) ?>" style="font-size:0.78rem; font-weight:600;">+ Quản lý</a>
          </div>
          <select id="postCategory" name="category_id" class="form-control">
            <option value="0">-- Chưa phân loại --</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $form['category_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                <?= e($c['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
            <label class="form-label" for="postSeries" style="margin:0;">Thuộc Series</label>
            <a href="<?= e(url('admin/series.php')) ?>" style="font-size:0.78rem; font-weight:600;">+ Quản lý</a>
          </div>
          <select id="postSeries" name="series_id" class="form-control">
            <option value="0">-- Không thuộc series --</option>
            <?php foreach ($seriesList as $sr): ?>
              <option value="<?= (int)$sr['id'] ?>" <?= $form['series_id'] === (int)$sr['id'] ? 'selected' : '' ?>>
                <?= e($sr['title']) ?> (<?= e($sr['status']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="postSeriesOrder">Thứ tự trong Series</label>
          <input
            id="postSeriesOrder"
            name="series_order"
            type="number"
            min="0"
            max="999"
            class="form-control"
            value="<?= $form['series_order'] > 0 ? (int)$form['series_order'] : '' ?>"
            placeholder="VD: 1, 2, 3..."
          />
          <div class="form-help">Số nhỏ hiển thị trước trong mục lục chuỗi bài.</div>
        </div>

        <div class="form-group">
          <label class="form-group"><input type="checkbox" name="is_featured" <?= $form['is_featured']?'checked':'' ?>> Ưu tiên trên trang chủ khi đăng</label>
          <label class="form-label" for="postReadTime">Thời gian đọc (phút)</label>
          <input
            id="postReadTime"
            name="read_time"
            type="number"
            min="0"
            max="180"
            class="form-control"
            value="<?= $form['read_time'] > 0 ? (int)$form['read_time'] : '' ?>"
            placeholder="Để trống để tự ước lượng"
          />
        </div>

        <div class="form-group">
          <label class="form-label" for="postPublishedAt">Thời điểm đăng</label>
          <input
            id="postPublishedAt"
            name="published_at"
            type="datetime-local"
            class="form-control"
            value="<?= e($form['published_at']) ?>"
          />
          <div class="form-help">Bỏ trống sẽ tự lấy thời điểm hiện tại khi đăng.</div>
        </div>

        <?php if (!$isEdit): ?>
          <div class="form-group">
            <label class="form-label" for="initialAttachment">Đính kèm tệp ngay (tùy chọn)</label>
            <input
              id="initialAttachment"
              name="initial_attachment"
              type="file"
              class="form-control"
              accept=".csv,.xlsx,.py,.ipynb,.pdf,.png,.jpg,.jpeg,.webp,.txt,.json"
            />
            <div class="form-help">Tối đa 10 MB. Sau khi lưu bài có thể tải thêm nhiều tệp khác.</div>
          </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary" style="width:100%;">
          <span class="admin-btn-icon"><?= ev_icon('save', 15) ?><span><?= $isEdit ? 'Lưu thay đổi' : 'Tạo bài viết' ?></span></span>
        </button>
      </section>

      <?php if ($isEdit): ?>
        <section class="admin-panel" style="padding:16px 18px;">
          <div style="font-size:0.84rem;" class="muted">
            <div>Lượt xem: <strong style="color:var(--text);"><?= number_format((int)($post['views'] ?? 0)) ?></strong></div>
            <div style="margin-top:4px;">Cập nhật lần cuối: <strong style="color:var(--text);"><?= e(format_date_vn($post['updated_at'] ?? null)) ?></strong></div>
          </div>
        </section>
      <?php endif; ?>
    </div>
  </div>
</form>

<!-- KHU VỰC TỆP ĐÍNH KÈM TRỰC TIẾP CỦA BÀI VIẾT (HIỆN KHI ĐÃ LƯU BÀI) -->
<?php if ($isEdit): ?>
  <section id="attachments" class="admin-panel" style="margin-top:4px;">
    <div class="admin-panel-head">
      <div>
        <h2 class="admin-heading-icon"><?= ev_icon('files', 18) ?><span>Tệp đính kèm của bài viết (<?= count($attachedFiles) ?>)</span></h2>
        <div class="muted" style="font-size:0.84rem;">
          Tệp tải lên tại đây sẽ tự hiện ở mục "Tệp đính kèm" cuối bài viết công khai, hoặc bấm <strong>Chèn vào bài</strong> để đưa ảnh/liên kết vào Markdown.
        </div>
      </div>
      <a href="<?= e(url('admin/files.php')) ?>" class="btn btn-secondary btn-sm">Mở kho tệp →</a>
    </div>

    <!-- Form tải thêm tệp gắn vào bài này -->
    <form method="post" action="<?= e(url('admin/post_edit.php?id=' . $postId)) ?>" enctype="multipart/form-data" class="admin-filter-bar" style="margin-bottom:18px; padding:12px; background:var(--surface-alt); border-radius:var(--radius-sm);">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload_file" />
      <input type="hidden" name="id" value="<?= $postId ?>" />
      <input
        type="file"
        name="attachment"
        class="form-control"
        required
        accept=".csv,.xlsx,.py,.ipynb,.pdf,.png,.jpg,.jpeg,.webp,.txt,.json"
        style="flex:1; min-width:220px;"
      />
      <button type="submit" class="btn btn-primary btn-sm">⬆ Tải lên &amp; gắn vào bài</button>
    </form>

    <?php if (empty($attachedFiles)): ?>
      <p class="muted" style="margin:0;">Bài viết này chưa có tệp đính kèm nào. Định dạng cho phép: <code>csv, xlsx, py, ipynb, pdf, png, jpg, jpeg, webp, txt, json</code> (tối đa 10 MB).</p>
    <?php else: ?>
      <div class="attachment-list">
        <?php foreach ($attachedFiles as $f): ?>
          <?php
            $isImg   = is_image_filename((string)$f['stored_name']);
            $mdCode  = build_file_markdown($f);
            $imgUrl  = url('uploads/' . rawurlencode((string)$f['stored_name']));
          ?>
          <div class="attachment-item">
            <div style="display:flex; align-items:center; gap:12px; min-width:0;">
              <?php if ($isImg): ?>
                <img src="<?= e($imgUrl) ?>" alt="<?= e($f['original_name']) ?>" class="file-thumb" />
              <?php else: ?>
                <div class="file-icon-box"><?= e(strtoupper(pathinfo((string)$f['original_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></div>
              <?php endif; ?>
              <div style="min-width:0;">
                <div style="font-weight:700; word-break:break-word;"><?= e($f['original_name']) ?></div>
                <div class="muted" style="font-size:0.8rem;">
                  <?= e(format_file_size((int)$f['size'])) ?> · <?= e(format_date_vn($f['uploaded_at'])) ?>
                </div>
              </div>
            </div>

            <div class="action-btns">
              <button type="button" class="btn btn-primary btn-sm" data-insert-md="<?= e($mdCode) ?>">Chèn vào bài</button>
              <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($mdCode) ?>">Chép MD</button>
              <a href="<?= e(url('admin/files.php?download=' . (int)$f['id'])) ?>" class="btn btn-secondary btn-sm">Tải</a>

              <form method="post" action="<?= e(url('admin/post_edit.php?id=' . $postId)) ?>" style="display:inline; margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="detach_file" />
                <input type="hidden" name="id" value="<?= $postId ?>" />
                <input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>" />
                <button type="submit" class="btn btn-ghost btn-sm" title="Gỡ khỏi bài nhưng vẫn giữ tệp trong kho">Gỡ</button>
              </form>

              <form method="post" action="<?= e(url('admin/post_edit.php?id=' . $postId)) ?>" style="display:inline; margin:0;" data-confirm="Xóa vĩnh viễn tệp '<?= e($f['original_name']) ?>' khỏi máy chủ?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_file" />
                <input type="hidden" name="id" value="<?= $postId ?>" />
                <input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>" />
                <button type="submit" class="btn-danger btn-sm">Xóa</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
