<?php
declare(strict_types=1);
require_once __DIR__.'/work_schedules.php';

function scheduleSyncChanges(array $events,array $dates):array {
    $changes=[];$protected=0;$missing=0;$known=[];
    foreach($events as$event){
        $key=$event['source_task_id'];$known[$key]=true;
        if($event['task_status']!=='planned'){$protected++;continue;}
        if(!isset($dates[$key])){$missing++;continue;}
        $date=$dates[$key];
        if($event['start_date']===$date['start']&&$event['end_date']===$date['end'])continue;
        $changes[]=['id'=>trim($event['event_id']),'title'=>$event['title'],'oldStart'=>$event['start_date'],'oldEnd'=>$event['end_date'],'start'=>$date['start'],'end'=>$date['end'],'revision'=>(int)$event['revision']];
    }
    return ['changes'=>$changes,'protected'=>$protected,'missing'=>$missing,'newTasks'=>count(array_diff_key($dates,$known))];
}

function scheduleSyncState(PDO $db,string $source,int $crop,int $revision,bool $lock=false):array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$source)||$crop<1||$revision<1)throw new InvalidArgumentException('保存済みスケジュールと取り込み先の作付けを選択してください。');
    $q=$db->prepare('SELECT REVISION,JSON_DATA,PLAN_TITLE FROM VP_PLANS WHERE PLAN_ID=?'.($lock?' WITH LOCK':''));$q->execute([$source]);$row=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
    if(!$row)throw new InvalidArgumentException('保存済みスケジュールが見つかりません。');
    if((int)$row[0]!==$revision)throw new DomainException('スケジュールが更新されています。一度閉じて選び直してください。');
    $raw=$row[1];if(is_resource($raw))$raw=stream_get_contents($raw);$plan=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($plan['dates']??null)||count($plan['dates'])<1||count($plan['dates'])>100)throw new InvalidArgumentException('保存スケジュールの日付を確認してください。');
    $dates=[];
    foreach($plan['dates']as$date){$key=$date['id']??null;if(!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$key)||isset($dates[$key])||!scheduleDate($date['start']??null)||!scheduleDate($date['end']??null)||$date['start']>$date['end'])throw new InvalidArgumentException('工程の日付が不正です。');$dates[$key]=$date;}
    $q=$db->prepare('SELECT GROUP_ID FROM WORK_SCHEDULE_GROUP WHERE SOURCE_PLAN_ID=? AND CROP_PLAN_ID=?');$q->execute([$source,$crop]);$group=$q->fetchColumn();$q->closeCursor();if(!$group)throw new InvalidArgumentException('この作付けにはまだ取り込まれていません。先に「作業予定として取り込む」を実行してください。');
    $q=$db->prepare('SELECT EVENT_ID,SOURCE_TASK_ID,TITLE,START_DATE,END_DATE,TASK_STATUS,REVISION FROM WORK_SCHEDULE WHERE GROUP_ID=? ORDER BY EVENT_ID');$q->execute([$group]);$events=array_map(static fn($row)=>array_change_key_case($row,CASE_LOWER),$q->fetchAll(PDO::FETCH_ASSOC));$q->closeCursor();
    $state=scheduleSyncChanges($events,$dates);
    $state['fingerprint']=hash('sha256',json_encode([$source,$crop,$revision,$raw,trim($group),$events],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $state['source']=$source;$state['crop']=$crop;$state['sourceRevision']=$revision;$state['sourceTitle']=$row[2];return $state;
}

function scheduleSyncPreview(PDO $db,string $source,int $crop,int $revision):array {
    $db->beginTransaction();try{$state=scheduleSyncState($db,$source,$crop,$revision);$db->commit();return $state;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function scheduleSyncApply(PDO $db,array $input,int $user):array {
    $ids=$input['events']??null;$fingerprint=$input['fingerprint']??null;
    if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>100||!is_string($fingerprint)||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))throw new InvalidArgumentException('反映する工程を選択してください。');
    foreach($ids as$id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('工程の識別情報が不正です。');
    if(count(array_unique($ids))!==count($ids))throw new InvalidArgumentException('工程が重複しています。');
    $db->beginTransaction();
    try{
        $state=scheduleSyncState($db,$input['source'],$input['crop'],$input['revision'],true);
        if(!hash_equals($state['fingerprint'],$fingerprint))throw new DomainException('確認後に予定が変更されています。変更内容をもう一度確認してください。');
        $byId=array_column($state['changes'],null,'id');foreach($ids as$id)if(!isset($byId[$id]))throw new DomainException('選択した工程は反映対象ではありません。もう一度確認してください。');
        $q=$db->prepare("UPDATE WORK_SCHEDULE SET START_DATE=?,END_DATE=?,REVISION=REVISION+1,UPDATED_BY=?,UPDATED_AT=? WHERE EVENT_ID=? AND REVISION=? AND TASK_STATUS='planned' RETURNING REVISION");
        $first=null;
        foreach($ids as$id){$change=$byId[$id];$q->execute([$change['start'],$change['end'],$user,gmdate('Y-m-d H:i:s'),$id,$change['revision']]);$updated=$q->fetchColumn();$q->closeCursor();if(!$updated)throw new DomainException('ほかの画面で工程が更新されました。もう一度確認してください。');$first=$first===null?$change['start']:min($first,$change['start']);}
        $db->commit();return ['updated'=>count($ids),'start'=>$first,'cropId'=>$input['crop'],'protected'=>$state['protected']];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
