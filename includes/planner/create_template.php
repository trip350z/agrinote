<?php
declare(strict_types=1);

function plannerCreateTemplate(PDO $pdo, array $input, string $user): array {
    $request=$input['requestId'] ?? '';
    if (!is_string($request)||!preg_match('/^[a-f0-9]{32}$/D',$request)) throw new InvalidArgumentException('登録情報を確認してください。');
    $template=validateTemplate($input['template'] ?? null);
    $cropKey=$input['cropKey'] ?? '';
    if (!is_string($cropKey)) throw new InvalidArgumentException('品目を選択してください。');
    $profileKey='ai_'.substr($request,0,12);
    $sources=[];
    if (!is_array($input['sources'] ?? null)||(count($input['sources'])<1&&($input['unverifiedSources']??false)!==true)||count($input['sources'])>8) throw new InvalidArgumentException('出典が必要です。');
    foreach ($input['sources'] as $source) {
        $url=templateText($source['url'] ?? '',2000);
        if (!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)) throw new InvalidArgumentException('出典URLを確認してください。');
        $sources[]=['title'=>templateText($source['title'] ?? '',300),'url'=>$url];
    }
    $pdo->beginTransaction();
    try {
        $isNew=$cropKey===''; if ($isNew) $cropKey='ai_'.substr($request,0,12);
        $q=$pdo->prepare('SELECT JSON_DATA FROM VP_CROPS WHERE CROP_KEY=? WITH LOCK');$q->execute([$cropKey]);$row=$q->fetch();$q->closeCursor();
        if (!$row && !$isNew) throw new InvalidArgumentException('対象の品目が見つかりません。');
        if ($row) {
            $blob=$row['json_data'];if(is_resource($blob))$blob=stream_get_contents($blob);
            $crop=json_decode($blob,true,32,JSON_THROW_ON_ERROR);
        } else {
            $name=templateText($input['cropName'] ?? '',120);
            if (!in_array($input['dateLabel'] ?? '',['播種日','定植日','植付日'],true)) throw new InvalidArgumentException('基準日を選択してください。');
            foreach (plannerCrops($pdo) as $existing) if ($existing['name']===$name) throw new InvalidArgumentException('同名の品目が登録されています。「登録先」で既存品目を選んでください。');
            $crop=['name'=>$name,'dateLabel'=>$input['dateLabel'],'profiles'=>[],'sources'=>$sources];
        }
        $q=$pdo->prepare('SELECT JSON_DATA FROM VP_TEMPLATES WHERE CROP_KEY=? AND PROFILE_KEY=?');$q->execute([$cropKey,$profileKey]);$already=$q->fetch();$q->closeCursor();
        if ($already) {
            $blob=$already['json_data'];if(is_resource($blob))$blob=stream_get_contents($blob);
            if (json_decode($blob,true,32,JSON_THROW_ON_ERROR)!==$template) throw new InvalidArgumentException('登録済みです。変更する場合は参考工程の編集を使用してください。');
            $pdo->rollBack();return ['cropKey'=>$cropKey,'profileKey'=>$profileKey];
        }
        foreach ($crop['profiles'] as $profile) if ($profile['name']===$template['name']) throw new InvalidArgumentException('同名の作型があります。別の作型名を入力してください。');
        $crop['profiles'][$profileKey]=$template;
        $crop['profileInfo'][$profileKey]=['sources'=>$sources,'region'=>templateText($input['region'] ?? '',200),'createdBy'=>$user,'createdAt'=>gmdate('c'),'unverifiedSources'=>($input['unverifiedSources']??false)===true,'searchSuggestions'=>templateText($input['searchSuggestions']??'',100000,true)];
        $json=json_encode($crop,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if ($row) {
            $q=$pdo->prepare('UPDATE VP_CROPS SET JSON_DATA=? WHERE CROP_KEY=?');$q->execute([$json,$cropKey]);
        } else {
            $order=(int)$pdo->query('SELECT COALESCE(MAX(SORT_ORDER),0)+1 FROM VP_CROPS')->fetchColumn();
            $q=$pdo->prepare('INSERT INTO VP_CROPS (CROP_KEY,SORT_ORDER,JSON_DATA) VALUES (?,?,?)');$q->execute([$cropKey,$order,$json]);
        }
        $q=$pdo->prepare('INSERT INTO VP_TEMPLATES (CROP_KEY,PROFILE_KEY,JSON_DATA,REVISION,EDITOR_NAME,UPDATED_AT) VALUES (?,?,?,1,?,?)');
        $q->execute([$cropKey,$profileKey,json_encode($template,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$user,gmdate('Y-m-d H:i:s')]);
        $pdo->commit();return ['cropKey'=>$cropKey,'profileKey'=>$profileKey];
    } catch (Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
