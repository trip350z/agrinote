<?php
declare(strict_types=1);
function setupStatements(string $file): array {
    $sql = preg_replace('/--[^\r\n]*/', '', (string)file_get_contents($file));
    // These bundled DDL files contain no procedures, quoted semicolons or SET TERM.
    return array_values(array_filter(array_map('trim', explode(';', $sql)), fn($s) => $s !== '' && strtoupper($s) !== 'COMMIT'));
}
function setupExists(PDO $db, string $kind, string $name): bool {
    [$table,$column] = match($kind) {
        'TABLE'=>['RDB$RELATIONS','RDB$RELATION_NAME'],
        'INDEX'=>['RDB$INDICES','RDB$INDEX_NAME'],
    };
    $q=$db->prepare("SELECT COUNT(*) FROM $table WHERE $column=?");
    $q->execute([$name]); $found=(bool)$q->fetchColumn(); $q->closeCursor(); return $found;
}

function setupDatabase(PDO $db,string $mode,string $username="",string $password=""): array {
 if(!in_array($mode,["--new","--upgrade"],true))throw new InvalidArgumentException("Invalid setup mode");
 try {
    $root=dirname(__DIR__);
    $files=['schema-firebird.sql','cultivation-planner.sql','planner-crops.sql','pesticide-master-link.sql','work-schedules.sql','remember-login.sql'];
    $ddl=[];
    foreach($files as $file) foreach(setupStatements("$root/database/$file") as $sql) {
        if(!preg_match('/^CREATE\s+(?:DESCENDING\s+)?(TABLE|INDEX)\s+([A-Z_]+)/i',$sql,$m)) throw new RuntimeException("Unsupported DDL in $file");
        $ddl[]=[strtoupper($m[1]),strtoupper($m[2]),$sql];
    }
    if(!extension_loaded('pdo_firebird')) throw new RuntimeException('pdo_firebird is required');
    if($mode==='--new' && (strlen($password)<12 || strlen($password)>72 || !preg_match('/^[a-zA-Z0-9_.@-]{1,50}$/D',$username))) throw new RuntimeException('管理者名またはパスワード（12～72バイト）を確認してください。');
    $db->setAttribute(PDO::ATTR_CASE,PDO::CASE_NATURAL);
    $tables=(int)$db->query('SELECT COUNT(*) FROM RDB$RELATIONS WHERE COALESCE(RDB$SYSTEM_FLAG,0)=0 AND RDB$VIEW_BLR IS NULL')->fetchColumn();
    if($mode==='--new' && $tables!==0) throw new RuntimeException('--new requires an empty database; existing database was not changed');
    if($mode==='--upgrade') foreach(setupStatements("$root/database/schema-firebird.sql") as $sql) {
        preg_match('/CREATE TABLE ([A-Z_]+)/',$sql,$m);
        if(!setupExists($db,'TABLE',$m[1])) throw new RuntimeException('Missing base table '.$m[1].'; upgrade stopped');
    }
    // Commit each DDL separately: Firebird exposes new metadata after commit.
    // A failed run can be retried; existing objects are left untouched.
    foreach($ddl as [$kind,$name,$sql]) {
        if(setupExists($db,$kind,$name)) continue;
        $db->beginTransaction(); $db->exec($sql); $db->commit();
    }
    if($mode==='--new') {
        // Only these forms omit IDs. Other forms supply their master/detail IDs.
        foreach(['USERS'=>'USER_ID','CROP_PLAN'=>'PLAN_ID'] as $table=>$id) {
            $sequence='AGR_SETUP_'.$table.'_SEQ'; $trigger='AGR_SETUP_'.$table.'_BI';
            $db->beginTransaction(); $db->exec("CREATE SEQUENCE $sequence"); $db->commit();
            $db->beginTransaction();
            $db->exec("CREATE TRIGGER $trigger FOR $table ACTIVE BEFORE INSERT POSITION 0 AS BEGIN IF (NEW.$id IS NULL) THEN NEW.$id = NEXT VALUE FOR $sequence; END");
            $db->commit();
        }
        $db->beginTransaction();
        $q=$db->prepare("INSERT INTO USERS (USERNAME,PASSWORD_HASH,DISPLAY_NAME,ROLE) VALUES (?,?,?,'ADMIN')");
        $q->execute([$username,password_hash($password,PASSWORD_DEFAULT),'管理者']);
        foreach(['播種','定植','施肥','農薬散布','管理','収穫','出荷','除草'] as $i=>$name) {
            $q=$db->prepare('INSERT INTO WORK_MASTER (WORK_ID,WORK_NAME) VALUES (?,?)'); $q->execute([$i+1,$name]);
        }
        $db->commit();
    }

 require_once __DIR__.'/pesticides/schema.php';
 pesticideEnsureSchema($db);
 return ['work_contents_inserted'=>$mode==='--new'?8:0,'pesticide_database'=>'journal'];
 } catch(Throwable $e) {if($db->inTransaction())$db->rollBack();throw $e;}
}
