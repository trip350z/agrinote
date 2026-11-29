<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__.'/../config/db.php';
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
enforceDatabaseSessionEpoch();
function updateReply(int $status,array $data): never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
if(empty($_SESSION['user_id']))updateReply(401,['error'=>'ログインし直してください。']);
if(($_SESSION['role']??'')!=='ADMIN')updateReply(403,['error'=>'農薬データの更新は管理者のみ実行できます。']);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){header('Allow: POST');updateReply(405,['error'=>'更新ボタンを使用してください。']);}
if(!is_string($_SESSION['pesticide_csrf']??null)||!is_string($_SERVER['HTTP_X_CSRF_TOKEN']??null)||!hash_equals($_SESSION['pesticide_csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']))updateReply(403,['error'=>'画面を再読み込みしてください。']);
session_write_close();ignore_user_abort(true);set_time_limit(600);
try{require_once __DIR__.'/../includes/pesticides/update.php';updateReply(200,pesticideRunUpdate());}
catch(Throwable $e){error_log('Pesticide update failed: '.get_class($e).' '.$e->getMessage());updateReply(503,['error'=>$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'更新に失敗しました。既存データで検索を継続できます。管理者はサーバーログを確認してください。']);}
