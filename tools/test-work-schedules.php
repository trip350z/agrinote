<?php
require_once __DIR__.'/../includes/work_schedules.php';
function check(bool $ok,string $label):void{if(!$ok)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
function rejects(callable $call,string $label):void{try{$call();}catch(InvalidArgumentException){echo 'PASS '.$label."\n";return;}throw new Exception('FAIL '.$label);}
check(scheduleDate('2028-02-29')&&!scheduleDate('2027-02-29'),'leap dates validated');
check(!scheduleDate('1999-12-31')&&!scheduleDate('2101-01-01'),'calendar range bounded');
$event=['id'=>str_repeat('a',32),'revision'=>1,'title'=>'予定','start'=>'2027-03-01','end'=>'2027-03-05','status'=>'planned','note'=>''];
check(scheduleEditInput($event)===$event,'schedule edit accepted');
rejects(fn()=>scheduleEditInput(array_replace($event,['end'=>'2027-02-28'])),'reversed range rejected');
rejects(fn()=>scheduleEditInput(array_replace($event,['status'=>'recorded'])),'unknown state rejected');
$crop=['field'=>1,'item'=>1,'variety'=>1,'year'=>2027,'name'=>'春作'];
check(scheduleNewCrop($crop)===$crop,'new crop inputs validated');
rejects(fn()=>scheduleNewCrop(array_replace($crop,['item'=>0])),'missing master selection rejected');
rejects(fn()=>scheduleNewCrop(array_replace($crop,['year'=>9999])),'invalid crop year rejected');
