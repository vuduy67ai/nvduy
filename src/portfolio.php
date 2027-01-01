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
