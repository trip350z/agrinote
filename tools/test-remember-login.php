<?php
require_once __DIR__.'/../config/db.php';require_once __DIR__.'/../includes/auth.php';
function check(bool $value,string $label):void{if(!$value)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
$selector=bin2hex(random_bytes(16));$secret=bin2hex(random_bytes(32));
check(rememberParts($selector.'.'.$secret)===[$selector,$secret],'random persistent token parsed');
check(rememberParts('invalid')===null&&rememberParts([$selector])===null,'malformed cookies rejected');
check(rememberParts($selector.'.'.str_repeat('g',64))===null,'non-hex validator rejected');
check(rememberCredential('old-hash')!==rememberCredential('new-hash'),'password changes invalidate credential fingerprint');
check(rememberConfig()['days']===30&&rememberConfig()['path']==='/agrinote/','persistence limited to application and 30 days');
