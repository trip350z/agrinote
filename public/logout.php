<?php
define('AGRINOTE_SKIP_REMEMBER',true);
require_once __DIR__.'/includes/session.php';
try {rememberForget(getDB());} catch(Throwable $e) {error_log('Remember logout: '.get_class($e));rememberClearCookie();}
$_SESSION=[];
if(ini_get('session.use_cookies')){$params=session_get_cookie_params();setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);}
session_destroy();
header('Location: login.php');exit;
