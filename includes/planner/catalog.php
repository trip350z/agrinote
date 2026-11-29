<?php
declare(strict_types=1);

function plannerCrops(PDO $pdo): array {
    $crops = [];
    foreach ($pdo->query('SELECT CROP_KEY, JSON_DATA FROM VP_CROPS ORDER BY SORT_ORDER, CROP_KEY')->fetchAll() as $row) {
        $data = $row['json_data'];
        if (is_resource($data)) $data = stream_get_contents($data);
        $crops[trim($row['crop_key'])] = json_decode($data, true, 32, JSON_THROW_ON_ERROR);
    }
    return $crops;
}

function plannerCatalog(PDO $pdo): array {
    $catalog = [];
    foreach (plannerCrops($pdo) as $key => $crop) {
        foreach ($crop['profiles'] as $profile => $template) {
            $catalog[$key][$profile] = array_column($template['tasks'], 'id');
        }
    }
    return $catalog;
}

function plannerCurrentCrops(PDO $pdo): array {
    $legacy = plannerCrops($pdo);
    $current = $legacy;
    $seen = [];
    foreach ($pdo->query('SELECT * FROM VP_TEMPLATES')->fetchAll() as $row) {
        $entry = templateRow($row);
        $crop = $entry['cropKey']; $profile = $entry['profileKey'];
        if (!isset($current[$crop]['profiles'][$profile])) throw new RuntimeException('Unknown template');
        $current[$crop]['profiles'][$profile] = validateTemplate($entry['template']);
        $seen[$crop][$profile] = true;
    }
    foreach ($current as $key => $crop) {
        foreach ($crop['profiles'] as $profile => $_) {
            if (empty($seen[$key][$profile])) throw new RuntimeException('栽培工程のDB登録が不足しています。');
        }
    }
    return ['crops'=>$current, 'legacy'=>$legacy];
}
