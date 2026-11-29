<?php
declare(strict_types=1);
// Empty business tables; the two metadata rows describe the official CSV fields.
function pesticideEnsureSchema(PDO $db):void {
    $root=dirname(__DIR__,2);
    $sql=preg_replace('/--[^\r\n]*/','',(string)file_get_contents($root.'/database/pesticides.sql'));
    foreach(array_filter(array_map('trim',explode(';',$sql))) as $statement){
        if(!preg_match('/^CREATE TABLE ([A-Z_]+)/',$statement,$m))throw new RuntimeException('Invalid pesticide DDL');
        $q=$db->prepare('SELECT COUNT(*) FROM RDB$RELATIONS WHERE RDB$RELATION_NAME=?');$q->execute([$m[1]]);$exists=(bool)$q->fetchColumn();$q->closeCursor();
        if($exists)continue;
        $db->beginTransaction();try{$db->exec($statement);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    $labels=json_decode((string)file_get_contents($root.'/database/pesticide-fields.json'),true,32,JSON_THROW_ON_ERROR);
    $db->beginTransaction();
    try {
        foreach($labels as $table=>$fields){
            $q=$db->prepare('SELECT FIELD_LABELS FROM AGRIS_METADATA WHERE TABLE_NAME=?');$q->execute([$table]);$exists=$q->fetchColumn();$q->closeCursor();
            if($exists!==false)continue;
            $q=$db->prepare('INSERT INTO AGRIS_METADATA (TABLE_NAME,FIELD_LABELS) VALUES (?,?)');$q->execute([$table,json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
