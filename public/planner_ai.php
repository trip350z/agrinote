<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/planner/storage.php';
require_once __DIR__ . '/../includes/planner/templates.php';
require_once __DIR__ . '/../includes/planner/ai.php';
require_once __DIR__ . '/../includes/planner/create_template.php';
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
enforceDatabaseSessionEpoch();
if (empty($_SESSION['user_id'])) apiReply(401,['error'=>'日報アプリにログインし直してください。']);
$admin=($_SESSION['role'] ?? '')==='ADMIN';$user='user:'.(string)$_SESSION['user_id'];
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');apiReply(405,['error'=>'利用できない操作です。']);}
try {
    if ($method==='GET') {
        $config=plannerAiConfig();
        apiReply(200,['configured'=>$config['api_key']!=='','model'=>$config['model'],'admin'=>$admin,'dailyLimit'=>$config['daily_limit'],'provider'=>$config['provider'],'webSearch'=>$config['web_search'],'searchProvider'=>$config['search_provider'],'tavilyConfigured'=>$config['tavily_api_key']!=='','providers'=>array_map(static fn($item)=>['configured'=>$item['api_key']!=='','model'=>$item['model'],'webSearch'=>(bool)$item['web_search'],'searchProvider'=>$item['search_provider']],$config['providers'])]);
    }
    if (!is_string($_SESSION['planner_csrf'] ?? null)||!is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)
        ||!hash_equals($_SESSION['planner_csrf'],$_SERVER['HTTP_X_CSRF_TOKEN'])) apiReply(403,['error'=>'画面を再読み込みしてください。']);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>262144) apiReply(413,['error'=>'送信内容が大きすぎます。']);
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''),'application/json')) apiReply(415,['error'=>'JSON形式が必要です。']);
    session_write_close();
    $input=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new InvalidArgumentException('入力内容を確認してください。');
    switch ($input['action'] ?? '') {
        case 'settings':
            if (!$admin) apiReply(403,['error'=>'AI設定は管理者のみ変更できます。']);
            plannerAiSettings($input);apiReply(200,['saved'=>true]);
        case 'generate':
            $conditions=plannerAiInput($input);$config=plannerAiConfig();
            if ($config['api_key']==='') apiReply(503,['error'=>'管理者が「AI設定」で選択したAIのAPIキーを登録してください。']);
            if($config['search_provider']==='tavily'&&$config['tavily_api_key']==='')apiReply(503,['error'=>'AI設定でTavily APIキーを登録してください。']);
            plannerAiReserve($config,$user);set_time_limit(210);
            apiReply(200,['draft'=>plannerAiGenerate($conditions,$config),'model'=>$config['model']]);
        case 'register':
            $pdo=storageConnection(false);$saved=plannerCreateTemplate($pdo,$input,$user);
            apiReply(201,['saved'=>$saved,'crops'=>plannerCurrentCrops($pdo)['crops']]);
        default: apiReply(400,['error'=>'操作を確認してください。']);
    }
} catch (InvalidArgumentException|JsonException $e) {
    apiReply(400,['error'=>'入力または生成内容を確認してください。'.$e->getMessage()]);
} catch (PDOException $e) {
    error_log('Planner AI DB error: '.$e->getCode());
    apiReply(409,['error'=>'DB登録を完了できませんでした。同時更新の可能性があります。内容を保持したまま再実行してください。']);
} catch (RuntimeException $e) {
    apiReply(503,['error'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Planner AI error: '.get_class($e));apiReply(503,['error'=>'AI機能を利用できません。サーバー設定を確認してください。']);
}
