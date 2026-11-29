<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/db.php';

function pesticideConfig(): array {return require __DIR__.'/../../config/pesticides.php';}
function pesticideConnection(): PDO {
    $settings=databaseSettings();
    return new PDO($settings['dsn'],$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
function pesticideDataset(PDO $db): ?array {
    $q=$db->query('SELECT JSON_DATA FROM AGRIS_UPDATE_INFO WHERE ID=1');$blob=$q->fetchColumn();$q->closeCursor();
    if ($blob===false) return null;
    if (is_resource($blob)) $blob=stream_get_contents($blob);
    return json_decode($blob,true,32,JSON_THROW_ON_ERROR);
}
function pesticideStatus(PDO $db): array {
    $db->beginTransaction();
    try {
        $result=['dataset'=>pesticideDataset($db),'registrations'=>(int)$db->query('SELECT COUNT(*) FROM REGISTRATION')->fetchColumn(),
            'products'=>(int)$db->query('SELECT COUNT(*) FROM PRODUCT')->fetchColumn(),'applications'=>(int)$db->query('SELECT COUNT(*) FROM APPLICATION')->fetchColumn()];
        $db->commit();
    } catch (Throwable $e) {if($db->inTransaction())$db->rollBack();throw $e;}
    $path=pesticideConfig()['storage'].'/progress.json';
    $result['progress']=is_file($path)?json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR):null;
    $lock=fopen(pesticideConfig()['storage'].'/update.lock','c');
    if (!$lock) throw new RuntimeException('更新状態を確認できません。');
    $locked=flock($lock,LOCK_EX|LOCK_NB);$result['updating']=!$locked;if($locked)flock($lock,LOCK_UN);fclose($lock);
    return $result;
}
