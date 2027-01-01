<?php
declare(strict_types=1);
require_once __DIR__.'/upload.php';

// Một truy vấn theo danh sách vị trí của trang, không truy vấn trong vòng lặp thẻ.
function media_load(PDO $pdo, array $keys): ?array
{
    $keys = array_unique(array_merge(['share', 'favicon'], $keys));
    $marks = implode(',', array_fill(0, count($keys), '?'));
    try {
        $rows = db_query($pdo, "SELECT s.*, a.stored_name, a.original_name
            FROM media_slots s JOIN media_assets a ON s.asset_id=a.id
            WHERE s.slot_key IN ($marks)", array_values($keys));
    } catch (PDOException $ex) {
        if ($ex->getCode() === '42S02') return null; // Đang chờ nhập SQL 8.2.
        throw $ex;
    }
    $out = [];
    foreach ($rows as $row) $out[$row['slot_key']][$row['variant']] = $row;
    return $out;
}

function media_path(string $name): ?string
{
    if (!preg_match('/^[a-z0-9_-]+[.](png|jpe?g|webp)$/iD', $name)) return null;
    if (is_link(uploads_dir_path().'/'.$name)) return null;
    return resolve_uploaded_file_path($name);
}

function media_asset(array $row): ?array
{
    $name = (string)($row['stored_name'] ?? '');
    $path = media_path($name);
    if (!$path) return null;
    return $row + ['src'=>url('uploads/'.rawurlencode($name)), 'path'=>$path, 'original_name'=>$name];
}

function media_default_hero(): array
{
    return ['src'=>asset('art/nvduy.webp?v=8.8.0'), 'small'=>asset('art/nvduy-560.webp?v=8.8.0'), 'medium'=>asset('art/nvduy-800.webp?v=8.8.1'), 'pixels'=>1122, 'original_name'=>'nvduy.webp',
        'path'=>dirname(__DIR__).'/public/assets/art/nvduy.webp',
        'alt_text'=>'Minh họa sinh viên đeo tai nghe đang học trên laptop'];
}

// Nếu chỉ có một ảnh khả dụng, dùng chung ở cả hai chế độ.
function media_pair(array $slots, string $key, string $legacy = ''): array
{
    $base = media_asset($slots[$key]['base'] ?? []);
    $dark = media_asset($slots[$key]['dark'] ?? []);
    if (!$base && $legacy !== '') $base = media_asset(['stored_name'=>$legacy,'fit'=>'contain']);
    if ($base && $dark) return ['light'=>$base, 'dark'=>$dark];
    if ($base || $dark) return ['both'=>$base ?? $dark];
    if (preg_match('/^process([1-4])$/D', $key, $matches)) {
        $file = 'art/process/step'.$matches[1].'.webp';
        return ['both'=>['src'=>asset($file), 'original_name'=>basename($file),
            'path'=>dirname(__DIR__).'/public/assets/'.$file]];
    }
    return $key === 'hero' ? ['both'=>media_default_hero()] : [];
}

function media_primary(array $slots, string $key): ?array
{
    $pair = media_pair($slots, $key);
    return $pair['both'] ?? $pair['light'] ?? null;
}

function media_hero_label(array $pair, bool $size = false): string
{
    $html = '';
    foreach ($pair as $theme=>$item) {
        $info = $size ? @getimagesize($item['path']) : false;
        $text = $size ? ($info ? $info[0].' × '.$info[1] : '—')
            : mb_strimwidth($item['original_name'],0,34,'…','UTF-8');
        $html .= '<span class="m82-'.e($theme).'">'.e($text).'</span>';
    }
    return $html;
}

function media_html(array $pair, string $class, string $alt = ''): string
{
    $html = '';
    foreach ($pair as $theme=>$item) {
        $x = min(100,max(0,(int)($item['focal_x'] ?? 50)));
        $y = min(100,max(0,(int)($item['focal_y'] ?? 50)));
        $fit = ($item['fit'] ?? '') === 'contain' ? 'contain' : 'cover';
        $desc = trim((string)($item['alt_text'] ?? ''));
        $load = $class === 'hero82' ? 'fetchpriority="high"'.($theme === 'both' ? '' : ' loading="lazy"') : 'loading="lazy" decoding="async"';
        $responsive = '';
        if (isset($item['small'], $item['pixels'])) {
            $sizes = match ($class) {
                'hero82' => '(max-width:740px) 87vw, (max-width:1440px) 460px, 32vw',
                'folio-photo' => '(max-width:740px) 90vw, 30vw',
                'cover84' => '(max-width:740px) 90vw, (min-width:1800px) 30vw, 45vw',
                default => '(max-width:740px) 85vw, 30vw',
            };
            $medium = isset($item['medium']) ? e($item['medium']).' 800w, ' : '';
            $responsive = 'srcset="'.e($item['small']).' 560w, '.$medium.e($item['src']).' '.(int)$item['pixels'].'w" sizes="'.$sizes.'" ';
        }
        $html .= '<img class="media82 '.e($class).' m82-'.e($theme).'" src="'.e($item['src']).'" alt="'.e($desc !== '' ? $desc : $alt).'" '
            .$responsive.$load.' style="--mx:'.$x.'%;--my:'.$y.'%;--mfit:'.$fit.'">';
    }
    return $html;
}
