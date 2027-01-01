<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/lab.php';
$pdo = db();
$slug = is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '';
$lab = db_query($pdo,"SELECT * FROM ai_labs WHERE slug=? AND status='published'",[$slug])->fetch();
if (!$lab && $slug === 'a-star' && lab_needs_astar($pdo)) { $lab = lab_default_astar(); }
if (!$lab) { require __DIR__.'/404.php'; exit; }
$profile = get_profile_map($pdo);
$activeNav = 'lab';
$compare = $lab['engine_key']==='kmeans' && trim($lab['title'])==='K-Means';
$labTitle = $compare ? 'Phân cụm dữ liệu' : $lab['title'];
$pageTitle = $labTitle.' · AI Lab';
$pageDesc = $lab['short_summary'];
$pageCanonical = full_url('ai-lab/'.rawurlencode($lab['slug']));
$enableMath = true;
require_once dirname(__DIR__).'/src/media.php';
$labKey = 'lab:'.$lab['id'];
$images = media_load($pdo, [$labKey]) ?? [];
$specificImage = media_primary($images, $labKey);
$toc = extract_markdown_toc($lab['theory_markdown']);
require dirname(__DIR__).'/src/layout/header.php';
?>
<article class="container section lab-detail">
  <header class="heading87">
    <div class="eyebrow87"><a href="<?= e(url('ai-lab')) ?>">← AI Lab</a> <span>/</span> <?= e($lab['category']) ?></div>
    <h1><?= e($labTitle) ?><span>.</span></h1>
    <p class="muted"><?= e($lab['short_summary'] ?: 'So sánh cách K-Means và K-Medians dịch chuyển tâm cụm trên cùng tập điểm.') ?></p>
  </header>
  <?php lab_widget($lab); ?>
  <aside class="lab-transfer" aria-label="Thử nghiệm mở rộng">
    <span class="muted"><?php if ($lab['engine_key']==='astar'): ?>Mang bản đồ này sang Lab để so sánh A* với Dijkstra.<?php elseif ($lab['engine_key']==='kmeans'): ?>Thử tiếp với các điểm hiện tại và xem cách cập nhật tâm cụm.<?php else: ?>Khám phá các mô phỏng khác trong thư viện.<?php endif; ?></span>
    <?php lab_external($lab['engine_key'],'detail'); ?>
  </aside>
  <div class="lab-read">
    <?php if (count($toc)>1): ?>
      <nav class="lab-toc" aria-label="Mục lục"><strong>Mục lục</strong>
      <?php foreach ($toc as $row): ?>
        <a href="#<?= e($row['id']) ?>"><?= e($row['title']) ?></a>
      <?php endforeach; ?>
      </nav>
    <?php endif; ?>
    <div class="ev-article-body"><?= media_html(media_pair($images, $labKey), 'theory82', $lab['title']) ?><?= render_markdown($lab['theory_markdown']) ?></div>
  </div>
</article>
<?php lab_scripts(); require dirname(__DIR__).'/src/layout/footer.php'; ?>
