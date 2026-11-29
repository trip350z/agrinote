<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__.'/../config/db.php';
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
function importReply(int $status,array $data):never{http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
enforceDatabaseSessionEpoch();
if(empty($_SESSION['user_id']))importReply(401,['error'=>'ログインし直してください。']);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){header('Allow: POST');importReply(405,['error'=>'登録ボタンを使用してください。']);}
if(!is_string($_SESSION['pesticide_csrf']??null)||!is_string($_SERVER['HTTP_X_CSRF_TOKEN']??null)||!hash_equals($_SESSION['pesticide_csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']))importReply(403,['error'=>'画面を再読み込みしてください。']);
if((int)($_SERVER['CONTENT_LENGTH']??0)>8192)importReply(413,['error'=>'入力内容が大きすぎます。']);
if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))importReply(415,['error'=>'JSON形式が必要です。']);
try{
    require_once __DIR__.'/../includes/pesticides/search.php';require_once __DIR__.'/../includes/pesticides/storage.php';require_once __DIR__.'/../includes/pesticides/master_import.php';
    $journal=getDB();session_write_close();
    $raw=json_decode(file_get_contents('php://input'),true,8,JSON_THROW_ON_ERROR);if(!is_array($raw))throw new InvalidArgumentException('入力内容を確認してください。');
    $result=pesticideImportMaster($journal,pesticideConnection(),pesticideMasterInput($raw));
    importReply($result['existing']?200:201,['saved'=>$result]);
}catch(InvalidArgumentException|JsonException $e){importReply(400,['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Pesticide master import: '.get_class($e).' '.$e->getCode());importReply(503,['error'=>'マスタに登録できませんでした。入力内容を保持したまま再実行してください。']);}
