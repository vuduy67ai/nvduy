<?php
declare(strict_types=1);
require_once __DIR__.'/media.php';

// Ánh xạ chỉ dành cho ba bìa của bản 26/12. Không ghi đè tệp trong uploads.
function project_illustration(int $id, string $title, string $stored): ?array
{
    $art = [
        1 => ['Trợ lý ôn tập từ ghi chú','proj_20261223_231951_afe2cc18d54b.webp',
            'c19abb0ce0483544734dd21df7d4716818779f55d9d47ce31a80f586f77c6912',
            'study','Thẻ ôn tập K-Means với sơ đồ ba cụm dữ liệu'],
        2 => ['Dòng thời gian trí tuệ nhân tạo','proj_20261223_232027_1eaca053cf87.webp',
            '5febe6813bdadf4c2ceaf282bac40935b75560890db7ec9dcc01829df3263d56',
            'history','Máy tính vẽ bằng điểm ảnh, mốc 1950 và phép thử Turing'],
        3 => ['Bản tin AI theo chủ đề','proj_20261223_232036_b0f8a63b2dcf.webp',
            '2d28f2f0c8ba3d41acccd4cec73cd7bb545822b4f0cd4a6cead28ed23bf85453',
            'news','Trang nhất Bản tin AI với đồ họa sóng màu xanh ngọc'],
    ][$id] ?? null;
    if (!$art || $title !== $art[0] || $stored !== $art[1]) return null;
    $source = media_path($stored);
    $file = 'art/projects/'.$art[3].'.webp';
    $path = dirname(__DIR__).'/public/assets/'.$file;
    if (!$source || !is_readable($path) || !is_readable($source) || hash_file('sha256',$source) !== $art[2]) return null;
    return ['path'=>$path, 'src'=>asset($file.'?v=8.8.0'), 'small'=>asset('art/projects/'.$art[3].'-560.webp?v=8.8.0'), 'medium'=>asset('art/projects/'.$art[3].'-800.webp?v=8.8.1'), 'pixels'=>1200, 'original_name'=>basename($file), 'alt_text'=>$art[4]];
}

function project_use_art(array $profile, int $id): bool
{
    return profile_val($profile, 'project_art_84_'.$id) !== 'original';
}

// Dùng chung một lần tra ảnh cho lưới, trang chủ và ảnh chia sẻ.
function project_previews(array $projects, array $slots, array $profile): array
{
    $covers = [];
    $share = '';
    foreach ($projects as $pr) {
        $id = (int)$pr['id'];
        $key = 'project:'.$id;
        $pair = media_pair($slots, $key, (string)($pr['cover_image'] ?? ''));
        if ($pair) {
            $theme = isset($pair['both']) ? 'both' : 'light';
            $base = $pair[$theme];
            if (($base['variant'] ?? 'base') === 'base' && project_use_art($profile,$id)) {
                $art = project_illustration($id, $pr['title'], $base['stored_name']);
                if ($art) {
                    if (trim((string)($base['alt_text'] ?? '')) !== '') unset($art['alt_text']);
                    $pair[$theme] = $art + $base;
                }
            }
            if ($share === '') {
                $item = $pair[$theme];
                $share = full_url($item['src'] === $base['src']
                    ? 'uploads/'.rawurlencode($item['stored_name']) : 'assets/art/projects/'.$item['original_name']);
            }
        }
        $covers[$id] = $pair;
    }
    return [$covers, $share];
}

function project_thumbnail(array $pr, array $profile): string
{
    $id = (int)$pr['id'];
    $stored = (string)$pr['cover_image'];
    if (project_use_art($profile,$id)) {
        $art = project_illustration($id, $pr['title'], $stored);
        if ($art) return $art['src'];
    }
    return url('uploads/'.rawurlencode(basename($stored)));
}
