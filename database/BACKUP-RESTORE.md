# Debian 13 / Firebird 5 バックアップ・リストア

管理画面の「メンテナンス → データベース管理」に追加。
PHPとFirebirdが同じLinuxサーバー上にあり、PDOの接続先が `localhost:/絶対パス` である構成に対応します。

## サーバーで設定する項目

`config/maintenance.php` またはPHP実行環境の環境変数で設定します。

| 環境変数 | 内容 | 既定値 |
| --- | --- | --- |
| AGRINOTE_DB_MAINTENANCE | 設定完了後に `1` で有効化 | 無効 |
| AGRINOTE_GBAK | Firebird 5のgbakの絶対パス | /usr/bin/gbak |
| AGRINOTE_GFIX | Firebird 5のgfixの絶対パス | /usr/bin/gfix |
| AGRINOTE_BACKUP_DIR | バックアップ・アップロード・ロック保存先 | /var/lib/agrinote/backups |
| AGRINOTE_RESTORE_DIR | 検証用DBを作成する専用ディレクトリ | /var/firebird/agrinote-restore |

サーバー管理者が両ディレクトリをWeb公開範囲外に作成してください。バックアップ先はPHP実行ユーザーだけに読み書きを許可。一時DB先はPHPとFirebirdの実行ユーザーが必要な作成・読み書き・削除をできるよう、専用グループ等で設定してください。FirebirdのDatabaseAccess設定で検証用DBパスが許可されている必要があります。777にはしないでください。

PHP 7.4以上、PDO Firebird、proc_openが必要です。gbak/gfixのバージョンとパスを確認してください。接続用の認証情報は既存の `config/db.php` と共通です。コマンドライン引数にはパスワードを含めません。

最大アップロードは256MB（`config/maintenance.php` で変更可能）。PHPの `upload_max_filesize`・`post_max_size` およびWebサーバーの本文サイズ上限も合わせてください。処理の上限は各コマンド600秒です。PHP-FPM / Apache / リバースプロキシのタイムアウトにも余裕を設定してください。

農薬DB統合後のバックアップには、日報・作付け・栽培プラン・農薬検索データが一緒に含まれます。農薬データ更新時の `before.fbk` もDB全体です。復元すると日報もその時点へ戻るため、農薬情報だけを戻す目的で本体DBを置き換えないでください。

## バックアップ

管理者がPOSTで実行すると、gbakで `.fbk` を作成してダウンロードします。同じバックアップがサーバーにも残ります。定期的に容量・保管期限を管理してください。

## リストア

1. AgriNoteの `.fbk` をアップロードし、現在のADMINパスワードと `RESTORE` を入力。
2. ランダム名の一時DBにgbakで復元。必要な13テーブル・列・ADMINアカウントの存在を確認。
3. アプリをメンテナンス状態にし、既存ログインを無効化。
4. gfixで新規トランザクションを停止し、既存処理の終了を最大30秒待つ。
5. `before_restore_日時_識別子.fbk` を保存。
6. 本体DBを置き換え、オンライン化と検証を実施。成功後は再ログイン。

DB全体を置き換えるためユーザー・パスワードもバックアップ時点に戻ります。復元後に使用できるADMINアカウントのパスワードを事前に確認してください。Web操作で復元するのは信頼できるAgriNoteのバックアップに限定してください。

本体置換後に失敗すると、復元前バックアップで自動復旧を試みます。プロセス強制終了・容量不足等で自動復旧できない場合もあるため、まずコピーDBで一連の操作を検証してください。実行中にPHPプロセスが停止した場合、ロックマーカーが残り、アプリは接続を停止します。

## 障害時

`restore-in-progress.lock` が残っているときは、Firebird側の状態とバックアップをサーバー管理者が確認してください。復旧済みであることを確認してからマーカーを取り除きます。処理が継続中なのに削除しないでください。`session-epoch` は削除しないでください。一時DBファイルが削除できず残っている場合は、接続がないことを確認して専用ディレクトリを清掃してください。

実サーバーでのgbak/gfix・リストアの実行試験は未実施です。この変更では実DBをバックアップ・置換していません。

公式資料: https://www.firebirdsql.org/file/documentation/html/en/firebirddocs/gbak/firebird-gbak.html
