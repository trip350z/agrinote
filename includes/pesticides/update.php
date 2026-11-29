<?php
declare(strict_types=1);
require_once __DIR__.'/search.php';
require_once __DIR__.'/storage.php';

function pesticideDownload(string $url,int $limit): string {
    if(parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_HOST)!=='www.acis.famic.go.jp')throw new RuntimeException('取得先が公式サイトではありません。');
    $body='';$curl=curl_init($url);
    curl_setopt_array($curl,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>90,
        CURLOPT_USERAGENT=>'AgriNote-PesticideUpdater/1.0',CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$body,$limit):int{
            if(strlen($body)+strlen($chunk)>$limit)return 0;$body.=$chunk;return strlen($chunk);
        }]);
    try{$ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
        if($ok===false||$status!==200)throw new RuntimeException('FAMICのデータを取得できませんでした。時間をおいて再実行してください。');
        return $body;
    }finally{curl_close($curl);}
}

function pesticideSourceLinks(string $html): array {
    preg_match_all('/href\s*=\s*["\']([^"\']+[.]zip)["\']/i',$html,$matches);
    $groups=[];
    foreach($matches[1] as $href){
        $href=html_entity_decode($href,ENT_QUOTES,'UTF-8');
        if(!preg_match('~(?:^|/)(R[0-9]{6})([012])[.]zip$~i',$href,$m))continue;
        $url=str_starts_with($href,'https://')?$href:('https://www.acis.famic.go.jp'.(str_starts_with($href,'/')?$href:'/ddata/'.preg_replace('~^[.]/~','',$href)));
        if(parse_url($url,PHP_URL_HOST)!=='www.acis.famic.go.jp'||!preg_match('~^/ddata/datacsv/R[0-9]{7}[.]zip$~i',parse_url($url,PHP_URL_PATH)??''))continue;
        $groups[strtoupper($m[1])][(int)$m[2]]=$url;
    }
    krsort($groups);
    foreach($groups as $version=>$urls)if(count($urls)===3){ksort($urls);return ['version'=>$version,'urls'=>array_values($urls)];}
    throw new RuntimeException('公式ページから同じ版のCSVファイル3点を見つけられませんでした。');
}

function pesticideProgress(string $state,string $message): void {
    $dir=pesticideConfig()['storage'];$temporary=tempnam($dir,'progress-');
    try{chmod($temporary,0600);if(file_put_contents($temporary,json_encode(['state'=>$state,'message'=>$message,'at'=>gmdate('c')],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false||!rename($temporary,$dir.'/progress.json'))throw new RuntimeException('更新状態を記録できません。');}
    finally{if(is_file($temporary))unlink($temporary);}
}

function pesticidePrepareCsv(string $zipPath,string $destination,?array $expected,array &$registrations,int &$nextId): array {
    $zip=new ZipArchive();if($zip->open($zipPath)!==true)throw new RuntimeException('取得したZIPファイルを開けません。');
    $input=null;$output=null;
    try{
        $name=pathinfo($zipPath,PATHINFO_FILENAME).'.csv';$index=$zip->locateName($name,ZipArchive::FL_NOCASE);
        if($zip->numFiles>5||$index===false||($zip->statIndex($index)['size']??PHP_INT_MAX)>100*1024*1024)throw new RuntimeException('ZIPの内容または容量が想定と異なります。');
        $input=$zip->getStream($zip->getNameIndex($index));$output=fopen($destination,'wb');
        if(!$input||!$output)throw new RuntimeException('CSVの検証ファイルを作成できません。');
        $read=static function($stream):array|false{
            $row=fgetcsv($stream,0,',','"','');if($row===false)return false;
            return array_map(static function($value): string {
                $value=(string)$value;
                if(!mb_check_encoding($value,'SJIS-win'))throw new RuntimeException('CSVに不正な文字コードが含まれています。');
                return mb_convert_encoding($value,'UTF-8','SJIS-win');
            },$row);
        };
        $headers=$read($input);
        if(!$headers||$headers[0]!=='登録番号'||count(array_unique($headers))!==count($headers)||($expected!==null&&$headers!==$expected))throw new RuntimeException('CSVの項目が既存DBと一致しません。');
        $indexes=[];foreach(['農薬の名称','作物名','適用病害虫雑草名'] as $label){$i=array_search($label,$headers,true);$indexes[]=$i===false?null:$i;}
        $maxima=array_fill(0,count($headers)-1+3,0);$count=0;
        while(($row=$read($input))!==false){
            if($row===[''])continue;
            if(count($row)!==count($headers)||!preg_match('/^[0-9]+$/D',$row[0])||(int)$row[0]<1||(int)$row[0]>2147483647)throw new RuntimeException('CSVに不正な登録番号または列数があります。');
            $number=(int)$row[0];
            if($headers[1]==='農薬の種類')$registrations[$number]=true;
            elseif(!isset($registrations[$number]))throw new RuntimeException('登録基本部に存在しない適用情報があります。');
            $values=array_slice($row,1);foreach($indexes as $index)$values[]=$index===null?'':normalize($row[$index]);
            foreach($values as $i=>$value){$length=mb_strlen($value,'UTF-8');if($length>8191||str_contains($value,"\0"))throw new RuntimeException('CSVに想定外の長さ・文字が含まれています。');$maxima[$i]=max($maxima[$i],$length);}
            if(fwrite($output,json_encode([$nextId++,$number,...$values],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n")===false)throw new RuntimeException('検証データを書き込めません。');
            if(++$count>400000)throw new RuntimeException('CSVの件数が想定上限を超えました。');
        }
        return ['headers'=>$headers,'count'=>$count,'maxima'=>$maxima];
    }finally{if(is_resource($input))fclose($input);if(is_resource($output))fclose($output);$zip->close();}
}

function pesticideBackup(string $destination,?array $settings=null): void {
    $config=pesticideConfig();$settings??=databaseSettings();
    if(!preg_match('/dbname=([^;]+)/',$settings['dsn'],$m))throw new RuntimeException('バックアップ用の接続先を確認できません。');
    $env=getenv();$env['ISC_USER']=$settings['user'];$env['ISC_PASSWORD']=$settings['password'];
    $process=proc_open([$config['gbak'],'-b',$m[1],$destination],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if(!is_resource($process))throw new RuntimeException('DBバックアップを開始できません。');
    foreach($pipes as $pipe)stream_set_blocking($pipe,false);$deadline=time()+120;$status=null;
    do{foreach($pipes as $pipe)stream_get_contents($pipe);$status=proc_get_status($process);if(!$status['running'])break;if(time()>$deadline){proc_terminate($process);break;}usleep(100000);}while(true);
    foreach($pipes as $pipe)fclose($pipe);$closed=proc_close($process);$exit=$status&&!$status['running']?$status['exitcode']:$closed;
    if($exit!==0||!is_file($destination)||filesize($destination)<1024)throw new RuntimeException('DBバックアップに失敗したため更新を中止しました。');
    chmod($destination,0600);
}

function pesticideWidenColumns(PDO $db,array $tables): void {
    $changes=[];
    foreach($tables as $table=>$data){
        $q=$db->prepare('SELECT TRIM(RF.RDB$FIELD_NAME), F.RDB$CHARACTER_LENGTH FROM RDB$RELATION_FIELDS RF JOIN RDB$FIELDS F ON F.RDB$FIELD_NAME=RF.RDB$FIELD_SOURCE WHERE RF.RDB$RELATION_NAME=?');$q->execute([strtoupper($table)]);$lengths=$q->fetchAll(PDO::FETCH_KEY_PAIR);$q->closeCursor();
        $columns=[];for($i=1;$i<count($data['headers']);$i++)$columns[]='F'.$i;$columns=[...$columns,'SEARCH_NAME','SEARCH_CROP','SEARCH_TARGET'];
        foreach($columns as $i=>$column){if(!isset($lengths[$column]))throw new RuntimeException('既存DBの列構成が一致しません。');if($data['maxima'][$i]>(int)$lengths[$column])$changes[]='ALTER TABLE '.strtoupper($table).' ALTER '.$column.' TYPE VARCHAR('.max(16,$data['maxima'][$i]).') CHARACTER SET UTF8';}
    }
    if(!$changes)return;
    $db->beginTransaction();try{foreach($changes as $sql)$db->exec($sql);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function pesticideRunUpdate(): array {
    $config=pesticideConfig();$dir=$config['storage'];$lock=fopen($dir.'/update.lock','c');
    if(!$lock)throw new RuntimeException('更新ロックを開けません。');
    if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new RuntimeException('ほかの画面で更新中です。');}
    $db=null;
    try{
        pesticideProgress('running','公式配布ページから最新版を確認しています。');
        $links=pesticideSourceLinks(pesticideDownload($config['source'],2*1024*1024));
        $work=$dir.'/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));if(!mkdir($work,0700))throw new RuntimeException('更新作業フォルダーを作成できません。');
        $files=[];$hashes=[];
        foreach($links['urls'] as $i=>$url){pesticideProgress('running','公式CSVを取得しています（'.($i+1).'/3）。');$bytes=pesticideDownload($url,20*1024*1024);$name=basename(parse_url($url,PHP_URL_PATH));$path=$work.'/'.$name;
            if(file_put_contents($path,$bytes)!==strlen($bytes))throw new RuntimeException('取得データを保存できません。');chmod($path,0600);$files[]=$path;$hashes[$name]=hash('sha256',$bytes);unset($bytes);}
        $db=pesticideConnection();$old=pesticideDataset($db);
        if(($old['sha256']??null)===$hashes){pesticideProgress('complete','公式配布データは収録済みと同じです。更新は不要です。');return ['unchanged'=>true,'dataset'=>$old];}
        pesticideProgress('running','CSVの全行と登録番号の整合性を検証しています。');
        $registrations=[];$id=1;$product=pesticidePrepareCsv($files[0],$work.'/product.jsonl',fieldLabels($db,'product'),$registrations,$id);
        $id=1;$application=pesticidePrepareCsv($files[1],$work.'/application1.jsonl',fieldLabels($db,'application'),$registrations,$id);
        $second=pesticidePrepareCsv($files[2],$work.'/application2.jsonl',$application['headers'],$registrations,$id);
        $application['count']+=$second['count'];foreach($second['maxima'] as $i=>$max)$application['maxima'][$i]=max($application['maxima'][$i],$max);
        $oldProducts=(int)$db->query('SELECT COUNT(*) FROM PRODUCT')->fetchColumn();$oldApplications=(int)$db->query('SELECT COUNT(*) FROM APPLICATION')->fetchColumn();
        if(count($registrations)<1000||$product['count']<max(1000,$oldProducts*0.5)||$application['count']<max(10000,$oldApplications*0.5))throw new RuntimeException('取得件数が想定より少ないため更新を中止しました。');
        pesticideProgress('running','反映前の日報・農薬の統合DBをバックアップしています。');pesticideBackup($work.'/before.fbk');
        pesticideWidenColumns($db,['product'=>$product,'application'=>$application]);
        $version=$links['version'];$year=2018+(int)substr($version,1,2);$month=(int)substr($version,3,2);$day=(int)substr($version,5,2);
        if(!checkdate($month,$day,$year))throw new RuntimeException('公式データの版名を確認できません。');
        $metadata=['version'=>$version,'releaseDate'=>sprintf('%04d-%02d-%02d',$year,$month,$day),'updatedAt'=>gmdate('c'),'source'=>$config['source'],'urls'=>$links['urls'],'sha256'=>$hashes,'registrations'=>count($registrations),'products'=>$product['count'],'applications'=>$application['count']];
        $db->beginTransaction();
        $db->exec('DELETE FROM APPLICATION');$db->exec('DELETE FROM PRODUCT');$db->exec('DELETE FROM REGISTRATION');
        $q=$db->prepare('INSERT INTO REGISTRATION (ID) VALUES (?)');foreach(array_keys($registrations) as $number)$q->execute([$number]);
        foreach(['product'=>$product,'application'=>$application] as $table=>$data){
            $columns=['ID','REGISTRATION_ID'];for($i=1;$i<count($data['headers']);$i++)$columns[]='F'.$i;$columns=[...$columns,'SEARCH_NAME','SEARCH_CROP','SEARCH_TARGET'];
            $q=$db->prepare('INSERT INTO '.strtoupper($table).' ('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')');
            $paths=$table==='product'?[$work.'/product.jsonl']:[$work.'/application1.jsonl',$work.'/application2.jsonl'];$processed=0;
            foreach($paths as $path){$stream=fopen($path,'rb');try{while(($line=fgets($stream))!==false){$row=json_decode($line,true,32,JSON_THROW_ON_ERROR);$q->execute($row);if(++$processed%5000===0)pesticideProgress('running',($table==='product'?'登録基本部':'適用情報').'をDBへ反映中：'.number_format($processed).' / '.number_format($data['count']).'件');}}finally{fclose($stream);}}
            if($processed!==$data['count']||(int)$db->query('SELECT COUNT(*) FROM '.strtoupper($table))->fetchColumn()!==$data['count'])throw new RuntimeException('DBへの反映件数が一致しません。');
        }
        $q=$db->prepare('UPDATE OR INSERT INTO AGRIS_UPDATE_INFO (ID,JSON_DATA) VALUES (1,?) MATCHING (ID)');$q->execute([json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        $db->commit();pesticideProgress('complete','農薬データを更新しました。');return ['unchanged'=>false,'dataset'=>$metadata];
    }catch(Throwable $e){if($db?->inTransaction())$db->rollBack();pesticideProgress('failed','更新を完了できませんでした。現在の収録情報を確認してから再実行してください。');throw $e;}
    finally{flock($lock,LOCK_UN);fclose($lock);}
}
