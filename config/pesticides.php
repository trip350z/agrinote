<?php
return [
    'storage' => getenv('AGRINOTE_PESTICIDE_STORAGE') ?: '/var/lib/agrinote/pesticides',
    'gbak' => getenv('AGRINOTE_GBAK') ?: '/opt/firebird/bin/gbak',
    'source' => 'https://www.acis.famic.go.jp/ddata/index2.htm',
];
