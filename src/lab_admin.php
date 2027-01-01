<?php
declare(strict_types=1);
require_once __DIR__.'/media_admin.php';
require_once __DIR__.'/lab.php';
require_once __DIR__.'/upload.php';

function lab_form_values(array $post): array
{
    $data = [];
    foreach (['title','slug','category','short_summary','content','engine_key','config_json','status','sort_order'] as $name) {
        $data[$name] = is_string($post[$name]??null) ? trim($post[$name]) : '';
    }
    $data['is_featured_home'] = isset($post['is_featured_home']) ? 1 : null;
    return $data;
}

function lab_write(PDO $pdo, int $id, string $action, array $data): void
{
    if ($action === 'save') {
        foreach (['title'=>180,'category'=>100,'short_summary'=>1200,'content'=>200000] as $field=>$max) {
            if ($data[$field] === '' || mb_strlen($data[$field]) > $max) {
                throw new InvalidArgumentException("Thiếu nội dung hoặc vượt giới hạn $max ký tự ở trường $field.");
            }
        }
        if (!in_array($data['status'],['draft','published'],true)) {
            throw new InvalidArgumentException('Trạng thái không hợp lệ.');
        }
        $data['slug'] = slugify($data['slug'] ?: $data['title']);
        $data['config_json'] = json_encode(lab_config($data['engine_key'],$data['config_json']),JSON_THROW_ON_ERROR);
    }
    if (in_array($action,['save','order'],true) && !preg_match('/^\d{1,6}$/D',$data['sort_order'])) {
        throw new InvalidArgumentException('Thứ tự từ 0 đến 999999.');
    }
    $pdo->beginTransaction();
    try {
        // Khóa theo cùng thứ tự để thay đổi vị trí ghim và trạng thái cùng lúc.
        $rows = db_query($pdo,'SELECT id,status FROM ai_labs ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
        if (($id !== 0 || $action !== 'save') && !isset($rows[$id])) {
            throw new InvalidArgumentException('Thuật toán không còn tồn tại.');
        }
        $promote = $action==='feature' || ($action==='save' && $data['status']==='published' && $data['is_featured_home']);
        if ($promote) {
            if ($action==='feature' && $rows[$id]!=='published') {
                throw new InvalidArgumentException('Chỉ được ghim thuật toán công khai.');
            }
            db_query($pdo,'UPDATE ai_labs SET is_featured_home=NULL WHERE is_featured_home=1');
        }
        switch ($action) {
            case 'save':
                if (db_query($pdo,'SELECT id FROM ai_labs WHERE slug=? AND id<>?',[$data['slug'],$id])->fetchColumn()) {
                    throw new InvalidArgumentException('Đường dẫn đã tồn tại. Vui lòng chọn slug khác.');
                }
                $params = [$data['title'],$data['slug'],$data['category'],$data['short_summary'],$data['content'],
                    $data['engine_key'],$data['config_json'],$data['status'],$data['sort_order'],$promote?1:null];
                if ($id) {
                    $params[] = $id;
                    db_query($pdo,'UPDATE ai_labs SET title=?,slug=?,category=?,short_summary=?,theory_markdown=?,
                        engine_key=?,config_json=?,status=?,sort_order=?,is_featured_home=? WHERE id=?',$params);
                } else {
                    db_query($pdo,'INSERT INTO ai_labs (title,slug,category,short_summary,theory_markdown,engine_key,
                        config_json,status,sort_order,is_featured_home) VALUES (?,?,?,?,?,?,?,?,?,?)',$params);
                }
                break;
            case 'feature':
                db_query($pdo,'UPDATE ai_labs SET is_featured_home=1 WHERE id=?',[$id]);
                break;
            case 'toggle':
                db_query($pdo,'UPDATE ai_labs SET status=?,is_featured_home=NULL WHERE id=?',
                    [$rows[$id]==='published'?'draft':'published',$id]);
                break;
            case 'order':
                db_query($pdo,'UPDATE ai_labs SET sort_order=? WHERE id=?',[$data['sort_order'],$id]);
                break;
            case 'delete':
                db_query($pdo,'DELETE FROM ai_labs WHERE id=?',[$id]);
                media_forget($pdo, 'lab:'.$id);
                break;
            default:
                throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
        if (!db_query($pdo,"SELECT id FROM ai_labs WHERE status='published' AND is_featured_home=1")->fetchColumn()) {
            db_query($pdo,"UPDATE ai_labs SET is_featured_home=1 WHERE status='published' ORDER BY sort_order,id LIMIT 1");
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $ex;
    }
}
