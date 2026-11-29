<?php
require_once __DIR__.'/../../config/db.php';
require_once __DIR__.'/../../includes/setup.php';
if(setupPending()){header('Location: setup.php');exit;}
require_once __DIR__.'/../../includes/auth.php';
if(session_status()!==PHP_SESSION_ACTIVE){
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    $params=session_get_cookie_params();$params['secure']=true;$params['httponly']=true;$params['samesite']='Lax';session_set_cookie_params($params);
    session_start();
}
enforceDatabaseSessionEpoch();
if(!defined('AGRINOTE_SKIP_REMEMBER')||!AGRINOTE_SKIP_REMEMBER)rememberRestore();
