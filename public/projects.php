<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/helpers.php';
require_once dirname(__DIR__).'/src/portfolio.php';
$pdo = db();
$profile = get_profile_map($pdo);
$allProjects = array_map('portfolio_project', db_query($pdo,
    "SELECT p.*,a.slug AS article FROM projects p
     LEFT JOIN posts a ON p.post_slug=a.slug AND a.status='đăng'
       AND (a.published_at IS NULL OR a.published_at<=NOW())
     WHERE p.is_public=1 ORDER BY p.sort_order,p.id"
)->fetchAll());

$counts = ['Tất cả' => count($allProjects)];
foreach ($allProjects as $pr) {
    foreach (array_unique($pr['topics']) as $topic) {
        if ($topic !== 'Tất cả' && $topic !== '') $counts[$topic] = ($counts[$topic] ?? 0) + 1;
    }
}
$activeFilter = is_string($_GET['cat'] ?? null) ? trim($_GET['cat']) : 'Tất cả';
if (!isset($counts[$activeFilter])) $activeFilter = 'Tất cả';
$projects = array_filter($allProjects, static fn($pr)=>$activeFilter === 'Tất cả' || in_array($activeFilter,$pr['topics'],true));
$onlySamples = $allProjects && !array_filter($allProjects, static fn($p)=>!$p['sample']);
$pageTitle = 'Dự án';
$pageDesc = $onlySamples
    ? 'Những ý tưởng mình đang thử để ôn tập, tìm hiểu lịch sử AI và theo dõi tin công nghệ.'
    : 'Những thử nghiệm của mình với dữ liệu, AI và ứng dụng web.';
$activeNav = 'projects';
$github = rtrim(trim(profile_val($profile,'github_url')), '/');
$mediaKeys = array_map(fn($p) => 'project:'.$p['id'], $projects);
require_once dirname(__DIR__).'/src/project_art.php';
$images = media_load($pdo,$mediaKeys) ?? [];
[$projectCovers, $pageImage] = project_previews($projects,$images,$profile);
require dirname(__DIR__).'/src/layout/header.php';
?>
<section class="container work-page gallery84" aria-labelledby="work-page-title">
  <header class="work-head">
    <div>
      <h1 class="ev-page-title" id="work-page-title">Dự án<span aria-hidden="true">.</span></h1>
      <p><?= e($pageDesc) ?></p>
    </div>
    <nav class="topics" aria-label="Lọc dự án theo nhóm">
      <?php foreach ($counts as $label=>$count): ?>
        <a href="<?= e(url('du-an').($label==='Tất cả'?'':'?cat='.rawurlencode((string)$label))) ?>" <?= (string)$label===$activeFilter?'aria-current="page"':'' ?>>
          <?= e((string)$label) ?> <small><?= (int)$count ?></small>
        </a>
      <?php endforeach; ?>
    </nav>
  </header>
  <?php if (!$projects): ?><p class="muted">Chưa có dự án công khai.</p><?php endif; ?>

  <div class="grid84">
  <?php foreach ($projects as $pr):
    $projectPair = $projectCovers[$pr['id']];
    $hasCover = (bool)$projectPair;
    $link = trim((string)($pr['link'] ?? ''));
    $id = (int)$pr['id'];
    $fields = ['Bài toán'=>'problem','Dữ liệu'=>'data_desc','Cách làm'=>'my_role','Đầu ra'=>'result'];
    $fields = array_filter($fields,static fn($key)=>trim((string)($pr[$key] ?? '')) !== '');
    $hasDetails = $fields || $pr['time_range'];
    $showLink = $link!=='' && rtrim($link,'/')!==$github && safe_href($link)!=='#'; ?>
    <article id="project-<?= $id ?>" class="work-case ev-project-card<?= $hasCover?' has-preview':'' ?>" aria-labelledby="work-name-<?= $id ?>">
      <div class="case-visual">
        <?php if ($hasCover): ?>
          <?= media_html($projectPair,'cover84','Ảnh bìa dự án '.$pr['title']) ?>
        <?php else: ?>
          <svg class="folder84" viewBox="0 0 96 80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round">
            <path d="M6 65V16q0-6 6-6h25l10 11h33q6 0 6 6v38Z"/>
            <path d="M6 67 15 33h77l-9 34q-1 4-6 4H11q-5 0-5-4Z" fill="var(--surface)"/>
            <path d="m40 45-8 7 6 6m20-13 7 7-9 6m-4-16-8 20"/>
          </svg>
        <?php endif; ?>
        <?php if ($hasDetails): ?>
          <a class="jump84" href="#notes-<?= $id ?>" aria-label="<?= e('Xem chi tiết dự án '.$pr['title']) ?>"><span aria-hidden="true">↘</span></a>
        <?php endif; ?>
      </div>
      <div class="case-content">
        <div class="case-meta">
          <span><?= $pr['sample']?'Ý tưởng':e($pr['status']) ?></span>
          <?php if ($pr['topics']): ?><span><?= e(implode(' · ', $pr['topics'])) ?></span><?php endif; ?>
        </div>
        <h2 id="work-name-<?= $id ?>"><?= e($pr['title']) ?></h2>
        <?php if ($pr['short_desc']): ?><p><?= render_text($pr['short_desc']) ?></p><?php endif; ?>
        <?php portfolio_tags($pr); ?>
        <?php if ($hasDetails): ?>
          <details class="case-notes">
            <summary id="notes-<?= $id ?>" aria-describedby="work-name-<?= $id ?>">Chi tiết dự án</summary>
            <div class="case-date">
              <?= (int)$pr['is_group']===1?'Dự án nhóm':'Dự án cá nhân' ?>
              <?php if ($pr['time_range']): ?> · <?= render_text($pr['time_range']) ?><?php endif; ?>
            </div>
            <dl>
              <?php foreach ($fields as $label=>$key): ?>
                <dt><?= e($label) ?></dt>
                <dd><?= render_text($pr[$key]) ?></dd>
              <?php endforeach; ?>
            </dl>
            <?php if (!$pr['sample'] && $pr['status']==='Đang làm'):
              $step = max(1,min(4,(int)$pr['progress_step'])); ?>
              <div class="case-step">Bước <?= $step ?>/4 · <?= ['Ý tưởng','Dữ liệu','Phân tích','Bài viết'][$step-1] ?></div>
            <?php endif; ?>
          </details>
        <?php endif; ?>
        <?php if ($showLink || $pr['article']): ?>
          <div class="case-links">
            <?php if ($showLink): ?><a href="<?= e(safe_href($link)) ?>" target="_blank" rel="noopener noreferrer">Mở liên kết dự án <span class="out-arrow" aria-hidden="true">→</span></a><?php endif; ?>
            <?php if ($pr['article']): ?><a href="<?= e(post_url($pr['article'])) ?>">Đọc bài liên quan →</a><?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
</section>
<?php require dirname(__DIR__).'/src/layout/footer.php'; ?>
