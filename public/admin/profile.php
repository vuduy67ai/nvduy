<?php
/**
 * CHỈNH SỬA HỒ SƠ, CV, KỸ NĂNG, KINH NGHIỆM, GIỚI THIỆU & CHUỖI BÀI BLOG (/admin/profile.php)
 * - Chia làm 6 tab dễ chỉnh sửa, không cần tự viết JSON thủ công
 * - Lưu nguyên vẹn vào bảng `profile` (key-value) với Prepared Statement & CSRF token
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';

$admin = require_admin();
$pdo   = db();

/**
 * Lưu mảng [key => value] vào bảng `profile` bằng UPSERT an toàn.
 */
function save_profile_keys(PDO $pdo, array $pairs): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO `profile` (`key`, `value`) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    );
    $pdo->beginTransaction();
    try {
        foreach ($pairs as $k => $v) {
            $stmt->execute([
                ':k' => (string)$k,
                ':v' => (string)$v,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Tách textarea thành danh sách các dòng không rỗng.
 */
function split_nonempty_lines(string $text): array
{
    $lines = preg_split('/\r\n|\r|\n/', $text);
    if (!is_array($lines)) {
        return [];
    }
    $out = [];
    foreach ($lines as $line) {
        $t = trim($line);
        if ($t !== '') {
            $out[] = $t;
        }
    }
    return $out;
}

/**
 * Tách textarea thành các đoạn văn (ngăn cách bởi 1 dòng trống).
 */
function split_paragraphs(string $text): array
{
    $text  = str_replace(["\r\n", "\r"], "\n", trim($text));
    $parts = preg_split('/\n\s*\n+/', $text);
    if (!is_array($parts)) {
        return [];
    }
    $out = [];
    foreach ($parts as $p) {
        $clean = trim((string)preg_replace('/\s*\n\s*/', ' ', trim($p)));
        if ($clean !== '') {
            $out[] = $clean;
        }
    }
    return $out;
}

$tabs = [
    'general'     => ['icon' => 'profile',   'label' => 'Hồ sơ & liên hệ'],
    'cv'          => ['icon' => 'cv',        'label' => 'CV & Học vấn'],
    'skills'      => ['icon' => 'skills',    'label' => 'Kỹ năng'],
    'experiences' => ['icon' => 'briefcase', 'label' => 'Kinh nghiệm'],
    'about'       => ['icon' => 'compass',   'label' => 'Trang Giới thiệu'],
    'series'      => ['icon' => 'series',    'label' => 'Chuỗi bài'],
];

$activeTab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : 'general';
if (!array_key_exists($activeTab, $tabs)) {
    $activeTab = 'general';
}

// Xử lý POST lưu từng tab độc lập
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token   = (string)($_POST['csrf_token'] ?? '');
    $postTab = trim((string)($_POST['tab'] ?? $activeTab));
    if (!array_key_exists($postTab, $tabs)) {
        $postTab = 'general';
    }

    if (!verify_csrf($token)) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/profile.php?tab=' . $postTab);
    }

    try {
        if ($postTab === 'general') {
            $name         = trim((string)($_POST['name'] ?? ''));
            $logoText     = trim((string)($_POST['logo_text'] ?? ''));
            $role         = trim((string)($_POST['role'] ?? ''));
            $statusChip   = trim((string)($_POST['status_chip'] ?? ''));
            $school       = trim((string)($_POST['school'] ?? ''));
            $major        = trim((string)($_POST['major'] ?? ''));
            $year         = trim((string)($_POST['year'] ?? ''));
            $cohort       = trim((string)($_POST['cohort'] ?? ''));
            $bio          = trim((string)($_POST['bio'] ?? ''));
            $email        = trim((string)($_POST['email'] ?? ''));
            $githubUrl    = trim((string)($_POST['github_url'] ?? ''));
            $githubLabel  = trim((string)($_POST['github_label'] ?? 'GitHub'));

            if ($name === '') {
                set_flash('error', 'Họ và tên không được để trống.');
                redirect_to('admin/profile.php?tab=general');
            }
            if ($email !== '' && !filter_var($email,FILTER_VALIDATE_EMAIL)) {
                set_flash('error','Vui lòng kiểm tra lại địa chỉ email.');
                redirect_to('admin/profile.php?tab=general');
            }
            if ($githubUrl !== '' && preg_match('/^https?:\/\//i', $githubUrl) !== 1) {
                set_flash('error', 'Link GitHub phải bắt đầu bằng http:// hoặc https:// (hoặc để trống).');
                redirect_to('admin/profile.php?tab=general');
            }

            // Chỉ nối các trường đang dùng chung. Giữ lời chào và trường học tùy chỉnh.
            $before = get_profile_map($pdo);
            $oldName = trim(profile_val($before, 'name'));
            $oldSchool = trim(profile_val($before, 'school'));
            $greeting = trim(profile_val($before, 'about_greeting'));
            $education = profile_json($before, 'cv_education', []);
            $linked = [];
            if ($oldName !== '' && $oldName !== $name && str_ends_with($greeting, $oldName)
                && in_array(substr($greeting, 0, -strlen($oldName)), ['', 'Xin chào, mình là ', 'Chào, mình là '], true)) {
                $linked['about_greeting'] = substr($greeting, 0, -strlen($oldName)).$name;
            }
            if ($oldSchool !== '' && $oldSchool !== $school && trim((string)($education['school'] ?? '')) === $oldSchool) {
                $education['school'] = $school;
                $linked['cv_education'] = json_encode($education, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            save_profile_keys($pdo, $linked + [
                'name'          => $name,
                'logo_text'     => $logoText !== '' ? $logoText : 'nvduy',
                'role'          => $role,
                'status_chip'   => $statusChip,
                'school'        => $school,
                'major'         => $major,
                'year'          => $year,
                'cohort'        => $cohort,
                'bio'           => $bio,
                'email'         => $email,
                'github_url'    => $githubUrl,
                'github_label'  => $githubLabel,
            ]);

            set_flash('success', 'Đã lưu thông tin hồ sơ và liên hệ.');
        } elseif ($postTab === 'cv') {
            $cvUpdatedAt = trim((string)($_POST['cv_updated_at'] ?? ''));
            $cvObjective = trim((string)($_POST['cv_objective'] ?? ''));

            $education = [
                'school'          => trim((string)($_POST['edu_school'] ?? '')),
                'program'         => trim((string)($_POST['edu_program'] ?? '')),
                'period'          => trim((string)($_POST['edu_period'] ?? '')),
                'gpa'             => trim((string)($_POST['edu_gpa'] ?? '')),
                'relevantCourses' => split_nonempty_lines((string)($_POST['edu_courses'] ?? '')),
            ];

            $certs   = split_nonempty_lines((string)($_POST['cv_certificates'] ?? ''));
            $langs   = split_nonempty_lines((string)($_POST['cv_languages'] ?? ''));
            $hobbies = split_nonempty_lines((string)($_POST['cv_hobbies'] ?? ''));

            save_profile_keys($pdo, [
                'cv_updated_at'   => $cvUpdatedAt !== '' ? $cvUpdatedAt : date('d/m/Y'),
                'cv_objective'    => $cvObjective,
                'cv_education'    => json_encode($education, JSON_UNESCAPED_UNICODE),
                'cv_certificates' => json_encode($certs, JSON_UNESCAPED_UNICODE),
                'cv_languages'    => json_encode($langs, JSON_UNESCAPED_UNICODE),
                'cv_hobbies'      => json_encode($hobbies, JSON_UNESCAPED_UNICODE),
            ]);

            set_flash('success', 'Đã lưu thông tin CV & Học vấn.');
        } elseif ($postTab === 'skills') {
            $allowedLevels = ['Dùng thường xuyên', 'Đã làm dự án', 'Đang học'];
            $names   = is_array($_POST['skill_name'] ?? null) ? $_POST['skill_name'] : [];
            $groups = (array)($_POST['skill_group']??[]);
            $orders = (array)($_POST['skill_order']??[]);
            $levels  = is_array($_POST['skill_level'] ?? null) ? $_POST['skill_level'] : [];
            $descs   = is_array($_POST['skill_desc'] ?? null) ? $_POST['skill_desc'] : [];
            $pLabels = is_array($_POST['skill_proof_label'] ?? null) ? $_POST['skill_proof_label'] : [];
            $pUrls   = is_array($_POST['skill_proof_url'] ?? null) ? $_POST['skill_proof_url'] : [];

            $skills = [];
            $cnt = count($names);
            for ($i = 0; $i < $cnt; $i++) {
                $n = trim((string)($names[$i] ?? ''));
                if ($n === '') {
                    continue;
                }
                $lv = trim((string)($levels[$i] ?? 'Đang học'));
                if (!in_array($lv, $allowedLevels, true)) {
                    $lv = 'Đang học';
                }
                $skills[] = [
                    'group' => mb_substr(trim((string)($groups[$i]??'')),0,60),
                    'order' => max(0,min(9999,(int)($orders[$i]??$i))),
                    'name'        => $n,
                    'level'       => $lv,
                    'description' => trim((string)($descs[$i] ?? '')),
                    'proofLabel'  => trim((string)($pLabels[$i] ?? '')),
                    'proofUrl'    => trim((string)($pUrls[$i] ?? '')),
                ];
            }

            usort($skills,static fn($a,$b)=>$a['order']<=>$b['order']);
            save_profile_keys($pdo, [
                'skills' => json_encode($skills, JSON_UNESCAPED_UNICODE),
            ]);
            set_flash('success', 'Đã cập nhật danh sách ' . count($skills) . ' kỹ năng.');
        } elseif ($postTab === 'experiences') {
            $times = is_array($_POST['exp_time'] ?? null) ? $_POST['exp_time'] : [];
            $roles = is_array($_POST['exp_role'] ?? null) ? $_POST['exp_role'] : [];
            $orgs  = is_array($_POST['exp_org'] ?? null) ? $_POST['exp_org'] : [];
            $sums  = is_array($_POST['exp_summary'] ?? null) ? $_POST['exp_summary'] : [];

            $experiences = [];
            $cnt = max(count($times), count($roles), count($orgs));
            for ($i = 0; $i < $cnt; $i++) {
                $r = trim((string)($roles[$i] ?? ''));
                $o = trim((string)($orgs[$i] ?? ''));
                if ($r === '' && $o === '') {
                    continue;
                }
                $experiences[] = [
                    'time'    => trim((string)($times[$i] ?? '')),
                    'role'    => $r,
                    'org'     => $o,
                    'summary' => trim((string)($sums[$i] ?? '')),
                ];
            }

            save_profile_keys($pdo, [
                'experiences' => json_encode($experiences, JSON_UNESCAPED_UNICODE),
            ]);
            set_flash('success', 'Đã cập nhật ' . count($experiences) . ' mục Kinh nghiệm & Hoạt động.');
        } elseif ($postTab === 'about') {
            $greeting      = trim((string)($_POST['about_greeting'] ?? ''));
            $paragraphs    = split_paragraphs((string)($_POST['about_paragraphs'] ?? ''));
            $lookingFor    = trim((string)($_POST['about_looking_for'] ?? ''));
            $learningChips = split_nonempty_lines((string)($_POST['about_learning_chips'] ?? ''));
            $outsideClass  = split_nonempty_lines((string)($_POST['about_outside_class'] ?? ''));

            $mYears  = is_array($_POST['ms_year'] ?? null) ? $_POST['ms_year'] : [];
            $mTitles = is_array($_POST['ms_title'] ?? null) ? $_POST['ms_title'] : [];
            $mDescs  = is_array($_POST['ms_desc'] ?? null) ? $_POST['ms_desc'] : [];

            $milestones = [];
            $cnt = max(count($mYears), count($mTitles));
            for ($i = 0; $i < $cnt; $i++) {
                $y = trim((string)($mYears[$i] ?? ''));
                $t = trim((string)($mTitles[$i] ?? ''));
                $d = trim((string)($mDescs[$i] ?? ''));
                if ($y === '' && $t === '') {
                    continue;
                }
                $milestones[] = [
                    'year'  => $y,
                    'title' => $t,
                    'desc'  => $d,
                ];
            }

            save_profile_keys($pdo, [
                'about_greeting'       => $greeting,
                'about_paragraphs'     => json_encode($paragraphs, JSON_UNESCAPED_UNICODE),
                'about_looking_for'    => $lookingFor,
                'about_learning_chips' => json_encode($learningChips, JSON_UNESCAPED_UNICODE),
                'about_outside_class'  => json_encode($outsideClass, JSON_UNESCAPED_UNICODE),
                'about_milestones'     => json_encode($milestones, JSON_UNESCAPED_UNICODE),
            ]);

            set_flash('success', 'Đã cập nhật nội dung trang Giới thiệu.');
        }
    } catch (Throwable $e) {
        error_log('[NVDUY_PROFILE] ' . $e->getMessage());
        set_flash('error', 'Có lỗi xảy ra khi lưu dữ liệu hồ sơ.');
    }

    redirect_to('admin/profile.php?tab=' . $postTab);
}

// Đọc lại dữ liệu mới nhất từ bảng profile
$profile = get_profile_map($pdo);

$education    = profile_json($profile, 'cv_education', []);
$certificates = profile_json($profile, 'cv_certificates', []);
$languages    = profile_json($profile, 'cv_languages', []);
$hobbies      = profile_json($profile, 'cv_hobbies', []);
$skills       = profile_json($profile, 'skills', []);
$experiences  = profile_json($profile, 'experiences', []);
$aboutParas   = profile_json($profile, 'about_paragraphs', []);
$aboutChips   = profile_json($profile, 'about_learning_chips', []);
$aboutOutside = profile_json($profile, 'about_outside_class', []);
$milestones   = profile_json($profile, 'about_milestones', []);

$adminPageTitle = 'Hồ sơ & CV';
$activeAdmin    = 'profile';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">Nội dung cá nhân hóa</div>
    <h1>Hồ sơ, CV &amp; Trang Giới thiệu</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Chọn từng tab bên dưới để chỉnh sửa trực tiếp — không cần đụng vào SQL hay mã nguồn.
    </p>
  </div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <a href="<?= e(url('cv')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem CV ↗</a>
    <a href="<?= e(url('gioi-thieu')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem Giới thiệu ↗</a>
  </div>
</div>

<!-- THANH TAB CHUYỂN MỤC -->
<nav class="profile-tabs" aria-label="Các mục hồ sơ">
  <?php foreach ($tabs as $key => $tabInfo): ?>
    <a href="<?= e(url('admin/profile.php?tab=' . $key)) ?>" class="profile-tab-link admin-btn-icon <?= $activeTab === $key ? 'active' : '' ?>">
      <?= ev_icon($tabInfo['icon'], 15) ?><span><?= e($tabInfo['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<?php if ($activeTab === 'general'): ?>
  <!-- ==================== TAB 1: HỒ SƠ CHUNG & THẺ 30 GIÂY ==================== -->
  <form method="post" action="<?= e(url('admin/profile.php?tab=general')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="general" />

    <section class="admin-panel">
      <div class="admin-panel-head">
        <h2>Thông tin nhận diện &amp; Liên hệ</h2>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="pfName">Họ và tên *</label>
          <input id="pfName" name="name" type="text" class="form-control" value="<?= e(profile_val($profile, 'name')) ?>" required />
        </div>
        <div class="form-group">
          <label class="form-label" for="pfLogo">Tên logo trên menu và chữ ký cuối trang</label>
          <input id="pfLogo" name="logo_text" type="text" maxlength="40" class="form-control" value="<?= e(profile_val($profile, 'logo_text', 'nvduy')) ?>" />
        </div>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="pfRole">Chức danh / Định hướng (dưới tên ở Hero &amp; CV)</label>
          <input id="pfRole" name="role" type="text" class="form-control" value="<?= e(profile_val($profile, 'role')) ?>" />
        </div>
        <div class="form-group">
          <label class="form-label" for="pfStatusChip">Trạng thái trên trang chủ và Giới thiệu</label>
          <input id="pfStatusChip" name="status_chip" type="text" class="form-control" value="<?= e(profile_val($profile, 'status_chip')) ?>" />
        </div>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="pfSchool">Trường học</label>
          <input id="pfSchool" name="school" type="text" class="form-control" value="<?= e(profile_val($profile, 'school')) ?>" />
        </div>
        <div class="form-group">
          <label class="form-label" for="pfMajor">Ngành / Chuyên ngành</label>
          <input id="pfMajor" name="major" type="text" class="form-control" value="<?= e(profile_val($profile, 'major')) ?>" />
        </div>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="pfYear">Năm học hiện tại</label>
          <input id="pfYear" name="year" type="text" class="form-control" value="<?= e(profile_val($profile, 'year')) ?>" placeholder="Ví dụ: Sinh viên năm 2" />
        </div>
        <div class="form-group">
          <label class="form-label" for="pfCohort">Khóa học</label>
          <input id="pfCohort" name="cohort" type="text" class="form-control" value="<?= e(profile_val($profile, 'cohort')) ?>" placeholder="Ví dụ: Khóa 2025–2029" />
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="pfBio">Giới thiệu ngắn trên trang chủ</label>
        <textarea id="pfBio" name="bio" rows="3" class="form-control"><?= e(profile_val($profile, 'bio')) ?></textarea>
      </div>

      <div class="form-row-3">
        <div class="form-group">
          <label class="form-label" for="pfEmail">Email liên hệ (tự ẩn chống spam)</label>
          <input id="pfEmail" name="email" type="email" class="form-control" value="<?= e(profile_val($profile, 'email')) ?>" />
        </div>
        <div class="form-group">
          <label class="form-label" for="pfGithubUrl">Link GitHub</label>
          <input id="pfGithubUrl" name="github_url" type="url" class="form-control" value="<?= e(profile_val($profile, 'github_url')) ?>" placeholder="https://github.com/..." />
        </div>
        <div class="form-group">
          <label class="form-label" for="pfGithubLabel">Nhãn GitHub trên CV</label>
          <input id="pfGithubLabel" name="github_label" type="text" class="form-control" value="<?= e(profile_val($profile, 'github_label', 'GitHub')) ?>" />
        </div>
      </div>

    </section>

    <button type="submit" class="btn btn-primary admin-btn-icon"><?= ev_icon('save', 15) ?><span>Lưu hồ sơ và liên hệ</span></button>
  </form>

<?php elseif ($activeTab === 'cv'): ?>
  <!-- ==================== TAB 2: CV & HỌC VẤN ==================== -->
  <form method="post" action="<?= e(url('admin/profile.php?tab=cv')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="cv" />

    <section class="admin-panel">
      <div class="admin-panel-head">
        <h2>Mục tiêu nghề nghiệp &amp; Ngày cập nhật CV</h2>
      </div>

      <div class="form-group" style="max-width:300px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
          <label class="form-label" for="cvUpdated" style="margin:0;">Ngày cập nhật CV</label>
          <button type="button" class="btn btn-ghost btn-sm" style="padding:2px 8px; font-size:0.76rem;" data-fill-today="cvUpdated">Hôm nay</button>
        </div>
        <input id="cvUpdated" name="cv_updated_at" type="text" class="form-control" value="<?= e(profile_val($profile, 'cv_updated_at')) ?>" placeholder="dd/mm/yyyy" />
      </div>

      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" for="cvObjective">Mục tiêu (Objective)</label>
        <textarea id="cvObjective" name="cv_objective" rows="4" class="form-control"><?= e(profile_val($profile, 'cv_objective')) ?></textarea>
      </div>
    </section>

    <section class="admin-panel">
      <div class="admin-panel-head">
        <h2>Học vấn</h2>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="eduSchool">Tên trường</label>
          <small>Để trống hoặc nhập giống mục Hồ sơ để đồng bộ khi đổi trường. Nhập tên khác để dùng riêng cho CV.</small>
          <input id="eduSchool" name="edu_school" type="text" class="form-control" value="<?= e((string)($education['school'] ?? '')) ?>" />
        </div>
        <div class="form-group">
          <label class="form-label" for="eduPeriod">Niên khóa / Thời gian</label>
          <input id="eduPeriod" name="edu_period" type="text" class="form-control" value="<?= e((string)($education['period'] ?? '')) ?>" />
        </div>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label" for="eduProgram">Ngành &amp; Chuyên ngành</label>
          <input id="eduProgram" name="edu_program" type="text" class="form-control" value="<?= e((string)($education['program'] ?? '')) ?>" />
        </div>
        <div class="form-group">
          <label class="form-label" for="eduGpa">Điểm trung bình (GPA)</label>
          <input id="eduGpa" name="edu_gpa" type="text" class="form-control" value="<?= e((string)($education['gpa'] ?? '')) ?>" />
        </div>
      </div>

      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" for="eduCourses">Môn học liên quan (mỗi dòng 1 môn)</label>
        <textarea id="eduCourses" name="edu_courses" rows="4" class="form-control"><?= e(implode("\n", is_array($education['relevantCourses'] ?? null) ? $education['relevantCourses'] : [])) ?></textarea>
      </div>
    </section>

    <section class="admin-panel">
      <div class="admin-panel-head">
        <h2>Chứng chỉ, Ngôn ngữ &amp; Sở thích</h2>
      </div>

      <div class="form-row-3">
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="cvCerts">Chứng chỉ &amp; khóa học (mỗi dòng 1 mục)</label>
          <textarea id="cvCerts" name="cv_certificates" rows="4" class="form-control"><?= e(implode("\n", $certificates)) ?></textarea>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="cvLangs">Ngôn ngữ (mỗi dòng 1 mục)</label>
          <textarea id="cvLangs" name="cv_languages" rows="4" class="form-control"><?= e(implode("\n", $languages)) ?></textarea>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="cvHobbies">Sở thích (mỗi dòng 1 mục)</label>
          <textarea id="cvHobbies" name="cv_hobbies" rows="4" class="form-control"><?= e(implode("\n", $hobbies)) ?></textarea>
        </div>
      </div>
    </section>

    <button type="submit" class="btn btn-primary admin-btn-icon"><?= ev_icon('save', 15) ?><span>Lưu thông tin CV</span></button>
  </form>

<?php elseif ($activeTab === 'skills'): ?>
  <!-- ==================== TAB 3: KỸ NĂNG ==================== -->
  <form method="post" action="<?= e(url('admin/profile.php?tab=skills')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="skills" />

    <section class="admin-panel">
      <div class="admin-panel-head">
        <div>
          <h2>Danh sách kỹ năng (<?= count($skills) ?>)</h2>
          <div class="muted" style="font-size:0.84rem;">
            Liên kết bằng chứng chấp nhận đường dẫn nội bộ (<code>projects</code>, <code>about</code>, <code>cv</code>, <code>blog/ten-slug</code>) hoặc URL đầy đủ <code>https://...</code>.
          </div>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" data-repeater-add="skillsList" data-repeater-tpl="tplSkill">+ Thêm kỹ năng</button>
      </div>

      <div id="skillsList" class="repeater-list">
        <p class="muted">Các kỹ năng cùng tên nhóm sẽ đứng chung. Số nhỏ xếp trước, nhóm theo kỹ năng đầu tiên.</p>
        <?php foreach ($skills as $pos=>$sk): ?>
          <div class="repeater-item">
            <div class="repeater-head">
              <strong>Kỹ năng</strong>
              <button type="button" class="btn-danger btn-sm" data-repeater-remove>Xóa</button>
            </div>
            <div class="form-row-2">
              <div class="form-group">
                <label class="form-label">Tên kỹ năng *</label>
                <input type="text" name="skill_name[]" class="form-control" value="<?= e((string)($sk['name'] ?? '')) ?>" required />
              </div>
              <div class="form-group">
                <label class="form-label">Mức độ</label>
                <select name="skill_level[]" class="form-control">
                  <?php foreach (['Dùng thường xuyên', 'Đã làm dự án', 'Đang học'] as $lv): ?>
                    <option value="<?= e($lv) ?>" <?= ($sk['level'] ?? '') === $lv ? 'selected' : '' ?>><?= e($lv) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-row-2">
              <label class="form-group">Nhóm kỹ năng<input class="form-control" name="skill_group[]" maxlength="60" placeholder="Ví dụ AI &amp; dữ liệu" value="<?= e(skill_group($sk)) ?>"></label>
              <label class="form-group">Thứ tự<input class="form-control" name="skill_order[]" type="number" min="0" max="9999" value="<?= (int)($sk['order']??($pos+1)*10) ?>"></label>
            </div>
            <div class="form-group">
              <label class="form-label">Mô tả cách vận dụng</label>
              <textarea name="skill_desc[]" rows="2" class="form-control"><?= e((string)($sk['description'] ?? '')) ?></textarea>
            </div>
            <div class="form-row-2">
              <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Nhãn bằng chứng</label>
                <input type="text" name="skill_proof_label[]" class="form-control" value="<?= e((string)($sk['proofLabel'] ?? '')) ?>" placeholder="VD: Xem dự án Web" />
              </div>
              <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Đường dẫn bằng chứng</label>
                <input type="text" name="skill_proof_url[]" class="form-control" value="<?= e((string)($sk['proofUrl'] ?? '')) ?>" placeholder="projects, ai-lab/k-means hoặc blog/slug" />
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <button type="submit" class="btn btn-primary admin-btn-icon"><?= ev_icon('save', 15) ?><span>Lưu danh sách kỹ năng</span></button>
  </form>

  <template id="tplSkill">
    <div class="repeater-item">
      <div class="repeater-head">
        <strong>Kỹ năng mới</strong>
        <button type="button" class="btn-danger btn-sm" data-repeater-remove>Xóa</button>
      </div>
      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label">Tên kỹ năng *</label>
          <input type="text" name="skill_name[]" class="form-control" required placeholder="VD: Pandas &amp; Trực quan hóa dữ liệu" />
        </div>
        <div class="form-group">
          <label class="form-label">Mức độ</label>
          <select name="skill_level[]" class="form-control">
            <option value="Dùng thường xuyên">Dùng thường xuyên</option>
            <option value="Đã làm dự án">Đã làm dự án</option>
            <option value="Đang học" selected>Đang học</option>
          </select>
        </div>
      </div>
      <div class="form-row-2">
              <label class="form-group">Nhóm kỹ năng<input class="form-control" name="skill_group[]" maxlength="60" placeholder="Ví dụ AI &amp; dữ liệu" value=""></label>
              <label class="form-group">Thứ tự<input class="form-control" name="skill_order[]" type="number" min="0" max="9999" value="100"></label>
            </div>
            <div class="form-group">
        <label class="form-label">Mô tả cách vận dụng</label>
        <textarea name="skill_desc[]" rows="2" class="form-control" placeholder="Mô tả ngắn kỹ năng này đã dùng trong bài toán nào..."></textarea>
      </div>
      <div class="form-row-2">
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Nhãn bằng chứng</label>
          <input type="text" name="skill_proof_label[]" class="form-control" placeholder="VD: Xem dự án liên quan" />
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Đường dẫn bằng chứng</label>
          <input type="text" name="skill_proof_url[]" class="form-control" placeholder="projects, about hoặc blog/slug" />
        </div>
      </div>
    </div>
  </template>

<?php elseif ($activeTab === 'experiences'): ?>
  <!-- ==================== TAB 4: KINH NGHIỆM & HOẠT ĐỘNG ==================== -->
  <form method="post" action="<?= e(url('admin/profile.php?tab=experiences')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="experiences" />

    <section class="admin-panel">
      <div class="admin-panel-head">
        <div>
          <h2>Kinh nghiệm &amp; Hoạt động (<?= count($experiences) ?>)</h2>
          <div class="muted" style="font-size:0.84rem;">Hiển thị theo thứ tự từ trên xuống trên cả Trang chủ và CV trực tuyến.</div>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" data-repeater-add="expList" data-repeater-tpl="tplExp">+ Thêm mục</button>
      </div>

      <div id="expList" class="repeater-list">
        <?php foreach ($experiences as $ex): ?>
          <div class="repeater-item">
            <div class="repeater-head">
              <strong>Hoạt động / Kinh nghiệm</strong>
              <button type="button" class="btn-danger btn-sm" data-repeater-remove>Xóa</button>
            </div>
            <div class="form-row-3">
              <div class="form-group">
                <label class="form-label">Thời gian</label>
                <input type="text" name="exp_time[]" class="form-control" value="<?= e((string)($ex['time'] ?? '')) ?>" placeholder="VD: 10/2026 – Nay" />
              </div>
              <div class="form-group">
                <label class="form-label">Vai trò *</label>
                <input type="text" name="exp_role[]" class="form-control" value="<?= e((string)($ex['role'] ?? '')) ?>" required />
              </div>
              <div class="form-group">
                <label class="form-label">Tổ chức / Đơn vị *</label>
                <input type="text" name="exp_org[]" class="form-control" value="<?= e((string)($ex['org'] ?? '')) ?>" required />
              </div>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label">Mô tả công việc &amp; kết quả rèn luyện</label>
              <textarea name="exp_summary[]" rows="2" class="form-control"><?= e((string)($ex['summary'] ?? '')) ?></textarea>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <button type="submit" class="btn btn-primary admin-btn-icon"><?= ev_icon('save', 15) ?><span>Lưu Kinh nghiệm &amp; Hoạt động</span></button>
  </form>

  <template id="tplExp">
    <div class="repeater-item">
      <div class="repeater-head">
        <strong>Mục mới</strong>
        <button type="button" class="btn-danger btn-sm" data-repeater-remove>Xóa</button>
      </div>
      <div class="form-row-3">
        <div class="form-group">
          <label class="form-label">Thời gian</label>
          <input type="text" name="exp_time[]" class="form-control" placeholder="VD: 01/2027 – Nay" />
        </div>
        <div class="form-group">
          <label class="form-label">Vai trò *</label>
          <input type="text" name="exp_role[]" class="form-control" required placeholder="VD: Thực tập sinh AI" />
        </div>
        <div class="form-group">
          <label class="form-label">Tổ chức / Đơn vị *</label>
          <input type="text" name="exp_org[]" class="form-control" required placeholder="Tên công ty / CLB" />
        </div>
      </div>
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">Mô tả công việc &amp; kết quả rèn luyện</label>
        <textarea name="exp_summary[]" rows="2" class="form-control"></textarea>
      </div>
    </div>
  </template>

<?php elseif ($activeTab === 'about'): ?>
  <!-- ==================== TAB 5: TRANG GIỚI THIỆU ==================== -->
  <form method="post" action="<?= e(url('admin/profile.php?tab=about')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="about" />

    <section class="admin-panel">
      <div class="admin-panel-head">
        <h2>Lời chào &amp; Câu chuyện bản thân</h2>
      </div>

      <div class="form-group">
        <label class="form-label" for="abGreeting">Tiêu đề lời chào</label>
        <input id="abGreeting" name="about_greeting" type="text" class="form-control" value="<?= e(profile_val($profile, 'about_greeting')) ?>" />
      </div>

      <div class="form-group">
        <label class="form-label" for="abParas">Các đoạn văn giới thiệu (ngăn cách mỗi đoạn bằng 1 dòng trống)</label>
        <p class="form-help">Đoạn đầu nằm cạnh tên của bạn, đoạn thứ hai mở đầu mục “Mình đang học gì?”.</p>
        <textarea id="abParas" name="about_paragraphs" rows="8" class="form-control"><?= e(implode("\n\n", $aboutParas)) ?></textarea>
      </div>

      <div class="form-group">
        <label class="form-label" for="abLooking">Khối "Mình đang tìm"</label>
        <textarea id="abLooking" name="about_looking_for" rows="3" class="form-control"><?= e(profile_val($profile, 'about_looking_for')) ?></textarea>
      </div>

      <div class="form-row-2">
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="abChips">Các thẻ "Đang học" (mỗi dòng 1 thẻ)</label>
          <textarea id="abChips" name="about_learning_chips" rows="5" class="form-control"><?= e(implode("\n", $aboutChips)) ?></textarea>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="abOutside">Khối "Ngoài giờ học" (mỗi dòng 1 ý)</label>
          <textarea id="abOutside" name="about_outside_class" rows="5" class="form-control"><?= e(implode("\n", $aboutOutside)) ?></textarea>
        </div>
      </div>
    </section>

    <section class="admin-panel">
      <div class="admin-panel-head">
        <h2>Chặng đường (Timeline)</h2>
        <button type="button" class="btn btn-secondary btn-sm" data-repeater-add="msList" data-repeater-tpl="tplMilestone">+ Thêm cột mốc</button>
      </div>

      <div id="msList" class="repeater-list">
        <?php foreach ($milestones as $ms): ?>
          <div class="repeater-item">
            <div class="repeater-head">
              <strong>Cột mốc</strong>
              <button type="button" class="btn-danger btn-sm" data-repeater-remove>Xóa</button>
            </div>
            <div style="display:grid; grid-template-columns:130px minmax(0,1fr); gap:10px; margin-bottom:10px;">
              <input type="text" name="ms_year[]" class="form-control" value="<?= e((string)($ms['year'] ?? '')) ?>" placeholder="Năm (VD: 2026)" />
              <input type="text" name="ms_title[]" class="form-control" value="<?= e((string)($ms['title'] ?? '')) ?>" placeholder="Tiêu đề cột mốc" />
            </div>
            <textarea name="ms_desc[]" rows="2" class="form-control" placeholder="Mô tả chi tiết..."><?= e((string)($ms['desc'] ?? '')) ?></textarea>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <button type="submit" class="btn btn-primary admin-btn-icon"><?= ev_icon('save', 15) ?><span>Lưu trang Giới thiệu</span></button>
  </form>

  <template id="tplMilestone">
    <div class="repeater-item">
      <div class="repeater-head">
        <strong>Cột mốc mới</strong>
        <button type="button" class="btn-danger btn-sm" data-repeater-remove>Xóa</button>
      </div>
      <div style="display:grid; grid-template-columns:130px minmax(0,1fr); gap:10px; margin-bottom:10px;">
        <input type="text" name="ms_year[]" class="form-control" placeholder="Năm (VD: 2027)" />
        <input type="text" name="ms_title[]" class="form-control" placeholder="Tiêu đề cột mốc" />
      </div>
      <textarea name="ms_desc[]" rows="2" class="form-control" placeholder="Mô tả chi tiết..."></textarea>
    </div>
  </template>

<?php elseif ($activeTab === 'series'): ?>
  <!-- ==================== TAB 6: CHUỖI BÀI BLOG ==================== -->
  <section class="admin-panel">
    <div class="admin-panel-head">
      <h2 class="admin-heading-icon"><?= ev_icon('series', 18) ?><span>Chuỗi bài trong Sổ tay</span></h2>
    </div>
    <p class="muted" style="margin-bottom:16px;">
      Tạo chuỗi bài, thay đổi trạng thái hiển thị và sắp xếp các chương trong Sổ tay.
    </p>
    <a href="<?= e(url('admin/series.php')) ?>" class="btn btn-primary admin-btn-icon"><?= ev_icon('series', 15) ?><span>Quản lý chuỗi bài →</span></a>
  </section>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
