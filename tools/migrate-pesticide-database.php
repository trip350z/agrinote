<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/pesticides/migration.php';
$options=getopt('',['source-config:','backup-dir:','writes-stopped']);
if(!isset($options['source-config'],$options['backup-dir'],$options['writes-stopped'])){
    fwrite(STDERR,"Usage: php tools/migrate-pesticide-database.php --source-config=/etc/agris/firebird.php --backup-dir=/private/backup --writes-stopped\nStop application writes and updates before migration. The source DB is preserved.\n");exit(1);
}
umask(0077);$lock=null;
try {
    $config=pesticideConfig();$storage=$config['storage'];
    if(!is_dir($storage) && !mkdir($storage,0700,true))throw new RuntimeException('Cannot create update storage');
    $lock=fopen($storage.'/update.lock','c');
    if(!$lock || !flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Pesticide update is running');
    $backup=$options['backup-dir'];
    if(!is_dir($backup) && !mkdir($backup,0700,true))throw new RuntimeException('Cannot create backup directory');
    $settings=require $options['source-config'];
    if(!is_array($settings) || !isset($settings['dsn'],$settings['user'],$settings['password']))throw new RuntimeException('Invalid source configuration');
    $suffix=gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
    pesticideBackup($backup.'/journal-before-'.$suffix.'.fbk');
    pesticideBackup($backup.'/pesticides-source-'.$suffix.'.fbk',$settings);
    $source=new PDO($settings['dsn'],$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $result=pesticideMigrateDatabase($source,pesticideConnection());
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,$e instanceof PDOException?"DB migration failed; committed schema stages may remain. Source data was not changed.\n":$e->getMessage()."\n");exit(1);}
finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
