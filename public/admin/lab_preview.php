<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/auth.php';
require_once dirname(__DIR__,2).'/src/lab.php';
start_secure_session();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_logged_in() || !verify_csrf((string)($_POST['csrf_token']??''))) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'message'=>'Phiên không hợp lệ. Vui lòng tải lại.']);
    exit;
}
try {
    $engine = (string)($_POST['engine_key']??'');
    $config = lab_config($engine,(string)($_POST['config_json']??''));
    echo json_encode(['ok'=>true,'engine'=>$engine,'config'=>$config]);
} catch (InvalidArgumentException $ex) {
    http_response_code(422);
    echo json_encode(['ok'=>false,'message'=>$ex->getMessage()]);
}
