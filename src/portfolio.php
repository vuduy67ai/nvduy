<?php
declare(strict_types=1);

const PROJECT_DEMOS = [
    'cards' => 'Thẻ ôn tập',
    'history' => 'Dòng thời gian AI',
    'digest' => 'Bản tin AI',
];

function portfolio_project(array $row): array
{
    $categories = json_list($row['categories_json'] ?? null);
    $key = (string)($row['demo_key'] ?? '');
    $row['demo'] = isset(PROJECT_DEMOS[$key]) ? $key : '';
    $row['sample'] = $row['demo'] !== '' || in_array('Mô phỏng', $categories, true);
    $row['topics'] = array_values(array_diff($categories, ['Mô phỏng']));
    return $row;
}

// Link mã nguồn nằm trong bảng profile nên không phải thêm cột vào bảng projects.
function project_source_key(int $id): string
{
    return 'project_source_'.$id;
}

// Nhãn => địa chỉ của các nút dưới mỗi dự án.
function project_links(array $project, array $profile): array
{
    $links = [];
    $main = trim((string)($project['link'] ?? ''));
    $source = trim(profile_val($profile, project_source_key((int)$project['id'])));
    $github = rtrim(trim(profile_val($profile, 'github_url')), '/');
    if ($main !== '' && rtrim($main, '/') !== $github && safe_href($main) !== '#') {
        $isCode = preg_match('~^https?://(www\.)?github\.com/~i', $main) === 1;
        $links[$isCode ? 'Xem mã nguồn' : 'Mở website'] = $main;
    }
    if ($source !== '' && $source !== $main && safe_href($source) !== '#') {
        $links['Xem mã nguồn'] = $source;
    }
    return $links;
}

function portfolio_tags(array $project): void
{
    $tags = json_list($project['tags_json'] ?? null);
    if (!$tags) return;
    ?>
    <ul class="tool-list" aria-label="Công nghệ và phương pháp">
      <?php foreach ($tags as $tag): ?>
        <li><?= e((string)$tag) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php
}
