<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/setup.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
function h(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
$completed=is_file(setupDirectory().'/installed.json');
if(!$completed && !setupPending()){http_response_code(403);exit('セットアップは無効です。管理者がサーバーで prepare-web-setup.php を実行してください。');}
if(empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off'){http_response_code(403);exit('セットアップにはHTTPS接続が必要です。');}
ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
session_name('AGRINOTE_SETUP');
session_set_cookie_params(['secure'=>true,'httponly'=>true,'samesite'=>'Strict','path'=>rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/']);
session_start();
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$error='';$notice='';$enabled=$completed?[]:setupRead('enabled');
if(($_SESSION['generation']??'')!==($enabled['generation']??'') || ($_SESSION['expires']??0)<time())unset($_SESSION['authorized'],$_SESSION['db'],$_SESSION['mode']);
$checks=setupEnvironment();
if($_SERVER['REQUEST_METHOD']==='POST' && !$completed){
    $lock=fopen(setupDirectory().'/operation.lock','c');
    try {
        if(!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new RuntimeException('画面の有効期限が切れました。再読み込みしてください。');
        if(!$lock || !flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('別のセットアップ処理が実行中です。');
        if(!setupPending())throw new RuntimeException('セットアップは既に完了しています。ログイン画面へ進んでください。');
        $enabled=setupRead('enabled');
        if(($enabled['blocked_until']??0)>time())throw new RuntimeException('しばらく待ってから再試行してください。');
        if(($_POST['action']??'')==='unlock'){
            if(($enabled['blocked_until']??0)>time())throw new RuntimeException('しばらく待ってから再試行してください。');
            $code=$_POST['code']??'';
            if(!is_string($code) || !hash_equals($enabled['token_hash'],hash('sha256',$code))){
                $enabled['failures']=($enabled['failures']??0)+1;
                if($enabled['failures']>=10){$enabled['blocked_until']=time()+300;$enabled['failures']=0;}
                setupWrite('enabled',$enabled);throw new RuntimeException('セットアップコードが違います。');
            }
            session_regenerate_id(true);$_SESSION['authorized']=true;$_SESSION['generation']=$enabled['generation'];$_SESSION['expires']=time()+1800;
        } else {
            if(empty($_SESSION['authorized']))throw new RuntimeException('セットアップコードを入力してください。');
            if(in_array(false,$checks,true))throw new RuntimeException('動作環境の不足を解消してください。');
            $action=$_POST['action']??'';
            if($action==='connect'){
                unset($_SESSION['db'],$_SESSION['mode']);
                $settings=setupConnection($_POST);
                // Environment values have priority in the normal application too.
                foreach(['dsn'=>'AGRINOTE_DB_DSN','user'=>'AGRINOTE_DB_USER','password'=>'AGRINOTE_DB_PASSWORD'] as $key=>$env){
                    if(getenv($env)!==false && getenv($env)!=='' && getenv($env)!==$settings[$key])throw new RuntimeException('PHP-FPMに既存のDB環境変数が設定されています。入力内容と揃えるか、先にサーバー設定を変更してください。');
                }
                if(($_POST['create_database']??'')==='1')setupCreateDatabase($_POST,$settings);
                $db=setupConnect($settings);
                $tables=(int)$db->query('SELECT COUNT(*) FROM RDB$RELATIONS WHERE COALESCE(RDB$SYSTEM_FLAG,0)=0 AND RDB$VIEW_BLR IS NULL')->fetchColumn();
                if($tables>0){
                    require_once __DIR__.'/../includes/setup_database.php';
                    if(!setupExists($db,'TABLE','USERS') || !(int)$db->query('SELECT COUNT(*) FROM USERS')->fetchColumn())throw new RuntimeException('既存の日報DBとして確認できません。空DBか、正常な既存日報DBを指定してください。');
                }
                $_SESSION['db']=$settings;$_SESSION['mode']=$tables===0?'--new':'--upgrade';
            } elseif($action==='back'){unset($_SESSION['db'],$_SESSION['mode']);}
            elseif($action==='install'){
                if(empty($_SESSION['db']) || !in_array($_SESSION['mode']??'', ['--new','--upgrade'],true))throw new RuntimeException('DB接続を確認してください。');
                if(($_POST['confirm']??'')!=='1')throw new RuntimeException('実行内容を確認してチェックを付けてください。');
                $username=trim((string)($_POST['admin_user']??''));$password=(string)($_POST['admin_password']??'');
                $db=setupConnect($_SESSION['db']);
                if($_SESSION['mode']==='--new'){
                    if($password!==($_POST['admin_confirm']??''))throw new RuntimeException('管理者パスワードが一致しません。');
                    if(strlen($password)<12 || strlen($password)>72)throw new RuntimeException('管理者パスワードは12～72バイトで指定してください。');
                } else {
                    $q=$db->prepare("SELECT PASSWORD_HASH FROM USERS WHERE USERNAME=? AND ROLE='ADMIN'");$q->execute([$username]);$rows=$q->fetchAll(PDO::FETCH_NUM);$q->closeCursor();
                    if(count($rows)!==1 || !password_verify($password,$rows[0][0])){
                        $enabled['admin_failures']=($enabled['admin_failures']??0)+1;
                        if($enabled['admin_failures']>=5){unset($_SESSION['authorized']);$enabled['admin_failures']=0;$enabled['blocked_until']=time()+300;}
                        setupWrite('enabled',$enabled);
                        throw new RuntimeException('既存管理者の認証に失敗しました。');
                    }
                }
                set_time_limit(180);
                require_once __DIR__.'/../includes/setup_database.php';
                $result=setupDatabase($db,$_SESSION['mode'],$username,$password);
                setupWrite('database',$_SESSION['db']);
                setupWrite('installed',['completed_at'=>gmdate('c'),'mode'=>$_SESSION['mode'],'result'=>$result]);
                $_SESSION=[];session_regenerate_id(true);$completed=true;
            } else {throw new RuntimeException('操作を確認してください。');}
        }
    } catch(Throwable $e){
        $error=$e instanceof PDOException?'DB処理に失敗しました。接続情報・権限・テーブル構成を確認してください。途中まで確定したDDLは残る場合があります。':$e->getMessage();
    } finally {if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
}
$authorized=!empty($_SESSION['authorized']);$connected=!empty($_SESSION['db']);
?>
<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AgriNote 初期セットアップ</title><link rel="stylesheet" href="css/setup.css"></head><body><main>
<header><span class="brand">AGRINOTE / 164 SYSTEMS</span><h1>初期セットアップ</h1><p>データベースと最初のログインを準備します。</p></header>
<ol class="steps"><li>環境確認</li><li>DB接続</li><li>管理者・初期データ</li><li>完了</li></ol>
<?php if($error):?><p class="message error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if($notice):?><p class="message"><?=h($notice)?></p><?php endif;?>
<?php if($completed):?>
<section><h2>セットアップが完了しました</h2><p>DB接続設定を保存し、セットアップをロックしました。既存環境では従来の管理者アカウントをご利用ください。</p><a class="button" href="login.php">ログイン画面へ</a></section>
<?php elseif(!$authorized):?>
<section><h2>セットアップコードの確認</h2><p>サーバーで準備コマンドを実行したときに表示されたコードを入力してください。</p><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="unlock"><label>セットアップコード<input name="code" type="password" required autocomplete="off" maxlength="96"></label><button>セットアップを始める</button></form></section>
<?php else:?>
<section><h2>動作環境</h2><ul class="checks"><?php foreach($checks as $label=>$ok):?><li><span><?=h($label)?></span><strong class="<?=$ok?'ok':'ng'?>"><?=$ok?'利用可能':'要対応'?></strong></li><?php endforeach;?></ul><p class="muted">Firebird本体とDB保存ディレクトリは事前に準備してください。利用可能な環境では、次の画面から空DBを作成できます。</p></section>
<?php if(!$connected):?>
<section><h2>日報DBに接続</h2><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="connect"><div class="grid"><label>DBホスト<input name="host" value="localhost" required maxlength="253"></label><label>ポート<input name="port" type="number" value="3050" min="1" max="65535" required></label></div><label>DBファイルの絶対パス<input name="path" value="/var/firebird/agri.fdb" required></label><label>DBユーザー<input name="user" value="SYSDBA" required autocomplete="off"></label><label>DBパスワード<input name="password" type="password" required autocomplete="new-password" maxlength="1024"></label><?php if(setupCanCreateDatabase()):?><label class="checkbox"><input type="checkbox" name="create_database" value="1"><span>指定パスに新しい空DBを作成する（同じサーバーの /var/firebird/ 内のみ）。既存DBに接続するときはチェックしません。</span></label><?php endif;?><button>接続して内容を確認</button></form></section>
<?php else:$new=$_SESSION['mode']==='--new';?>
<section><h2><?=$new?'新規セットアップ':'既存環境の更新'?></h2><p>接続先: <?=h($_SESSION['db']['dsn'])?></p>
<?php if($new):?><p>管理者1名と作業内容8件を登録します。品目・品種・作型は空の状態で開始します。</p><?php else:?><p>登録済みデータを保持し、不足する追加テーブルを追加します。品目・品種・作型の初期データは登録しません。既存管理者で認証してください。</p><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="install"><label><?=$new?'新しい管理者のログイン名':'既存管理者のログイン名'?><input name="admin_user" value="admin" maxlength="50" required autocomplete="username"></label><label>管理者パスワード<input name="admin_password" type="password" required autocomplete="<?=$new?'new-password':'current-password'?>" <?=$new?'minlength="12" maxlength="72"':''?>></label><?php if($new):?><label>パスワードの確認<input name="admin_confirm" type="password" required autocomplete="new-password"></label><?php endif;?><label class="checkbox"><input type="checkbox" name="confirm" value="1" required><span><?=$new?'新規DBに初期データを作成することを確認しました。':'書き込みを停止し、DBとソースのバックアップを取得しました。'?></span></label><p class="muted">処理中は画面を閉じないでください。DDLは段階的に確定します。</p><button><?=$new?'セットアップを実行':'認証して更新を実行'?></button></form>
<form method="post" class="secondary"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><button name="action" value="back">DB接続を設定し直す</button></form></section>
<?php endif;?>
<section><h2>農薬データも同じDBで管理</h2><p>日報DBに農薬検索用のテーブルも作成します。追加のDB接続設定は不要です。セットアップ完了後、農薬検索画面の「最新データを取得して更新」から公式データを取り込めます。</p></section>
<?php endif;?><footer>AGRINOTE / 164 SYSTEMS　Ver. 1.0.0</footer></main></body></html>
