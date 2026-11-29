<?php
require_once __DIR__.'/../includes/planner/storage.php';require_once __DIR__.'/../includes/planner/templates.php';require_once __DIR__.'/../includes/planner/ai.php';require_once __DIR__.'/../includes/planner/gemini.php';
function check(bool $ok,string $label):void{if(!$ok)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
$seed=json_decode(file_get_contents(__DIR__.'/../database/planner-seed.json'),true);$template=validateTemplate($seed['corn']['profiles']['spring']);
$response=['status'=>'completed','steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>json_encode(['template'=>$template,'sources'=>[['title'=>'invented','url'=>'https://example.org']]])]]]]];
$draft=plannerGeminiParse($response,false);check($draft['sources']===[]&&$draft['unverifiedSources']&&str_contains($draft['template']['note'],'出典確認はしていません'),'no-search draft is explicitly unverified and strips invented references');
try{plannerGeminiParse($response,true);throw new Exception('FAIL fabricated reference accepted');}catch(RuntimeException){echo "PASS search mode rejects references without API citations\n";}
$url='https://www.takii.co.jp/tsk/manual/corn.html';$response['steps'][0]['content'][0]['annotations']=[['type'=>'url_citation','url'=>$url]];$response['steps'][0]['content'][0]['text']=json_encode(['template'=>$template,'sources'=>[['title'=>'Source','url'=>$url]]]);$response['steps'][]=['type'=>'google_search_result','result'=>[['search_suggestions'=>'<div>Google search suggestions</div>']]];
$draft=plannerGeminiParse($response,true);check($draft['sources'][0]['url']===$url&&isset($draft['searchSuggestions']),'grounded citations and search suggestions retained');
$input=['cropName'=>'トウモロコシ','region'=>'静岡','profileName'=>'春作','variety'=>'','conditions'=>'','dateLabel'=>'定植日'];$body=plannerGeminiRequest($input,['model'=>'gemini-3.5-flash-lite','web_search'=>false]);check(!isset($body['tools'])&&$body['store']===false&&$body['response_format']['mime_type']==='application/json','no-search structured request does not enable paid search');
$storage=sys_get_temp_dir().'/gemini-settings-test-'.bin2hex(random_bytes(6));mkdir($storage,0700);putenv('AGRINOTE_AI_STORAGE='.$storage);
try{
    file_put_contents($storage.'/settings.json',json_encode(['api_key'=>'sk-legacy-test-key','model'=>'gpt-5-mini']));
    check(plannerAiConfig()['provider']==='openai'&&plannerAiConfig()['api_key']==='sk-legacy-test-key','legacy OpenAI settings compatible');
    try{plannerAiSettings(['provider'=>'gemini','apiKey'=>'','model'=>'gemini-3.5-flash-lite']);throw new Exception('FAIL OpenAI key reused for Gemini');}catch(InvalidArgumentException){echo "PASS switching provider cannot reuse wrong API key\n";}
    plannerAiSettings(['provider'=>'gemini','apiKey'=>'fake-gemini-key','model'=>'gemini-3.5-flash-lite','webSearch'=>false]);check(plannerAiConfig()['provider']==='gemini'&&plannerAiConfig()['api_key']==='fake-gemini-key'&&!plannerAiConfig()['web_search'],'Gemini settings saved separately');
    plannerAiSettings(['provider'=>'openai','apiKey'=>'','model'=>'gpt-5-mini']);check(plannerAiConfig()['api_key']==='sk-legacy-test-key'&&plannerAiConfig()['providers']['gemini']['api_key']==='fake-gemini-key','switching back retains both provider keys');
}finally{foreach(glob($storage.'/*')as$file)unlink($file);rmdir($storage);putenv('AGRINOTE_AI_STORAGE');}
