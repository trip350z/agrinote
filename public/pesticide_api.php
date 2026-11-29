<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/pesticides/search.php';
require_once __DIR__.'/../includes/pesticides/storage.php';
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
enforceDatabaseSessionEpoch();
if(empty($_SESSION['user_id'])){http_response_code(401);echo '{"error":"ログインし直してください。"}';exit;}
session_write_close();
try {
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);header('Allow: GET');throw new InvalidArgumentException('Invalid method');}
    $action=parameter('action');$db=pesticideConnection();
    if($action==='status') $response=pesticideStatus($db);
    else {
        if(!in_array($action,['search','product'],true))throw new InvalidArgumentException('Invalid action');
        $number=$action==='product'?registrationNumber(parameter('id')):null;
        if($action==='product'&&$number===null)throw new InvalidArgumentException('Registration number required');
        $db->beginTransaction();
        $response=$action==='search'?search($db):readRows($db,'product','SELECT %s FROM product WHERE registration_id = ? ORDER BY id',[$number]);
        $db->commit();
    }
    echo json_encode($response,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(InvalidArgumentException $e){if(http_response_code()!==405)http_response_code(400);echo '{"error":"検索条件を確認してください。"}';}
catch(Throwable $e){error_log('Pesticide API: '.get_class($e).' '.$e->getCode());http_response_code(503);echo '{"error":"農薬データを読み込めません。時間をおいて再実行してください。"}';}
