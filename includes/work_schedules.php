<?php
declare(strict_types=1);

function scheduleDate(mixed $value): bool {
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)||$value<'2000-01-01'||$value>'2100-12-31')return false;
    [$y,$m,$d]=array_map('intval',explode('-',$value));return checkdate($m,$d,$y);
}
function scheduleText(mixed $value,int $max,bool $optional=false):string {
    if(!is_string($value)||(!$optional&&trim($value)==='')||preg_match_all('/./us',$value)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value))throw new InvalidArgumentException('作業名・メモの内容と文字数を確認してください。');
    return $value;
}
function scheduleList(PDO $db,string $from,string $to,?int $crop=null,string $status='active'):array {
    $where='S.START_DATE<=? AND S.END_DATE>=?';$values=[$to,$from];
    if($crop!==null){$where.=' AND G.CROP_PLAN_ID=?';$values[]=$crop;}
    if($status==='active')$where.=" AND S.TASK_STATUS<>'cancelled'";
    elseif($status!=='all'){$where.=' AND S.TASK_STATUS=?';$values[]=$status;}
    $q=$db->prepare('SELECT S.*,G.CROP_PLAN_ID,G.SOURCE_PLAN_ID,G.SOURCE_TITLE,CP.PLAN_NAME FROM WORK_SCHEDULE S JOIN WORK_SCHEDULE_GROUP G ON G.GROUP_ID=S.GROUP_ID JOIN CROP_PLAN CP ON CP.PLAN_ID=G.CROP_PLAN_ID WHERE '.$where.' ORDER BY S.START_DATE,S.TITLE,S.EVENT_ID');
    $q->execute($values);return array_map(static fn($row)=>array_change_key_case($row,CASE_LOWER),$q->fetchAll(PDO::FETCH_ASSOC));
}
function scheduleEditInput(array $input):array {
    if(!is_string($input['id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$input['id'])||!is_int($input['revision']??null)||$input['revision']<1||$input['revision']>2147483646)throw new InvalidArgumentException('予定の識別情報を確認してください。');
    if(!scheduleDate($input['start']??null)||!scheduleDate($input['end']??null)||$input['start']>$input['end'])throw new InvalidArgumentException('開始日と終了日を確認してください。');
    if(!in_array($input['status']??null,['planned','done','cancelled'],true))throw new InvalidArgumentException('予定の状態を選択してください。');
    return ['id'=>$input['id'],'revision'=>$input['revision'],'title'=>scheduleText($input['title']??null,120),'start'=>$input['start'],'end'=>$input['end'],'status'=>$input['status'],'note'=>scheduleText($input['note']??'',2000,true)];
}
function scheduleNewCrop(array $data):array {
    foreach(['field','item','variety','year'] as $key)if(!is_int($data[$key]??null)||$data[$key]<1||$data[$key]>2147483647)throw new InvalidArgumentException('圃場・品目・品種・年度を指定してください。');
    if($data['year']<2000||$data['year']>2100)throw new InvalidArgumentException('年度は2000〜2100年で指定してください。');
    $data['name']=scheduleText($data['name']??null,100);return $data;
}
function scheduleImport(PDO $db,string $source,int $crop,int $revision,int $user,?array $newCrop=null,?string $requestId=null):array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$source)||($newCrop===null&&$crop<1)||$revision<1)throw new InvalidArgumentException('栽培スケジュールと作付けを選択してください。');
    if($newCrop!==null){$newCrop=scheduleNewCrop($newCrop);if(!is_string($requestId)||!preg_match('/^[a-f0-9]{32}$/D',$requestId))throw new InvalidArgumentException('取り込み情報を確認してください。');}
    $db->beginTransaction();
    try{
        if($newCrop!==null){
            $q=$db->prepare('SELECT GROUP_ID,SOURCE_REVISION,CROP_PLAN_ID,SOURCE_PLAN_ID FROM WORK_SCHEDULE_GROUP WHERE GROUP_ID=?');$q->execute([$requestId]);$retry=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
            if($retry){if(trim($retry[3])!==$source)throw new DomainException('取り込み情報が一致しません。');$q=$db->prepare('SELECT COUNT(*),MIN(START_DATE) FROM WORK_SCHEDULE WHERE GROUP_ID=?');$q->execute([$requestId]);[$count,$start]=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();$db->commit();return ['groupId'=>$requestId,'cropId'=>(int)$retry[2],'existing'=>true,'count'=>(int)$count,'start'=>$start,'sourceRevision'=>(int)$retry[1]];}
        }
        if($newCrop===null){$q=$db->prepare('SELECT PLAN_ID FROM CROP_PLAN WHERE PLAN_ID=?');$q->execute([$crop]);$valid=$q->fetchColumn();$q->closeCursor();if(!$valid)throw new InvalidArgumentException('作付けが見つかりません。');}
        $q=$db->prepare('SELECT * FROM VP_PLANS WHERE PLAN_ID=?');$q->execute([$source]);$row=$q->fetch(PDO::FETCH_ASSOC);$q->closeCursor();if(!$row)throw new InvalidArgumentException('保存済みの栽培スケジュールを選択してください。');$row=array_change_key_case($row,CASE_LOWER);
        $q=$db->prepare('SELECT GROUP_ID,SOURCE_REVISION FROM WORK_SCHEDULE_GROUP WHERE SOURCE_PLAN_ID=? AND CROP_PLAN_ID=?');$q->execute([$source,$crop]);$old=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
        if($old){$q=$db->prepare('SELECT COUNT(*),MIN(START_DATE) FROM WORK_SCHEDULE WHERE GROUP_ID=?');$q->execute([$old[0]]);[$count,$start]=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();$db->commit();return ['groupId'=>trim($old[0]),'existing'=>true,'count'=>(int)$count,'start'=>$start,'sourceRevision'=>(int)$old[1],'cropId'=>$crop];}
        if((int)$row['revision']!==$revision)throw new DomainException('栽培スケジュールが更新されています。再読み込みして選び直してください。');
        $blob=$row['json_data'];if(is_resource($blob))$blob=stream_get_contents($blob);$plan=json_decode($blob,true,32,JSON_THROW_ON_ERROR);
        if(($plan['schemaVersion']??null)===2)$template=$plan['template'];
        else{$q=$db->prepare('SELECT JSON_DATA FROM VP_CROPS WHERE CROP_KEY=?');$q->execute([$plan['cropKey']]);$data=$q->fetchColumn();$q->closeCursor();if(is_resource($data))$data=stream_get_contents($data);$metadata=json_decode($data,true,32,JSON_THROW_ON_ERROR);$template=$metadata['profiles'][$plan['profileKey']]??null;}
        if(!is_array($template['tasks']??null)||!is_array($plan['dates']??null)||count($template['tasks'])!==count($plan['dates'])||count($template['tasks'])<1||count($template['tasks'])>100)throw new InvalidArgumentException('栽培スケジュールの工程を読み込めません。');
        $dates=[];foreach($plan['dates']as$date){if(!is_string($date['id']??null)||isset($dates[$date['id']])||!scheduleDate($date['start']??null)||!scheduleDate($date['end']??null)||$date['start']>$date['end'])throw new InvalidArgumentException('工程の日付が不正です。');$dates[$date['id']]=$date;}
        if($newCrop!==null){
            $q=$db->prepare('SELECT COUNT(*) FROM FIELD WHERE FIELD_ID=?');$q->execute([$newCrop['field']]);if(!(int)$q->fetchColumn())throw new InvalidArgumentException('圃場が見つかりません。');$q->closeCursor();
            $q=$db->prepare('SELECT COUNT(*) FROM VARIETY WHERE ITEM_ID=? AND VARIETY_ID=?');$q->execute([$newCrop['item'],$newCrop['variety']]);if(!(int)$q->fetchColumn())throw new InvalidArgumentException('選択した品目に属する品種を選択してください。');$q->closeCursor();
            $q=$db->prepare('INSERT INTO CROP_PLAN (FIELD_ID,ITEM_ID,VARIETY_ID,YEA,STATUS,PLAN_NAME) VALUES (?,?,?,?,0,?) RETURNING PLAN_ID');$q->execute([$newCrop['field'],$newCrop['item'],$newCrop['variety'],$newCrop['year'],$newCrop['name']]);$crop=(int)$q->fetchColumn();$q->closeCursor();if($crop<1)throw new RuntimeException('作付けIDを取得できません。');
        }
        $group=$newCrop!==null?$requestId:bin2hex(random_bytes(16));$now=gmdate('Y-m-d H:i:s');
        $q=$db->prepare('INSERT INTO WORK_SCHEDULE_GROUP (GROUP_ID,SOURCE_PLAN_ID,CROP_PLAN_ID,SOURCE_REVISION,SOURCE_TITLE,CREATED_BY,CREATED_AT) VALUES (?,?,?,?,?,?,?)');$q->execute([$group,$source,$crop,$revision,$row['plan_title'],$user,$now]);
        $insert=$db->prepare('INSERT INTO WORK_SCHEDULE (EVENT_ID,GROUP_ID,SOURCE_TASK_ID,TITLE,CATEGORY,START_DATE,END_DATE,TASK_STATUS,TASK_CONDITION,NOTE,REVISION,UPDATED_BY,UPDATED_AT) VALUES (?,?,?,?,?,?,?,\'planned\',?,?,1,?,?)');
        foreach($template['tasks']as$task){$key=$task['id']??'';if(!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$key)||!isset($dates[$key])||!in_array($task['category']??'', ['栽培','除草','防除','収穫'],true))throw new InvalidArgumentException('工程のID・区分が不正です。');$date=$dates[$key];$insert->execute([bin2hex(random_bytes(16)),$group,$key,scheduleText($task['name']??null,120),$task['category'],$date['start'],$date['end'],scheduleText($task['condition']??'',500,true),scheduleText($task['note']??'',2000,true),$user,$now]);}
        $db->commit();$start=min(array_column($plan['dates'],'start'));return ['groupId'=>$group,'existing'=>false,'count'=>count($dates),'start'=>$start,'sourceRevision'=>$revision,'cropId'=>$crop];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
