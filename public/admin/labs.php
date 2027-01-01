<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/auth.php';
require_once dirname(__DIR__,2).'/src/lab_admin.php';
$admin = require_admin();
$pdo = db();
$profile = get_profile_map($pdo);
$activeAdmin = 'labs';
$adminPageTitle = 'AI Lab';
$edit = isset($_GET['edit']);
$id = (int)($_GET['edit']??0);
$error = '';
$form = ['title'=>'','slug'=>'','category'=>'Phân cụm','short_summary'=>'','content'=>'',
    'engine_key'=>'kmeans','config_json'=>'{"k":3,"points":60,"speed":750,"interactive":true}',
    'status'=>'draft','is_featured_home'=>null,'sort_order'=>10];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verify_csrf((string)($_POST['csrf_token']??''))) { http_response_code(403); exit('Phiên không hợp lệ. Tải lại trang.'); }
    $action = (string)($_POST['action']??'');
    $edit = $action==='save';
    $id = (int)($_POST['id']??0);
    $form = lab_form_values($_POST);
    try {
        lab_write($pdo,$id,$action,$form);
        set_flash('success',$action==='delete'?'Đã xóa thuật toán.':'Đã cập nhật AI Lab.');
        redirect_to('admin/labs.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[AI Lab] '.$e->getMessage());
        $error = 'Chưa thể ghi thay đổi. Vui lòng kiểm tra dữ liệu và thử lại.';
    }
} elseif ($edit && !$id && ($_GET['preset'] ?? '') === 'astar' && lab_needs_astar($pdo)) {
    $form=lab_default_astar();
    $form['content']=$form['theory_markdown'];
} elseif ($edit && $id) {
    $form = db_query($pdo,'SELECT *,theory_markdown AS content FROM ai_labs WHERE id=?',[$id])->fetch();
    if (!$form) { set_flash('error','Không tìm thấy thuật toán.'); redirect_to('admin/labs.php'); }
}
require dirname(__DIR__,2).'/src/layout/admin_header.php';
?>
<div class="admin-page-head">
  <div><div class="section-kicker">Mô phỏng</div><h1><?= $edit?($id?'Sửa thuật toán':'Thêm thuật toán'):'AI Lab' ?></h1></div>
  <a class="btn btn-secondary" href="<?= e(url('admin/labs.php'.($edit?'':'?edit=0'))) ?>"><?= $edit?'← Danh sách':'+ Thêm thuật toán' ?></a>
</div>
<?php if ($error): ?><p class="alert alert-error" id="labError" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!$edit): ?>
<p class="muted">Số nhỏ đứng trước. Khi ẩn hoặc xóa mục đang ghim, thuật toán công khai đầu tiên sẽ thay thế.</p>
<?php
$list = db_query($pdo,'SELECT id,slug,title,category,engine_key,status,sort_order,is_featured_home FROM ai_labs ORDER BY sort_order,id')->fetchAll();
$defaultAstar = lab_needs_astar($pdo);
if ($defaultAstar): ?>
<section class="admin-panel lab-row">
 <div><h2>Tìm đường với A*</h2><p class="muted">Bản mặc định đang công khai. Lưu tùy chỉnh để quản lý nội dung, ghim hoặc chuyển thành bản nháp.</p></div>
 <div class="quick"><a class="btn btn-secondary btn-sm" href="<?= e(url('admin/labs.php?edit=0&preset=astar')) ?>">Tùy chỉnh A*</a>
 <a class="btn btn-secondary btn-sm" href="<?= e(lab_url('a-star')) ?>">Xem</a></div>
</section>
<?php endif;
if (!$list && !$defaultAstar): ?><p>Chưa có thuật toán. Hãy thêm mô phỏng đầu tiên.</p><?php endif; ?>
<?php foreach ($list as $item):
    $labId=(int)$item['id']; $public=$item['status']==='published'; ?>
<section class="admin-panel lab-row">
  <div><h2><?= e($item['title']) ?></h2><p class="muted"><?= e($item['category']) ?> · <?= e($item['engine_key']) ?> · <?= $public?'Đã đăng':'Nháp' ?> <?= $item['is_featured_home']?' · Đang ghim trang chủ':'' ?></p></div>
  <div class="quick">
    <form method="post" class="quick">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $labId ?>">
      <label>Thứ tự <input class="form-control" name="sort_order" type="number" min="0" max="999999" value="<?= (int)$item['sort_order'] ?>"></label>
      <button class="btn btn-secondary btn-sm" name="action" value="order">Xếp</button>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('admin/labs.php?edit='.$labId)) ?>">Sửa</a>
      <?php if ($public): ?><a class="btn btn-secondary btn-sm" href="<?= e(lab_url($item['slug'])) ?>">Xem</a><?php endif; ?>
      <button class="btn btn-secondary btn-sm" name="action" value="toggle"><?= $public?'Ẩn':'Đăng' ?></button>
      <?php if ($public && !$item['is_featured_home']): ?><button class="btn btn-primary btn-sm" name="action" value="feature">Ghim trang chủ</button><?php endif; ?>
    </form>
    <form method="post" data-confirm="<?= $item['engine_key']==='astar' ? 'Xóa bản tùy chỉnh? Nếu đây là bản A* cuối cùng, bản mặc định sẽ hiện lại. Chọn Ẩn để ngừng hiển thị.' : 'Xóa vĩnh viễn thuật toán này?' ?>">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $labId ?>">
      <button class="btn-danger btn-sm" name="action" value="delete">Xóa</button>
    </form>
  </div>
</section>
<?php endforeach; else: ?>
<form method="post" class="lab-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $id ?>">
  <section class="admin-panel">
    <div class="form-row-2">
      <label class="form-group">Tên thuật toán<input id="labTitle" name="title" maxlength="180" class="form-control" required value="<?= e($form['title']) ?>"></label>
      <label class="form-group">Đường dẫn (slug)<input name="slug" maxlength="180" data-auto-slug="<?= $id?0:1 ?>" data-slug-source="labTitle" class="form-control" value="<?= e($form['slug']) ?>"></label>
      <label class="form-group">Nhóm thuật toán<input name="category" maxlength="100" class="form-control" required value="<?= e($form['category']) ?>"></label>
      <label class="form-group">Thứ tự<input name="sort_order" type="number" required min="0" max="999999" class="form-control" value="<?= e((string)$form['sort_order']) ?>"></label>
    </div>
    <label class="form-group">Tóm tắt<textarea class="form-control" name="short_summary" required maxlength="1200"><?= e($form['short_summary']) ?></textarea></label>
  </section>
  <section class="admin-panel">
    <h2>Mô phỏng</h2>
    <label class="form-group">Bộ mô phỏng<select name="engine_key" class="form-control">
      <?php foreach (LAB_ENGINES as $key=>$engine): ?><option value="<?= e($key) ?>" <?= $key===$form['engine_key']?'selected':'' ?>><?= e($engine['name']) ?></option><?php endforeach; ?>
    </select></label>
    <label class="form-group">Cấu hình JSON<textarea name="config_json" class="form-control" rows="4" required spellcheck="false"><?= e($form['config_json']) ?></textarea></label>
    <p class="form-help">K-Means dùng k (2–8), points (8–300), speed (100–3000 ms), interactive (true/false) và colors (tùy chọn, mảng từ k đến 8 mã #RRGGBB). A* dùng speed (30–1000 ms) và interactive (true/false). Dùng {} để chọn mặc định.</p>
    <div class="quick"><button class="btn btn-secondary" type="button" id="previewEngine" data-url="<?= e(url('admin/lab_preview.php')) ?>">Xem trước mô phỏng</button><span id="previewMessage" role="status"></span></div>
    <?php lab_widget($form,false,true); ?>
  </section>
  <h2>Lý thuyết</h2>
  <?php require dirname(__DIR__,2).'/src/layout/md_editor.php'; ?>
  <section class="admin-panel quick">
    <label>Hiển thị<select class="form-control" name="status"><option value="draft">Nháp</option><option value="published" <?= $form['status']==='published'?'selected':'' ?>>Công khai</option></select></label>
    <label><input type="checkbox" name="is_featured_home" <?= $form['is_featured_home']?'checked':'' ?>> Ghim trang chủ khi công khai</label>
    <button class="btn btn-primary" type="submit">Lưu thuật toán</button>
  </section>
</form>
<?php lab_scripts(true); endif; require dirname(__DIR__,2).'/src/layout/admin_footer.php'; ?>
