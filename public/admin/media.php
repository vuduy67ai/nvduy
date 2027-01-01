<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/auth.php';
require_once dirname(__DIR__,2).'/src/media_admin.php';
$admin = require_admin();
$pdo = db();
$profile = get_profile_map($pdo);
$activeAdmin = 'media';
$adminPageTitle = 'Giao diện & Hình ảnh';
$layout = dirname(__DIR__,2).'/src/layout/';
if (!media_ready($pdo)) {
    require $layout.'admin_header.php';
    echo '<section class="admin-panel"><h1>Chưa thiết lập thư viện ảnh</h1><p>Hãy sao lưu dữ liệu rồi nhập <code>database/upgrade-26-12-to-8.8.sql</code> vào cơ sở dữ liệu của website bằng phpMyAdmin. Sau đó tải lại trang này.</p></section>';
    require $layout.'admin_footer.php';
    exit;
}
$targets = media_targets($pdo);
$slot = is_string($_GET['slot'] ?? null) ? $_GET['slot'] : 'hero';
if (!isset($targets[$slot])) {
    set_flash('error','Vị trí ảnh không còn tồn tại.');
    redirect_to('admin/media.php');
}
$shared = in_array($slot,['favicon','share'],true);
$variant = !$shared && ($_GET['variant'] ?? '') === 'dark' ? 'dark' : 'base';
$here = 'admin/media.php?slot='.rawurlencode($slot);
$back = $here.'&variant='.$variant;
[$group,$label,$ratio] = $targets[$slot];
$slots = media_load($pdo, $slot==='about' ? ['about','hero'] : [$slot]);
$projectId = str_starts_with($slot,'project:') ? (int)substr($slot,8) : 0;
$art = $projectId ? project_illustration($projectId,$label,$slots[$slot]['base']['stored_name'] ?? '') : null;
$useArt = $art && project_use_art($profile,$projectId);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Phiên không hợp lệ hoặc tệp vượt giới hạn của máy chủ. Hãy tải lại trang.');
    }
    try {
        if (($_POST['action'] ?? '') === 'art') {
            $choice = $_POST['version'] ?? '';
            if (!$art || $variant !== 'base' || !in_array($choice,['original','illustration'],true)) {
                throw new InvalidArgumentException('Bìa đã thay đổi. Hãy tải lại trang.');
            }
            media_choose_art($pdo,$projectId,$choice);
            $notice = $choice==='original' ? 'Đã dùng lại bìa cũ.' : 'Đã chuyển sang minh họa mặc định.';
        } else {
          $notice = match ($_POST['action'] ?? '') {
            'save' => media_save($pdo,$slot,$variant,false),
            'detach' => media_save($pdo,$slot,$variant,true),
            'delete' => media_delete_unused($pdo,(int)($_POST['delete_id'] ?? 0)),
            default => throw new InvalidArgumentException('Thao tác không hợp lệ.')
          };
        }
        set_flash('success',$notice);
    } catch (InvalidArgumentException $ex) {
        set_flash('error',$ex->getMessage());
    } catch (Throwable $ex) {
        error_log('[NVDUY_MEDIA] '.$ex->getMessage());
        set_flash('error','Chưa lưu được thay đổi. Hãy kiểm tra quyền ghi và cơ sở dữ liệu.');
    }
    redirect_to($back);
}
$current = $slots[$slot][$variant] ?? null;
$chosen = media_asset($current ?? []);
$visible = $chosen ?? media_primary($slots,$slot);
$fromHome = $slot === 'about' && !$visible;
if ($fromHome) {
    $homePair = media_pair($slots,'hero');
    $visible = $homePair['both'] ?? $homePair[$variant==='dark'?'dark':'light'];
}
if ($useArt && ($visible['variant'] ?? '') === 'base') $visible = $art + $visible;
$assetId = (int)($chosen['asset_id'] ?? 0);
$fit = $current['fit'] ?? (str_starts_with($slot,'project:') ? 'contain' : 'cover');
$library = db_query($pdo, 'SELECT * FROM media_assets ORDER BY id DESC')->fetchAll();
$usage = [];
foreach (db_query($pdo, 'SELECT asset_id,slot_key,variant FROM media_slots ORDER BY slot_key,variant') as $use) {
    $usage[$use['asset_id']][] = $use;
}
$hint = match (true) {
    $current && !$chosen => 'Thiếu tệp gốc. Chọn ảnh khác để thay thế.',
    (bool)$chosen => 'Ảnh đang dùng',
    $fromHome => 'Đang dùng ảnh trang chủ',
    $slot === 'cv' && !$visible => 'Dùng chữ cái đầu trên màn hình',
    !empty($visible['asset_id']) => $variant === 'dark' ? 'Đang dùng ảnh chung' : 'Đang dùng ảnh nền tối cho cả hai chế độ',
    $slot === 'hero' || str_starts_with($slot,'process') => 'Minh họa mặc định',
    $slot === 'favicon' => 'Biểu tượng mặc định',
    $slot === 'share' => 'Tự chọn theo nội dung trang',
    default => 'Chưa đặt ảnh',
};
$source = $visible['src'] ?? ($slot === 'favicon' ? url('favicon.svg?v=8.8.0') : '');
$help = match ($slot) {
    'about' => 'Khi chưa đặt ảnh giới thiệu, trang dùng ảnh mở đầu của trang chủ. Bạn có thể chọn riêng ảnh chung và ảnh nền tối.',
    'cv' => 'Ảnh vuông sẽ xuất hiện cả trên trang CV, bản in và tệp PDF. Nếu chưa chọn ảnh, bản in và PDF chỉ hiện thông tin hồ sơ.',
    'share' => 'Nên dùng ảnh 1200 × 630 px. Bài viết và mô phỏng có ảnh riêng sẽ ưu tiên ảnh của nội dung.',
    'favicon' => 'Dùng PNG vuông, tối thiểu 180 × 180 px để biểu tượng rõ nét.',
    default => $variant === 'dark' ? 'Nếu bỏ trống, trang sẽ dùng ảnh chung. Nếu chỉ đặt ảnh tối, cả hai chế độ sẽ dùng ảnh này.' :
        'Ảnh chung dùng cho cả hai chế độ. Bạn có thể đặt thêm một ảnh riêng cho nền tối.',
};
require $layout.'admin_header.php';
?>
<div class="studio82">
  <div class="m82-heading">
    <div><div class="section-kicker">Giao diện</div><h1>Hình ảnh</h1></div>
    <a href="#library82">Thư viện (<?= count($library) ?>) ↓</a>
  </div>
  <div class="m82-bar">
    <form action="<?= e(url('admin/media.php')) ?>" method="get" class="m82-nav">
      <label for="target82">Vị trí</label>
      <select id="target82" name="slot">
        <?php foreach ($targets as $key=>[$section,$title]): ?>
          <option value="<?= e($key) ?>" <?= $slot===$key?'selected':'' ?>><?= e($section.' · '.$title) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($variant === 'dark'): ?><input type="hidden" name="variant" value="dark"><?php endif; ?>
      <noscript><button>Chọn</button></noscript>
    </form>
    <?php if (!$shared): ?>
    <nav class="m82-tabs" aria-label="Phiên bản ảnh">
      <a href="<?= e(url($here)) ?>" <?= $variant==='base'?'aria-current="page"':'' ?>>Ảnh chung</a>
      <a href="<?= e(url($here.'&variant=dark')) ?>" <?= $variant==='dark'?'aria-current="page"':'' ?>>Nền tối</a>
    </nav>
    <?php endif; ?>
  </div>
  <?php if ($art && $variant === 'base'): ?>
  <form class="m82-actions" method="post" action="<?= e(url($back)) ?>" style="margin-bottom:18px">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="art">
    <input type="hidden" name="version" value="<?= $useArt?'original':'illustration' ?>">
    <button type="submit" style="border:1px solid var(--border-strong);padding:9px 14px;border-radius:8px;text-decoration:underline;text-underline-offset:3px"><?= $useArt?'Dùng lại bìa cũ':'Dùng minh họa mặc định' ?></button>
    <span><?= $useArt?'Đang dùng minh họa mặc định. Bìa gốc vẫn còn trong thư viện.':'Đang dùng bìa gốc.' ?></span>
  </form>
  <?php endif; ?>
  <form class="m82-edit" id="edit82" method="post" action="<?= e(url($back)) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="asset_id" value="<?= $assetId ?>">
    <?php if ($projectId && $variant === 'base'): ?><input type="hidden" name="picked_file" value="0"><?php endif; ?>
    <div class="m82-stage" data-dark="<?= $variant==='dark'?'1':'0' ?>">
      <div class="m82-legend"><span id="hint82" role="status"><?= e($hint) ?></span><span><?= e(str_replace('/', ' ∶ ', $ratio)) ?></span></div>
      <div class="m82-area">
        <div class="m82-frame" style="--aspect:<?= e($ratio) ?>;--mx:<?= (int)($visible['focal_x'] ?? 50) ?>%;--my:<?= (int)($visible['focal_y'] ?? 50) ?>%;--fit:<?= $shared?'contain':e($visible['fit'] ?? $fit) ?>">
          <img id="preview82" <?= $source!==''?'src="'.e($source).'"':'hidden' ?> alt="Ảnh xem trước" draggable="false">
          <span class="m82-empty" <?= $source!==''?'hidden':'' ?>>Chọn ảnh để xem trước</span>
          <span class="m82-pin" aria-hidden="true" hidden></span>
          <i></i><i></i><i></i><i></i>
        </div>
      </div>
      <div class="m82-legend"><span id="file82"><?= e($visible['original_name'] ?? '') ?></span><span id="size82"></span></div>
    </div>
    <div class="m82-settings">
      <div>
        <h2><?= e($group) ?></h2>
        <p><?= e($help) ?></p>
      </div>
      <div>
        <div class="m82-actions">
          <label class="m82-upload">
            <input type="file" id="upload82" name="image" accept=".jpg,.jpeg,.png,.webp">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 16V3m-5 5 5-5 5 5M4 15v5h16v-5"/></svg>
            Tải ảnh lên
          </label>
          <a href="#library82">Chọn từ thư viện</a>
        </div>
        <p>JPG, PNG hoặc WebP · Tối đa 5 MB</p>
      </div>
      <?php if ($slot !== 'favicon'): ?>
        <label>Mô tả ảnh <input type="text" name="alt_text" maxlength="255" value="<?= e($current['alt_text'] ?? '') ?>" placeholder="Mô tả ngắn nội dung ảnh"></label>
      <?php endif; ?>
      <?php if (!$shared): ?>
      <label>Cách hiển thị
        <select name="fit"><option value="cover" <?= $fit==='cover'?'selected':'' ?>>Lấp đầy khung</option><option value="contain" <?= $fit==='contain'?'selected':'' ?>>Giữ toàn bộ ảnh</option></select>
      </label>
      <div class="m82-position">
        <div><span id="position82">Điểm lấy nét</span> <button type="button" id="center82">Về giữa</button></div>
        <?php foreach (['x'=>'Ngang','y'=>'Dọc'] as $axis=>$caption): $value=(int)($current['focal_'.$axis] ?? 50); ?>
          <label><?= $caption ?><input type="range" name="focal_<?= $axis ?>" min="0" max="100" value="<?= $value ?>"><output><?= $value ?>%</output></label>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <div class="m82-actions m82-save">
        <button type="submit" name="action" value="save">Lưu ảnh</button>
        <?php if ($current): ?><button type="submit" form="detach82">Gỡ ảnh</button><?php endif; ?>
      </div>
    </div>
  </form>
  <?php if ($current): ?>
  <form id="detach82" action="<?= e(url($back)) ?>" method="post" data-confirm="Gỡ ảnh khỏi vị trí này? Tệp vẫn còn trong thư viện.">
    <?= csrf_field() ?><input type="hidden" name="action" value="detach">
  </form>
  <?php endif; ?>
  <section id="library82" aria-labelledby="shelf82">
    <div class="m82-heading">
      <h2 id="shelf82">Thư viện <span><?= count($library) ?></span></h2>
      <input id="search82" type="search" aria-label="Tìm trong thư viện" placeholder="Tìm theo tên ảnh…">
    </div>
    <p id="empty82" <?= $library ? 'hidden':'' ?>><?= $library?'Không tìm thấy ảnh phù hợp.':'Các ảnh đã tải lên sẽ xuất hiện ở đây.' ?></p>
    <div class="m82-grid">
      <?php foreach ($library as $item):
          $photo = media_asset($item);
          $id = (int)$item['id'];
          $refs = $usage[$id] ?? [];
      ?>
      <article data-name="<?= e($item['original_name']) ?>">
        <button type="button" data-pick="<?= $id ?>" aria-pressed="<?= $assetId===$id && !($useArt && $variant==='base')?'true':'false' ?>" <?= !$photo?'disabled':'' ?>>
          <?php if ($photo): ?><img src="<?= e($photo['src']) ?>" loading="lazy" decoding="async" alt=""><?php else: ?>Thiếu tệp<?php endif; ?>
          <span title="<?= e($item['original_name']) ?>"><?= e($item['original_name']) ?></span>
        </button>
        <?php if ($refs): ?>
          <details><summary><?= count($refs) ?> vị trí đang dùng</summary>
            <?php foreach ($refs as $ref):
              $dest=$ref['slot_key'];
              $caption=isset($targets[$dest]) ? $targets[$dest][0].' · '.$targets[$dest][1] : $dest; ?>
              <a href="<?= e(url('admin/media.php?slot='.rawurlencode($dest).'&variant='.$ref['variant'])) ?>"><?= e($caption.($ref['variant']==='dark'?' (tối)':'')) ?></a>
            <?php endforeach; ?>
          </details>
        <?php else: ?>
          <form method="post" action="<?= e(url($back)) ?>" data-confirm="Xóa vĩnh viễn tệp ảnh này khỏi thư viện?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="delete_id" value="<?= $id ?>">
            <button type="submit">Xóa tệp</button>
          </form>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<script src="<?= e(asset('js/media-admin.js?v=8.4.0')) ?>" defer></script>
<?php require $layout.'admin_footer.php'; ?>
