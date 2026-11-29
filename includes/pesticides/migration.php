<?php
declare(strict_types=1);
require_once __DIR__.'/schema.php';
require_once __DIR__.'/update.php';

function pesticideTableDigest(PDO $db,string $table):array {
    if(!in_array($table,['REGISTRATION','PRODUCT','APPLICATION','AGRIS_METADATA','AGRIS_UPDATE_INFO'],true))throw new InvalidArgumentException('Invalid migration table');
    $order=$table==='AGRIS_METADATA'?'TABLE_NAME':'ID';
    $q=$db->query("SELECT * FROM $table ORDER BY $order");$hash=hash_init('sha256');$count=0;
    while($row=$q->fetch(PDO::FETCH_NUM)){
        foreach($row as &$value)if(is_resource($value))$value=stream_get_contents($value);unset($value);
        hash_update($hash,json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");$count++;
    }
    $q->closeCursor();return ['count'=>$count,'sha256'=>hash_final($hash)];
}

// Caller holds the updater lock and has backed up both databases before this call.
function pesticideMigrateDatabase(PDO $source,PDO $target):array {
    foreach([$source,$target] as $db)$db->setAttribute(PDO::ATTR_CASE,PDO::CASE_NATURAL);
    $sourceName=$source->query('SELECT MON$DATABASE_NAME FROM MON$DATABASE')->fetchColumn();
    $targetName=$target->query('SELECT MON$DATABASE_NAME FROM MON$DATABASE')->fetchColumn();
    if($sourceName===$targetName)throw new RuntimeException('移行元と移行先が同じDBです。');
    $tables=['REGISTRATION','PRODUCT','APPLICATION','AGRIS_METADATA','AGRIS_UPDATE_INFO'];
    $source->beginTransaction();
    try {
        $digests=[];foreach($tables as $table)$digests[$table]=pesticideTableDigest($source,$table);
        if(!$digests['PRODUCT']['count'] || !$digests['APPLICATION']['count'])throw new RuntimeException('移行元の農薬データが空です。');
        pesticideEnsureSchema($target);
        $populated=false;
        foreach(['REGISTRATION','PRODUCT','APPLICATION','AGRIS_UPDATE_INFO'] as $table)if((int)$target->query("SELECT COUNT(*) FROM $table")->fetchColumn())$populated=true;
        if($populated){
            foreach($tables as $table)if(pesticideTableDigest($target,$table)!==$digests[$table])throw new RuntimeException('移行先に異なる農薬データがあるため、上書きを中止しました。');
            $source->commit();return ['unchanged'=>true,'tables'=>$digests];
        }
        $sizes=[];
        foreach(['product','application'] as $table){
            $headers=fieldLabels($source,$table);
            if($headers!==fieldLabels($target,$table))throw new RuntimeException('移行元と移行先の農薬列定義が一致しません。');
            $q=$source->prepare('SELECT TRIM(RF.RDB$FIELD_NAME), F.RDB$CHARACTER_LENGTH FROM RDB$RELATION_FIELDS RF JOIN RDB$FIELDS F ON F.RDB$FIELD_NAME=RF.RDB$FIELD_SOURCE WHERE RF.RDB$RELATION_NAME=?');$q->execute([strtoupper($table)]);$lengths=$q->fetchAll(PDO::FETCH_KEY_PAIR);$q->closeCursor();
            $maxima=[];for($i=1;$i<count($headers);$i++)$maxima[]=(int)($lengths['F'.$i]??0);
            foreach(['SEARCH_NAME','SEARCH_CROP','SEARCH_TARGET'] as $column)$maxima[]=(int)($lengths[$column]??0);
            if(min($maxima)<1)throw new RuntimeException('移行元の農薬列が不足しています。');
            $sizes[$table]=['headers'=>$headers,'maxima'=>$maxima];
        }
        pesticideWidenColumns($target,$sizes);
        $target->beginTransaction();
        try {
            $target->exec('DELETE FROM AGRIS_METADATA');
            foreach($tables as $table){
                $q=$source->query("SELECT * FROM $table ORDER BY ".($table==='AGRIS_METADATA'?'TABLE_NAME':'ID'));
                $row=$q->fetch(PDO::FETCH_ASSOC);if($row===false){$q->closeCursor();continue;}
                $columns=array_keys($row);foreach($columns as $column)if(!preg_match('/^[A-Z][A-Z0-9_]*$/D',$column))throw new RuntimeException('Invalid source column');
                $insert=$target->prepare("INSERT INTO $table (".implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')');
                do {
                    $values=array_values($row);foreach($values as &$value)if(is_resource($value))$value=stream_get_contents($value);unset($value);
                    $insert->execute($values);
                }while(($row=$q->fetch(PDO::FETCH_ASSOC))!==false);
                $q->closeCursor();
                if(pesticideTableDigest($target,$table)!==$digests[$table])throw new RuntimeException('移行データの件数またはハッシュが一致しません。');
            }
            $target->commit();
        }catch(Throwable $e){if($target->inTransaction())$target->rollBack();throw $e;}
        $source->commit();return ['unchanged'=>false,'tables'=>$digests];
    }catch(Throwable $e){if($source->inTransaction())$source->rollBack();throw $e;}
}
