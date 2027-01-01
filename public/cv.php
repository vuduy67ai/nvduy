<?php
/**
 * TRANG CV TRỰC TUYẾN — Hỗ trợ in / lưu PDF gọn 1 trang A4
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/portfolio.php';

require_once dirname(__DIR__) . '/src/helpers.php';

$pdo     = db();
$profile = get_profile_map($pdo);

$projects     = db_query($pdo, 'SELECT * FROM projects WHERE is_public=1 AND show_on_cv=1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$projects = array_map('portfolio_project', $projects);
$skills       = profile_json($profile, 'skills', []);
$experiences  = profile_json($profile, 'experiences', []);
$education    = profile_json($profile, 'cv_education', []);
$certificates = profile_json($profile, 'cv_certificates', []);
$languages    = profile_json($profile, 'cv_languages', []);
$hobbies      = profile_json($profile, 'cv_hobbies', []);

$githubUrl   = trim(profile_val($profile, 'github_url', ''));
$githubLabel = profile_val($profile, 'github_label', 'GitHub');

$byLevel = array_fill_keys(['Dùng thường xuyên', 'Đã làm dự án', 'Đang học'], []);
foreach ($skills as $skill) {
    $skillName = trim((string)($skill['name'] ?? ''));
    if ($skillName !== '') {
        $byLevel[trim((string)($skill['level'] ?? ''))][] = $skillName;
    }
}
$byLevel = array_filter($byLevel);
$email = trim(profile_val($profile, 'email'));
$school = trim((string)($education['school'] ?? '')) ?: profile_val($profile, 'school');
$hasEducation = $school !== '' || array_filter($education);
$courses = (array)($education['relevantCourses'] ?? []);
$objective = trim(profile_val($profile, 'cv_objective'));
$updated = trim(profile_val($profile, 'cv_updated_at'));

$pageTitle = 'CV';
$pageDesc  = 'Hồ sơ năng lực (Curriculum Vitae) của ' . profile_val($profile, 'name');
$activeNav = 'cv';

$parts = preg_split('/\s+/u', trim(profile_val($profile,'name')), -1, PREG_SPLIT_NO_EMPTY);
$initials = implode('',array_map(fn($p)=>mb_substr($p,0,1,'UTF-8'), array_slice($parts,-2)));
$mediaKeys = ['cv'];
require dirname(__DIR__) . '/src/layout/header.php';
?>
<div class="container resume-page">
  <div class="resume-tools no-print">
    <div><strong>CV</strong><?php if ($updated !== ''): ?><span>Cập nhật <?= render_text($updated) ?></span><?php endif; ?></div>
    <div class="print87">
    <button id="printCvBtn" type="button" class="btn btn-secondary">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true">
        <path d="M6 8V3h12v5M6 17H3V9a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v8h-3M6 14h12v7H6zM17 11h2"/>
      </svg> In CV
    </button>
    <button id="downloadCvBtn" type="button" class="btn btn-primary">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>
      <span>Tải PDF</span>
    </button>
    </div>
  </div>
  <div class="no-print" id="pdfNotice" role="status"></div>
  <article class="cv-sheet resume">
    <header class="identity">
      <div class="person87">
        <?php if ($cvPhoto=media_pair($images,'cv')): ?>
          <?= media_html($cvPhoto, 'cv82', $siteName) ?>
        <?php else: ?>
          <span class="initials87 no-print" aria-hidden="true"><?= e($initials) ?></span>
        <?php endif; ?>
        <h1><?= e(profile_val($profile, 'name')) ?><b class="no-print" aria-hidden="true">.</b></h1>
        <p><?= e(profile_val($profile, 'role')) ?></p>
      </div>
      <address>
        <?php if ($email !== ''): ?>
          <a data-email-action="mailto" href="#lien-he">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
              <rect x="2" y="5" width="20" height="14" rx="3"/><path d="m3 7 9 6 9-6"/>
            </svg>
            <span data-email-action="show">Gửi email</span>
          </a>
        <?php endif; ?>
        <?php if ($githubUrl !== ''): ?>
          <a href="<?= e(safe_href($githubUrl)) ?>" target="_blank" rel="noopener noreferrer">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M9 21v-3.5c-4 1-4-2-6-2.5m12 6v-3.8c0-1-.3-1.6-.9-2 3.1-.45 5.9-1.4 5.9-6a5 5 0 0 0-1.5-3.5 5.4 5.4 0 0 0 0-3.7c-1.8 0-3.4 1-4.2 1.6a14 14 0 0 0-4.6 0C8.4 3 6.8 2 5 2a5.4 5.4 0 0 0 0 3.7A5 5 0 0 0 3.5 9c0 4.6 2.8 5.55 5.9 6-.6.4-1 1.2-1 2.4"/>
            </svg>
            <span><?= e(preg_replace('~^https?://~i', '', $githubUrl)) ?></span>
          </a>
        <?php elseif ($githubLabel !== '' && $githubLabel !== 'GitHub'): ?>
          <span><?= render_text($githubLabel) ?></span>
        <?php endif; ?>
      </address>
    </header>
    <?php if ($projects || $experiences || $hasEducation || $byLevel): ?>
      <nav class="cv-jump no-print" aria-label="Đến mục trong CV">
        <?php if ($projects): ?><a href="#cv-projects">Dự án</a><?php endif; ?>
        <?php if ($experiences): ?><a href="#cv-experience">Kinh nghiệm</a><?php endif; ?>
        <?php if ($hasEducation): ?><a href="#cv-education">Học vấn</a><?php endif; ?>
        <?php if ($byLevel): ?><a href="#cv-skills">Kỹ năng</a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <div class="resume-columns">
      <div class="resume-main">
        <?php if ($objective !== ''): ?>
          <section>
            <h2>Mục tiêu nghề nghiệp</h2>
            <p><?= e($objective) ?></p>
          </section>
        <?php endif; ?>
        <?php if ($projects): ?>
          <section>
            <h2 id="cv-projects">Dự án</h2>
            <?php foreach ($projects as $project): ?>
              <div class="resume-entry">
                <div class="resume-meta">
                  <span><?= render_text($project['time_range']) ?></span>
                  <?php if ($project['status'] !== ''): ?><span class="project-state"><?= $project['sample'] ? 'Mô phỏng' : e($project['status']) ?></span><?php endif; ?>
                </div>
                <h3>
                  <a href="<?= e(url('du-an').'#project-'.(int)$project['id']) ?>"><?= e($project['title']) ?> <span class="north no-print" aria-hidden="true">↗</span></a>
                </h3>
                <?php if (trim((string)$project['my_role']) !== ''): ?><p><?= render_text($project['my_role']) ?></p><?php endif; ?>
                <?php if (trim((string)$project['result']) !== ''): ?><p class="outcome"><?= render_text($project['result']) ?></p><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>
        <?php if ($experiences): ?>
          <section>
            <h2 id="cv-experience">Kinh nghiệm và hoạt động</h2>
            <?php foreach ($experiences as $experience): ?>
              <div class="resume-entry experience">
                <div class="resume-meta"><?= render_text($experience['time'] ?? '') ?></div>
                <h3><?= e($experience['role'] ?? '') ?><?php if (!empty($experience['org'])): ?><span class="organization"><?= render_text($experience['org']) ?></span><?php endif; ?></h3>
                <p><?= render_text($experience['summary'] ?? '') ?></p>
              </div>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>
      </div>
      <div class="resume-side">
        <?php if ($hasEducation): ?>
          <section>
            <h2 id="cv-education">Học vấn</h2>
            <div class="resume-meta"><?= render_text($education['period'] ?? '') ?></div>
            <h3><?= e($school) ?></h3>
            <p><?= e($education['program'] ?? '') ?></p>
            <?php if (!empty($education['gpa'])): ?>
              <div class="grade">GPA <strong><?= render_text($education['gpa']) ?></strong></div>
            <?php endif; ?>
            <?php if ($courses): ?>
              <h4>Môn học liên quan</h4>
              <ul><?php foreach ($courses as $course): ?><li><?= render_text((string)$course) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
          </section>
        <?php endif; ?>
        <?php if ($byLevel): ?>
        <section>
          <h2 id="cv-skills">Kỹ năng</h2>
          <?php foreach ($byLevel as $level=>$names): ?>
            <?php if ($level !== ''): ?><h4><?= e((string)$level) ?></h4><?php endif; ?>
            <ul><?php foreach ($names as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
          <?php endforeach; ?>
        </section>
        <?php endif; ?>
        <?php foreach (['Chứng chỉ và khóa học'=>$certificates, 'Ngôn ngữ'=>$languages, 'Sở thích'=>$hobbies] as $title=>$items): ?>
          <?php if ($items): ?>
            <section>
              <h2><?= e($title) ?></h2>
              <ul><?php foreach ($items as $item): ?><li><?= render_text((string)$item) ?></li><?php endforeach; ?></ul>
            </section>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  </article>
</div>
<?php require dirname(__DIR__) . '/src/layout/footer.php'; ?>
