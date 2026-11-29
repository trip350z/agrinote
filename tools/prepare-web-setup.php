<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/setup.php';
if(count($argv)!==1){fwrite(STDERR,"Usage: php tools/prepare-web-setup.php\n");exit(1);}
umask(0077);
$dir=setupDirectory();
if(is_file($dir.'/installed.json')){fwrite(STDERR,"Setup is already locked. Keep the completion marker.\n");exit(1);}
if(!is_dir($dir) && !mkdir($dir,0700,true))throw new RuntimeException('Cannot create setup directory');
$lock=fopen($dir.'/operation.lock','c');if(!$lock || !flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Setup is busy');
if(is_file($dir.'/enabled.json')){fwrite(STDERR,"Setup is already enabled. Existing token was preserved.\n");exit(1);}
$token=bin2hex(random_bytes(24));
setupWrite('enabled',['token_hash'=>hash('sha256',$token),'generation'=>bin2hex(random_bytes(16)),'created_at'=>gmdate('c')]);
echo "Web setup enabled. Open /agrinote/setup.php over HTTPS.\nSetup code (shown once): $token\n";
echo "The PHP-FPM user must own the setup directory and be able to write it.\n";
