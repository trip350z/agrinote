<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/planner/storage.php';
require_once __DIR__.'/../includes/planner/templates.php';
require_once __DIR__.'/../includes/planner/ai.php';
function check(bool $value,string $name): void {if(!$value)throw new RuntimeException('FAIL: '.$name);echo "PASS: $name\n";}
function rejects(callable $action,string $name): void {try{$action();}catch(InvalidArgumentException|RuntimeException|JsonException $e){echo "PASS: $name\n";return;}throw new Exception('FAIL: '.$name);}
$seed=json_decode(file_get_contents(__DIR__.'/../database/planner-seed.json'),true,32,JSON_THROW_ON_ERROR);
check(str_contains(plannerAiRateError('{"error":{"code":"credit_balance_exhausted","type":"insufficient_quota"}}'),'クレジット残高'),'credit exhaustion distinguished');
check(str_contains(plannerAiRateError('{"error":{"code":"rate_limit_exceeded"}}'),'一時的'),'temporary rate limit distinguished');
check(str_contains(plannerAiRateError('{"error":{"code":"project_spend_limit_exceeded"}}'),'プロジェクト'),'project spending limit distinguished');
check(str_contains(plannerAiRateError('{"error":{"type":"insufficient_quota"}}'),'残高または利用上限'),'ambiguous quota does not claim temporary limit');
$template=validateTemplate($seed['corn']['profiles']['spring']);
$url='https://www.takii.co.jp/tsk/manual/corn.html';
$draft=['template'=>$template,'sources'=>[['title'=>'Test source','url'=>$url]]];
$response=['status'=>'completed','output'=>[
    ['type'=>'web_search_call','action'=>['sources'=>[['url'=>$url]]]],
    ['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($draft)]]],
]];
check(plannerAiParse($response)['template']===$template,'valid draft parsed');
$bad=$response;$bad['status']='incomplete';rejects(fn()=>plannerAiParse($bad),'incomplete output rejected');
$bad=$response;$bad['output'][0]['action']['sources']=[];rejects(fn()=>plannerAiParse($bad),'invented source rejected');
$bad=$draft;$bad['template']['tasks'][0]['endOffset']=$bad['template']['tasks'][0]['startOffset']-1;
$invalid=$response;$invalid['output'][1]['content'][0]['text']=json_encode($bad);rejects(fn()=>plannerAiParse($invalid),'reversed schedule rejected');
$input=['cropName'=>'トウモロコシ','region'=>'静岡県東部','variety'=>'','profileName'=>'春作','conditions'=>'','dateLabel'=>'定植日'];
check(plannerAiInput($input)===$input,'conditions validated');
$request=plannerAiRequest($input,'gpt-5-mini');
check($request['tool_choice']==='required' && $request['store']===false && $request['text']['format']['strict']===true,'search required, structured output and no response storage');
$storage=sys_get_temp_dir().'/agrinote-ai-test-'.bin2hex(random_bytes(6));mkdir($storage,0700);putenv('AGRINOTE_AI_STORAGE='.$storage);
try {
    plannerAiSettings(['apiKey'=>'sk-test-not-a-real-key','model'=>'gpt-5-mini']);
    check(plannerAiConfig()['api_key']==='sk-test-not-a-real-key','settings saved outside webroot');
    plannerAiSettings(['apiKey'=>'','model'=>'gpt-5-mini']);
    check(plannerAiConfig()['api_key']==='sk-test-not-a-real-key','blank key retains configured key');
    plannerAiReserve(plannerAiConfig(),'test-user');
    rejects(fn()=>plannerAiReserve(plannerAiConfig(),'test-user'),'rapid duplicate generation rejected');
} finally {foreach(glob($storage.'/*') as $file)unlink($file);rmdir($storage);putenv('AGRINOTE_AI_STORAGE');}
