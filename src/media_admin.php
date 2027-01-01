<?php
declare(strict_types=1);
require_once __DIR__.'/project_art.php';

const MEDIA_SECTIONS = [
    'project'=>['projects','Dự án','4/3'],
    'series'=>['series','Chuỗi bài','1/1'],
    'post'=>['posts','Bài viết','16/9'],
    'lab'=>['ai_labs','AI Lab','16/10'],
];

function media_ready(PDO $pdo): bool
{
    static $ready;
    return $ready ??= (media_load($pdo, []) !== null);
}

function media_targets(PDO $pdo): array
{
    $targets = [
        'hero'=>['Trang chủ','Minh họa mở đầu','4/5'],
        'process1'=>['Trang chủ','01 · Ý tưởng','1/1'],
        'process2'=>['Trang chủ','02 · Dữ liệu','1/1'],
        'process3'=>['Trang chủ','03 · Phân tích','1/1'],
        'process4'=>['Trang chủ','04 · Bài viết','1/1'],
        'about'=>['Giới thiệu','Ảnh giới thiệu','4/5'],
        'cv'=>['CV','Ảnh hồ sơ','1/1'],
        'favicon'=>['Toàn trang','Biểu tượng trình duyệt','1/1'],
        'share'=>['Toàn trang','Ảnh chia sẻ liên kết','1200/630'],
    ];
    foreach (MEDIA_SECTIONS as $type=>[$table,$label,$ratio]) {
        foreach (db_query($pdo, "SELECT id,title FROM $table ORDER BY id DESC") as $row) {
            $targets[$type.':'.$row['id']] = [$label,$row['title'],$ratio];
        }
    }
    return $targets;
}

function media_register(PDO $pdo, string $stored, string $name): int
{
    $name = trim(basename(str_replace(chr(92), '/', $name)));
    $name = mb_strimwidth(preg_replace('/[[:cntrl:]]/u', '', $name) ?: $stored, 0, 250, '', 'UTF-8');
    db_query($pdo, 'INSERT INTO media_assets (stored_name, original_name) VALUES (?,?)', [$stored,$name]);
    return (int)$pdo->lastInsertId();
}

function media_assign(PDO $pdo, string $key, string $variant, int $id, string $alt, int $x, int $y, string $fit): void
{
    db_query($pdo, 'INSERT INTO media_slots (slot_key,variant,asset_id,alt_text,focal_x,focal_y,fit)
        VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE asset_id=VALUES(asset_id),alt_text=VALUES(alt_text),
        focal_x=VALUES(focal_x),focal_y=VALUES(focal_y),fit=VALUES(fit)', [$key,$variant,$id,$alt,$x,$y,$fit]);
}

function media_forget(PDO $pdo, string $key): void
{
    if (media_ready($pdo)) db_query($pdo, 'DELETE FROM media_slots WHERE slot_key=?', [$key]);
}

// Chạy trong cùng giao dịch với biểu mẫu sửa dự án.
function media_project_change(PDO $pdo, int $id, string $file, string $original): void
{
    if (!media_ready($pdo)) return;
    $key = 'project:'.$id;
    if ($file === '') {
        db_query($pdo, "DELETE FROM media_slots WHERE slot_key=? AND variant='base'",[$key]);
    } else {
        media_assign($pdo, $key, 'base', media_register($pdo,$file,$original), '', 50, 50, 'contain');
    }
}

function media_choose_art(PDO $pdo, int $id, string $choice): void
{
    db_query($pdo, 'INSERT INTO profile (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)',
        ['project_art_84_'.$id,$choice]);
}

function media_save(PDO $pdo, string $key, string $variant, bool $detach): string
{
    $stored = null;
    $upload = null;
    $id = (int)($_POST['asset_id'] ?? 0);
    $alt = trim((string)($_POST['alt_text'] ?? ''));
    $fit = ($_POST['fit'] ?? '') === 'contain' ? 'contain' : 'cover';
    $x = max(0,min(100,(int)($_POST['focal_x'] ?? 50)));
    $y = max(0,min(100,(int)($_POST['focal_y'] ?? 50)));
    if (mb_strlen($alt) > 255) throw new InvalidArgumentException('Mô tả ảnh tối đa 255 ký tự.');
    $pdo->beginTransaction();
    try {
        if (str_contains($key, ':')) {
            [$type,$targetId] = explode(':',$key,2);
            $table = MEDIA_SECTIONS[$type][0];
            if (!db_query($pdo, "SELECT id FROM $table WHERE id=? FOR UPDATE",[$targetId])->fetch()) {
                throw new InvalidArgumentException('Nội dung này đã bị xóa. Hãy chọn vị trí khác.');
            }
        }
        if ($detach) {
            db_query($pdo,'DELETE FROM media_slots WHERE slot_key=? AND variant=?',[$key,$variant]);
        } else {
            $input = $_FILES['image'] ?? [];
            if (($input['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (!is_string($input['name'] ?? null)) throw new InvalidArgumentException('Hãy chọn một tệp ảnh.');
                $result = handle_cover_image_upload($input);
                if (!$result['ok']) throw new InvalidArgumentException($result['message']);
                $stored = $upload = $result['filename'];
                $id = media_register($pdo,$stored,$input['name']);
            } else {
                $stored = db_query($pdo,'SELECT stored_name FROM media_assets WHERE id=? FOR UPDATE',[$id])->fetchColumn();
                if (!$stored || !media_path($stored)) throw new InvalidArgumentException('Hãy tải ảnh lên hoặc chọn một ảnh có sẵn trong thư viện.');
            }
            media_assign($pdo,$key,$variant,$id,$alt,$x,$y,$fit);
        }
        if (str_starts_with($key, 'project:') && $variant === 'base') {
            db_query($pdo,'UPDATE projects SET cover_image=? WHERE id=?',[$stored,$targetId]);
            // Chọn tệp gốc trong thư viện phải trả về đúng ảnh vừa xem trước.
            if ($stored && !$upload && ($_POST['picked_file'] ?? '') === '1' && (int)$targetId <= 3) {
                $title = db_query($pdo,'SELECT title FROM projects WHERE id=?',[$targetId])->fetchColumn();
                if ($title && project_illustration((int)$targetId,$title,$stored)) {
                    media_choose_art($pdo,(int)$targetId,'original');
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($upload) delete_cover_image($upload);
        throw $ex;
    }
    return $detach ? 'Đã gỡ ảnh khỏi vị trí này. Tệp vẫn còn trong thư viện.' : 'Đã lưu ảnh và cách hiển thị.';
}

function media_delete_unused(PDO $pdo, int $id): string
{
    $pdo->beginTransaction();
    try {
        $file = db_query($pdo,'SELECT stored_name FROM media_assets WHERE id=? FOR UPDATE',[$id])->fetchColumn();
        if (!$file) throw new InvalidArgumentException('Không tìm thấy ảnh này.');
        if (db_query($pdo,'SELECT 1 FROM media_slots WHERE asset_id=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()
            || db_query($pdo,'SELECT 1 FROM projects WHERE cover_image=? LIMIT 1',[$file])->fetchColumn()
            || db_query($pdo,'SELECT 1 FROM files WHERE stored_name=? LIMIT 1',[$file])->fetchColumn()
            || db_query($pdo,'SELECT 1 FROM posts WHERE LOCATE(?,content)>0 LIMIT 1',[$file])->fetchColumn()
            || db_query($pdo,'SELECT 1 FROM ai_labs WHERE LOCATE(?,theory_markdown)>0 LIMIT 1',[$file])->fetchColumn()) {
            throw new InvalidArgumentException('Ảnh còn được sử dụng. Hãy gỡ các liên kết trước khi xóa tệp.');
        }
        $path = media_path($file);
        if ($path && !is_writable(dirname($path))) throw new InvalidArgumentException('Thư mục uploads chưa có quyền ghi.');
        db_query($pdo,'DELETE FROM media_assets WHERE id=?',[$id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    if ($path && !@unlink($path)) return 'Đã gỡ khỏi thư viện. Cần xóa thủ công tệp public/uploads/'.$file;
    return 'Đã xóa ảnh khỏi thư viện.';
}
