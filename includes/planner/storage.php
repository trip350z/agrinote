<?php
declare(strict_types=1);
require_once __DIR__ . '/catalog.php';

function apiReply(int $status, array $data): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); exit;
}
function validDate(mixed $date, string $minimum='2000-01-01', string $maximum='2100-12-31'): bool {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || $date < $minimum || $date > $maximum) { return false; }
    [$y,$m,$d] = array_map('intval', explode('-', $date)); return checkdate($m,$d,$y);
}
function validatePlan(mixed $plan, array $catalog): array {
    if (!is_array($plan) || !in_array($plan['schemaVersion'] ?? null,[1,2],true)) { throw new InvalidArgumentException('予定の形式が正しくありません。'); }
    $crop = $plan['cropKey'] ?? null; $profile = $plan['profileKey'] ?? null; $date = $plan['baseDate'] ?? null;
    if (!is_string($crop) || !is_string($profile) || !isset($catalog[$crop][$profile]) || !validDate($date,'2000-01-01','2095-12-31')) {
        throw new InvalidArgumentException('品目・作型・基準日を確認してください。');
    }
    $template = ($plan['schemaVersion']===2) ? validateTemplate($plan['template'] ?? null) : null;
    $dates = $plan['dates'] ?? null; $expected = $template ? array_column($template['tasks'],'id') : $catalog[$crop][$profile];
    if (!is_array($dates) || !array_is_list($dates) || count($dates) !== count($expected)) { throw new InvalidArgumentException('作業数が現在の作型と一致しません。'); }
    $byId = [];
    foreach ($dates as $task) {
        $id = is_array($task) ? ($task['id'] ?? null) : null;
        if (!is_string($id) || !in_array($id,$expected,true) || isset($byId[$id]) || !validDate($task['start'] ?? null)
            || !validDate($task['end'] ?? null) || $task['start'] > $task['end']) { throw new InvalidArgumentException('作業の日付・IDを確認してください。'); }
        $byId[$id] = ['id'=>$id,'start'=>$task['start'],'end'=>$task['end']];
    }
    $result=['schemaVersion'=>$plan['schemaVersion'],'cropKey'=>$crop,'profileKey'=>$profile,'baseDate'=>$date,'dates'=>array_map(fn($id)=>$byId[$id],$expected)];
    if($template!==null){$result['template']=$template;}return $result;
}
function planRow(array $row, bool $includeData=false): array {
    $result = ['id'=>trim($row['plan_id']),'title'=>$row['plan_title'],'cropKey'=>$row['crop_key'],
        'profileKey'=>$row['profile_key'],'baseDate'=>$row['base_date'],'revision'=>(int)$row['revision'],
        'createdBy'=>$row['creator_name'],'updatedBy'=>$row['editor_name'],
        'updatedAt'=>str_replace(' ','T',$row['updated_at']).'Z'];
    if ($includeData) {
        $blob = $row['json_data']; if (is_resource($blob)) { $blob = stream_get_contents($blob); }
        $result['plan'] = json_decode($blob,true,32,JSON_THROW_ON_ERROR);
    }
    return $result;
}
function storageConnection(bool $dev): PDO {
    require_once __DIR__ . '/../../config/db.php';
    $pdo = getDB();
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_CASE, PDO::CASE_LOWER);
    return $pdo;
}

function handlePlans(string $user, string $method, bool $csrf, bool $dev): never {
    if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); apiReply(405,['error'=>'利用できない操作です。']); }
    if ($method === 'POST' && !$csrf) { apiReply(403,['error'=>'画面を再読み込みしてログインし直してください。保存前にCSVで退避できます。']); }
    $pdo = null;
    try {
        $pdo = storageConnection($dev);
        if ($method === 'GET') {
            if (isset($_GET['id'])) {
                if (!is_string($_GET['id']) || !preg_match('/^[a-f0-9]{32}$/D',$_GET['id'])) { apiReply(400,['error'=>'予定IDが正しくありません。']); }
                $q=$pdo->prepare('SELECT * FROM VP_PLANS WHERE PLAN_ID = ?');$q->execute([$_GET['id']]);$row=$q->fetch();
                if (!$row) { apiReply(404,['error'=>'予定が見つかりません。']); }
                apiReply(200,['saved'=>planRow($row,true)]);
            }
            $offset=filter_var($_GET['offset'] ?? '0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
            if ($offset === false) { apiReply(400,['error'=>'一覧の位置が正しくありません。']); }
            // Numeric offset is validated above; all user data uses prepared parameters.
            $rows=$pdo->query('SELECT FIRST 51 SKIP '.$offset.' PLAN_ID, PLAN_TITLE, CROP_KEY, PROFILE_KEY, BASE_DATE, REVISION, CREATOR_NAME, EDITOR_NAME, UPDATED_AT FROM VP_PLANS ORDER BY UPDATED_AT DESC, PLAN_ID DESC')->fetchAll();
            apiReply(200,['plans'=>array_map('planRow',array_slice($rows,0,50)),'hasMore'=>count($rows)>50,'offset'=>$offset]);
        }
        if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''),'application/json')) { apiReply(415,['error'=>'JSON形式で送信してください。']); }
        $input=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
        $id=$input['id'] ?? null; $revision=$input['revision'] ?? null; $title=$input['title'] ?? null;
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id) || !is_int($revision) || $revision<0 || $revision>2147483646
            || !is_string($title) || trim($title)==='' || preg_match_all('/./us',$title)>120 || preg_match('/[\x00-\x1f\x7f]/u',$title)) {
            throw new InvalidArgumentException('予定名（120文字以内）と保存情報を確認してください。');
        }
        $title=trim($title);
        $catalog=plannerCatalog($pdo);
        $plan=validatePlan($input['plan'] ?? null,$catalog);
        $json=json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT * FROM VP_PLANS WHERE PLAN_ID = ?');$q->execute([$id]);$old=$q->fetch();$q->closeCursor();
        if ($revision===0 && $old) {
            // Retrying a timed-out initial save must not create another plan.
            $saved=planRow($old,true);
            if ($saved['revision']===1 && $saved['title']===$title && $saved['plan']===$plan) { $pdo->commit();apiReply(200,['saved'=>$saved]); }
            $pdo->rollBack();apiReply(409,['error'=>'同じ予定が既に保存されています。一覧から読み直すか、別の予定として保存してください。']);
        }
        if ($revision>0 && (!$old || (int)$old['revision']!==$revision)) {
            $pdo->rollBack();apiReply(409,['error'=>'他の画面でこの予定が更新されています。CSVで退避して読み直すか、別の予定として保存してください。']);
        }
        $now=gmdate('Y-m-d H:i:s');
        if ($revision===0) {
            $q=$pdo->prepare('INSERT INTO VP_PLANS (PLAN_ID,PLAN_TITLE,CROP_KEY,PROFILE_KEY,BASE_DATE,JSON_DATA,REVISION,CREATOR_NAME,EDITOR_NAME,CREATED_AT,UPDATED_AT) VALUES (?,?,?,?,?,?,1,?,?,?,?)');
            $q->execute([$id,$title,$plan['cropKey'],$plan['profileKey'],$plan['baseDate'],$json,$user,$user,$now,$now]);
        } else {
            $q=$pdo->prepare('UPDATE VP_PLANS SET PLAN_TITLE=?,CROP_KEY=?,PROFILE_KEY=?,BASE_DATE=?,JSON_DATA=?,REVISION=REVISION+1,EDITOR_NAME=?,UPDATED_AT=? WHERE PLAN_ID=? AND REVISION=? RETURNING REVISION');
            $q->execute([$title,$plan['cropKey'],$plan['profileKey'],$plan['baseDate'],$json,$user,$now,$id,$revision]);
            $newRevision=$q->fetchColumn();$q->closeCursor();
            if (!$newRevision) { $pdo->rollBack();apiReply(409,['error'=>'予定が更新されています。一覧から読み直してください。']); }
        }
        $q=$pdo->prepare('SELECT * FROM VP_PLANS WHERE PLAN_ID = ?');$q->execute([$id]);$saved=planRow($q->fetch(),true);$q->closeCursor();
        $pdo->commit();apiReply($revision===0?201:200,['saved'=>$saved]);
    } catch (InvalidArgumentException|JsonException $error) {
        if ($pdo?->inTransaction()) { $pdo->rollBack(); }
        apiReply(400,['error'=>'保存データを確認してください。'.($error instanceof InvalidArgumentException?$error->getMessage():'')]);
    } catch (Throwable $error) {
        if ($pdo?->inTransaction()) { $pdo->rollBack(); }
        if ($error instanceof PDOException && in_array((string)$error->getCode(),['40001','23000'],true)) {
            apiReply(409,['error'=>'同時に変更されたため保存できませんでした。一覧から読み直すか、別の予定として保存してください。']);
        }
        error_log('Vegetables Planner storage error: '.$error->getMessage());
        apiReply(503,['error'=>'Firebirdへ接続または保存できませんでした。画面の編集は残っています。CSVで退避し、接続設定を確認してください。']);
    }
}
