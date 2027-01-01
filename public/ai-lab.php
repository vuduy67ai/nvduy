<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/lab.php';
$pdo = db();
$profile = get_profile_map($pdo);
$activeNav = 'lab';
$group = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
$groups = db_query($pdo,"SELECT DISTINCT category FROM ai_labs WHERE status='published' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$builtin = lab_needs_astar($pdo) ? lab_default_astar() : null;
if ($builtin && !in_array($builtin['category'],$groups,true)) { $groups[] = $builtin['category']; }
if (!in_array($group,$groups,true)) { $group = ''; }
$sql = "SELECT id,title,slug,category,short_summary,engine_key,sort_order,is_featured_home FROM ai_labs WHERE status='published'";
$labs = db_query($pdo,$sql.($group !== ''?' AND category=?':'').' ORDER BY sort_order,id',$group !== ''?[$group]:[])->fetchAll();
if ($builtin && ($group === '' || $group === $builtin['category'])) {
    $labs[] = $builtin;
    usort($labs,static fn($a,$b)=>[$a['sort_order'],$a['id']] <=> [$b['sort_order'],$b['id']]);
}
$pageTitle = 'AI Lab';
$pageCanonical = full_url('ai-lab');
$pageDesc = 'Thử phân cụm dữ liệu, tìm đường và quan sát từng bước của thuật toán.';
$mediaKeys = array_map(fn($item) => 'lab:'.$item['id'], $labs);
require dirname(__DIR__).'/src/layout/header.php';
?>
<section class="container section lab-list catalog87">
  <div class="heading87">
    <h1>AI Lab<span>.</span></h1>
  <p class="muted"><?= e($pageDesc) ?></p>
  </div>
  <nav class="topics" aria-label="Lọc theo nhóm">
    <?php foreach (array_merge([''],$groups) as $g): ?>
      <a <?= $group===$g?'aria-current="page"':'' ?> href="<?= e(url('ai-lab'.($g!==''?'?category='.rawurlencode($g):''))) ?>"><?= e($g!==''?$g:'Tất cả') ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (!$labs): ?><p class="muted">Chưa có mô phỏng công khai.</p><?php endif; ?>
  <div class="lab-grid">
  <?php foreach ($labs as $lab): ?>
    <?php
      $compare = $lab['engine_key']==='kmeans' && trim($lab['title'])==='K-Means';
      $cardTitle = $compare ? 'Phân cụm dữ liệu' : $lab['title'];
      $cardSummary = $compare ? 'So sánh K-Means và K-Medians trên cùng một tập điểm. Quan sát cách mỗi tâm cụm dịch chuyển khi thay đổi số cụm.' : $lab['short_summary'];
    ?>
    <article class="lab-card">
      <a class="plot87" href="<?= e(lab_url($lab['slug'])) ?>" tabindex="-1" aria-label="Mở mô phỏng <?= e($cardTitle) ?>">
      <?php $labPair = media_pair($images, 'lab:'.$lab['id']); ?>
      <?php if ($labPair): ?>
        <?= media_html($labPair, 'lab82', $lab['title']) ?>
      <?php elseif ($lab['engine_key']==='kmeans'): ?>
        <canvas class="cluster-preview" aria-hidden="true"></canvas>
      <?php elseif ($lab['engine_key']==='astar'): ?>
        <div class="az-preview" aria-hidden="true"></div>
      <?php else: ?>
        <span aria-hidden="true">ƒ(x)</span>
      <?php endif; ?>
      </a>
      <div class="intro87">
      <div class="eyebrow87"><?= e($lab['category']) ?> <span> / </span> <?= isset(LAB_ENGINES[$lab['engine_key']])?'Tương tác':'Đang cập nhật' ?></div>
      <h2 class="lab-new-title"><a href="<?= e(lab_url($lab['slug'])) ?>"><?= e($cardTitle) ?></a></h2>
      <p class="muted lab-copy"><?= e($cardSummary) ?></p>
      <div class="lab-choices">
        <a href="<?= e(lab_url($lab['slug'])) ?>" class="btn btn-primary">Mở mô phỏng <span aria-hidden="true">↗</span></a>
        <?php lab_external($lab['engine_key']); ?>
      </div>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
  <section class="lab-continue" aria-labelledby="continue-title">
    <div>
      <h2 id="continue-title">Khám phá thêm trên <span>NVDUY LAB</span></h2>
      <p class="muted">Chạy nhiều thuật toán trên cùng một bộ dữ liệu để so sánh từng bước và kết quả.</p>
    </div>
    <a class="lab-launch" target="_blank" rel="noopener noreferrer external" href="<?= e(NVDUY_LAB_ORIGIN.'/') ?>">
      <svg aria-hidden="true" width="22" height="22" viewBox="0 0 48 48" fill="currentColor"><path d="M2 43V5H11L33 43H24L11 20.55V43Z M46 5V43H37L15 5H24L37 27.45V5Z"/></svg>
      Mở NVDUY LAB <span aria-hidden="true">↗</span>
    </a>
  </section>
</section>
<?php lab_scripts(); require dirname(__DIR__).'/src/layout/footer.php'; ?>
