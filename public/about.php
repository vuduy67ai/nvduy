<?php
/**
 * TRANG GIỚI THIỆU — Đọc động từ bảng profile
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';

$pdo     = db();
$profile = get_profile_map($pdo);

$greeting      = profile_val($profile, 'about_greeting', 'Chào, mình là ' . profile_val($profile, 'name'));
$paragraphs    = profile_json($profile, 'about_paragraphs', []);
$lookingFor    = profile_val($profile, 'about_looking_for', '');
$learningChips = profile_json($profile, 'about_learning_chips', []);
$outsideClass  = profile_json($profile, 'about_outside_class', []);
$milestones    = profile_json($profile, 'about_milestones', []);
$githubUrl     = trim(profile_val($profile, 'github_url', ''));
$name = trim(profile_val($profile, 'name'));
$greeting = trim($greeting) ?: $name;
$hello = '';
if ($name !== '' && str_ends_with($greeting, $name)) {
    $hello = trim(substr($greeting, 0, -strlen($name)));
    $greeting = $name;
}
$email = trim(profile_val($profile, 'email'));
$skills = profile_json($profile,'skills',[]);
$role = trim(profile_val($profile,'role'));
$school = trim(profile_val($profile,'school'));
$yearOfStudy = trim(profile_val($profile,'year'));
$cohort = trim(profile_val($profile,'cohort'));
$caption = implode(' · ',array_filter([$yearOfStudy,$cohort]));
$lead = trim((string)array_shift($paragraphs)) ?: profile_val($profile,'bio');
// Khi hồ sơ còn câu mở đầu mặc định, hiển thị thông tin học tập ở chú thích ảnh.
$lead = preg_replace('/^Mình hiện là sinh viên năm 2 ngành Công nghệ thông tin, chuyên ngành Trí Tuệ Nhân Tạo Ứng Dụng \(khóa 2025–2028\) tại Trường Cao Đẳng Kỹ Thuật Cao Thắng\.\s+(?=Mình chọn theo đuổi AI)/u','',$lead);
$lookingFor = str_replace('đội ngủ của bạn','đội ngũ của bạn',$lookingFor);
$notebook = array_shift($paragraphs);
$groups = [];
foreach ($milestones as $m) {
    $groups[trim((string)($m['year'] ?? ''))][] = $m;
}

$pageTitle = 'Giới thiệu';
$pageDesc  = 'Về ' . profile_val($profile, 'name') . ' — hành trình học tập, định hướng AI và liên hệ.';
$activeNav = 'about';

$mediaKeys = ['about','hero'];
require dirname(__DIR__) . '/src/layout/header.php';
?>
<article class="container story">
  <header class="portrait87">
    <div>
      <h1>
        <?php if ($hello !== ''): ?><span><?= e($hello) ?></span><?php endif; ?>
        <strong><?= e($greeting) ?><b aria-hidden="true"><?= preg_match('/[.!?]$/u', $greeting) ? '' : '.' ?></b></strong>
      </h1>
      <?php if ($role !== ''): ?><div class="role87"><?= e($role) ?></div><?php endif; ?>
      <?php if ($lead !== ''): ?><p><?= e($lead) ?></p><?php endif; ?>
      <div class="profile-actions">
        <a class="btn btn-primary" href="<?= e(url('cv')) ?>">Xem CV <span aria-hidden="true">→</span></a>
        <?php if ($githubUrl !== ''): ?>
          <a class="btn btn-secondary" href="<?= e(safe_href($githubUrl)) ?>" target="_blank" rel="noopener noreferrer">GitHub <span aria-hidden="true">↗</span></a>
        <?php endif; ?>
      </div>
    </div>
    <figure>
      <?= media_html(media_pair($images,'about') ?: media_pair($images,'hero'), 'about82', $siteName) ?>
      <figcaption>
        <svg width="32" height="32" viewBox="0 0 32 32" fill="none" aria-hidden="true"><rect width="32" height="32" rx="8" fill="var(--lime)"/><path d="m10 12-4 4 4 4m12-8 4 4-4 4m-8 3 4-14" stroke="#101010" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <div><?= e($school ?: $siteName) ?><?php if ($caption !== ''): ?><small><?= e($caption) ?></small><?php endif; ?></div>
      </figcaption>
    </figure>
  </header>

  <?php if ($groups): ?>
  <section class="chapter journey" aria-labelledby="journey-heading">
    <div class="chapter-head">
      <h2 id="journey-heading">Hành trình học tập</h2>
      <?php if ($cohort !== ''): ?><span class="cohort"><?= e($cohort) ?></span><?php endif; ?>
    </div>
    <div class="years">
      <?php foreach ($groups as $year=>$events):
        $plan = is_int($year) && $year > (int)date('Y'); ?>
        <div class="year-row<?= $plan?' upcoming':'' ?>">
          <h3><?= e((string)$year) ?><?php if ($plan): ?><span>Dự định</span><?php endif; ?></h3>
          <div class="events">
          <?php foreach ($events as $event):
              $description = (string)($event['desc'] ?? '');
              // Niên khóa đã có ở đầu mục. Bỏ phần ghi lặp lại cùng khóa trong mô tả.
              if (preg_match('/\b(\d{4})\s*[-–—]\s*\d{4}/u', $cohort, $matches) && (string)$year === $matches[1]) {
                  $description = preg_replace('/\s*\(khóa\s*' . $matches[1] . '\s*[-–—]\s*\d{4}\)/iu', '', $description);
              } ?>
            <div class="event">
              <h4><?= e((string)($event['title'] ?? '')) ?></h4>
              <?php if ($description !== ''): ?><p><?= render_text($description) ?></p><?php endif; ?>
            </div>
          <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($notebook || $learningChips): ?>
  <section class="chapter study">
    <div class="chapter-head">
      <h2>Mình đang học gì?</h2>
      <nav class="profile-actions" aria-label="Khám phá nội dung học tập">
        <a href="<?= e(url('blog')) ?>">Sổ tay <span aria-hidden="true">→</span></a>
        <a href="<?= e(url('ai-lab')) ?>">AI Lab <span aria-hidden="true">→</span></a>
      </nav>
    </div>
    <div>
      <?php if ($notebook): ?><p><?= e((string)$notebook) ?></p><?php endif; ?>
      <?php if ($learningChips): ?>
        <ul class="subjects">
          <?php foreach ($learningChips as $topic): ?><li><?= e((string)$topic) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($skills): ?>
  <section class="chapter toolkit87">
    <div class="chapter-head">
      <h2>Kỹ năng và công cụ</h2>
      <div class="profile-actions"><a href="<?= e(url('du-an')) ?>">Xem dự án <span aria-hidden="true">→</span></a></div>
    </div>
    <div>
      <?php foreach (array_values($skills) as $index=>$skill):
        $label = trim((string)($skill['name']??''));
        if ($label === '') continue; ?>
        <a class="tool87" href="<?= e(url('').'#skill-'.($index+1)) ?>">
          <strong><?= e($label) ?></strong>
          <small><?= e((string)($skill['level']??'')) ?></small>
          <span aria-hidden="true">↗</span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($paragraphs || $outsideClass): ?>
  <section class="chapter beyond">
    <h2>Ngoài giờ học</h2>
    <div>
      <?php foreach ($paragraphs as $para): ?><p><?= e((string)$para) ?></p><?php endforeach; ?>
      <?php if ($outsideClass): ?>
        <details>
          <summary>Các hoạt động ngoài lớp</summary>
          <ul><?php foreach ($outsideClass as $activity): ?><li><?= e((string)$activity) ?></li><?php endforeach; ?></ul>
        </details>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($lookingFor !== ''): ?>
  <section class="chapter next-step">
    <div class="chapter-head">
      <h2>Mục tiêu thực tập</h2>
    </div>
    <div>
      <p><?= e($lookingFor) ?></p>
      <?php if ($email !== ''): ?>
        <div class="profile-actions"><a class="btn btn-primary" data-email-action="mailto" href="#lien-he">Gửi email <span aria-hidden="true">↗</span></a></div>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>
</article>
<?php require dirname(__DIR__) . '/src/layout/footer.php'; ?>
