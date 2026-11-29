<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once ($argv[1] ?? dirname(__DIR__)) . '/config/db.php';
require_once ($argv[2] ?? dirname(__DIR__) . '/includes/planner') . '/storage.php';
require_once ($argv[2] ?? dirname(__DIR__) . '/includes/planner') . '/templates.php';
$seed = json_decode(file_get_contents($argv[3] ?? dirname(__DIR__) . '/database/planner-seed.json'), true, 32, JSON_THROW_ON_ERROR);
if (!$seed || count($seed) !== 11) throw new RuntimeException('Unexpected seed catalog');
$templates = [];
foreach ($seed as $crop => $data) {
    foreach ($data['profiles'] as $profile => $template) {
        $templates[] = [$crop, $profile, validateTemplate($template)];
    }
}
if (count($templates) !== 21) throw new RuntimeException('Unexpected profile count');
$pdo = getDB();
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->setAttribute(PDO::ATTR_CASE, PDO::CASE_LOWER);
$exists = $pdo->query("SELECT COUNT(*) FROM RDB\$RELATIONS WHERE RDB\$RELATION_NAME='VP_CROPS'")->fetchColumn();
if (!$exists) {
    // Firebird makes newly created table metadata available after DDL commit.
    $pdo->beginTransaction();
    $pdo->exec('CREATE TABLE VP_CROPS (CROP_KEY VARCHAR(16) CHARACTER SET ASCII NOT NULL PRIMARY KEY, SORT_ORDER INTEGER NOT NULL, JSON_DATA BLOB SUB_TYPE TEXT CHARACTER SET UTF8 NOT NULL)');
    $pdo->commit();
}
$pdo->beginTransaction();
try {
    $count=0; $order=0; $preserved=0;
    foreach ($seed as $crop => $data) {
        $q=$pdo->prepare('SELECT COUNT(*) FROM VP_CROPS WHERE CROP_KEY=?'); $q->execute([$crop]); $found=$q->fetchColumn(); $q->closeCursor();
        if (!$found) {
            $q=$pdo->prepare('INSERT INTO VP_CROPS (CROP_KEY,SORT_ORDER,JSON_DATA) VALUES (?,?,?)');
            $q->execute([$crop,$order,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        }
        $order++;
    }
    foreach ($templates as [$crop,$profile,$template]) {
        $q=$pdo->prepare('SELECT JSON_DATA FROM VP_TEMPLATES WHERE CROP_KEY=? AND PROFILE_KEY=?'); $q->execute([$crop,$profile]); $row=$q->fetch(); $q->closeCursor();
        if ($row) {
            $blob=$row['json_data']; if(is_resource($blob))$blob=stream_get_contents($blob);
            validateTemplate(json_decode($blob,true,32,JSON_THROW_ON_ERROR)); $preserved++; continue;
        }
        $q=$pdo->prepare('INSERT INTO VP_TEMPLATES (CROP_KEY,PROFILE_KEY,JSON_DATA,REVISION,EDITOR_NAME,UPDATED_AT) VALUES (?,?,?,1,?,?)');
        $q->execute([$crop,$profile,json_encode($template,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'migration',gmdate('Y-m-d H:i:s')]); $count++;
    }
    $current=plannerCurrentCrops($pdo);
    $pdo->commit();
    echo json_encode(['crops'=>count($current['crops']),'profiles'=>count($templates),'inserted'=>$count,'preserved'=>$preserved],JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
