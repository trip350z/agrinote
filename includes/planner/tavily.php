<?php
declare(strict_types=1);

function plannerTavilyRequest(array $input):array {
    $query=implode(' ',array_filter([$input['cropName']??'',$input['region']??'',$input['variety']??'',$input['profileName']??'','栽培暦 播種 定植 収穫 JA 種苗']));
    preg_match('/^.{1,350}/us',$query,$match);
    return ['query'=>$match[0]??$query,'search_depth'=>'basic','auto_parameters'=>false,'max_results'=>6,'topic'=>'general','include_answer'=>false,'include_raw_content'=>false,'include_usage'=>true];
}

function plannerTavilyResults(array $response):array {
    $results=[];
    foreach($response['results']??[]as$row){
        $url=$row['url']??'';$content=$row['content']??'';
        if(!is_string($url)||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||!is_string($content)||trim($content)==='')continue;
        preg_match('/^.{1,6000}/us',$content,$excerpt);$title=is_string($row['title']??null)&&trim($row['title'])!==''?$row['title']:$url;preg_match('/^.{1,300}/us',$title,$label);
        $results[$url]=['url'=>$url,'title'=>$label[0]??$url,'excerpt'=>$excerpt[0]??$content];
        if(count($results)>=6)break;
    }
    if(!$results)throw new RuntimeException('Tavilyで栽培情報を取得できませんでした。品目名・地域・作型を変えて再実行してください。');
    return array_values($results);
}

function plannerTavilySearch(array $input,array $config):array {
    if(($config['tavily_api_key']??'')==='')throw new RuntimeException('AI設定でTavily APIキーを登録してください。');
    $body='';$curl=curl_init('https://api.tavily.com/search');
    curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$config['tavily_api_key'],'Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode(plannerTavilyRequest($input),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>1048576)return 0;$body.=$chunk;return strlen($chunk);}]);
    try{
        $ok=curl_exec($curl);$http=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
        if($ok===false)throw new RuntimeException('Tavilyに接続できませんでした。時間をおいて再実行してください。');
        if(in_array($http,[401,403],true))throw new RuntimeException('Tavily APIキーの設定とアクセス権を確認してください。');
        if(in_array($http,[432,433],true))throw new RuntimeException('Tavilyの検索クレジットまたは利用額上限に達しました。Tavilyの管理画面で確認してください。');
        if($http===429)throw new RuntimeException('Tavilyの一時的なリクエスト上限に達しました。しばらく待って再実行してください。');
        if($http!==200)throw new RuntimeException('Tavilyの検索に失敗しました（HTTP '.$http.'）。');
        return plannerTavilyResults(json_decode($body,true,32,JSON_THROW_ON_ERROR));
    }finally{curl_close($curl);}
}
