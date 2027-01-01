<?php
declare(strict_types=1);
require_once __DIR__.'/helpers.php';
require_once __DIR__.'/lab_bridge.php';

// Danh sách tin cậy ở máy chủ. Không tạo đường dẫn JS từ dữ liệu người dùng.
const LAB_ENGINES = [
    'astar' => ['name'=>'A* · Tìm đường', 'file'=>'astar.js','validate'=>'validate_astar'],
    'kmeans' => ['name'=>'K-Means', 'file'=>'kmeans.js', 'validate'=>'validate_kmeans'],
];

function validate_kmeans(array $c): array
{
    $defaults = ['k'=>3, 'points'=>60, 'speed'=>750, 'interactive'=>true];
    if (array_diff_key($c, $defaults + ['colors'=>[]])) {
        throw new InvalidArgumentException('Khóa cấu hình không hỗ trợ. Dùng k, points, speed, interactive hoặc colors.');
    }
    $c += $defaults;
    foreach (['k'=>[2,8], 'points'=>[8,300], 'speed'=>[100,3000]] as $key=>[$min,$max]) {
        if (!is_int($c[$key]) || $c[$key] < $min || $c[$key] > $max) {
            throw new InvalidArgumentException("$key phải là số nguyên từ $min đến $max.");
        }
    }
    if (!is_bool($c['interactive'])) {
        throw new InvalidArgumentException('interactive phải là true hoặc false.');
    }
    if (array_key_exists('colors',$c)) {
        $a = $c['colors'];
        if (!is_array($a) || array_values($a) !== $a || count($a) < $c['k'] || count($a) > 8) {
            throw new InvalidArgumentException('colors là mảng từ k đến 8 mã màu dạng #RRGGBB.');
        }
        foreach ($a as $v) {
            if (!is_string($v) || !preg_match('/^#[a-f0-9]{6}$/iD',$v)) {
                throw new InvalidArgumentException('Màu phải có dạng #RRGGBB.');
            }
        }
    }
    return $c;
}

function lab_config(string $key, string $raw): array
{
    if (!isset(LAB_ENGINES[$key])) { throw new InvalidArgumentException('Chưa hỗ trợ engine này.'); }
    if (strlen($raw) > 8192) { throw new InvalidArgumentException('Cấu hình tối đa 8 KB.'); }
    try { $obj = json_decode($raw,false,10,JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new InvalidArgumentException('JSON không hợp lệ. Kiểm tra dấu ngoặc, dấu phẩy và dấu nháy kép.'); }
    if (!is_object($obj)) { throw new InvalidArgumentException('Cấu hình phải là đối tượng JSON, ví dụ {}.'); }
    return LAB_ENGINES[$key]['validate']((array)$obj);
}

function lab_url(string $slug): string
{
    return url('ai-lab/'.rawurlencode($slug));
}

function lab_scripts(bool $preview = false): void
{
    // Chỉ trang mô phỏng và danh mục cần bộ vẽ ngay khi mở.
    echo '<script defer src="'.e(asset('js/lab.89r3.min.js')).'"></script>'.PHP_EOL;
    if ($preview) {
        echo '<script defer src="'.e(asset('js/lab/preview.js?v=89r3')).'"></script>'.PHP_EOL;
    }
}

function lab_widget(array $lab, bool $compact = false, bool $preview = false): void
{
    try { $config = lab_config($lab['engine_key'],$lab['config_json']); }
    catch (InvalidArgumentException $e) {
        if (!$preview) { echo '<p class="muted">Mô phỏng đang được cập nhật.</p>'; return; }
        $config = [];
    }
    ?>
    <?php if ($preview || ($compact && $lab['engine_key']==='astar')): ?>
      <link rel="stylesheet" href="<?= e(asset('css/astar.89r3.min.css')) ?>">
    <?php endif; ?>
    <div class="sim" data-lab data-engine="<?= e($lab['engine_key']) ?>"
         data-config="<?= e(json_encode($config,JSON_THROW_ON_ERROR)) ?>" <?= $preview?'data-preview hidden':'' ?>>
      <div class="sim-stage">
        <canvas aria-label="Đồ thị tương tác của thuật toán">Cần trình duyệt hỗ trợ Canvas.</canvas>
        <div class="sim-info" aria-live="polite"></div>
      </div>
      <div class="sim-controls">
        <button type="button" class="btn btn-primary" data-act="play">Chạy</button>
        <?php if (!$compact): ?><button type="button" class="btn btn-secondary" data-act="step">Từng bước</button><?php endif; ?>
        <button type="button" class="btn btn-secondary" data-act="reset">Đặt lại</button>
        <div class="sim-options" <?= $compact?'hidden':'' ?>></div>
      </div>
      <p class="sim-hint muted"></p>
      <noscript>Bật JavaScript để thử mô phỏng.</noscript>
    </div>
    <?php
}
