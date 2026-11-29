<?php
declare(strict_types=1);
// CLI only. Never place a password in command-line arguments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/db.php';

require_once dirname(__DIR__) . '/includes/setup_database.php';

try {
    $mode=$argv[1] ?? '--help';
    if (!in_array($mode,['--new','--upgrade','--check'],true) || count($argv)!==2) {
        echo "Usage: php tools/setup-database.php --new|--upgrade|--check\n";
        echo "--new: empty existing database; requires AGRINOTE_SETUP_ADMIN_PASSWORD (12+ characters).\n";
        echo "--upgrade: preserve users and data; back up and stop application writes first.\n";
        exit($mode==='--help'?0:1);
    }
    $root=dirname(__DIR__);
    $files=['schema-firebird.sql','cultivation-planner.sql','planner-crops.sql','pesticide-master-link.sql','work-schedules.sql','remember-login.sql','pesticides.sql'];
    $ddl=[];
    foreach($files as $file) foreach(setupStatements("$root/database/$file") as $sql) {
        if(!preg_match('/^CREATE\s+(?:DESCENDING\s+)?(TABLE|INDEX)\s+([A-Z_]+)/i',$sql,$m)) throw new RuntimeException("Unsupported DDL in $file");
        $ddl[]=[strtoupper($m[1]),strtoupper($m[2]),$sql];
    }
    if($mode==='--check') { echo "OK: ".count($ddl)." DDL statements; initial master data: 8 work contents only. No database connection or changes.\n"; exit; }
    $db=getDB();
    $result=setupDatabase($db,$mode,getenv('AGRINOTE_SETUP_ADMIN_USER') ?: 'admin',getenv('AGRINOTE_SETUP_ADMIN_PASSWORD') ?: '');
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\nSetup complete.\n";
} catch(Throwable $e) {
    if(isset($db) && $db->inTransaction()) $db->rollBack();
    // PDO diagnostics may contain connection information; do not print them.
    fwrite(STDERR, $e instanceof PDOException ? "Database operation failed. Check schema, permissions and connection settings; committed stages remain.\n" : $e->getMessage()."\n");
    exit(1);
}
