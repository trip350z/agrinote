<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__.'/../config/db.php';require_once __DIR__.'/../includes/work_schedules.php';require_once __DIR__.'/../includes/work_schedule_sync.php';
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
function scheduleReply(int $status,array $data):never{http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
enforceDatabaseSessionEpoch();
if(empty($_SESSION['user_id']))scheduleReply(401,['error'=>'ログインし直してください。']);
$user=(int)$_SESSION['user_id'];$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');scheduleReply(405,['error'=>'利用できない操作です。']);}
$token=$_SERVER['HTTP_X_CSRF_TOKEN']??null;
if($method==='POST'&&(!is_string($_SESSION['schedule_csrf']??null)||!is_string($token)||!hash_equals($_SESSION['schedule_csrf'],$token)))scheduleReply(403,['error'=>'画面を再読み込みしてください。']);
$db=getDB();session_write_close();
try{
    if($method==='GET'){
        if(($_GET['action']??'')==='options'){
            $plans=$db->query('SELECT PLAN_ID,PLAN_TITLE,REVISION,BASE_DATE FROM VP_PLANS ORDER BY UPDATED_AT DESC')->fetchAll(PDO::FETCH_ASSOC);
            $crops=$db->query('SELECT PLAN_ID,PLAN_NAME,YEA,STATUS FROM CROP_PLAN ORDER BY YEA DESC,PLAN_ID DESC')->fetchAll(PDO::FETCH_ASSOC);
            scheduleReply(200,['plans'=>array_map(static fn($r)=>array_change_key_case($r,CASE_LOWER),$plans),'crops'=>array_map(static fn($r)=>array_change_key_case($r,CASE_LOWER),$crops),'fields'=>$db->query('SELECT FIELD_ID,FIELD_NAME FROM FIELD ORDER BY FIELD_ID')->fetchAll(PDO::FETCH_NUM),'items'=>$db->query('SELECT ITEM_ID,ITEM_NAME FROM ITEM ORDER BY ITEM_ID')->fetchAll(PDO::FETCH_NUM),'varieties'=>$db->query('SELECT ITEM_ID,VARIETY_ID,VARIETY_NAME FROM VARIETY ORDER BY ITEM_ID,VARIETY_ID')->fetchAll(PDO::FETCH_NUM)]);
        }
        $from=$_GET['from']??null;$to=$_GET['to']??null;
        if(!scheduleDate($from)||!scheduleDate($to)||$from>$to||(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>62)throw new InvalidArgumentException('表示期間を確認してください。');
        $crop=$_GET['crop']??'';$crop=$crop===''?null:filter_var($crop,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($crop===false)throw new InvalidArgumentException('作付けを選択してください。');
        $status=$_GET['status']??'active';if(!in_array($status,['active','all','planned','done','cancelled'],true))throw new InvalidArgumentException('状態を選択してください。');
        scheduleReply(200,['events'=>scheduleList($db,$from,$to,$crop,$status)]);
    }
    if((int)($_SERVER['CONTENT_LENGTH']??0)>16384)scheduleReply(413,['error'=>'入力内容が大きすぎます。']);
    if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))scheduleReply(415,['error'=>'JSON形式が必要です。']);
    $input=json_decode(file_get_contents('php://input'),true,16,JSON_THROW_ON_ERROR);if(!is_array($input))throw new InvalidArgumentException('入力内容を確認してください。');
    if(($input['action']??'')==='import'){
        if(!is_string($input['source']??null)||!is_int($input['crop']??null)||!is_int($input['revision']??null))throw new InvalidArgumentException('スケジュールと作付けを選択してください。');
        $new=$input['newCrop']??null;if($new!==null&&!is_array($new))throw new InvalidArgumentException('新規作付けの内容を確認してください。');$saved=scheduleImport($db,$input['source'],$input['crop'],$input['revision'],$user,$new,$input['requestId']??null);scheduleReply($saved['existing']?200:201,['saved'=>$saved]);
    }
    if(in_array($input['action']??'', ['preview_dates','apply_dates'],true)){
        if(!is_string($input['source']??null)||!is_int($input['crop']??null)||!is_int($input['revision']??null))throw new InvalidArgumentException('スケジュールと作付けを選択してください。');
        if($input['action']==='preview_dates')scheduleReply(200,['preview'=>scheduleSyncPreview($db,$input['source'],$input['crop'],$input['revision'])]);
        scheduleReply(200,['saved'=>scheduleSyncApply($db,$input,$user)]);
    }
    if(($input['action']??'')==='update'){
        $data=scheduleEditInput($input);$db->beginTransaction();
        $q=$db->prepare('UPDATE WORK_SCHEDULE SET TITLE=?,START_DATE=?,END_DATE=?,TASK_STATUS=?,NOTE=?,REVISION=REVISION+1,UPDATED_BY=?,UPDATED_AT=? WHERE EVENT_ID=? AND REVISION=? RETURNING REVISION');
        $q->execute([$data['title'],$data['start'],$data['end'],$data['status'],$data['note'],$user,gmdate('Y-m-d H:i:s'),$data['id'],$data['revision']]);$revision=$q->fetchColumn();$q->closeCursor();
        if(!$revision){$db->rollBack();scheduleReply(409,['error'=>'ほかの画面で更新されています。一度閉じて予定を読み込み直してください。']);}
        $db->commit();scheduleReply(200,['revision'=>(int)$revision]);
    }
    throw new InvalidArgumentException('操作を確認してください。');
}catch(InvalidArgumentException|JsonException $e){if($db->inTransaction())$db->rollBack();scheduleReply(400,['error'=>$e->getMessage()]);}
catch(DomainException $e){if($db->inTransaction())$db->rollBack();scheduleReply(409,['error'=>$e->getMessage()]);}
catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('Work schedule: '.get_class($e).' '.$e->getCode());scheduleReply($e instanceof PDOException&&in_array((string)$e->getCode(),['23000','40001'],true)?409:503,['error'=>'予定を読み込み・保存できませんでした。時間をおいて再実行してください。']);}
