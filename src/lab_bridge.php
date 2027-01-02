<?php
declare(strict_types=1);

const NVDUY_LAB_ORIGIN = 'https://vuduy67ai.github.io/nvduy-lab';

function lab_external(string $engine, string $context = 'card'): void
{
    $path = ['kmeans'=>'/ml/k-means', 'astar'=>'/graph/a-star'][$engine] ?? '/thu-vien';
    $label = $context === 'detail' ? 'Mở '.(['kmeans'=>'K-Means','astar'=>'A*'][$engine] ?? 'thư viện').' trên NVDUY LAB' : 'Thử trên NVDUY LAB';
    $class = $context === 'home' ? 'home-more lab-open' : 'lab-out';
    ?>
    <a class="<?= $class ?>" data-lab-out="<?= e($engine) ?>" href="<?= e(NVDUY_LAB_ORIGIN.$path) ?>"
       target="_blank" rel="noopener noreferrer external"><?php if ($context==='home'): ?><?= e($label) ?><?php else: ?><span data-out-label><?= e($label) ?></span><?php endif; ?> <span aria-hidden="true">↗</span></a>
    <?php
}

// Bản có sẵn giúp triển khai bằng cách chép tệp. Bản do chủ trang lưu, kể cả bản nháp,
// được ưu tiên. Không ghi vào CSDL khi khách truy cập.
function lab_needs_astar(PDO $pdo): bool
{
    return !db_query($pdo,"SELECT 1 FROM ai_labs WHERE engine_key='astar' OR slug='a-star' LIMIT 1")->fetchColumn();
}
function lab_default_astar(): array
{
    return [
        'id'=>0, 'title'=>'Tìm đường với A*', 'slug'=>'a-star', 'category'=>'Tìm đường',
        'engine_key'=>'astar', 'status'=>'published', 'sort_order'=>20, 'is_featured_home'=>null,
        'short_summary'=>'Vẽ tường, đặt điểm đầu và đích rồi xem A* chọn từng ô để tìm đường ngắn nhất.',
        'config_json'=>'{"speed":120,"interactive":true}',
        'theory_markdown'=><<<'MD'
## A* chọn ô nào?

Hãy thử đặt một bức tường chắn lối đi thẳng. A* giữ lại những ô có thể đi tiếp và ưu tiên ô có tổng chi phí ước tính nhỏ nhất.

$$f(n) = g(n) + h(n)$$

- **g** là số bước ít nhất đã biết từ điểm đầu đến ô đang xét.
- **h** là số bước ước tính còn lại đến đích.
- **f** là tổng của hai giá trị đó.

Nếu nhiều ô có cùng điểm f, mô phỏng ưu tiên ô có h nhỏ hơn. Nếu vẫn bằng nhau, ô được đưa vào danh sách trước sẽ được chọn trước.

## Ước lượng khoảng cách

Trên bản đồ này, mỗi bước đi ngang hoặc dọc tốn một đơn vị. Không được đi chéo. Khoảng cách Manhattan cộng độ lệch theo cột và theo hàng.

$$h(n) = |x_n-x_d| + |y_n-y_d|$$

Ví dụ, nếu còn cách đích 4 cột và 3 hàng thì h bằng 7. Nếu có tường chắn, bạn có thể cần đi đường vòng. Dù chọn lối nào, bạn vẫn cần ít nhất 7 bước.

## Khi nào có lời giải?

Khi A* lấy ô đích ra khỏi danh sách chờ, thuật toán lần ngược các ô trước đó để dựng đường đi. Với cách di chuyển và ước lượng trên, đây là một đường đi ngắn nhất. Nếu hết ô chờ mà vẫn chưa đến đích thì không có đường đi.

## Thử thay đổi bản đồ

Vây kín đích bằng tường rồi nhấn **Chạy**. Sau đó mở một lối nhỏ và chạy lại. So sánh số ô đã xét với số bước trên đường đi. Hai con số này đo hai việc khác nhau.
MD
    ];
}
function validate_astar(array $config): array
{
    $default = ['speed'=>120,'interactive'=>true];
    if (array_diff_key($config,$default)) {
        throw new InvalidArgumentException('A* chỉ nhận speed và interactive.');
    }
    $config += $default;
    if (!is_int($config['speed']) || $config['speed'] < 30 || $config['speed'] > 1000) {
        throw new InvalidArgumentException('Tốc độ A* phải là số nguyên từ 30 đến 1000 ms.');
    }
    if (!is_bool($config['interactive'])) {
        throw new InvalidArgumentException('interactive phải là true hoặc false.');
    }
    return $config;
}

