<?php
// Outside the public document root. Provision explicitly before first use.
return [
    'storage'=>getenv('AGRINOTE_SETUP_DIR') ?: dirname(__DIR__).'/var/setup',
    'isql'=>getenv('AGRINOTE_ISQL') ?: '/opt/firebird/bin/isql',
    'database_directory'=>'/var/firebird',
];
