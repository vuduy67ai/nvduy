<?php
/**
 * THÊM / CHỈNH SỬA DỰ ÁN (/admin/project_edit.php)
 * - Hỗ trợ đầy đủ các trường hiển thị trên Trang chủ, Trang Dự án và CV
 * - Tải ảnh bìa an toàn (png, jpg, jpeg, webp <= 5 MB), chọn bài viết liên quan và phân loại ý tưởng hoặc dự án thực tế
 */
declare(strict_types=1);
require_once dirname(__DIR__, 2).'/src/media_admin.php';
require_once dirname(__DIR__, 2) . '/src/portfolio.php';

require_once dirname(__DIR__, 2) . '/src/auth.php';
require_once dirname(__DIR__, 2) . '/src/upload.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

$projectId = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$isEdit    = $projectId > 0;
$project   = null;

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM projects WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $projectId]);
    $project = $stmt->fetch();
    if ($project) $project = portfolio_project($project);
    if (!$project) {
        set_flash('error', 'Không tìm thấy dự án cần chỉnh sửa.');
        redirect_to('admin/projects.php');
    }
}

$allowedStatuses   = ['Đang làm', 'Hoàn thành', 'Dự kiến'];
$allowedCategories = ['Dữ liệu', 'Web', 'Môn học', 'Ngoài lớp'];
$allPosts          = db_query($pdo, 'SELECT slug, title, status FROM posts ORDER BY updated_at DESC, id DESC')->fetchAll();

// Tính thứ tự mặc định cho dự án mới
$nextSortOrder = (int)db_query($pdo, 'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM projects')->fetchColumn();

$formats = ['real'=>'Dự án thực tế', 'sample'=>'Ý tưởng / dự án mẫu'];
$form = [
    'format' => !empty($project['sample']) ? 'sample' : 'real',
    'title'         => (string)($project['title'] ?? ''),
    'status'        => (string)($project['status'] ?? 'Đang làm'),
    'time_range'    => (string)($project['time_range'] ?? ''),
    'short_desc'    => (string)($project['short_desc'] ?? ''),
    'problem'       => (string)($project['problem'] ?? ''),
    'data_desc'     => (string)($project['data_desc'] ?? ''),
    'my_role'       => (string)($project['my_role'] ?? ''),
    'result'        => (string)($project['result'] ?? ''),
    'link'          => (string)($project['link'] ?? ''),
    'source_link'   => $isEdit ? profile_val($profile, project_source_key($projectId)) : '',
    'cover_image'   => (string)($project['cover_image'] ?? ''),
    'categories'    => json_list($project['categories_json'] ?? null),
    'tags_str'      => implode(', ', json_list($project['tags_json'] ?? null)),
    'is_group'      => (int)($project['is_group'] ?? 0),
    'progress_step' => max(1, min(4, (int)($project['progress_step'] ?? 1))),
    'is_public' => (int)($project['is_public'] ?? 1),
    'show_on_cv' => (int)($project['show_on_cv'] ?? 1),
    'is_featured'   => (int)($project['is_featured'] ?? 0),
    'post_slug'     => (string)($project['post_slug'] ?? ''),
    'sort_order'    => isset($project['sort_order']) ? (int)$project['sort_order'] : $nextSortOrder,
];

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');

    $form['format'] = (string)($_POST['format'] ?? $form['format']);
    $form['title']         = trim((string)($_POST['title'] ?? ''));
    $form['status']        = trim((string)($_POST['status'] ?? 'Đang làm'));
    $form['time_range']    = trim((string)($_POST['time_range'] ?? ''));
    $form['short_desc']    = trim((string)($_POST['short_desc'] ?? ''));
    $form['problem']       = trim((string)($_POST['problem'] ?? ''));
    $form['data_desc']     = trim((string)($_POST['data_desc'] ?? ''));
    $form['my_role']       = trim((string)($_POST['my_role'] ?? ''));
    $form['result']        = trim((string)($_POST['result'] ?? ''));
    $form['link']          = trim((string)($_POST['link'] ?? ''));
    $form['source_link']   = trim((string)($_POST['source_link'] ?? ''));
    $form['categories']    = array_values(array_intersect(
        $allowedCategories,
        is_array($_POST['categories'] ?? null) ? $_POST['categories'] : []
    ));
    $form['tags_str']      = trim((string)($_POST['tags_str'] ?? ''));
    $form['is_group']      = isset($_POST['is_group']) && (int)$_POST['is_group'] === 1 ? 1 : 0;
    $form['progress_step'] = max(1, min(4, (int)($_POST['progress_step'] ?? 1)));
    $form['is_public'] = isset($_POST['is_public']) ? 1 : 0;
    $form['show_on_cv'] = isset($_POST['show_on_cv']) ? 1 : 0;
    $form['is_featured']   = isset($_POST['is_featured']) ? 1 : 0;
    $form['post_slug']     = trim((string)($_POST['post_slug'] ?? ''));
    $form['sort_order']    = max(0, (int)($_POST['sort_order'] ?? 0));
    $removeCover           = isset($_POST['remove_cover']);

    if (!verify_csrf($token)) {
        $errorMsg = 'Mã bảo mật CSRF không hợp lệ hoặc phiên đã hết hạn. Vui lòng tải lại trang.';
    } elseif (!isset($formats[$form['format']])) {
        $errorMsg = 'Hãy chọn một kiểu hiển thị trong danh sách.';
    } elseif ($form['title'] === '') {
        $errorMsg = 'Vui lòng nhập tên dự án.';
    } elseif ($form['short_desc'] === '') {
        $errorMsg = 'Vui lòng nhập mô tả ngắn của dự án.';
    } elseif ($form['problem'] === '' || $form['my_role'] === '' || $form['result'] === '') {
        $errorMsg = 'Vui lòng nhập bài toán, cách làm và đầu ra của dự án.';
    } elseif ($form['link'] !== '' && preg_match('/^https?:\/\//i', $form['link']) !== 1) {
        $errorMsg = 'Liên kết dự án phải bắt đầu bằng http:// hoặc https:// (hoặc để trống).';
    } elseif ($form['source_link'] !== '' && preg_match('/^https?:\/\//i', $form['source_link']) !== 1) {
        $errorMsg = 'Liên kết mã nguồn phải bắt đầu bằng http:// hoặc https:// (hoặc để trống).';
    } else {
        if (!in_array($form['status'], $allowedStatuses, true)) {
            $form['status'] = 'Đang làm';
        }

        // Xử lý ảnh bìa (tải mới hoặc xóa ảnh cũ)
        $coverToSave = $form['cover_image'];
        $uploadedNewCover = false;

        if (!empty($_FILES['cover_file']) && (int)($_FILES['cover_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handle_cover_image_upload($_FILES['cover_file']);
            if (!$up['ok']) {
                $errorMsg = $up['message'];
            } else {
                $coverToSave = (string)$up['filename'];
                $uploadedNewCover = true;
            }
        } elseif ($removeCover) {
            $coverToSave = '';
        }

        if ($errorMsg === '') {
            // Tách danh sách thẻ công nghệ
            $tags = [];
            foreach (explode(',', $form['tags_str']) as $rawTag) {
                $t = trim($rawTag);
                if ($t !== '') {
                    $tags[] = $t;
                }
            }

            $demoKey = '';
            if ($form['format'] !== 'real') $form['categories'][] = 'Mô phỏng';
            $categoriesJson = json_encode($form['categories'], JSON_UNESCAPED_UNICODE);
            $tagsJson       = json_encode($tags, JSON_UNESCAPED_UNICODE);
            $linkVal        = $form['link'] !== '' ? $form['link'] : null;
            $coverVal       = $coverToSave !== '' ? $coverToSave : null;
            $postSlugVal    = $form['post_slug'] !== '' ? $form['post_slug'] : null;

            $pdo->beginTransaction();
            try {
                if ($isEdit) {
                    $sql = 'UPDATE projects
                            SET title = :title,
                                status = :status,
                                time_range = :time_range,
                                short_desc = :short_desc,
                                problem = :problem,
                                data_desc = :data_desc,
                                my_role = :my_role,
                                result = :result,
                                link = :link,
                                cover_image = :cover_image,
                                categories_json = :categories_json,
                                tags_json = :tags_json,
                                is_group = :is_group,
                                progress_step = :progress_step,
                                is_public = :is_public, show_on_cv = :show_on_cv, is_featured = :is_featured,
                                demo_key = :demo_key,
                                post_slug = :post_slug,
                                sort_order = :sort_order
                            WHERE id = :id';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':title'                 => $form['title'],
                        ':status'                => $form['status'],
                        ':time_range'            => $form['time_range'],
                        ':short_desc'            => $form['short_desc'],
                        ':problem'               => $form['problem'],
                        ':data_desc'             => $form['data_desc'],
                        ':my_role'               => $form['my_role'],
                        ':result'                => $form['result'],
                        ':link'                  => $linkVal,
                        ':cover_image'           => $coverVal,
                        ':categories_json'       => $categoriesJson,
                        ':tags_json'             => $tagsJson,
                        ':is_group'              => $form['is_group'],
                        ':progress_step'         => $form['progress_step'],
                        ':is_public' => $form['is_public'],
                        ':show_on_cv' => $form['show_on_cv'],
                        ':is_featured'           => $form['is_featured'],
                        ':demo_key' => $demoKey,
                        ':post_slug'             => $postSlugVal,
                        ':sort_order'            => $form['sort_order'],
                        ':id'                    => $projectId,
                    ]);
                    $savedId = $projectId;
                    $msg     = 'Đã cập nhật dự án "' . $form['title'] . '".';
                } else {
                    $sql = 'INSERT INTO projects (
                                title, status, time_range, short_desc, problem, data_desc,
                                my_role, result, link, cover_image, categories_json, tags_json,
                                is_group, progress_step, is_public, show_on_cv, is_featured, demo_key, post_slug, sort_order
                            ) VALUES (
                                :title, :status, :time_range, :short_desc, :problem, :data_desc,
                                :my_role, :result, :link, :cover_image, :categories_json, :tags_json,
                                :is_group, :progress_step, :is_public, :show_on_cv, :is_featured, :demo_key, :post_slug, :sort_order
                            )';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':title'                 => $form['title'],
                        ':status'                => $form['status'],
                        ':time_range'            => $form['time_range'],
                        ':short_desc'            => $form['short_desc'],
                        ':problem'               => $form['problem'],
                        ':data_desc'             => $form['data_desc'],
                        ':my_role'               => $form['my_role'],
                        ':result'                => $form['result'],
                        ':link'                  => $linkVal,
                        ':cover_image'           => $coverVal,
                        ':categories_json'       => $categoriesJson,
                        ':tags_json'             => $tagsJson,
                        ':is_group'              => $form['is_group'],
                        ':progress_step'         => $form['progress_step'],
                        ':is_public' => $form['is_public'],
                        ':show_on_cv' => $form['show_on_cv'],
                        ':is_featured'           => $form['is_featured'],
                        ':demo_key' => $demoKey,
                        ':post_slug'             => $postSlugVal,
                        ':sort_order'            => $form['sort_order'],
                    ]);
                    $savedId = (int)$pdo->lastInsertId();
                    $msg     = 'Đã thêm dự án mới "' . $form['title'] . '".';
                }

                db_query($pdo, 'INSERT INTO profile (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)',
                    [project_source_key($savedId), $form['source_link']]);
                if ($uploadedNewCover || $removeCover) {
                    media_project_change($pdo, $savedId, $coverToSave, (string)($_FILES['cover_file']['name'] ?? ''));
                }
                $pdo->commit();

                set_flash('success', $msg);
                redirect_to('admin/project_edit.php?id=' . $savedId);
            } catch (Throwable $e) {
                $pdo->rollBack();
                if ($uploadedNewCover && $coverToSave !== '') {
                    delete_cover_image($coverToSave);
                }
                error_log('[NVDUY_PROJECT_SAVE] ' . $e->getMessage());
                $errorMsg = 'Không thể lưu dự án vào cơ sở dữ liệu.';
            }
        }
    }
}

$hasCurrentCover = $form['cover_image'] !== '' && resolve_uploaded_file_path($form['cover_image']) !== null;
$currentCoverUrl = $hasCurrentCover ? project_thumbnail($project) : '';

$adminPageTitle = $isEdit ? 'Sửa dự án' : 'Thêm dự án mới';
$activeAdmin    = 'projects';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker"><?= $isEdit ? 'Chỉnh sửa dự án #' . $projectId : 'Dự án mới' ?></div>
    <h1><?= $isEdit ? e($form['title']) : 'Thêm dự án mới' ?></h1>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(url('du-an')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem trang Dự án ↗</a>
    <a href="<?= e(url('admin/projects.php')) ?>" class="btn btn-secondary btn-sm">← Danh sách dự án</a>
  </div>
</div>

<?php if ($errorMsg !== ''): ?>
  <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('admin/project_edit.php' . ($isEdit ? '?id=' . $projectId : ''))) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <?php if ($isEdit): ?>
    <input type="hidden" name="id" value="<?= $projectId ?>" />
  <?php endif; ?>

  <div class="editor-grid">
    <!-- CỘT TRÁI: THÔNG TIN CHÍNH CỦA DỰ ÁN -->
    <div class="editor-main">
      <section class="admin-panel">
        <h2 style="font-size:1.05rem; margin-bottom:14px;">Thông tin cơ bản</h2>

        <div class="form-group">
          <label class="form-label" for="projTitle">Tên dự án *</label>
          <input
            id="projTitle"
            name="title"
            type="text"
            class="form-control"
            value="<?= e($form['title']) ?>"
            required
            maxlength="255"
            placeholder="Website cá nhân"
          />
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="projTime">Thời gian thực hiện</label>
            <input
              id="projTime"
              name="time_range"
              type="text"
              class="form-control"
              value="<?= e($form['time_range']) ?>"
              maxlength="100"
              placeholder="Ví dụ: 11/2026 – Nay"
            />
          </div>

          <div class="form-group">
            <label class="form-label" for="projLink">Liên kết website</label>
            <input
              id="projLink"
              name="link"
              type="url"
              class="form-control"
              value="<?= e($form['link']) ?>"
              maxlength="255"
              placeholder="https://..."
            />
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="projSource">Liên kết mã nguồn</label>
          <input
            id="projSource"
            name="source_link"
            type="url"
            class="form-control"
            value="<?= e($form['source_link']) ?>"
            maxlength="255"
            placeholder="https://github.com/..."
          />
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="projShortDesc">Mô tả ngắn (hiện trên Trang chủ) *</label>
          <textarea
            id="projShortDesc"
            name="short_desc"
            rows="3"
            class="form-control"
            required
            placeholder="Tóm tắt 1–2 câu mục tiêu và phạm vi của dự án..."
          ><?= e($form['short_desc']) ?></textarea>
        </div>
      </section>

      <section class="admin-panel">
        <h2 style="font-size:1.05rem; margin-bottom:14px;">Chi tiết dự án</h2>

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="projProblem">Bài toán *</label>
            <textarea id="projProblem" name="problem" rows="4" class="form-control" required><?= e($form['problem']) ?></textarea>
          </div>
          <div class="form-group">
            <label class="form-label" for="projData">Dữ liệu / Nguồn tài liệu</label>
            <textarea id="projData" name="data_desc" rows="4" class="form-control"><?= e($form['data_desc']) ?></textarea>
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label" for="projRole">Cách làm và vai trò của bạn *</label>
            <textarea id="projRole" name="my_role" rows="4" class="form-control" required><?= e($form['my_role']) ?></textarea>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label" for="projResult">Đầu ra của dự án *</label>
            <textarea id="projResult" name="result" rows="4" class="form-control" required><?= e($form['result']) ?></textarea>
          </div>
        </div>
      </section>

    </div>

    <!-- CỘT PHẢI: TRẠNG THÁI, PHÂN LOẠI, ẢNH BÌA & LƯU -->
    <div class="editor-side">
      <section class="admin-panel">
        <h2 style="font-size:1.05rem; margin-bottom:14px;">Thiết lập hiển thị</h2>

        <div class="form-group">
          <label class="form-label" for="projStatus">Trạng thái</label>
          <select id="projStatus" name="status" class="form-control">
            <?php foreach ($allowedStatuses as $st): ?>
              <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="projFormat">Kiểu hiển thị</label>
          <select id="projFormat" name="format" class="form-control">
            <?php foreach ($formats as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $form['format']===$value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="form-help">Chọn “Ý tưởng / dự án mẫu” để hiển thị nhãn Ý tưởng. Thêm ảnh ở mục Ảnh bìa dự án. Khi chưa có ảnh, trang tự sắp xếp phần mô tả và chi tiết.</p>
        </div>
        <div class="form-group">
          <label class="form-label" for="projStep">Tiến độ khi đang làm dự án thực tế</label>
          <select id="projStep" name="progress_step" class="form-control">
            <option value="1" <?= $form['progress_step'] === 1 ? 'selected' : '' ?>>1. Ý tưởng</option>
            <option value="2" <?= $form['progress_step'] === 2 ? 'selected' : '' ?>>2. Dữ liệu</option>
            <option value="3" <?= $form['progress_step'] === 3 ? 'selected' : '' ?>>3. Phân tích</option>
            <option value="4" <?= $form['progress_step'] === 4 ? 'selected' : '' ?>>4. Bài viết</option>
          </select>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label" for="projGroup">Hình thức</label>
            <select id="projGroup" name="is_group" class="form-control">
              <option value="0" <?= $form['is_group'] === 0 ? 'selected' : '' ?>>Cá nhân</option>
              <option value="1" <?= $form['is_group'] === 1 ? 'selected' : '' ?>>Dự án nhóm</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="projSort">Thứ tự</label>
            <input id="projSort" name="sort_order" type="number" min="0" class="form-control" value="<?= (int)$form['sort_order'] ?>" />
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Phân loại dự án</label>
          <div class="checkbox-pill-grid">
            <?php foreach ($allowedCategories as $cat): ?>
              <label class="checkbox-pill">
                <input
                  type="checkbox"
                  name="categories[]"
                  value="<?= e($cat) ?>"
                  <?= in_array($cat, $form['categories'], true) ? 'checked' : '' ?>
                />
                <span><?= e($cat) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="projTags">Thẻ công nghệ (cách nhau bằng dấu phẩy)</label>
          <input
            id="projTags"
            name="tags_str"
            type="text"
            class="form-control"
            value="<?= e($form['tags_str']) ?>"
            placeholder="Python, AI Agent, SQL"
          />
        </div>

        <div class="form-group">
          <label class="form-label" for="projPostSlug">Bài viết Blog liên quan</label>
          <select id="projPostSlug" name="post_slug" class="form-control">
            <option value="">-- Không gắn bài viết --</option>
            <?php foreach ($allPosts as $p): ?>
              <option value="<?= e($p['slug']) ?>" <?= $form['post_slug'] === (string)$p['slug'] ? 'selected' : '' ?>>
                <?= e($p['title']) ?> (<?= e($p['status']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <p><label><input type="checkbox" name="is_public" <?= $form['is_public']?'checked':'' ?>> Công khai dự án</label></p>
          <p><label><input type="checkbox" name="show_on_cv" <?= $form['show_on_cv']?'checked':'' ?>> Đưa vào CV nếu công khai</label></p>
          <p class="form-help">Trang chủ hiển thị tối đa 3 dự án công khai, ưu tiên các dự án được đánh dấu tiêu biểu rồi đến thứ tự bạn chọn.</p>
          <label class="checkbox-inline">
            <input type="checkbox" name="is_featured" value="1" <?= $form['is_featured'] === 1 ? 'checked' : '' ?> />
            <span><strong>Đặt làm Dự án tiêu biểu</strong> trên Trang chủ</span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">
          <span class="admin-btn-icon"><?= ev_icon('save', 15) ?><span><?= $isEdit ? 'Lưu thay đổi dự án' : 'Thêm dự án mới' ?></span></span>
        </button>
      </section>

      <section class="admin-panel">
        <h2 style="font-size:1.05rem; margin-bottom:12px;">Ảnh bìa dự án (tùy chọn)</h2>

        <?php if ($isEdit): ?>
          <p class="form-help"><a href="<?= e(url('admin/media.php?slot=project:'.$projectId)) ?>">Chọn từ thư viện, chỉnh ảnh hoặc đặt ảnh nền tối →</a></p>
        <?php endif; ?>
        <?php if ($hasCurrentCover): ?>
          <div style="margin-bottom:12px;">
            <img
              src="<?= e($currentCoverUrl) ?>"
              alt="Ảnh bìa hiện tại"
              style="width:100%; max-height:170px; object-fit:cover; border-radius:10px; border:1px solid var(--border); display:block;"
            />
            <label class="checkbox-inline" style="margin-top:8px; font-size:0.84rem;">
              <input type="checkbox" name="remove_cover" value="1" />
              <span>Gỡ ảnh chung khi lưu, giữ ảnh riêng của chế độ tối</span>
            </label>
          </div>
        <?php endif; ?>

        <div class="form-group" style="margin-bottom:0;">
          <input
            type="file"
            name="cover_file"
            class="form-control"
            accept=".png,.jpg,.jpeg,.webp"
          />
          <div class="form-help">Khung 4∶3, gợi ý 1200 × 900 px. Hỗ trợ PNG, JPG, WebP tối đa 5 MB.</div>
        </div>
      </section>
    </div>
  </div>
</form>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
