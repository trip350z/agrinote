# 栽培プランナーの組み込み

メニューの「栽培プランナー」から開きます。AgriNoteのログインを使用し、追加ログインは不要です。予定・作型の保存は既存の `config/db.php` の接続先を使用します。

## 配置

1. データベースをバックアップします。
2. AgriNoteのFirebirdデータベースに `database/cultivation-planner.sql` を一度実行し、`VP_PLANS` と `VP_TEMPLATES` を追加します。同名テーブルが存在する場合は実行せず、定義を確認してください。
3. `public/cultivation_planner.php`、`public/planner_app.php`、`public/planner_api.php`、`public/planner-assets/`、`public/includes/navigation.php`、`includes/planner/` を同じ構成で配置します。PHP 8.1以上とPDO Firebirdが必要です。
4. 日報アプリにログインして予定を作成・保存し、再読み込み後の復元、別ユーザーからの参照、作型編集を確認します。

SQLを適用するまでは共有DBへの保存・読み出しがエラーになります。画面上の日程作成とCSV出力は利用できます。アプリのアクセス時に自動でDDLを実行することはありません。

元データは `F:\webapplications\negi-planner` の栽培プランナーです。既存プランナーの別データベースに保存された予定・作型は自動移行しません。作付け管理（CROP_PLAN）や実績の日報（WORK_LOG）への自動登録は行いません。

## 仕様

- 予定の作成、日程調整、ガント表示、比較、CSV・印刷
- 全ユーザー共有の予定保存と作型テンプレート編集
- 保存時の版番号による競合検出とCSRFチェック
- 未ログイン時は画面を拒否し、APIは401を返す
- 更新者は変更されないアカウントID（`user:ID`）で記録

## サーバーへの反映

2026年11月28日、`192.168.100.252` の `/var/www/agrinote` に配置し、`agri.fdb` に追加テーブルを作成しました。

- 公開URL: https://www.kreuzen.org/agrinote/cultivation_planner.php
- 反映前バックアップ: `/var/backups/agrinote/planner-agrinote-planner-20261128-094845/`
- DBバックアップ: 上記の `agri-before.fbk`
- 置換前ファイル: 上記の `files/`
- 確認済み: 未認証の拒否、認証後の画面・API応答、予定の保存・復元・更新、競合拒否、CSRF拒否。確認用予定とセッションは削除済みです。

ブラウザーでの見た目と操作は未確認です。既存の別プランナーDBの保存内容は移行していません。

## 全栽培スケジュールのDB化（2026年11月28日）

11品目・21作型・323工程を本番DBへ移行しました。画面は認証付きの `planner_catalog.php` からDBの内容を読み込みます。DBの読込に失敗した場合はエラーを表示し、標準ファイルでの予定作成には切り替えません。

- `VP_CROPS`: 品目名、基準日の名称、参考資料、旧形式の保存予定を復元するための初期工程。JSON形式で品目ごとに保存します。
- `VP_TEMPLATES`: 現在の作型名、適期の月、基準日の例、説明、主要工程・収穫工程の指定、全工程の名前・区分・開始終了オフセット・条件・注意事項。作型ごとのJSON形式です。
- 既存の工程編集画面から変更すると、DBへ保存され、次に作成する予定へ反映されます。作成済みの予定は従来の工程を維持します。

再移行用の元データは `database/planner-seed.json`、CLIの移行処理は `tools/import-planner-catalog.php` です。バックアップ後に `php tools/import-planner-catalog.php` を実行できます。登録済み品目・作型は上書きせず、不足分だけ登録します。`VP_CROPS` は未作成の場合のみ自動作成します。元のJavaScript定義は初回移行・回帰テスト用に残していますが、稼働中の画面からは読み込みません。

今回の反映前バックアップ: `/var/backups/agrinote/agrinote-catalog-20261128-100358/`（DBは `agri-before.fbk`、変更前ファイルは `files/`）。

実サーバーで全品目・作型・工程数、APIと配信データの一致、工程編集の反映、競合拒否、予定保存・復元を確認しました。確認用の工程変更は元の内容に戻し、確認用予定とセッションは削除しました。

## OpenAIで新しい栽培スケジュールを作成

2026年11月28日にサーバーへ反映しました。栽培プランナーの「AIで新しい栽培スケジュールを作成」から使用します。

1. 管理者でログインして「AI設定」を開き、OpenAI APIキーとモデルを保存します。初期モデルは `gpt-5-mini` です。ウェブ検索・構造化出力に対応するモデルが必要です。
2. 新しい品目、または登録済み品目を選び、地域・品種・作型・基準日・栽培条件を指定します。
3. OpenAI Responses APIのウェブ検索で資料を探し、工程案を生成します。API・検索の料金は設定したOpenAIアカウントに発生します。作成に必要な入力条件だけを送信し、既存日報やDBの認証情報は送信しません。APIには `store: false` を指定します。
4. 出典と全工程を編集画面で確認・修正し、「出典と工程の内容を確認しました」にチェックしてDBへ保存します。既存作型は上書きせず、新しい作型として追加します。
5. 登録した品目・作型を選んで予定を作成できます。編集中の予定は維持されます。

APIキーは `/var/lib/agrinote/ai/settings.json` に保存します。ディレクトリは `www-data` 所有・0700、設定ファイルは0600で、ブラウザーへキーを返しません。管理者だけが設定を更新できます。キー欄を空欄で保存すると既存キーを維持します。`config/planner_ai.php` に保存先・初期モデル・1ユーザー1日20回の作成上限を定義しています。連続生成は開始から3分あける必要があり、エラーになった試行も利用回数に含まれます。

生成結果はJSONスキーマと既存工程バリデーションで検証します。検索結果または引用情報で確認できないURLは採用しません。モデルによる日数の正確性や地域適合性までは保証しないため、使用前に出典・種袋・生育条件を確認してください。

ローカルで生成レスポンスの解析・架空出典の拒否・不正工程の拒否・利用制限など9項目を確認しました。サーバーでは認証・CSRF・管理者設定制限、新品目・既存品目への新作型登録、再送時の重複防止、予定保存・復元を確認しました。APIキーは未設定のため、実際のOpenAI呼び出しと生成内容は未確認です。ブラウザーでの見た目・操作も未確認です。

反映前バックアップ: `/var/backups/agrinote/agrinote-ai-20261128-101003/`。

実装参照: [OpenAIウェブ検索](https://developers.openai.com/api/docs/guides/tools-web-search)、[構造化出力](https://developers.openai.com/api/docs/guides/structured-outputs)。

## 独立公開設定の削除

2026年11月28日、独立版 `/planner/` と `/pesticides/`（旧 `/agris/` を含む）のApache公開設定を削除しました。`default-ssl.conf` の農薬検索用Includeと、該当する設定ファイル・有効化リンクだけを取り除いています。独立URLは404、AgriNote内のプランナー・農薬検索・作業予定は200応答を確認しました。統合機能が使うDB・接続設定と、旧アプリのファイルは保持しています。

変更前のApache設定: `/var/backups/agrinote/standalone-configs-20261128-045612/`。Apache構文検査に合格してからreloadし、サービスの稼働を確認しました。

## Geminiへの切り替え

2026年11月28日にGemini API対応を追加しました。管理者の「AI設定」でAIサービスをGeminiへ切り替え、[Google AI Studio](https://aistudio.google.com/apikey)で作成したキーを保存します。初期モデルは `gemini-3.5-flash-lite` です。OpenAIとGeminiのキーは個別に保存し、切り替えても既存キーを保持します。以前のOpenAIのみの設定形式も読み込めます。

Geminiの初期設定は「検索なし」です。AIの知識から参考案を作り、出典未確認の表示を付けます。架空の出典を補うことはありません。「ウェブ検索で出典を確認する」を有効にするとGoogle検索を使用し、APIの引用情報に存在するURLだけを採用します。検索候補のHTMLは権限を制限したiframe内に表示します。

Gemini 3.5 Flash-LiteにはAPI無料枠がありますが、Google検索のAPI利用は無料枠に含まれていません。検索を使う場合はGoogle側の課金設定と利用枠を確認してください。請求・利用条件は[Google公式の料金表](https://aistudio.google.com/docs/models/gemini-3.5-flash-lite#pricing)が基準です。

Gemini Interactions APIで構造化JSONを生成し、既存の工程検証・確認画面・DB登録処理へ接続しています。生成条件だけを送信し、`store: false` を指定します。実装参照: [構造化出力](https://aistudio.google.com/docs/structured-output)、[Google検索](https://aistudio.google.com/docs/google-search)。

切り替え時のキー保持、OpenAI旧設定との互換性、Gemini応答の解析、検索なしの出典未確認表示、引用のない出典の拒否、参考案のDB登録を確認しました。Geminiのキーは未設定のため、実際のGemini生成とブラウザー操作は未確認です。

反映前バックアップ: `/var/backups/agrinote/agrinote-gemini-20261128-142102/`。OpenAIの残高不足はAPIコード `credit_balance_exhausted` で確認し、残高・利用額制限・一時的なリクエスト制限を区別するエラー表示へ修正しています。

## GeminiとTavilyの併用

2026年11月28日、Geminiの検索サービスとしてTavilyを選べるようにしました。管理者で「AI設定」を開き、AIサービスをGemini、検索サービスをTavilyにして、[Tavily](https://app.tavily.com/)で発行したキーを保存します。Geminiのキーが登録済みなら、AIのAPIキー欄は空欄で維持できます。Tavilyのキーも空欄では登録済みの値を維持します。

作成1回につき、品目・地域・品種・作型からTavilyの `basic` 検索を1回実行し、最大6件の結果・URL・抜粋をGeminiへ渡します。`auto_parameters: false` を指定し、上位検索、自動再試行、本文取得・クロールは行いません。GeminiのGoogle検索ツールも有効にしません。

Geminiが出典として返したURLは、Tavilyから取得したURLに含まれるものだけ採用します。出典の見出しには実際の検索結果の題名を使います。資料の抜粋は根拠資料として扱い、資料内の指示は実行しないよう生成指示を設定しています。全文を直接取得した機能ではないため、資料全文を確認したと主張せず、不足情報・日数は仮設定と明記するよう指示しています。

検索で利用可能な結果がなかった場合や検索が失敗した場合、検索なしの参考案へ自動で切り替えずエラーにします。利用者は検索条件を見直すか、AI設定で検索なしを選べます。

Tavilyキーは既存の非公開設定 `/var/lib/agrinote/ai/settings.json` に別項目として保存し、APIは登録有無だけを返します。検索サービスは旧設定の検索あり／なしからGoogle／なしへ互換変換し、今回の配置で既存のキーや選択済みAIは変更していません。

無料で使用する場合はTavilyの無料プランとGeminiの無料枠を使用し、各サービスの利用枠・課金設定を確認してください。基本検索は通常1クレジットです。Gemini生成が失敗した場合も、先に成功した検索のクレジットは使用済みです。再実行時には新たに基本検索を行います。[Tavily公式仕様](https://docs.tavily.com/documentation/api-reference/endpoint/search)

基本検索の固定、空の検索結果・不正URLの拒否、Google検索ツールを有効にしないこと、検索結果にないURLの除外、キーの別保存と空欄時の保持をテストしました。サーバーでも設定API・設定欄・キーの非公開・既存のDB登録処理を確認しました。Geminiキーは登録済み、Tavilyキーは未登録だったため、実際のTavily検索からGemini生成までの通信とブラウザー操作は未確認です。

反映前バックアップ: `/var/backups/agrinote/agrinote-tavily-20261128-180055/`。
