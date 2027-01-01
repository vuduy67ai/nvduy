<?php
/**
 * HỆ THỐNG, BẢO MẬT, SEO & SAO LƯU CSDL (/admin/system.php)
 * - Tự động kiểm tra toàn diện các hạng mục bảo mật & sẵn sàng đưa lên Hosting thật
 * - Xuất tệp sao lưu toàn bộ các bảng MySQL (.sql) bằng PHP thuần (chạy được trên mọi Shared Hosting)
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/auth.php';

$admin   = require_admin();
$pdo     = db();
$profile = get_profile_map($pdo);

/**
 * Tạo nội dung SQL backup hoàn chỉnh cho các bảng (không cần mysqldump).
 */
function build_sql_backup(PDO $pdo): string
{
    $tables = ['users', 'categories', 'series', 'posts', 'projects', 'profile', 'files', 'ai_labs'];
    $tables = array_merge($tables, array_intersect(['media_assets','media_slots'],
        db_query($pdo,'SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)));
    $out    = [];
    $out[]  = '-- =========================================================================';
    $out[]  = '-- BẢN SAO LƯU CƠ SỞ DỮ LIỆU WEBSITE NVDUY';
    $out[]  = '-- Thời điểm xuất: ' . date('Y-m-d H:i:s') . ' (Asia/Ho_Chi_Minh)';
    $out[]  = '-- =========================================================================';
    $out[]  = '';
    $out[]  = 'SET NAMES utf8mb4;';
    $out[]  = 'SET @nv_old_timezone = @@session.time_zone;';
    $out[]  = "SET time_zone = '+07:00';";
    $out[]  = 'SET FOREIGN_KEY_CHECKS = 0;';
    $out[]  = '';

    foreach ($tables as $tbl) {
        $createStmt = db_query($pdo, "SHOW CREATE TABLE `{$tbl}`")->fetch();
        if (!$createStmt || empty($createStmt['Create Table'])) {
            throw new RuntimeException('Thiếu cấu trúc bảng '.$tbl);
        }

        $out[] = "-- -------------------------------------------------------------------------";
        $out[] = "-- Cấu trúc và dữ liệu bảng `{$tbl}`";
        $out[] = "-- -------------------------------------------------------------------------";
        $out[] = "DROP TABLE IF EXISTS `{$tbl}`;";
        $out[] = $createStmt['Create Table'] . ';';
        $out[] = '';

        $rows = db_query($pdo, "SELECT * FROM `{$tbl}`")->fetchAll();
        if (!empty($rows)) {
            $cols = array_keys($rows[0]);
            $colList = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $cols));

            foreach ($rows as $row) {
                $vals = [];
                foreach ($cols as $c) {
                    $v = $row[$c];
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = $pdo->quote((string)$v);
                    }
                }
                $out[] = "INSERT INTO `{$tbl}` ({$colList}) VALUES (" . implode(', ', $vals) . ');';
            }
            $out[] = '';
        }
    }

    $out[] = 'SET FOREIGN_KEY_CHECKS = 1;';
    $out[] = 'SET time_zone = @nv_old_timezone;';
    $out[] = '';

    return implode("\n", $out);
}

// Xử lý tải bản sao lưu SQL (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'backup_sql') {
    if (!verify_csrf((string)($_POST['csrf_token'] ?? ''))) {
        set_flash('error', 'Mã bảo mật CSRF không hợp lệ. Vui lòng thử lại.');
        redirect_to('admin/system.php');
    }

    try {
        $pdo->beginTransaction();
        $sqlDump = build_sql_backup($pdo);
        $pdo->commit();
        $filename = 'nvduy_backup_' . date('Ymd_His') . '.sql';

        header('Content-Type: application/sql; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string)strlen($sqlDump));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $sqlDump;
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('[NVDUY_BACKUP] ' . $e->getMessage());
        set_flash('error', 'Không thể xuất bản sao lưu cơ sở dữ liệu.');
        redirect_to('admin/system.php');
    }
}

// Thực hiện kiểm tra hệ thống & bảo mật
$rootDir      = dirname(__DIR__, 2);
$publicDir    = dirname(__DIR__);
$uploadsDir   = $publicDir . DIRECTORY_SEPARATOR . 'uploads';
$usingConfig = is_file($rootDir . '/src/config.php');
$envFile = $rootDir . ($usingConfig ? '/src/config.php' : '/.env');
$rootHtaccess = $rootDir . DIRECTORY_SEPARATOR . '.htaccess';
$pubHtaccess  = $publicDir . DIRECTORY_SEPARATOR . '.htaccess';
$upHtaccess   = $uploadsDir . DIRECTORY_SEPARATOR . '.htaccess';
$createAdmin  = $rootDir . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'create_admin.php';

$requiredExts = ['pdo_mysql', 'mbstring', 'fileinfo', 'json'];
$missingExts  = array_values(array_filter($requiredExts, static fn(string $ext): bool => !extension_loaded($ext)));

$requiredTables = ['users', 'categories', 'series', 'posts', 'projects', 'profile', 'files', 'ai_labs', 'media_assets', 'media_slots'];
$existingTables = db_query($pdo, 'SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$missingTables  = array_values(array_diff($requiredTables, $existingTables));

$adminUsernames = db_query($pdo, 'SELECT username FROM users')->fetchAll(PDO::FETCH_COLUMN);
$hasDefaultAdmin = in_array('admin', array_map('strtolower', $adminUsernames), true);

$debugOn        = is_debug();
$hasSitemap     = is_file($publicDir . DIRECTORY_SEPARATOR . 'sitemap.php');
$hasRobots      = is_file($publicDir . DIRECTORY_SEPARATOR . 'robots.php');
$hasFavicon     = is_file($publicDir . DIRECTORY_SEPARATOR . 'favicon.svg');
$hasCreateAdmin = is_file($createAdmin);
$isHttpsNow = is_https_request();
$projectReady = !in_array('projects',$missingTables,true)
    && (bool)db_query($pdo,"SHOW COLUMNS FROM projects LIKE 'demo_key'")->fetch()
    && (bool)db_query($pdo,"SHOW COLUMNS FROM projects LIKE 'cover_image'")->fetch();
$origin = env('APP_URL');
$host = strtolower(explode(':',$_SERVER['HTTP_HOST'] ?? '')[0]);
$domainOk = $origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) === $host
    && parse_url($origin, PHP_URL_SCHEME)==='https' && base_url()==='';
$brokenFiles = 0;
if (!$missingTables) {
    $names = db_query($pdo,"SELECT stored_name AS file FROM files UNION SELECT cover_image FROM projects WHERE cover_image<>'' UNION SELECT stored_name FROM media_assets");
    foreach ($names as $entry) {
        if (!is_file($uploadsDir . '/' . basename($entry['file']))) $brokenFiles++;
    }
}

$checks = [
    [
        'name'   => 'Phiên bản PHP & tiện ích mở rộng',
        'status' => version_compare(PHP_VERSION, '8.0.0', '>=') && empty($missingExts) ? 'ok' : 'warn',
        'badge'  => 'PHP ' . PHP_VERSION,
        'detail' => empty($missingExts)
            ? 'Đủ tất cả extension bắt buộc (pdo_mysql, mbstring, fileinfo, json).'
            : 'Thiếu extension: ' . implode(', ', $missingExts),
    ],
    [
        'name'   => 'Cấu trúc 10 bảng MySQL (utf8mb4)',
        'status' => empty($missingTables) ? 'ok' : 'error',
        'badge'  => empty($missingTables) ? 'Đủ 10/10 bảng' : 'Thiếu bảng',
        'detail' => empty($missingTables)
            ? 'users, categories, series, posts, projects, profile, files, ai_labs, media_assets và media_slots đều sẵn sàng.'
            : 'Thiếu bảng: ' . implode(', ', $missingTables),
    ],
    [
        'name'=>'Dữ liệu dự án và ảnh bìa',
        'status'=>$projectReady ? 'ok' : 'error',
        'badge'=>$projectReady ? 'Đã cập nhật' : 'Cần nâng cấp',
        'detail'=>$projectReady ? 'Dự án có thể dùng ảnh bìa tùy chọn hoặc chỉ hiển thị nội dung.' : 'Kiểm tra lại cấu trúc bảng projects trong bản sao lưu ngày 26/12 trước khi nâng cấp.',
    ],
    [
        'name'=>'Tên miền chuẩn và liên kết SEO',
        'status'=>$domainOk ? 'ok' : 'warn',
        'badge'=>$domainOk ? 'Đúng tên miền' : 'Kiểm tra URL',
        'detail'=>$domainOk ? 'Địa chỉ gốc khớp tên miền HTTPS đang mở.' : 'Nếu đang ở hosting, đặt APP_URL bằng tên miền HTTPS đang dùng và để trống APP_BASE_URL.',
    ],
    [
        'name'=>'Ảnh bìa và tệp đính kèm',
        'status'=>$brokenFiles || $missingTables ? 'warn' : 'ok',
        'badge'=>$missingTables ? 'Chưa kiểm tra' : ($brokenFiles ? "Thiếu $brokenFiles tệp" : 'Đủ tệp'),
        'detail'=>'Đối chiếu tên trong database với thư mục public/uploads. Khi chuyển hosting hãy sao chép cả thư mục này.',
    ],
    [
        'name'=>'Cấu hình và điều hướng',
        'status'=>is_readable($envFile) && is_file($rootHtaccess) && is_file($pubHtaccess) ? 'ok' : 'error',
        'badge'=>$usingConfig ? 'src/config.php' : '.env',
        'detail'=>'Kiểm tra bên ngoài trình duyệt quản trị để chắc chắn đường dẫn /src/config.php bị chặn.',
    ],
    [
        'name'   => 'Thư mục public/uploads/ & chặn thực thi PHP',
        'status' => is_dir($uploadsDir) && is_writable($uploadsDir) && is_file($upHtaccess) ? 'ok' : 'error',
        'badge'  => is_dir($uploadsDir) && is_writable($uploadsDir) && is_file($upHtaccess) ? 'An toàn' : 'Cần sửa',
        'detail' => 'Cho phép ghi tệp đính kèm/ảnh bìa và có .htaccess cấm chạy PHP/script trong uploads/.',
    ],
    [
        'name'   => 'Tệp SEO (sitemap.xml, robots.txt, favicon.svg)',
        'status' => $hasSitemap && $hasRobots && $hasFavicon && is_file($pubHtaccess) ? 'ok' : 'warn',
        'badge'  => $hasSitemap && $hasRobots && $hasFavicon ? 'Đầy đủ' : 'Thiếu tệp',
        'detail' => 'Tự động tạo sitemap cho AI Lab, chuỗi bài và bài viết đã đăng và chặn Google lập chỉ mục khu vực /admin/.',
    ],
    [
        'name'   => 'Chế độ gỡ lỗi PHP',
        'status' => $debugOn ? 'warn' : 'ok',
        'badge'  => $debugOn ? 'Đang bật (XAMPP)' : 'Đã tắt (Chuẩn Hosting)',
        'detail' => $debugOn
            ? 'Phù hợp khi lập trình ở XAMPP. Bắt buộc đổi thành APP_DEBUG=false khi đưa lên hosting thật.'
            : 'Đang tắt hiển thị lỗi chi tiết ra trình duyệt — đạt chuẩn vận hành thực tế.',
    ],
    [
        'name'   => 'Tệp tạo tài khoản database/create_admin.php',
        'status' => $hasCreateAdmin ? 'warn' : 'ok',
        'badge'  => $hasCreateAdmin ? 'Còn trên đĩa' : 'Đã xóa sạch',
        'detail' => $hasCreateAdmin
            ? 'Trên XAMPP có thể giữ để tiện tạo lại; khi đưa lên Hosting thật hãy XÓA tệp này.'
            : 'Không còn tệp khởi tạo tài khoản trong thư mục database/.',
    ],
    [
        'name'   => 'Tên tài khoản quản trị',
        'status' => $hasDefaultAdmin ? 'warn' : 'ok',
        'badge'  => $hasDefaultAdmin ? 'Đang dùng "admin"' : 'Tên tùy chỉnh',
        'detail' => $hasDefaultAdmin
            ? 'Đang có tài khoản tên "admin". Nên dùng mật khẩu mạnh >= 12 ký tự (đã có bảo vệ khóa 15 phút sau 5 lần sai).'
            : 'Không dùng tên tài khoản mặc định "admin".',
    ],
    [
        'name'   => 'Kết nối HTTPS (SSL)',
        'status' => $isHttpsNow ? 'ok' : 'warn',
        'badge'  => $isHttpsNow ? 'HTTPS bật' : 'HTTP (Localhost)',
        'detail' => $isHttpsNow
            ? 'Cookie phiên đang chạy trên HTTPS an toàn.'
            : 'Trên hosting, bật chứng chỉ SSL cho tên miền trước khi đăng nhập.',
    ],
];

$okCount = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'ok'));

// Đếm nhanh dung lượng thư mục uploads/
$uploadFilesCount = 0;
$uploadTotalBytes = 0;
if (is_dir($uploadsDir)) {
    foreach (scandir($uploadsDir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || $entry === '.htaccess') {
            continue;
        }
        $p = $uploadsDir . DIRECTORY_SEPARATOR . $entry;
        if (is_file($p)) {
            $uploadFilesCount++;
            $uploadTotalBytes += (int)filesize($p);
        }
    }
}

$adminPageTitle = 'Hệ thống và sao lưu';
$activeAdmin    = 'system';

require dirname(__DIR__, 2) . '/src/layout/admin_header.php';
?>

<div class="admin-page-head">
  <div>
    <div class="section-kicker">NVDUY 8.8 · Vận hành</div>
    <h1>Hệ thống và sao lưu</h1>
    <p class="muted" style="margin:0; font-size:0.9rem;">
      Kiểm tra cấu hình máy chủ, dữ liệu và các tệp đã tải lên. Bản sao SQL chỉ chứa cơ sở dữ liệu.
    </p>
  </div>
  <form method="post" action="<?= e(url('admin/system.php')) ?>" style="margin:0;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="backup_sql" />
    <button type="submit" class="btn btn-primary btn-sm">⬇ Tải bản sao lưu MySQL (.sql)</button>
  </form>
</div>

<!-- 3 THẺ THÔNG TIN NHANH -->
<div class="stat-cards-grid" style="grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));">
  <div class="stat-card">
    <div class="stat-card-label">Kiểm tra hệ thống</div>
    <div class="stat-card-value"><?= $okCount ?> / <?= count($checks) ?></div>
    <div class="stat-card-sub">Hạng mục đạt chuẩn ngay lúc này</div>
  </div>
  <div class="stat-card">
    <div class="stat-card-label">Đường dẫn gốc (BASE URL)</div>
    <div class="stat-card-value" style="font-size:1.15rem; font-family:var(--font-mono);"><?= e(base_url() !== '' ? base_url() : '/') ?></div>
    <div class="stat-card-sub">Full URL: <code><?= e(full_url('')) ?></code></div>
  </div>
  <div class="stat-card">
    <div class="stat-card-label">Dung lượng thư mục uploads/</div>
    <div class="stat-card-value"><?= e(format_file_size($uploadTotalBytes)) ?></div>
    <div class="stat-card-sub"><?= $uploadFilesCount ?> tệp vật lý trong <code>public/uploads/</code></div>
  </div>
</div>

<!-- BẢNG KIỂM TRA BẢO MẬT & HOSTING -->
<section class="admin-panel">
  <div class="admin-panel-head">
    <h2>Danh sách kiểm tra bảo mật &amp; triển khai</h2>
    <span class="badge">Đạt <?= $okCount ?>/<?= count($checks) ?></span>
  </div>
  <div class="check-list">
    <?php foreach ($checks as $ck): ?>
      <?php
        $badgeCls = $ck['status'] === 'ok'
            ? 'badge-done'
            : ($ck['status'] === 'error' ? 'badge-upcoming' : 'badge-progress');
      ?>
      <div class="check-row" style="align-items:flex-start;">
        <div style="padding-right:12px;">
          <div style="font-weight:700;"><?= e($ck['name']) ?></div>
          <div class="muted" style="font-size:0.84rem; margin-top:2px;"><?= e($ck['detail']) ?></div>
        </div>
        <span class="badge <?= e($badgeCls) ?>" style="flex-shrink:0;"><?= e($ck['badge']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- LIÊN KẾT KIỂM TRA NHANH SEO & HƯỚNG DẪN ĐƯA LÊN HOSTING -->
<div class="grid-2" style="align-items:start;">
  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2>Kiểm tra nhanh SEO &amp; Đường dẫn</h2>
    </div>
    <div class="check-list">
      <div class="check-row">
        <span>Bản đồ website cho Google (<code>sitemap.xml</code>)</span>
        <a href="<?= e(url('sitemap.xml')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Mở XML ↗</a>
      </div>
      <div class="check-row">
        <span>Quy tắc bot tìm kiếm (<code>robots.txt</code>)</span>
        <a href="<?= e(url('robots.txt')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Mở TXT ↗</a>
      </div>
      <div class="check-row">
        <span>Biểu tượng tab trình duyệt</span>
        <a href="<?= e($adminIcon['src'] ?? url('favicon.svg?v=8.8.0')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Xem ảnh ↗</a>
      </div>
      <div class="check-row">
        <span>Thử trang lỗi 404 (đường dẫn không tồn tại)</span>
        <a href="<?= e(url('trang-khong-ton-tai-404')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Kiểm tra 404 ↗</a>
      </div>
    </div>
  </section>

  <section class="admin-panel" style="margin-bottom:0;">
    <div class="admin-panel-head">
      <h2>Khi chuyển hosting</h2>
    </div>
    <ol style="margin:0; padding-left:20px; font-size:0.9rem; line-height:1.7;">
      <li>Tải bản sao lưu SQL và chép riêng thư mục <code>public/uploads</code>. Giữ các tệp này ở nơi riêng tư.</li>
      <li>Khôi phục SQL vào database trống. Tệp sao lưu có thể thay thế các bảng trùng tên.</li>
      <li>Dùng công cụ ngoại tuyến để tạo lại <code>src/config.php</code> cho tên miền và máy chủ MySQL mới.</li>
      <li>Tải nội dung <code>htdocs</code> lên đúng thư mục web qua FTP, bao gồm các tệp .htaccess. Giữ SQL ngoài web.</li>
      <li>Kiểm tra HTTPS, đăng nhập bằng tài khoản hiện tại và đối chiếu số tệp đính kèm.</li>
    </ol>
  </section>
</div>

<?php require dirname(__DIR__, 2) . '/src/layout/admin_footer.php'; ?>
