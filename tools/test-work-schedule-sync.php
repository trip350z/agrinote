<?php
require_once __DIR__.'/../includes/work_schedule_sync.php';
function check(bool $ok,string $label):void{if(!$ok)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
$event=['event_id'=>str_repeat('a',32),'source_task_id'=>'sow','title'=>'予定側の名称','start_date'=>'2027-01-01','end_date'=>'2027-01-02','task_status'=>'planned','revision'=>2];
$dates=['sow'=>['start'=>'2027-01-05','end'=>'2027-01-06'],'new'=>['start'=>'2027-02-01','end'=>'2027-02-02']];
$result=scheduleSyncChanges([$event],$dates);check(count($result['changes'])===1&&$result['changes'][0]['start']==='2027-01-05'&&$result['changes'][0]['title']==='予定側の名称','dates change and current calendar title retained');
$done=array_replace($event,['event_id'=>str_repeat('b',32),'task_status'=>'done']);$cancelled=array_replace($event,['event_id'=>str_repeat('c',32),'task_status'=>'cancelled']);
$result=scheduleSyncChanges([$done,$cancelled],$dates);check(!$result['changes']&&$result['protected']===2,'completed and cancelled events protected');
$result=scheduleSyncChanges([$event],['sow'=>['start'=>'2027-01-01','end'=>'2027-01-02']]);check(!$result['changes'],'unchanged dates do not create updates');
$result=scheduleSyncChanges([$event],['new'=>['start'=>'2027-02-01','end'=>'2027-02-02']]);check(!$result['changes']&&$result['missing']===1&&$result['newTasks']===1,'added and removed task IDs are reported without creating or deleting events');
