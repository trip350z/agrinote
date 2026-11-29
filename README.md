# AgriNote

農業の作業日報・作付け・作業予定を管理するWebアプリです。PHP / Firebird 5で動作します。

## 主な機能

- 作業日報の登録・検索・編集と週間帳票・PDF出力
- 圃場、品目、品種、肥料、農薬、除草剤のマスタ管理
- 栽培プランナーと予定カレンダー、作業日程調整の反映
- OpenAI / Geminiと連携した栽培スケジュールの作成、Tavily検索との連携
- FAMIC公式データによる農薬検索・更新、検索結果の日報マスタへの登録
- 管理者・利用者の管理、30日間のログイン保持
- ブラウザーによる初期セットアップとDBバックアップ・リストア

日報・栽培プランナー・農薬検索は同じFirebird DBを使用します。

## 動作環境

- PHP 8.2以上（本番検証: PHP 8.4）
- Firebird 5、PDO Firebird、mbstring、intl、cURL、Zip
- HTTPS対応のApache / PHP-FPM
- Firebird付属のisql、gbak、gfix

Web公開先は `public/` のみです。`config/`、`database/`、`includes/`、`tools/`、`var/` は公開しないでください。

## セットアップ

詳しくは [セットアップ手順](database/SETUP.ja.md) を参照してください。

1. Firebird・PHP・WebサーバーとDB保存先を準備します。
2. ソースを配置し、PHP-FPMが書き込める非公開の `var/setup/` を準備します。
3. `php tools/prepare-web-setup.php` をPHP-FPMの実行ユーザーで実行し、セットアップコードを発行します。
4. HTTPSの `setup.php` を開き、コード入力、DB接続、管理者登録、初期データ作成を行います。
5. 完了するとセットアップがロックされます。

業務用の初期データは **作業内容8件のみ** です。品目・品種・作型は登録しません。管理者はセットアップ時に作成します。農薬検索の空テーブルとCSV列名メタデータも作成されます。公式農薬データは導入後に管理者が取得します。

CLIでの新規導入は `tools/setup-new.sh`、既存環境の更新は `tools/setup-database.php --upgrade` に対応しています。更新前に書き込みを止め、バックアップを取得してください。

## 設定と秘密情報

日報DBの接続情報はWebセットアップで保存するか、`AGRINOTE_DB_DSN`、`AGRINOTE_DB_USER`、`AGRINOTE_DB_PASSWORD` で設定します。初期パスワードは同梱していません。Webセットアップの秘密設定は `var/setup/` に保存され、Git管理から除外されます。CLIの環境変数はPHP-FPMへ自動では引き継がれません。

AIのAPIキーは管理者の設定画面から登録します。APIキー・パスワード・実DB・バックアップ・PDF・一時ファイルはリポジトリに含めません。

`api/` は旧Node.js APIのソースです。現在のPHPアプリの通常利用では起動不要です。利用する場合は `api/` で `npm ci` を実行し、DB認証情報を環境変数で設定してください。

## ドキュメント

- [初期セットアップ](database/SETUP.ja.md)
- [農薬DBの統合・既存データの移行](database/PESTICIDE-UNIFICATION.md)
- [農薬検索と公式データ更新](database/PESTICIDES.md)
- [作業予定](database/WORK-SCHEDULES.md)
- [ログイン保持](database/REMEMBER-LOGIN.md)
- [バックアップ・リストア](database/BACKUP-RESTORE.md)

ドキュメント中のサーバーパス・導入履歴は既存環境の例です。新しい環境に合わせて設定してください。

## 確認方法

```sh
php tools/setup-database.php --check
php tools/test-remember-login.php
php tools/test-pesticide-update.php
php tools/test-pesticide-master.php
```

本番環境および検証専用DBでの確認範囲は各ドキュメントに記載しています。ブラウザー描画・実操作を未確認の項目もあります。

PDF出力には [html2pdf.js](https://ekoopmans.github.io/html2pdf.js/) 0.10.1（MIT）を使用しています。

## ライセンス

本プロジェクトは [MIT License](LICENSE) で公開しています。同梱する第三者のライブラリには、それぞれのライセンスが適用されます。
