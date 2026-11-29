<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/planner/storage.php';
require_once __DIR__ . '/../includes/planner/templates.php';
require_once __DIR__ . '/../includes/planner/catalog.php';
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
enforceDatabaseSessionEpoch();
if (empty($_SESSION['user_id'])) { http_response_code(401); exit; }
session_write_close();
try {
    $data = plannerCurrentCrops(storageConnection(false));
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
    echo 'window.VEGETABLE_CROPS=' . json_encode((object)$data['crops'], $flags) . ';';
    echo 'window.PLANNER_LEGACY_CROPS=' . json_encode((object)$data['legacy'], $flags) . ';';
} catch (Throwable $e) {
    error_log('Planner catalog: ' . $e->getMessage());
    http_response_code(503);
}
