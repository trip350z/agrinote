<?php
declare(strict_types=1);
function templateText(mixed $v, int $max, bool $empty=false): string {
    if (!is_string($v) || (!$empty && trim($v)==='') || preg_match_all('/./us',$v)>$max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$v)) { throw new InvalidArgumentException('文字項目の長さ・内容を確認してください。'); }
    return $v;
}
function validateTemplate(mixed $v): array {
    if(!is_array($v))throw new InvalidArgumentException('工程テンプレートが必要です。');
    $out=[];
    foreach(['name'=>120,'hint'=>1000,'note'=>3000,'milestoneLabel'=>120] as $key=>$max)$out[$key]=templateText($v[$key]??null,$max,in_array($key,['hint','note'],true));
    $months=$v['months']??null;
    if(!is_array($months)||!array_is_list($months)||count($months)<1||count($months)>12)throw new InvalidArgumentException('適期の月を選択してください。');
    foreach($months as $m)if(!is_int($m)||$m<1||$m>12)throw new InvalidArgumentException('月は1〜12です。');
    if(count(array_unique($months))!==count($months))throw new InvalidArgumentException('月が重複しています。');
    $out['months']=$months;$out['example']=templateText($v['example']??null,5);
    if(!validDate('2027-'.$out['example']))throw new InvalidArgumentException('日付例はMM-DD形式で入力してください。');
    $tasks=$v['tasks']??null;
    if(!is_array($tasks)||!array_is_list($tasks)||count($tasks)<1||count($tasks)>100)throw new InvalidArgumentException('工程は1〜100件です。');
    $ids=[];$out['tasks']=[];
    foreach($tasks as $t){
        if(!is_array($t)||!is_string($t['id']??null)||!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$t['id'])||isset($ids[$t['id']]))throw new InvalidArgumentException('作業IDが不正または重複しています。');
        $ids[$t['id']]=true;
        if(!in_array($t['category']??null,['栽培','除草','防除','収穫'],true))throw new InvalidArgumentException('作業区分が不正です。');
        foreach(['startOffset','endOffset'] as $key)if(!is_int($t[$key]??null)||$t[$key]<-1825||$t[$key]>1825)throw new InvalidArgumentException('日数は-1825〜1825の整数です。');
        if($t['startOffset']>$t['endOffset'])throw new InvalidArgumentException('終了日数は開始日数以降にしてください。');
        $out['tasks'][]=['id'=>$t['id'],'name'=>templateText($t['name']??null,120),'category'=>$t['category'],'startOffset'=>$t['startOffset'],'endOffset'=>$t['endOffset'],'condition'=>templateText($t['condition']??null,500,true),'note'=>templateText($t['note']??null,2000,true)];
    }
    foreach(['milestoneId','harvestId'] as $key){if(!is_string($v[$key]??null)||!isset($ids[$v[$key]]))throw new InvalidArgumentException('主要予定・収穫開始に使う工程を選んでください。');$out[$key]=$v[$key];}
    $harvest=array_values(array_filter($out['tasks'],fn($t)=>$t['id']===$out['harvestId']))[0];
    if($harvest['category']!=='収穫')throw new InvalidArgumentException('収穫開始には収穫区分の工程を指定してください。');
    return $out;
}
function templateRow(array $row): array {
    $blob=$row['json_data'];if(is_resource($blob))$blob=stream_get_contents($blob);
    return ['cropKey'=>$row['crop_key'],'profileKey'=>$row['profile_key'],'revision'=>(int)$row['revision'],'updatedBy'=>$row['editor_name'],'template'=>json_decode($blob,true,32,JSON_THROW_ON_ERROR)];
}
function handleTemplates(string $user,string $method,bool $csrf,bool $dev): never {
    if(!in_array($method,['GET','POST'],true))apiReply(405,['error'=>'GETまたはPOSTを使用してください。']);
    if($method==='POST'&&!$csrf)apiReply(403,['error'=>'画面の有効期限が切れました。ログインし直してください。']);
    $pdo=null;
    try{
        $pdo=storageConnection($dev);
        if($method==='GET')apiReply(200,['templates'=>array_map('templateRow',$pdo->query('SELECT * FROM VP_TEMPLATES ORDER BY CROP_KEY, PROFILE_KEY')->fetchAll())]);
        if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))apiReply(415,['error'=>'JSON形式が必要です。']);
        $v=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);$crop=$v['cropKey']??null;$profile=$v['profileKey']??null;$revision=$v['revision']??null;
        $catalog=plannerCatalog($pdo);
        if(!is_string($crop)||!is_string($profile)||!isset($catalog[$crop][$profile])||!is_int($revision)||$revision<0||$revision>2147483646)throw new InvalidArgumentException('品目・作型・版を確認してください。');
        $template=validateTemplate($v['template']??null);$json=json_encode($template,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$now=gmdate('Y-m-d H:i:s');
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT * FROM VP_TEMPLATES WHERE CROP_KEY=? AND PROFILE_KEY=?');$q->execute([$crop,$profile]);$old=$q->fetch();$q->closeCursor();
        if(($old?(int)$old['revision']:0)!==$revision){$pdo->rollBack();apiReply(409,['error'=>'別の画面で工程が更新されています。編集内容を控えてから、閉じて開き直してください。']);}
        if($revision===0){$q=$pdo->prepare('INSERT INTO VP_TEMPLATES (CROP_KEY,PROFILE_KEY,JSON_DATA,REVISION,EDITOR_NAME,UPDATED_AT) VALUES (?,?,?,1,?,?)');$q->execute([$crop,$profile,$json,$user,$now]);}
        else{$q=$pdo->prepare('UPDATE VP_TEMPLATES SET JSON_DATA=?,REVISION=REVISION+1,EDITOR_NAME=?,UPDATED_AT=? WHERE CROP_KEY=? AND PROFILE_KEY=? AND REVISION=? RETURNING REVISION');$q->execute([$json,$user,$now,$crop,$profile,$revision]);if(!$q->fetchColumn())throw new RuntimeException('Concurrent update');$q->closeCursor();}
        $pdo->commit();apiReply(200,['saved'=>['cropKey'=>$crop,'profileKey'=>$profile,'revision'=>$revision+1,'updatedBy'=>$user,'template'=>$template]]);
    }catch(InvalidArgumentException|JsonException $e){if($pdo?->inTransaction())$pdo->rollBack();apiReply(400,['error'=>'工程を確認してください。'.$e->getMessage()]);}
    catch(Throwable $e){if($pdo?->inTransaction())$pdo->rollBack();if($e instanceof PDOException&&in_array((string)$e->getCode(),['40001','23000'],true))apiReply(409,['error'=>'工程が同時に更新されました。閉じて開き直してください。']);error_log('Vegetables Planner template error: '.$e->getMessage());apiReply(503,['error'=>'工程DBを利用できません。接続設定とtemplates.sqlの適用を確認してください。編集内容は画面に残っています。']);}
}
