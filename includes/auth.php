<?php
declare(strict_types=1);

function rememberConfig():array{return require __DIR__.'/../config/auth.php';}
function rememberParts(mixed $cookie):?array {
    if(!is_string($cookie)||!preg_match('/^([a-f0-9]{32})[.]([a-f0-9]{64})$/D',$cookie,$match))return null;
    return [$match[1],$match[2]];
}
function rememberCredential(string $passwordHash):string{return hash('sha256',$passwordHash."\0".databaseSessionEpoch());}
function rememberCookie(string $value,int $expires):bool {
    $config=rememberConfig();return setcookie($config['cookie'],$value,['expires'=>$expires,'path'=>$config['path'],'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
}
function rememberClearCookie():void{rememberCookie('',time()-3600);unset($_COOKIE[rememberConfig()['cookie']]);}
function rememberSession(array $user):void {
    if(!session_regenerate_id(true))throw new RuntimeException('Session renewal failed');
    $_SESSION=[];$_SESSION['user_id']=(int)$user['USER_ID'];$_SESSION['display_name']=$user['DISPLAY_NAME'];$_SESSION['user_name']=$user['DISPLAY_NAME'];$_SESSION['role']=$user['ROLE'];$_SESSION['db_epoch']=databaseSessionEpoch();
}
function rememberForget(PDO $db):void {
    $parts=rememberParts($_COOKIE[rememberConfig()['cookie']]??null);
    if($parts){$q=$db->prepare('DELETE FROM AUTH_REMEMBER_TOKEN WHERE SELECTOR=? AND TOKEN_HASH=?');$q->execute([$parts[0],hash('sha256',$parts[1])]);}
    if(isset($_SESSION['remember_selector'],$_SESSION['user_id'])){$q=$db->prepare('DELETE FROM AUTH_REMEMBER_TOKEN WHERE SELECTOR=? AND USER_ID=?');$q->execute([$_SESSION['remember_selector'],$_SESSION['user_id']]);}
    unset($_SESSION['remember_selector']);rememberClearCookie();
}
function rememberIssue(PDO $db,array $user):void {
    rememberForget($db);$config=rememberConfig();$selector=bin2hex(random_bytes(16));$secret=bin2hex(random_bytes(32));$expires=time()+$config['days']*86400;
    $db->prepare('DELETE FROM AUTH_REMEMBER_TOKEN WHERE EXPIRES_AT<=?')->execute([gmdate('Y-m-d H:i:s')]);
    $q=$db->prepare('INSERT INTO AUTH_REMEMBER_TOKEN (SELECTOR,USER_ID,TOKEN_HASH,CREDENTIAL_HASH,EXPIRES_AT) VALUES (?,?,?,?,?)');
    $q->execute([$selector,$user['USER_ID'],hash('sha256',$secret),rememberCredential($user['PASSWORD_HASH']),gmdate('Y-m-d H:i:s',$expires)]);
    if(!rememberCookie($selector.'.'.$secret,$expires)){$db->prepare('DELETE FROM AUTH_REMEMBER_TOKEN WHERE SELECTOR=?')->execute([$selector]);throw new RuntimeException('Remember cookie was not set');}
    $_SESSION['remember_selector']=$selector;
}
function rememberRestore():void {
    if(!empty($_SESSION['user_id']))return;
    $cookie=$_COOKIE[rememberConfig()['cookie']]??null;if($cookie===null)return;$parts=rememberParts($cookie);
    if(!$parts){rememberClearCookie();return;}
    try{
        $db=getDB();$q=$db->prepare('SELECT U.USER_ID,U.DISPLAY_NAME,U.ROLE,U.PASSWORD_HASH,R.TOKEN_HASH,R.CREDENTIAL_HASH,R.EXPIRES_AT FROM AUTH_REMEMBER_TOKEN R JOIN USERS U ON U.USER_ID=R.USER_ID WHERE R.SELECTOR=?');$q->execute([$parts[0]]);$row=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
        if(!$row||!hash_equals($row[4],hash('sha256',$parts[1]))){rememberClearCookie();return;}
        if((new DateTimeImmutable($row[6],new DateTimeZone('UTC')))->getTimestamp()<=time()||!hash_equals($row[5],rememberCredential($row[3]))){$db->prepare('DELETE FROM AUTH_REMEMBER_TOKEN WHERE SELECTOR=?')->execute([$parts[0]]);rememberClearCookie();return;}
        rememberSession(['USER_ID'=>$row[0],'DISPLAY_NAME'=>$row[1],'ROLE'=>$row[2]]);$_SESSION['remember_selector']=$parts[0];
    }catch(Throwable $e){error_log('Remember login restore: '.get_class($e).' '.$e->getCode());}
}
function rememberRevokeUser(PDO $db,int $user):void{$db->prepare('DELETE FROM AUTH_REMEMBER_TOKEN WHERE USER_ID=?')->execute([$user]);}
