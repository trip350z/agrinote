<?php
// PHPとFirebirdが同じサーバー上で動作する構成向け。
// 保存先は公開ディレクトリ外に作成し、PHP/Firebird双方に必要な権限を設定する。
return [
    'enabled' => getenv('AGRINOTE_DB_MAINTENANCE') === '1',
    'gbak' => getenv('AGRINOTE_GBAK') ?: '/opt/firebird/bin/gbak',
    'gfix' => getenv('AGRINOTE_GFIX') ?: '/opt/firebird/bin/gfix',
    'storage' => getenv('AGRINOTE_BACKUP_DIR') ?: '/var/lib/agrinote/backups',
    'staging' => getenv('AGRINOTE_RESTORE_DIR') ?: '/var/firebird/agrinote-restore',
    'max_upload_bytes' => 256 * 1024 * 1024,
    'timeout_seconds' => 600,
];
