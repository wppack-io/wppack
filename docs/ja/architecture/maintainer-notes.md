# メンテナ向け詳細メモ

AGENTS.md の作業ルールと分離した、コンポーネント固有の深掘り
リファレンス。新規タスクで触る前に該当セクションを読むと落とし穴を回避
しやすい。

## Monorepo Development Workflow

- すべてのパッケージはルート `composer.json` 経由で管理
- Self-packages は `replace` セクションで宣言
- 個別パッケージリポジトリは splitsh-lite で publish
- ディレクトリ構成の詳細: [architecture/monorepo.md](./monorepo.md)
- CI/CD: GitHub Actions
  - **push / PR (auto, 17 jobs)**: WP 7.2 × PHP {8.2-8.5} × DB
    {wpdb,sqlite,mysql,postgresql} に、マルチサイトの 1 job (PHP 8.2 ×
    wpdb、`WP_MULTISITE=1`) を加える。`ci.yml` の `prerelease` に次の WP
    を設定している間は、その smoke combo (PHP 8.2 × wpdb) が 1 つ加わる。
  - **workflow_dispatch (manual)**: full PHP × DB × WP matrix。
    Actions UI または `gh workflow run ci.yml` から実行。
  - actions は `.github/workflows/actions.lock` で commit まで固定している。
    `uses:` を変えたりワークフローを追加したら `gh actions-lock` を実行し、
    ロックファイルも一緒にコミットする(`verify-lockfile.yml` が古いロック
    ファイルを検出して失敗する)。Dependabot の PR はロックファイルも更新する。
    サービスコンテナ(mysql など)はロック対象外で、Dependabot も更新でき
    ないため digest では固定していない。
  - 同じ PR / ブランチで新しい push があると、実行中の古い run は
    キャンセルされる(`concurrency`)。手動実行は別グループなので
    push では止まらない。
  - 最低対応 WP は 7.2(管理画面が 7.2 の `@wordpress/*` パッケージに
    合わせてビルドされているため)。
    引き上げるときは README、各 `composer.json` の
    `wordpress/core-implementation`、プラグインヘッダーの
    `Requires at least`、`ci.yml` の WP 一覧をそろえて更新する。
  - 次の WP マイナーの beta が出たら `ci.yml` の `prerelease` に設定し、
    リリースされたら `stable` に移して `prerelease` を空に戻す。

## Backward Compatibility

全パッケージは `1.x` ブランチでプレリリース(設計フェーズ)のため、後方
互換性は考慮不要。API 変更、パラメータ並び替え、クラス renames、削除は
自由に行ってよい。

## Database Component Maintenance Notes

`wppack/database` はプロジェクト内で最も機能密度が高い抽象化(マルチ
エンジンドライバ層、AST ベースクエリ変換、`$wpdb` 置換 WPPackWpdb)。
変更時のルール:

- **AST-first translation.** エンジン固有のリライトは
  `Bridge/{Sqlite,PostgreSQL,AuroraDSQL}/src/Translator/*QueryTranslator.php`
  に配置。AST 変換を優先し、phpmyadmin/sql-parser の AST に形が出ない
  ケースのみ `QueryRewriter`(トークンウォーク)へ降りる。サイレント
  パススルーは禁止 ─ 未対応機能は `UnsupportedFeatureException` を投げ
  て呼出側に見せる。
- **Integration CI matrix.** MySQL / SQLite / PostgreSQL に対して wpdb
  変種 + 3 driver 変種 × 4 PHP バージョンで実行。`wpdb` 変種のみ
  merge blocker で他は `continue-on-error: true`(Query コンポーネント
  の既知失敗あり)。translator 挙動を変えたら commit 前にローカル 3 変種
  で確認:
  ```bash
  DATABASE_DSN='sqlite:///tmp/wppack_test.db' vendor/bin/phpunit --filter SqliteWpdbIntegrationTest
  DATABASE_DSN='mysql://root:password@127.0.0.1:3307/wppack_test' vendor/bin/phpunit --filter MySQLWpdbIntegrationTest
  DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit --filter PostgreSQLWpdbIntegrationTest
  ```
- **PSR-3 logger + PSR-14 events は生 bind 値を絶対に漏らさない。**
  ペイロードは `paramsSummary()`(`#0 => 'string(7)'` 型/長さ記述子)を
  通す。`WPPACK_DB_LOG_VALUES=1` はローカル開発専用。生 `$params` を
  logger context に埋めない。
- **Reader/Writer routing.** `WPPackWpdb::selectDriver()` が単一ディス
  パッチ点。SELECT vs 書き込み、トランザクション vs 平文の振り分けを
  変える場合はレプリケーション遅延影響を伴うので、二本接続に別データ
  を seed する spy-driver テストを必ず追加。
- **LiteralBinder.** `WPPackWpdb::prepare()` は本体のまま。`query()` が
  値の文字列を SQL から取り出し、ネイティブの prepared statement として
  実行する。値を貯める方式(PreparedBank)には戻さない: 入れ子の
  `prepare()` で値の順番がずれ、`count_users()` の列がつぶれ、本体の
  クエリキャッシュのキーがリクエストごとに変わった。
- **Drivers' gone-away handling.** `MySQLDriver::throwQueryError()` と
  `PostgreSQLDriver::throwQueryError()` は特定エラーコードで
  `$this->connection = null` を落とし、`ensureConnected()` 次回呼出で
  再接続させる。古いハンドルを「親切に」復元しない ─ production 呼出側
  はこの null 化に依存。
- **PostgreSQL search_path.** `PostgreSQLDriver`(および継承の
  `AuroraDSQLDriver`)は `searchPath` ctor arg / `?search_path=` DSN
  オプションを受け、connect 後に `SET search_path TO ...` を発行。
  Translator の introspection (`SHOW TABLES` / `SHOW COLUMNS`) は
  `current_schema()` を参照 ─ ハードコード `'public'` ではない。
- **Translator 例外.** `TranslationException`, `ParserFailureException`,
  `UnsupportedFeatureException`。Driver 側は `DriverException`,
  `DriverThrottledException`, `DriverTimeoutException`,
  `CredentialsExpiredException`, `ConnectionException`。すべて
  `ExceptionInterface` 実装。
- **Mocking caveats.** `AuroraDSQLDriver` / DataApi driver は
  async-aws 系パッケージ(optional)を要求。ライブ接続不要なテストは
  `ReflectionClass::newInstanceWithoutConstructor()` + プロパティ注入
  で構築(例: `tests/Bridge/AuroraDSQL/tests/OccRetryTest.php`)。

### DSN fallbacks must fail loud

DSN-driven factory (Database driver / Mailer transport / Cache adapter)
では **silent default を置かない**。理由は脅威モデル:

1. オペレータが `DATABASE_DSN=mysql://user:pass@prod-db.internal/app` を
   設定。typo や env 展開失敗で `mysql://user:pass@/app` になる。
2. 旧挙動: `$dsn->getHost() ?? '127.0.0.1'` で黙って localhost 接続。
3. ローカルに攻撃者制御の MySQL (コンテナ内、sibling tenant、
   credential-harvesting oracle) がいれば、user/pass/queries を
   そこへ送出 — exfiltration の古典パターン。

ルール:

- **host / endpoint / ARN**: `?? 'default'` 禁止。`null`/`''` なら
  `ConnectionException` (DB) / `InvalidArgumentException` (cache,
  mail) で throw。exception message に DSN のスキーム部分だけ含め、
  user/password 部は含めない。
- **username / password**: `?string` のまま driver に渡す。
  `mysqli(null, …)` / libpq `user=` 省略 / SMTP AUTH skip は `''`
  との意味が異なる — 空認証送出を招くので `?? ''` しない。
  `SesSmtpTransport` のように認証必須な transport は `?? throw` で
  明示拒否。
- **API key / secret**: `?? throw new InvalidArgumentException(...)`
  ideom (`SendGridTransportFactory` 参照)。

対応済み factory: `MySQLDriverFactory`, `PostgreSQLDriverFactory`,
`MySQLDataApiDriverFactory`, `PostgreSQLDataApiDriverFactory`,
`AuroraDSQLDriverFactory`, `MemcachedAdapterFactory`,
`NativeTransportFactory`, `SesTransportFactory`, `AzureTransportFactory`。

### Aurora DSQL: 実クラスターでの確認事項

自動テストで使用する dsqlproxy は、DSQL の構文の制限を再現しますが、
トランザクションの上限、IAM 認証、接続時間の制限は再現しません。次の項目は
AWS のドキュメントとプロキシの動作に基づく実装で、実クラスターでは未確認です。
確認した項目には、日付と結果を記録してください。

**カラムの追加**

- [ ] `ADD COLUMN` と同時に `DEFAULT` または `NOT NULL` を指定でき、既存の行にも
      値が設定されるか。追加した後の `ALTER COLUMN ... SET DEFAULT` は構文に
      含まれるが、既存の行には適用されない。`ADD COLUMN` への指定は
      [構文](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/alter-table-syntax-support.html)
      に含まれない一方、説明文には「`CREATE TABLE` と同じ構文」とある。
      既存の行にも設定される場合、行を分割して更新する処理
      (`AuroraDSQLDriver::executeInBatches()`)は不要になる。

  ```sql
  CREATE TABLE t_check (id bigint PRIMARY KEY);
  INSERT INTO t_check VALUES (1);
  ALTER TABLE t_check ADD COLUMN a int DEFAULT 1;
  ALTER TABLE t_check ADD COLUMN b int NOT NULL DEFAULT 1;
  ALTER TABLE t_check ADD COLUMN c int, ALTER COLUMN c SET DEFAULT 1;
  INSERT INTO t_check (id) VALUES (2);
  ALTER TABLE t_check ALTER COLUMN c SET NOT NULL;
  SELECT * FROM t_check ORDER BY id;  -- c は 1 行目が NULL、2 行目が 1 になる想定
  DROP TABLE t_check;
  ```

- [ ] 3,000 行を超えるテーブルへの `ADD COLUMN ... DEFAULT`(WPPack 経由)が
      完了し、すべての行に値が設定されるか。
- [ ] 1 トランザクションが 10 MiB を超えたときのエラー文が
      `transaction size limit` を含むか。含まない場合、件数を減らした再試行が
      行われない。
- [ ] `CHECK (c IS NOT NULL)` を後から追加し、`NULL` の書き込みが拒否されるか。

**接続と競合**

- [ ] IAM トークンによる接続(`admin` と、それ以外のユーザー)。
- [ ] 60 分を超えるプロセスでの再接続。
- [ ] 同じ行を同時に更新したときの再試行(`40001` / `OC000` / `OC001`)。

**クエリ変換**

- [ ] NUL バイトを含む値(シリアライズしたオブジェクト)の保存と取得。
- [ ] `JSON_VALID()`、`LAST_INSERT_ID(expr)`、`PROCESSLIST`。
- [ ] `ON UPDATE CURRENT_TIMESTAMP` のトリガー(プロキシは `CREATE TRIGGER`
      に未対応)。

**WordPress とプラグイン**

- [ ] WordPress のインストールと、投稿・メタ・オプションの保存。
- [ ] Action Scheduler の登録、実行、失敗、取り消しと、複数のワーカーによる
      同時実行。

## Cache Component Notes

アダプタ選択は `CACHE_DSN` 環境変数 / PHP 定数が駆動(旧名
`WPPACK_CACHE_DSN` から rename)。`object-cache.php` drop-in もこれを
参照し、`CloudWatch` 自動検出・`RedisCacheConfiguration` も同様。

## Plugin Settings Pages (`@wordpress/boot`)

プラグインの管理画面は `AbstractBootAdminPage`(Admin コンポーネント)を
継承し、JS は `@wordpress/build` のルート(`routes/<name>/stage.jsx`)と
して書く。WordPress 7.2+ の core の `@wordpress/boot` で描画される。
詳細と package.json の雛形は
[components/admin](../components/admin/README.md#react-管理画面wordpressboot)。

- UI は `@wordpress/dataviews`(DataForm / DataViews)と
  `@wordpress/admin-ui`(`Page`)を基本にする
  - [How to use DataForm to create plugin settings pages](https://developer.wordpress.org/news/2026/01/how-to-use-dataform-to-create-plugin-settings-pages/)
- 設定画面は共有パッケージ `@wppack/settings`
  (`src/Component/Admin/packages/settings`)の `useSettings` / `SettingsPage` で
  組む。読み込み・保存・通知・検証・秘密情報・固定値の表示はここにまとめ、
  プラグインにはフィールド定義とレイアウトだけを書く
- `@wordpress/*` のバージョンは WordPress 7.2 の core と揃えて `~` で固定する
- 設定 CRUD は独自 REST API endpoint (`/wppack/v1/...`) を `apiFetch({ path })`
  で呼ぶ(nonce は core の apiFetch が付与)。初回表示に使う GET は
  `getPreloadPaths()` でページに埋め込む
- センシティブフィールド(証明書・鍵)は API レスポンスでマスク(`********`)。
  マスクのまま送られた値は保存済みの値を保ち、空文字は削除する
- 定数・環境変数由来のフィールドは readonly 表示
- `build/` と `languages/` はコミットする。JS を変えたら `npm run build` →
  `bin/translations` → `.po` の空の訳を埋めてもう一度 `bin/translations`
  (GNU gettext が必要)。共有パッケージ、`#[AsAdminPage]` の名前、監視ブリッジの
  文言は `makepot` では拾えないため、`npm run make-pot` を直接使わない
- **`npm install` はリポジトリのルートで、常に `--ignore-scripts` を付けて
  実行する**(プラグインは npm workspaces。ルートと各プラグインの
  `.npmrc` に `ignore-scripts=true` を置く)。依存からの任意スクリプト
  実行を防止。

## Plugin Settings Menu Position

サブメニュー `position` はカテゴリごとに 100 刻みで付与。各プラグインは
カテゴリ内で一意の値(base + 1, 2, 3...)を持ち確定順序を確保。
`AdminPageRegistry` が WordPress core item の後ろで WPPack 項目を
position ソート。

| position | Category | Plugins |
|----------|----------|---------|
| 101–104 | Infrastructure (Cache, Storage, Mail, Scheduler) | RedisCachePlugin (101), S3StoragePlugin (102), AmazonMailerPlugin (103), EventBridgeSchedulerPlugin (104) |
| 201–203 | Authentication (SSO, OAuth, Passkey) | SamlLoginPlugin (201), OAuthLoginPlugin (202), PasskeyLoginPlugin (203) |
| 300–301 | Provisioning | ScimPlugin (300), RoleProvisioningPlugin (301) |

MonitoringPlugin は Settings 配下ではなく top-level メニュー(WordPress
admin サイドバー `position: 90`)。

新規プラグイン追加時は既存カテゴリの次の連番値を使用。新カテゴリが必要な
場合は 100 の倍数を新たに base として採用。
