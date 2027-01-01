<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/portfolio.php';
require_once dirname(__DIR__).'/src/lab.php';
require_once dirname(__DIR__).'/src/notebook.php';
$pdo = db();
$profile = get_profile_map($pdo);
$skills = profile_json($profile,'skills',[]);
$groups = [];
$proofPosts = [];
$skillLinks = [];
$skillNumber = 0;
foreach ($skills as $skill) {
    $skill['anchor'] = 'skill-'.(++$skillNumber);
    foreach (['Python','C++','JavaScript','MySQL'] as $name) {
        if (stripos((string)($skill['name'] ?? ''), $name) !== false) {
            $skillLinks[$name] ??= $skill['anchor'];
        }
    }
    $groupName = skill_group($skill);
    $proof = trim((string)($skill['proofUrl'] ?? ''));
    if (str_starts_with($proof,'blog/') || str_starts_with($proof,'#bai-')) {
        $skill['proofSlug'] = substr($proof,5);
        $proofPosts[$skill['proofSlug']] = true;
    }
    $groups[$groupName][] = $skill;
}
// Kiểm tra cùng lúc các bài minh chứng, kể cả bài ngoài ba bài mới trên trang chủ.
if ($proofPosts) {
    $params = implode(',',array_fill(0,count($proofPosts),'?'));
    $published = db_query($pdo,"SELECT slug FROM posts WHERE slug IN ($params)
        AND status='đăng' AND (published_at IS NULL OR published_at<=NOW())",array_keys($proofPosts));
    $proofPosts = array_fill_keys($published->fetchAll(PDO::FETCH_COLUMN),true);
}
// Ưu tiên dự án được đánh dấu, rồi lấy thêm theo thứ tự quản trị.
$projects = array_map('portfolio_project', db_query($pdo,
    'SELECT id,title,short_desc,status,cover_image,categories_json,demo_key,progress_step FROM projects WHERE is_public=1 ORDER BY is_featured DESC,sort_order,id LIMIT 3'
)->fetchAll());
$posts = db_query($pdo,"SELECT p.id,p.title,p.slug,p.summary,LEFT(p.content,640) AS opening,p.published_at,p.updated_at,p.read_time,
    p.is_featured,c.name AS category,s.title AS series
    FROM posts p LEFT JOIN categories c ON c.id=p.category_id
    LEFT JOIN series s ON s.id=p.series_id AND s.status<>'Ẩn'
    WHERE p.status='đăng' AND (p.published_at IS NULL OR p.published_at<=NOW())
    ORDER BY COALESCE(p.published_at,p.updated_at) DESC,p.id DESC LIMIT 3")->fetchAll();
$lab = db_query($pdo,"SELECT title,slug,category,engine_key,short_summary,config_json FROM ai_labs
    WHERE status='published' AND is_featured_home=1 LIMIT 1")->fetch();
$activeNav = 'home';
$roleParts = explode(' · ', profile_val($profile,'role'), 2);
$pageDesc = profile_val($profile,'bio');
$mediaKeys = array_merge(['hero','about','process1','process2','process3','process4'],
    array_map(static fn($item) => 'project:'.$item['id'], $projects),
    array_map(static fn($item) => 'post:'.$item['id'], $posts)
);
require_once dirname(__DIR__).'/src/project_art.php';
$images = media_load($pdo,$mediaKeys) ?? [];
[$projectCovers, $pageImage] = project_previews($projects,$images,$profile);
require dirname(__DIR__).'/src/layout/header.php';
?>
<div class="container portfolio home83">
  <section class="overview">
    <div class="cover-grid">
      <div class="cover-copy">
        <?php if (trim(profile_val($profile,'status_chip')) !== ''): ?>
          <span class="status-tag"><i aria-hidden="true"></i><?= e(profile_val($profile,'status_chip')) ?></span>
        <?php endif; ?>
        <?php
          $role = trim($roleParts[0]);
          if (mb_strtolower($role) === 'sinh viên trí tuệ nhân tạo ứng dụng') $role = 'sinh viên AI';
          $role = rtrim($role, " .");
        ?>
        <h1<?= mb_strlen($siteName) > 18 || mb_strlen($role) > 24 ? ' class="long-heading"' : '' ?>><span class="greeting">Xin chào, mình là</span>
          <span class="person"><?= e($siteName) ?><?= $role === '' ? '.' : ',' ?></span>
          <?php if ($role !== ''): ?>
            <span class="role-line"><mark><?= e($role) ?>.</mark><span class="role-pen" aria-hidden="true"><svg viewBox="0 0 24 25"><path d="m2 2 19 13-9 1-5 7Z" stroke-linejoin="round" stroke-width="1.6"/></svg><b><?= e(rtrim($logoText,'.')) ?></b></span></span>
          <?php endif; ?>
        </h1>
        <?php if (trim($pageDesc) !== ''): ?><p class="cover-bio"><?= e($pageDesc) ?></p><?php endif; ?>
        <div class="cover-actions">
          <a href="#du-an" class="action81 solid">Xem dự án <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3v14m-6-6 6 6 6-6"/></svg></a>
          <a href="<?= e(url('cv')) ?>" class="action81">Xem CV <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 16 16 4M5 4h11v11"/></svg></a>
        </div>
        <?php
          $tools = [
            'Python'=>'<path d="M12 1C6 1 6 3 6 6v1h6v1H4C1 8 0 10 0 14s2 5 5 5v-3q0-5 5-5h5q3 0 3-3V5q0-4-6-4M9 3.2a1 1 0 1 1 0 2 1 1 0 0 1 0-2" fill-rule="evenodd"/><path transform="rotate(180 12 12)" d="M12 1C6 1 6 3 6 6v1h6v1H4C1 8 0 10 0 14s2 5 5 5v-3q0-5 5-5h5q3 0 3-3V5q0-4-6-4M9 3.2a1 1 0 1 1 0 2 1 1 0 0 1 0-2" fill-rule="evenodd"/>',
            'C++'=>'<path d="M11 1 1 6.5v11L11 23l10-5.5-5-3a6 6 0 1 1 0-5l5-3z"/><path d="M13 12h4m-2-2v4m4-2h4m-2-2v4" stroke="currentColor" stroke-width="1.4"/>',
            'JavaScript'=>'<rect x="1" y="1" width="22" height="22" rx="2"/><text x="5" y="20" font-size="12" font-weight="800" fill="var(--bg)">JS</text>',
            'MySQL'=>'<ellipse cx="12" cy="5" rx="9" ry="4"/><path d="M3 8q9 6 18 0v5q-9 6-18 0zm0 7q9 6 18 0v4q-9 7-18 0z"/>'
          ];
          $tools = array_intersect_key($tools,$skillLinks);
        ?>
        <?php if ($tools): ?>
          <div class="stack81">
            <span>Công nghệ mình sử dụng</span>
            <ul><?php foreach ($tools as $label=>$symbol): ?>
              <li><a href="#<?= e($skillLinks[$label]) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><?= $symbol ?></svg><?= e($label) ?></a></li>
            <?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
      </div>
      <?php $portrait = media_pair($images, 'hero'); ?>
      <figure class="portrait81" data-portrait>
        <figcaption>
          <span class="asset-name"><span aria-hidden="true">#</span> <?= media_hero_label($portrait) ?></span>
        </figcaption>
        <div class="photo-space">
          <div class="selection81">
            <?php if (isset($portrait['both']) && !is_file($portrait['both']['path'])): ?>
              <span class="photo-monogram"><?= e($logoText) ?>.</span>
            <?php else: ?>
              <?= media_html($portrait, 'hero82', $siteName) ?>
            <?php endif; ?>
            <span class="pixel-size" title="Kích thước hiển thị theo pixel" hidden></span>
            <span class="grips" aria-hidden="true">
              <?php foreach (['nw','n','ne','w','e','sw','s','se'] as $side): ?>
                <span data-side="<?= $side ?>" title="Kéo để đổi kích thước"></span>
              <?php endforeach; ?>
            </span>
          </div>
        </div>
        <span class="size-help" aria-hidden="true">Kéo một góc để đổi cỡ</span>
      </figure>
    </div>
  </section>
  <section class="folio-block home-work" id="du-an" aria-labelledby="work-heading">
    <div class="home-head">
      <div class="section-intro">
        <h2 id="work-heading">Dự án tiêu biểu</h2>
        <p>Một vài cách mình dùng dữ liệu, AI và lập trình web để giải quyết những bài toán nhỏ trong học tập.</p>
      </div>
      <a class="home-more" href="<?= e(url('du-an')) ?>">Tất cả dự án <span aria-hidden="true">↗</span></a>
    </div>
    <?php if (!$projects): ?><p class="muted">Chưa có dự án công khai.</p><?php endif; ?>
    <div class="work-strip">
      <?php foreach ($projects as $pr):
        $art = $projectCovers[$pr['id']]; ?>
        <article>
          <a href="<?= e(url('du-an#project-'.(int)$pr['id'])) ?>" class="work-link">
            <div class="work-figure">
              <?php if ($art): ?>
                <?= media_html($art,'folio-photo') ?>
              <?php else: ?>
                <svg viewBox="0 0 96 80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round">
                  <path d="M6 65V16q0-6 6-6h25l10 11h33q6 0 6 6v38Z"/>
                  <path d="M6 67 15 33h77l-9 34q-1 4-6 4H11q-5 0-5-4Z" fill="var(--surface)"/>
                  <path d="m40 45-8 7 6 6m20-13 7 7-9 6m-4-16-8 20"/>
                </svg>
              <?php endif; ?>
            </div>
            <div class="folio-info">
              <div class="work-kind">
                <strong><?= e($pr['topics'][0] ?? 'Dự án') ?></strong>
                <span><?= e($pr['sample'] ? 'Ý tưởng' : $pr['status']) ?></span>
                <span>Bước <?= max(1,min(4,(int)$pr['progress_step'])) ?>/4</span>
              </div>
              <h3><?= e($pr['title']) ?></h3>
              <?php if ($pr['short_desc']): ?><p><?= e($pr['short_desc']) ?></p><?php endif; ?>
            </div>
          </a>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="folio-block process872" id="tien-trinh" aria-labelledby="process-title">
    <div class="home-head">
      <div class="section-intro">
        <h2 id="process-title">Tiến trình thực hiện</h2>
        <p>Mình bắt đầu bằng một câu hỏi và kết thúc bằng một bài viết để người khác có thể thử lại.</p>
      </div>
    </div>
    <?php
      $steps = [
        1=>['Ý tưởng','Chọn câu hỏi cần trả lời','Mình chọn một vấn đề cụ thể, xác định ai gặp nó và kết quả nào sẽ có ích cho họ.'],
        2=>['Dữ liệu','Chuẩn bị dữ liệu','Mình kiểm tra nguồn, tìm giá trị thiếu, loại bản ghi trùng rồi tách dữ liệu để thử nghiệm.'],
        3=>['Phân tích','Thử và đối chiếu','Mình bắt đầu từ một cách làm đơn giản, so sánh kết quả và xem kỹ những trường hợp mô hình đoán sai.'],
        4=>['Bài viết','Ghi lại điều học được','Mình viết lại cách làm, minh họa kết quả và chia sẻ cả những điểm cần thử thêm.'],
      ];
    ?>
    <ol class="process-map">
      <?php foreach ($steps as $n=>[$stepLabel,$stepTitle,$stepNote]): ?>
        <li class="process-row">
          <article class="step-paper">
            <div class="step-copy">
              <div class="step-label"><span class="node89" aria-hidden="true"></span>0<?= $n ?> / <?= e($stepLabel) ?></div>
              <h3><?= e($stepTitle) ?></h3>
              <p><?= e($stepNote) ?></p>
            </div>
            <div class="step-picture" data-frame="<?= e($stepLabel) ?>">
              <?= media_html(media_pair($images,'process'.$n),'step-img') ?>
            </div>
          </article>
          <?php if ($n<4): ?>
            <div class="step-wire" aria-hidden="true">
              <span><?= ['Thu thập','Thử nghiệm','Chia sẻ'][$n-1] ?></span>
              <svg viewBox="0 0 300 160" preserveAspectRatio="none" fill="none">
                <path class="wire-path" pathLength="1" d="M0 5 H145 Q294 5 294 95 V155"/>
                <path class="pulse89" pathLength="1" d="M0 5 H145 Q294 5 294 95 V155"/>
              </svg>
            </div>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

    <section class="skills-panel folio-block" id="ky-nang" aria-labelledby="skills-heading">
      <div class="home-head">
        <h2 id="skills-heading">Kỹ năng</h2>
        <a class="home-more" href="<?= e(url('cv')) ?>">Xem CV <span aria-hidden="true">↗</span></a>
      </div>
      <?php if (!$groups): ?><p class="muted">Đang cập nhật kỹ năng.</p><?php endif; ?>
      <div class="skill-grid">
      <?php foreach ($groups as $name=>$items): ?>
        <div class="skill-group">
          <h3>
            <svg viewBox="0 0 28 28" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <?php if (preg_match('/^AI/i',(string)$name)): ?>
                <ellipse cx="14" cy="14" rx="12.8" ry="5" transform="rotate(-42 14 14)"/><ellipse cx="14" cy="14" rx="12.8" ry="5" transform="rotate(42 14 14)"/><circle cx="14" cy="14" r="1.5" fill="currentColor"/>
              <?php elseif (preg_match('/^Web/i',(string)$name)): ?>
                <ellipse cx="14" cy="14" rx="10.6" ry="10.6"/><ellipse cx="14" cy="14" rx="5" ry="10.6"/><path d="M4 10.5h20m-20 7h20"/>
              <?php elseif (preg_match('/Lập trình/ui',(string)$name)): ?>
                <path d="m8 8-6 6 6 6M20 8l6 6-6 6M16.5 4l-5 20"/>
              <?php else: ?>
                <path d="m14 2 12 7-12 7L2 9zM2 14l12 7 12-7M2 19l12 7 12-7"/>
              <?php endif; ?>
            </svg>
            <?= e((string)$name) ?>
          </h3>
          <div>
          <?php foreach ($items as $skill): ?>
            <details id="<?= e($skill['anchor']) ?>"><summary><?= e($skill['name']??'') ?></summary>
              <div class="branches89">
                <?php if (trim((string)($skill['level'] ?? '')) !== ''): ?><p class="level89"><?= e($skill['level']) ?></p><?php endif; ?>
                <?php if (trim((string)($skill['description'] ?? '')) !== ''): ?><p><?= e($skill['description']) ?></p><?php endif; ?>
              <?php if (!empty($skill['proofUrl']) && (!isset($skill['proofSlug']) || isset($proofPosts[$skill['proofSlug']]))): ?>
              <a href="<?= e(resolve_internal_link($skill['proofUrl'])) ?>"><?= e(($skill['proofLabel']??'')?:'Xem minh chứng') ?> →</a>
              <?php endif; ?>
            </div>
            </details>
          <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    </section>

  <?php
    $introParagraphs=profile_json($profile,'about_paragraphs',[]);
    $introLine=trim((string)($introParagraphs[0] ?? '')) ?: $pageDesc;
    $introLine=preg_replace('/^Mình hiện là sinh viên năm 2 ngành Công nghệ thông tin, chuyên ngành Trí Tuệ Nhân Tạo Ứng Dụng \(khóa 2025–2028\) tại Trường Cao Đẳng Kỹ Thuật Cao Thắng\.\s+(?=Mình chọn theo đuổi AI)/u','',$introLine);
    $introLine=mb_strimwidth($introLine,0,220,'…','UTF-8');
    $school=trim(profile_val($profile,'school'));
    $roleFull=trim(profile_val($profile,'role'));
  ?>
  <section class="folio-block brief872" id="ve-minh" aria-labelledby="brief-heading">
    <div class="brief-board">
      <figure class="photo-paper">
        <div class="paper-shot" data-frame="Về mình">
          <?= media_html(media_pair($images,'about') ?: $portrait,'snapshot872',$siteName) ?>
        </div>
        <figcaption><strong><?= e($siteName) ?></strong><?= e($roleFull) ?></figcaption>
      </figure>
      <div class="bio-copy">
        <h2 id="brief-heading">Về mình</h2>
        <p class="bio-statement"><?= e($introLine) ?></p>
        <?php if ($school !== ''): ?><p class="bio-school"><?= e($school) ?></p><?php endif; ?>
        <a class="action81 solid" href="<?= e(url('gioi-thieu')) ?>">Thêm về mình <span aria-hidden="true">↗</span></a>
      </div>
    </div>
  </section>

  <section class="folio-block notes872" id="so-tay" aria-labelledby="notes-heading">
    <div class="home-head">
      <div class="section-intro">
        <h2 id="notes-heading">Sổ tay</h2>
        <p>Ghi chép từ lớp học và những lần mình tự thử lại thuật toán.</p>
      </div>
      <a class="home-more" href="<?= e(url('blog')) ?>">Tất cả bài viết <span aria-hidden="true">↗</span></a>
    </div>
    <?php if (!$posts): ?><p class="muted">Chưa có bài công khai.</p><?php else: ?>
      <div class="journal note-board">
        <?php foreach ($posts as $post):
          $date=$post['published_at'] ?: $post['updated_at'];
          $subject=$post['series'] ?: $post['category'];
          [$part,$title,$translation]=notebook_title($post['title']);
          $summary=trim(strip_tags((string)$post['summary']));
          $summary=preg_replace('/\s+/u',' ',$summary);
          // Với phần tóm tắt dùng chung cho cả chương, lấy lời mở đầu của từng bài.
          if (!$summary || preg_match('/^Ghi chép chương\s+\d+\s+môn học/iu',$summary)) {
              foreach (preg_split('/\R+/u',(string)$post['opening']) as $line) {
                  $line=trim($line);
                  if (!$line || preg_match('/^(?:[#>|!\x60$]|[-+*]\s)/',$line)) continue;
                  $line=preg_replace('/\[([^\]]+)\]\([^)]+\)/u','$1',strip_tags($line));
                  $line=trim(str_replace(['**','__','`'],'',$line));
                  if (mb_strlen($line)<25) continue;
                  $summary=preg_split('/(?<=[.!?])\s+/u',$line,2)[0];
                  break;
              }
          }
          if (mb_strlen($summary)>135) {
              $summary=preg_replace('/\s+\S*$/u','',mb_substr($summary,0,135)).'…';
          }
          $cover=media_pair($images,'post:'.$post['id']);
        ?>
          <a class="note-paper" href="<?= e(post_url($post['slug'])) ?>">
            <span class="note-pin" aria-hidden="true">
              <?php if ($cover): ?><?= media_html($cover,'note-art') ?><?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M5 4h14a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9l-5 4V5a1 1 0 0 1 1-1ZM8 8h8m-8 4h5"/>
                </svg>
              <?php endif; ?>
            </span>
            <span class="note-sheet">
              <span class="note-body">
                <strong><?= e($title) ?></strong>
                <?php if ($summary && $summary!==$post['title']): ?>
                  <span><?= e($summary) ?></span>
                <?php elseif ($translation): ?><span><?= e($translation) ?></span><?php endif; ?>
              </span>
              <span class="note-credit">
                <?php if ($subject): ?><b><?= e($subject) ?></b><?php endif; ?>
                <time datetime="<?= e(substr((string)$date,0,10)) ?>"><?= format_date_vn($date) ?></time> · <?= (int)$post['read_time'] ?> phút đọc
              </span>
            </span>
            <span class="note-tag">
              <svg aria-hidden="true" viewBox="0 0 24 25"><path d="m2 2 19 13-9 1-5 7Z" stroke-linejoin="round" stroke-width="1.6"/></svg>
              <span><?= e($part ?: ($post['is_featured']?'Nổi bật':'Đọc bài')) ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section id="ai-lab" class="folio-block home-split" aria-labelledby="experiment-heading">
    <div class="home-head">
      <h2 id="experiment-heading">AI Lab</h2>
      <a class="home-more" href="<?= e(url('ai-lab')) ?>">Tất cả mô phỏng <span aria-hidden="true">↗</span></a>
    </div>
    <div class="lab-feature">
      <?php if ($lab): ?>
        <h3><a href="<?= e(lab_url($lab['slug'])) ?>"><?= e($lab['title']) ?> <span aria-hidden="true">↗</span></a></h3>
        <p><?= e($lab['short_summary']) ?></p>
        <?php lab_widget($lab,true); ?>
        <div style="display:flex;flex-wrap:wrap;gap:12px 28px;align-items:baseline">
        <a class="home-more lab-open" href="<?= e(lab_url($lab['slug'])) ?>"><?= $lab['engine_key']==='kmeans' ? 'So sánh K-Means và K-Medians' : 'Mở mô phỏng và xem lý thuyết' ?> <span aria-hidden="true">↗</span></a>
        <?php lab_external($lab['engine_key'],'home'); ?>
        </div>
      <?php else: ?><p class="muted">Chưa có mô phỏng tiêu biểu.</p><?php endif; ?>
    </div>
  </section>
</div>
<?php require dirname(__DIR__).'/src/layout/footer.php'; ?>
