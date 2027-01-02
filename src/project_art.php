<?php
declare(strict_types=1);
require_once __DIR__.'/media.php';

// Dùng chung một lần tra ảnh cho lưới, trang chủ và ảnh chia sẻ.
function project_previews(array $projects, array $slots): array
{
    $covers = [];
    $share = '';
    foreach ($projects as $pr) {
        $id = (int)$pr['id'];
        $key = 'project:'.$id;
        $pair = media_pair($slots, $key, (string)($pr['cover_image'] ?? ''));
        if ($pair && $share === '') {
            $share = full_url('uploads/'.rawurlencode(($pair['both'] ?? $pair['light'])['stored_name']));
        }
        $covers[$id] = $pair;
    }
    return [$covers, $share];
}

function project_thumbnail(array $pr): string
{
    return url('uploads/'.rawurlencode(basename((string)$pr['cover_image'])));
}
