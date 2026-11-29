# AgriNote セットアップ手順

対象: Linux / Apache / PHP 8.2以上 / Firebird 5。日報、栽培プランナー、予定カレンダー、ログイン保持を同じ日報DBにセットアップします。農薬検索も同じDBに統一します。

## ブラウザーからセットアップする場合（推奨）

1. Firebird本体・PHP拡張・Apacheを準備し、アプリの現在のソース一式を配置します。公開先は `public/` だけにしてください。新規導入ではFirebirdが書き込めるDB保存ディレクトリを準備します。isqlが利用できる場合はブラウザーから空DBを作成できます。
2. 非公開の設定保存先を準備し、PHP-FPMの実行ユーザーでセットアップコードを発行します。

```bash
sudo install -d -o www-data -g www-data -m 0700 /var/www/agrinote/var/setup
cd /var/www/agrinote
sudo -u www-data php tools/prepare-web-setup.php
```

3. 表示されたコードを控え、HTTPSの `/agrinote/` または `/agrinote/setup.php` を開きます。ログインを含む共通セッションを使う画面は、有効化中だけセットアップへ案内します。コードをURLに付けたり、他人と共有したりしないでください。
4. コードを入力し、動作環境がすべて「利用可能」であることを確認します。
5. 日報DBのホスト・ポート・ファイルパス・ユーザー・パスワードを入力し、接続テストを行います。空DBなら新規モード、既存の日報DBなら更新モードになります。新規DB自体も作成する場合は「新しい空DBを作成する」を選択します。作成先は localhost / 127.0.0.1 のポート3050、`/var/firebird/` 直下に限定し、既存ファイルは置換しません。
6. 新規導入では管理者名と12～72バイトのパスワードを設定します。既存環境ではバックアップ取得・書き込み停止を確認し、既存管理者で認証します。
7. 実行すると必要なテーブルと初期レコードを作成し、接続設定を保存してセットアップをロックします。ログイン画面から利用を開始します。

農薬検索用の空テーブルも日報DBに作成します。追加のDB接続設定は不要です。OSパッケージのインストールと公式データの取得は、この画面からは行いません。

設定は既定で `public/` の外にある `var/setup/` に保存されます。`database.json` にDB認証情報、`installed.json` に完了記録を保存し、各ファイルは0600です。保存先を変える場合はCLIとPHP-FPMの両方に同じ `AGRINOTE_SETUP_DIR` を設定してください。このディレクトリをWeb公開しないでください。

`installed.json` がある限り再実行できません。更新のために安易に削除しないでください。既存環境に配置するだけではセットアップは有効になりません。準備コマンドを実行した時点で有効になります。既存環境で有効にする際は、事前にバックアップを取り、利用者の書き込みを停止してください。

セットアップを中止する場合はPHP-FPMへのアクセスを止めてから `enabled.json` を非公開の別の場所へ退避し、アクセスを再開します。接続設定や完了記録は削除しません。発行済みコードを紛失した場合も同様に有効化ファイルを退避し、準備コマンドを再実行して新しいコードを発行します。

PHP-FPMの既存の `AGRINOTE_DB_*` 環境変数は保存設定より優先されます。異なる接続先を入力した場合は実行を拒否します。先に環境変数を揃えるか、保存設定を利用する構成へ変更してください。DBパスはLinuxの絶対パス、DBホストはホスト名またはIPv4で指定します。HTTPSを終端するリバースプロキシがある場合は、信頼できるプロキシからの接続だけを対象にWebサーバー側でHTTPS状態を正しく設定してください。

DDLは段階的に確定します。途中失敗時、管理者まで作成済みなら接続を設定し直して既存モードで続行できます。管理者未作成の新規DBは、原因を修正し、その新規DBだけを退避して空DBからやり直してください。セットアップ画面は180秒、認証状態は30分を上限とします。

### 空DBだけを事前作成する例（画面からの作成が使えない場合）

Firebirdが起動しており、対象パスが未使用であることを確認して実行します。`setup-new.sh` はCLIで初期データまで作成する別の方法なので、ブラウザー方式では実行しません。

```bash
export ISC_USER=SYSDBA
read -r -s -p 'Firebird password: ' ISC_PASSWORD; echo
export ISC_PASSWORD
/opt/firebird/bin/isql -b <<'SQL'
CREATE DATABASE 'localhost:/var/firebird/agri.fdb' DEFAULT CHARACTER SET UTF8;
QUIT;
SQL
unset ISC_PASSWORD
```

## 作成されるレコード

`tools/setup-database.php --new` は次を登録します。

- 管理者1名（初期ユーザー名 `admin`。パスワードは実行時に指定し、ハッシュだけを保存）
- 作業内容8件（播種・定植・施肥・農薬散布・管理・収穫・出荷・除草）

品目・品種・作型（栽培テンプレート）の初期データは登録しません。

ユーザーと作付けの自動採番も作成します。実際の圃場・品目・品種は導入後にマスタ保守から登録してください。作付け、日報、作業予定、農薬使用記録は空の状態です。プランナーの品目と日報の品目マスタは用途が異なり、自動で対応付けません。

## 1. 配置と前提条件

必要なPHP拡張: `pdo_firebird`, `mbstring`, `intl`, `curl`, `zip`。PHP CLIとPHP-FPMの両方で有効にします。Firebird付属の `isql`, `gbak`, `gfix` が必要です。既存サーバーでは `/opt/firebird/bin/` にあります。パッケージ名やFPMサービス名はOSのPHPバージョンに合わせてください。

アプリの `public/`, `includes/`, `config/`, `database/`, `tools/setup-database.php`, `tools/setup-new.sh` を `/var/www/agrinote/` 以下に同じ構成で配置します。`tmp/`、実DB、バックアップ、PDF、ローカル実行環境は公開先へコピーしません。Web公開先は **publicだけ** です。

```bash
sudo install -d -o firebird -g firebird -m 0750 /var/firebird
sudo install -d -o www-data -g www-data -m 0700 \
  /var/lib/agrinote/ai /var/lib/agrinote/pesticides
cd /var/www/agrinote
php tools/setup-database.php --check
```

`--check` は同梱DDLを検証します。DB接続・書き込みは行いません。

## 2. 新規導入（既存データがない場合のみ）

Firebirdを起動し、`/var/firebird/agri.fdb` が存在しない状態で実行します。

```bash
cd /var/www/agrinote
bash tools/setup-new.sh
```

Firebirdのパスワードと新管理者パスワードを非表示で入力します。既存DBがあれば停止します。isqlの場所が異なる場合は `AGRINOTE_ISQL=/path/to/isql-fb bash tools/setup-new.sh` とします。実行ユーザーにはアプリの読み取り権限と localhost:3050 への接続が必要です。DBファイルはFirebirdサーバーが作成します。

DB作成済みでテーブルだけが空の場合は、次でも実行できます。

```bash
export AGRINOTE_DB_DSN='firebird:dbname=localhost:/var/firebird/agri.fdb;charset=UTF8'
export AGRINOTE_DB_USER=SYSDBA
read -r -s -p 'Firebird password: ' AGRINOTE_DB_PASSWORD; echo
export AGRINOTE_DB_PASSWORD
read -r -s -p 'New administrator password: ' AGRINOTE_SETUP_ADMIN_PASSWORD; echo
export AGRINOTE_SETUP_ADMIN_PASSWORD
php tools/setup-database.php --new
unset AGRINOTE_SETUP_ADMIN_PASSWORD AGRINOTE_DB_PASSWORD
```

既定パスワードは配布しません。`AGRINOTE_SETUP_ADMIN_USER` で管理者名を変更できます。失敗時は終了コード1になります。DDLは段階ごとに確定するため全体のロールバックはありません。新規導入が途中で失敗した場合、原因を修正し、その新規DBだけを退避して空DBからやり直してください。`--upgrade` は失敗した新規導入の代用ではありません。

## 3. 既存環境の更新

この手順は現在の本番DBなど、既に基本テーブルがある場合に使います。ログイン中ユーザーの書き込みを止め、先に日報DBとアプリ、非公開設定をバックアップしてください。DB稼働中のファイルコピーではなく `gbak` を使用します。以下の保存先は実行ユーザーだけが読める場所にします。

```bash
umask 077
export ISC_USER=SYSDBA
read -r -s -p 'Firebird password: ' ISC_PASSWORD; echo
export ISC_PASSWORD
/opt/firebird/bin/gbak -b localhost:/var/firebird/agri.fdb "$HOME/agri-before-$(date +%Y%m%d-%H%M%S).fbk"
export AGRINOTE_DB_USER="$ISC_USER" AGRINOTE_DB_PASSWORD="$ISC_PASSWORD"
php /var/www/agrinote/tools/setup-database.php --upgrade
unset ISC_PASSWORD AGRINOTE_DB_PASSWORD
```

不足する追加テーブル・インデックスだけを追加します。品目・品種・作型は登録しません。既存ユーザー・パスワード・マスタ・日報・保存済みプラン・編集済みテンプレートは上書きしません。既存の自動採番は変更しません。基本テーブルが不足している場合は停止します。既存列の型変更や壊れたスキーマの修復は対象外です。

更新は一部確定後に失敗する可能性があります。原因を直して `--upgrade` を再実行できます。アプリを元に戻す必要がある場合は書き込みを止め、退避したソース・設定と対応するgbakバックアップを復元してください。詳細は `BACKUP-RESTORE.md` を参照します。

## 4. Webサーバーと秘密情報

Apacheの既存HTTPS VirtualHost内に `/agrinote/` → `/var/www/agrinote/public/` のAliasとDirectory許可を設定し、そのディレクトリのPHPを実際のPHP-FPMソケットへ接続します。設定確認 `apachectl configtest` 後に再読み込みします。ソース全体をDocumentRootにしないでください。

`config/db.php` は `AGRINOTE_DB_DSN`, `AGRINOTE_DB_USER`, `AGRINOTE_DB_PASSWORD` を参照します。**CLIのexportはPHP-FPMへ引き継がれません。** 専用FPMプール等の非公開設定にも同じ接続情報を設定してFPMを再読み込みしてください。FPM設定はrootのみ読み書き可能にし、実パスワードをソースや公開ファイルへ保存しません。既存の `config/db.php` の認証情報も無断で置き換えません。

AIキーは管理者のAI設定画面から登録します。`/var/lib/agrinote/ai/settings.json` はバックアップを含め非公開で管理します。DBバックアップ管理機能は別途 `BACKUP-RESTORE.md` のディレクトリ権限と設定を行ってから有効にしてください。

## 5. 農薬データも日報DBに統一

日報の `agri.fdb` に `REGISTRATION`, `PRODUCT`, `APPLICATION`, `AGRIS_METADATA`, `AGRIS_UPDATE_INFO` を作成します。`AGRIS_METADATA` の2件はCSV列名を記述する技術的なメタデータです。初期の農薬製品・適用情報は0件であり、品目・品種・作型の初期データも登録しません。

新規導入後は管理者で農薬検索画面を開き、「最新データを取得して更新」でFAMIC公式CSVを取得します。空のDBへの初回取り込みにも対応します。更新前のバックアップには日報を含む統合DB全体を保存します。

既存の別DB `agris.fdb` から統合する場合は、`PESTICIDE-UNIFICATION.md` の移行手順を使用してください。単に新バージョンを配置する前に、バックアップとデータ移行が必要です。旧DBと旧接続設定は移行元として保持し、統合後の通常運用では参照しません。

## 6. 導入後の確認

1. HTTPSのログイン画面で初期管理者のログイン・ログアウトを確認。
2. マスタ保守で実際の圃場、品目、品種を登録し、作付けを追加。
3. 栽培プランナーが未登録の状態で開くことを確認し、必要な品目・作型をAI作成・登録してから保存を確認。
4. 保存したプランから作業予定を追加し、ホームの予定カレンダーを確認。
5. 「ログインしたままにする」を選択し、ブラウザー再起動後のログイン保持とログアウトを確認。
6. 農薬検索・最新データ更新・選択した製品の日報マスタ登録を確認。

検証用の記録を作成した場合は、検証用と分かる名前で登録し、確認後に画面から削除してください。

## スクリプトの検証結果

初期データの対象を作業内容だけに変更後、一時DBで管理者1名・作業内容8件を確認しました。日報の品目・品種、およびプランナーの品目・作型が新規導入後と更新の再実行後にいずれも0件であることを確認済みです。

農薬DB統合後は、同じセットアップで農薬検索用の空テーブルも作成すること、FAMIC公式CSVを初回取得できることを一時DBで確認済みです。本番の農薬DB移行と接続統一は完了しています。ブラウザー用セットアップ画面の本番有効化は行っていません。

ブラウザー版は同サーバーの本番とは別のディレクトリ・一時DB・ループバック接続専用PHPサーバーでHTTPフローを検証しました。DBの新規作成、既存ファイルの上書き拒否、コード認証、CSRF拒否、管理者パスワード確認、秘密設定0600保存、完了後ロック、通常画面への復帰、既存DBの判定と既存管理者認証を確認済みです。テスト用ルーターでHTTPS状態を設定しており、新しい公開先の実TLS構成やブラウザー描画は未検証です。本番アプリへの配置・セットアップ有効化は行っていません。

2026年11月29日、サーバーのFirebird 5 / PHP 8.4環境で、本番DBとは別の一時DBを使って検証しました。23件のテーブル・インデックスDDL、管理者のパスワードハッシュ、初期レコード件数、ユーザー・作付けの自動採番、更新2回の再実行、既存DBへの新規実行の拒否を確認済みです。検証DBは削除済みです。シェルスクリプトは `bash -n` で確認しています。Webサーバー新規構築からブラウザー操作までの一貫した導入試験は行っていません。
