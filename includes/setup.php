<?php
declare(strict_types=1);
function setupDirectory():string {return (require __DIR__.'/../config/setup.php')['storage'];}
function setupPending():bool {return is_file(setupDirectory().'/enabled.json') && !is_file(setupDirectory().'/installed.json');}
function setupRead(string $name):array {
    $path=setupDirectory().'/'.$name.'.json';
    return is_file($path)?json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR):[];
}
function setupWrite(string $name,array $value):void {
    $dir=setupDirectory();$temp=tempnam($dir,'.setup-');
    if($temp===false)throw new RuntimeException('設定保存先に書き込めません。');
    try {
        if(!chmod($temp,0600) || file_put_contents($temp,json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))===false || !rename($temp,$dir.'/'.$name.'.json'))throw new RuntimeException('設定を保存できません。');
    } finally {if(is_file($temp))unlink($temp);}
}
function setupConnection(array $input):array {
    $host=trim((string)($input['host']??''));$port=(string)($input['port']??'3050');$path=trim((string)($input['path']??''));$user=trim((string)($input['user']??''));$password=(string)($input['password']??'');
    if(!preg_match('/^[a-zA-Z0-9.-]{1,253}$/D',$host) || !ctype_digit($port) || (int)$port<1 || (int)$port>65535 || !preg_match('~^/[a-zA-Z0-9_./-]+[.]fdb$~D',$path) || str_contains($path,'..') || $user==='' || strlen($user)>63 || strlen($password)>1024)throw new RuntimeException('DBホスト・ポート・絶対パス・ユーザーを確認してください。');
    return ['dsn'=>"firebird:dbname=$host/".(int)$port.":$path;charset=UTF8",'user'=>$user,'password'=>$password];
}
function setupConnect(array $settings):PDO {return new PDO($settings['dsn'],$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
function setupCanCreateDatabase():bool {
    $config=require __DIR__.'/../config/setup.php';
    return function_exists('proc_open') && is_executable($config['isql']);
}
function setupCreateDatabase(array $input,array $settings):void {
    if(setupConnection($input)!==$settings)throw new RuntimeException('DB接続設定を確認してください。');
    $config=require __DIR__.'/../config/setup.php';
    if(!setupCanCreateDatabase() || !in_array($input['host']??'',['localhost','127.0.0.1'],true) || (string)($input['port']??'')!=='3050' || dirname($input['path']??'')!==$config['database_directory'])throw new RuntimeException('DB作成は同じサーバーの標準ポートと指定ディレクトリに限定されています。空DBを事前に作成する方法も利用できます。');
    // isql CREATE DATABASE refuses an existing target. No RECREATE, DROP or shell.
    $env=getenv();$env['ISC_USER']=$settings['user'];$env['ISC_PASSWORD']=$settings['password'];
    $process=proc_open([$config['isql'],'-b'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$env,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('DB作成ツールを起動できません。');
    fwrite($pipes[0],"CREATE DATABASE 'localhost:".$input['path']."' DEFAULT CHARACTER SET UTF8;\nQUIT;\n");fclose($pipes[0]);
    stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$deadline=microtime(true)+20;
    do {
        // Drain output but do not expose database diagnostics or credentials.
        stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);
        $status=proc_get_status($process);
        if(!$status['running'])break;
        usleep(100000);
    } while(microtime(true)<$deadline);
    if($status['running'])proc_terminate($process);
    fclose($pipes[1]);fclose($pipes[2]);$closed=proc_close($process);
    $exit=$status['exitcode']>=0?$status['exitcode']:$closed;
    if($status['running'] || $exit!==0)throw new RuntimeException('DBを新規作成できませんでした。既存ファイル、DB認証情報、Firebirdのディレクトリ権限を確認してください。既存DBは置き換えません。');
}
function setupEnvironment():array {
    $checks=['PHP 8.2以上'=>version_compare(PHP_VERSION,'8.2.0','>=')];
    foreach(['pdo_firebird','mbstring','intl','curl','zip'] as $extension)$checks['PHP '.$extension]=extension_loaded($extension);
    $checks['非公開設定の保存権限']=is_dir(setupDirectory()) && is_writable(setupDirectory());
    return $checks;
}
