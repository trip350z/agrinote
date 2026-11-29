<?php
function databaseSettings() {
    require_once __DIR__.'/../includes/setup.php';
    $saved=setupRead('database');
    return [
        'dsn' => getenv('AGRINOTE_DB_DSN') ?: ($saved['dsn'] ?? 'firebird:dbname=localhost:/var/firebird/agri.fdb;charset=UTF8'),
        'user' => getenv('AGRINOTE_DB_USER') ?: ($saved['user'] ?? 'SYSDBA'),
        'password' => getenv('AGRINOTE_DB_PASSWORD') ?: ($saved['password'] ?? ''),
    ];
}
function getDB() {
    enforceDatabaseSessionEpoch();
    static $dbh = null;
    if ($dbh === null) {
        $maintenance = require __DIR__ . '/maintenance.php';
        if ($maintenance['enabled'] && is_file($maintenance['storage'] . '/restore-in-progress.lock')) {
            throw new RuntimeException('Database maintenance in progress');
        }
        $settings = databaseSettings();
        $dbh = new PDO($settings['dsn'], $settings['user'], $settings['password']);
        $dbh->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
    return $dbh;
}

function databaseSessionEpoch() {
    $config = require __DIR__ . '/maintenance.php';
    $file = $config['storage'] . '/session-epoch';
    return is_file($file) ? trim((string)file_get_contents($file)) : '';
}
function enforceDatabaseSessionEpoch() {
    if (!empty($_SESSION['user_id']) && ($_SESSION['db_epoch'] ?? '') !== databaseSessionEpoch()) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: login.php');
        exit;
    }
}
