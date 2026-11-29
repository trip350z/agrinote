<?php
require_once __DIR__.'/../includes/planner/storage.php';require_once __DIR__.'/../includes/planner/templates.php';require_once __DIR__.'/../includes/planner/ai.php';require_once __DIR__.'/../includes/planner/gemini.php';require_once __DIR__.'/../includes/planner/tavily.php';
function check(bool $ok,string $label):void{if(!$ok)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
$input=['cropName'=>'トウモロコシ','region'=>'静岡県東部','variety'=>'','profileName'=>'春作','conditions'=>'','dateLabel'=>'定植日'];
$request=plannerTavilyRequest($input);check($request['search_depth']==='basic'&&$request['auto_parameters']===false&&$request['include_raw_content']===false,'one basic search without automatic depth upgrade or raw fetch');
$url='https://www.takii.co.jp/tsk/manual/corn.html';
$research=plannerTavilyResults(['results'=>[['url'=>'javascript:alert(1)','content'=>'bad'],['url'=>$url,'title'=>'Actual search title','content'=>'播種・育苗・定植・収穫の参考情報']]]);
check(count($research)===1&&$research[0]['url']===$url,'usable HTTP source retained and unsafe URL rejected');
try{plannerTavilyResults(['results'=>[]]);throw new Exception('FAIL empty search accepted');}catch(RuntimeException){echo "PASS empty research rejected\n";}
$body=plannerGeminiRequest($input,['model'=>'gemini-3.5-flash-lite','web_search'=>true],$research);$sent=json_decode($body['input'],true);
check(!isset($body['tools'])&&$sent['searchResults']===$research,'Tavily research passed to Gemini without Google search tools');
$seed=json_decode(file_get_contents(__DIR__.'/../database/planner-seed.json'),true);$template=validateTemplate($seed['corn']['profiles']['spring']);
$response=['status'=>'completed','steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>json_encode(['template'=>$template,'sources'=>[['url'=>$url,'title'=>'Generated label'],['url'=>'https://invented.invalid/','title'=>'Fake']]])]]]]];
$draft=plannerGeminiParse($response,true,$research);check(count($draft['sources'])===1&&$draft['sources'][0]['title']==='Actual search title'&&$draft['searchProvider']==='tavily','only retrieved URLs accepted and actual source titles used');
$storage=sys_get_temp_dir().'/tavily-settings-test-'.bin2hex(random_bytes(6));mkdir($storage,0700);putenv('AGRINOTE_AI_STORAGE='.$storage);
try{
    plannerAiSettings(['provider'=>'gemini','apiKey'=>'fake-gemini-key','model'=>'gemini-3.5-flash-lite','webSearch'=>false]);
    try{plannerAiSettings(['provider'=>'gemini','apiKey'=>'','searchProvider'=>'tavily']);throw new Exception('FAIL missing search key accepted');}catch(InvalidArgumentException){echo "PASS Tavily selection requires its own key\n";}
    plannerAiSettings(['provider'=>'gemini','apiKey'=>'','searchProvider'=>'tavily','tavilyApiKey'=>'tvly-fake-key']);$config=plannerAiConfig();
    check($config['search_provider']==='tavily'&&$config['web_search']&&$config['api_key']==='fake-gemini-key'&&$config['tavily_api_key']==='tvly-fake-key','separate Gemini and Tavily keys saved');
    plannerAiSettings(['provider'=>'gemini','apiKey'=>'','searchProvider'=>'none','tavilyApiKey'=>'']);check(plannerAiConfig()['tavily_api_key']==='tvly-fake-key','blank key preserves Tavily settings when changing search mode');
}finally{foreach(glob($storage.'/*')as$file)unlink($file);rmdir($storage);putenv('AGRINOTE_AI_STORAGE');}
