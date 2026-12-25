# テスト

[English](../../architecture/testing.md) | 日本語

WPPack のテスト戦略と実行方法。

## 概要

WPPack は **PHPUnit 11 + wp-phpunit + MySQL** による WordPress 統合テスト環境を採用しています。`tests/bootstrap.php` は常に WordPress をフルロードするため、すべてのテストで WordPress 関数が利用可能です。

| 項目 | 内容 |
|------|------|
| テストフレームワーク | PHPUnit 11（アトリビュートベース） |
| WordPress 統合 | wp-phpunit + roots/wordpress-full |
| 必須サービス | MySQL 8.4 |
| オプションサービス | Valkey, DynamoDB Local, Memcached, Valkey Cluster, Valkey Sentinel, PostgreSQL, AWS Emulator, dsqlproxy |

## テスト実行

### ローカル実行

```bash
# 1. サービス起動（Apple container を使う）
bin/test-services up
eval "$(bin/test-services env)"   # DB の接続先を設定し、AWS Emulator と dsqlproxy のテストを有効にする

# 2. テスト実行
vendor/bin/phpunit

# 3. サービス停止
bin/test-services down
```

### 特定のテストスイート・ファイルのみ実行

```bash
# スイート指定
vendor/bin/phpunit --testsuite Component

# ファイル指定
vendor/bin/phpunit src/Component/HttpClient/tests/HttpClientTest.php
```

### 並列実行

```bash
bin/test-parallel
```

すべてのテストを、コンポーネントの 4 つの組に分けて同時に実行します。環境変数は `vendor/bin/phpunit` と同じものを使います。組ごとの出力は `var/tests/<組>.txt` に保存します。

| 組 | 対象 |
|---|---|
| `data` | Database、Cache、Scim、RedisCachePlugin |
| `security` | Security、Debug、Rest |
| `plugin` | そのほかのプラグイン |
| `other` | そのほかのコンポーネント。新しいコンポーネントもここに入る |

データベースと `wp-content` は組ごとに分かれます。そのほかのサービスは共有するため、同じキャッシュを空にするテストは同じ組に入れてください。組の定義は `bin/test-parallel` の `GROUPS` にあります。

### 環境変数

| 変数 | 既定値 | 用途 |
|------|--------|------|
| `DATABASE_DSN` | （なし。`DB_*` の MySQL に WPPack のドライバで接続） | WordPress 全体を動かすデータベースエンジンを選ぶ。`wpdb://` を指定すると WordPress 標準の `$wpdb` を使う |
| `WP_MULTISITE` | `0` | `1` で WordPress をマルチサイトとしてインストールして実行する |
| `WPPACK_TEST_DB_HOST` | （なし） | MySQL の接続先（`ホスト:ポート`）。`WPPACK_TEST_DB_PORT` より優先 |
| `WPPACK_TEST_DB_PORT` | `3307` | `127.0.0.1` の MySQL のポート |
| `WPPACK_TEST_PGSQL_HOST` / `_PORT` / `_USER` / `_PASSWORD` / `_DATABASE` | （ホストなし）/ `5432` / `wppack` / `wppack` / `wppack_test` | PostgreSQL に直接接続するテスト。ホストが無ければ skip する |
| `WPPACK_TEST_AWS_ENDPOINT` / `WPPACK_TEST_AWS_CA` | （なし） | AWS Emulator の URL と CA 証明書 |
| `WPPACK_TEST_DSQL_DSN` | （なし） | dsqlproxy の DSN |

```bash
# データベースエンジンを指定
DATABASE_DSN='wpdb://' vendor/bin/phpunit   # WordPress 標準の $wpdb
DATABASE_DSN='sqlite:///tmp/wppack-test.db' vendor/bin/phpunit
DATABASE_DSN='mysql://root:password@127.0.0.1:3307/wppack_test' vendor/bin/phpunit
DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit

# マルチサイトで実行
WP_MULTISITE=1 vendor/bin/phpunit
```

## アーキテクチャ

### ブートストラップ

`tests/bootstrap.php` は以下の処理を行います:

1. Composer オートローダーをロード
2. `WP_PHPUNIT__TESTS_CONFIG` に `tests/wp-config.php` を設定
3. wp-phpunit の `functions.php` と `bootstrap.php` をロードし、WordPress を初期化
4. テストに必要な追加の admin includes をロード

```php
// tests/bootstrap.php（抜粋）
putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-config.php');

$_tests_dir = dirname(__DIR__) . '/vendor/wp-phpunit/wp-phpunit';
require_once $_tests_dir . '/includes/functions.php';
require_once $_tests_dir . '/includes/bootstrap.php';

// Admin includes（DashboardWidget, Filesystem 等のテストに必要）
$extraIncludes = [
    ABSPATH . 'wp-admin/includes/dashboard.php',
    ABSPATH . 'wp-admin/includes/template.php',
    ABSPATH . 'wp-admin/includes/screen.php',
    ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php',
    ABSPATH . WPINC . '/class-wp-admin-bar.php',
];
```

### テスト依存パッケージ

| パッケージ | バージョン | 用途 |
|-----------|-----------|------|
| `phpunit/phpunit` | `^11.5` | テストフレームワーク |
| `wp-phpunit/wp-phpunit` | `>=7.2 <8.0` | WordPress テストブートストラップ |
| `yoast/phpunit-polyfills` | `^4.0` | PHPUnit バージョン互換性 |
| `roots/wordpress-full` | `>=7.2 <8.0` | WordPress コアファイル（ABSPATH）。`-full` variant を使うことで beta/RC タグ（7.3-beta1 など）の解決が可能 |

### データベース・サービス設定

`tests/wp-config.php` はリポジトリに直接コミットされています（`.dist` + コピー運用ではありません）。

```php
// tests/wp-config.php（抜粋）
define('ABSPATH', dirname(__DIR__) . '/web/wp/');
define('DB_NAME', 'wppack_test' . ($wppackTestGroup === '' ? '' : '_' . $wppackTestGroup));
define('DB_USER', 'root');
define('DB_PASSWORD', 'password');
define('DB_HOST', ($_SERVER['WPPACK_TEST_DB_HOST'] ?? '') ?: '127.0.0.1:' . ($_SERVER['WPPACK_TEST_DB_PORT'] ?? '3307'));

// WP 6.8+: wp_is_block_theme() の _doing_it_wrong notice を回避
$GLOBALS['wp_theme_directories'] = [
    __DIR__ . '/../vendor/wp-phpunit/wp-phpunit/data/themedir1',
];
```

### テスト用サービス

`bin/test-services` が [Apple container](https://github.com/apple/container) で起動します。コンテナ名はすべて `wppack-test-*` で、他のコンテナには触りません。ポートは `127.0.0.1` だけに公開し、データはメモリ上に置きます。

| サービス | イメージ | ポート | 用途 |
|---------|---------|--------|------|
| mysql | `mysql:8.4` | 3307 | WordPress DB（必須） |
| postgres | `postgres:17` | 5433 | PostgreSQL ドライバ |
| valkey | `valkey/valkey:8` | 6379 | RedisCache |
| valkey-cluster | `valkey/valkey:8` | 7010-7012 | RedisCache の Cluster モード（3 ノード、レプリカなし） |
| valkey-sentinel | `valkey/valkey:8` | 6380-6381, 26379-26381 | RedisCache の Sentinel モード（master 1、replica 1、sentinel 3） |
| memcached | `memcached:1.6` | 11211 | MemcachedCache |
| dynamodb | `amazon/dynamodb-local` | 8000 | DynamoDbCache |
| aws-emulator | `docker/aws-emulator` | 9297 | S3、SQS、SES、EventBridge Scheduler、CloudWatch、RDS Data API |
| dsql | `docker/dsqlproxy` | 5434 | Aurora DSQL ドライバ |

Apple container が無い環境では `docker compose up -d --wait` を使います。`docker-compose.yml` には aws-emulator と dsql が無いため、そのテストは skip されます。

#### AWS のテスト

`WPPack\Tests\Support\AwsEmulatorTrait` が [AWS Emulator](https://github.com/aws/aws-emulator) に接続する async-aws クライアントを作ります。環境変数 `WPPACK_TEST_AWS_ENDPOINT` と `WPPACK_TEST_AWS_CA` が無ければ skip します。テストクラスの名前は `*EmulatorTest` です。

AWS Emulator は本人確認の済んでいないアドレスへの SES 送信や、ACL が無効なバケットへの ACL 設定を、実際の AWS と同じエラーで拒否します。一方、RDS Data API の SQL エンジンは Aurora の一部の構文しか受け付けず、署名は検査していません（`--auth off`）。

## テストスイート構成

`phpunit.xml.dist` で 4 つのテストスイートを定義しています:

| スイート | ディレクトリ | 対象 |
|---------|-------------|------|
| Component | `src/Component/*/tests` | コンポーネントテスト |
| Bridge | `src/Component/*/Bridge/*/tests` | ブリッジパッケージテスト |
| Plugin | `src/Plugin/*/tests` | プラグインテスト |
| MuPlugin | `src/MuPlugin/*/tests` | must-use プラグインテスト |

```xml
<testsuites>
    <testsuite name="Component">
        <directory>src/Component/*/tests</directory>
    </testsuite>
    <testsuite name="Bridge">
        <directory>src/Component/*/Bridge/*/tests</directory>
    </testsuite>
    <testsuite name="Plugin">
        <directory>src/Plugin/*/tests</directory>
    </testsuite>
    <testsuite name="MuPlugin">
        <directory>src/MuPlugin/*/tests</directory>
    </testsuite>
</testsuites>
```

## テストの書き方

### ファイル配置

各コンポーネントのテストは `src/Component/{Name}/tests/` に配置します:

```
src/Component/HttpClient/
├── src/
│   └── HttpClient.php
└── tests/
    └── HttpClientTest.php

src/Component/Mailer/
├── src/
│   └── ...
├── tests/
│   └── MailerTest.php
└── Bridge/
    └── Azure/
        └── tests/
            └── Transport/
                └── AzureApiTransportTest.php
```

### テストクラスの基本構成

PHPUnit 11 のアトリビュート（`#[Test]`, `#[CoversClass]`）を使用し、`PHPUnit\Framework\TestCase` を拡張します。WordPress はブートストラップでフルロードされるため、`function_exists()` ガードは不要です。

```php
<?php

declare(strict_types=1);

namespace WPPack\Component\NavigationMenu\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\NavigationMenu\MenuRegistry;

#[CoversClass(MenuRegistry::class)]
final class MenuRegistryTest extends TestCase
{
    private MenuRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new MenuRegistry();
    }

    #[Test]
    public function registerLocationAddsSingleLocation(): void
    {
        $this->registry->registerLocation('sidebar', 'Sidebar Menu');

        self::assertTrue($this->registry->hasLocation('sidebar'));
        self::assertSame('Sidebar Menu', $this->registry->all()['sidebar']);
    }
}
```

### HTTP 呼び出しのモック

WordPress の `pre_http_request` フィルターを使用して HTTP 呼び出しをモックします。

```php
final class MyTransportTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $mockResponse = null;

    private ?string $capturedBody = null;

    protected function setUp(): void
    {
        parent::setUp();
        add_filter('pre_http_request', [$this, 'mockHttpResponse'], 10, 3);
    }

    protected function tearDown(): void
    {
        remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
        $this->mockResponse = null;
        $this->capturedBody = null;
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    public function mockHttpResponse(mixed $preempt, array $parsedArgs, string $url): array
    {
        $this->capturedBody = $parsedArgs['body'] ?? '';

        return $this->mockResponse ?? [
            'headers' => [],
            'body' => '',
            'response' => ['code' => 200, 'message' => 'OK'],
            'cookies' => [],
            'filename' => null,
        ];
    }

    #[Test]
    public function sendBuildsPayload(): void
    {
        $this->mockResponse = [
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode(['id' => 'msg-123']),
            'response' => ['code' => 202, 'message' => 'Accepted'],
            'cookies' => [],
            'filename' => null,
        ];

        $phpMailer = new PhpMailer(true); // WPPack\Component\Mailer\PhpMailer
        $phpMailer->addAddress('user@example.com');

        $transport = new MyTransport();
        $transport->send($phpMailer);

        $payload = json_decode($this->capturedBody, true);
        self::assertArrayHasKey('to', $payload);
    }
}
```

**重要**: `HttpClient` を匿名クラスで拡張してモックするパターンは使用しないでください。`HttpClient` は clone ベースの immutability を採用しており、`withHeaders()` や `timeout()` などのメソッドがクローンを返します。匿名クラスでオーバーライドした `post()` のキャプチャ変数はクローン先に設定されるため、元のインスタンスでは参照できません。

### モックレスポンスの形式

`pre_http_request` フィルターから返すレスポンスは WordPress の内部形式に準拠します:

```php
// 成功レスポンス
[
    'headers'  => ['content-type' => 'application/json'],
    'body'     => '{"id": "msg-123"}',
    'response' => ['code' => 200, 'message' => 'OK'],
    'cookies'  => [],
    'filename' => null,
]

// エラーレスポンス（HTTP ステータスエラー）
[
    'headers'  => [],
    'body'     => '{"error": "Bad Request"}',
    'response' => ['code' => 400, 'message' => 'Bad Request'],
    'cookies'  => [],
    'filename' => null,
]

// 接続エラー（WP_Error）
new \WP_Error('http_request_failed', 'Could not resolve host')
```

### テストユーティリティ

| ユーティリティ | 用途 |
|--------------|------|
| `WPPack\Component\EventDispatcher\Test\EventDispatcherTestTrait` | イベントのディスパッチと、ディスパッチされたかどうかの検証 |
| `WPPack\Component\Messenger\Test\TestMessageBus` | テスト用のメッセージバス |
| `WPPack\Component\Mailer\Test\TestMailer`, `MailerAssertions` | テスト用のメーラーと送信内容の検証 |
| `WPPack\Component\Logger\Test\TestHandler` | テスト用のログハンドラー |
| `WPPack\Component\Storage\Test\InMemoryStorageAdapter` | メモリ上のストレージアダプタ |

## カバレッジ方針

### 目標値

- **全体**: 85% 以上を維持
- **新規コード**: 触れたファイル単位で 90% 以上
- **Component のコア**: インターフェース / サービス / ユースケースは 95% 以上
- **Bridge**: エンジン固有実装。unit で 80%、integration で互換性を担保

Codecov にはコンポーネントごとの coverage も記録されます
（`codecov.yml` の `individual_components` 参照）。

### 意図的に低カバレッジな領域

以下は**実行時環境／外部サービスに依存するため unit テストの価値が
低い**領域で、意図的にカバレッジを低く保っています。代替として
integration / smoke / 手動検証でカバーします。

| 領域 | 典型的な未カバー比率 | 理由と代替手段 |
|------|-------------------|--------------|
| **AWS Bridge のライブコール** (`S3StorageAdapter`, `CloudWatchMetricProvider`, `MySQLDataApiDriver` / `PostgreSQLDataApiDriver`, `SesApiTransport`) | 60-80% | unit では「呼び出しパラメータの構築」「エラー分類」「retry loop」を mock でカバー。リクエストが受け付けられるかどうかは `*EmulatorTest` で確認する。CI では AWS Emulator を起動する 1 ジョブで実行する。署名とリージョン解決は AWS SDK 側のテストに任せる |
| **WebAuthn crypto flow** (`Security/Bridge/Passkey/src/Ceremony/*`) | 50-70% | WebAuthn の ECDSA / RSA 検証は `web-auth/webauthn-lib` 側で担保。WPPack 側はユーザ解決・セッション管理・RP ID マッピング等の business logic のみテスト |
| **PHP 拡張依存アダプタ** (`ApcuAdapter`, `RelayAdapter`) | 30-50% | `ext-apcu`（`apc.enable_cli=1` も必要）, `ext-relay` がホストに入っていないと skip。CI では両方を入れて実行する |
| **マルチサイト専用分岐** (`Site`, `Security/Bridge/SAML/src/Multisite`) | single-site の実行では 60% 程度 | CI のマルチサイトのジョブ（PHP 8.2 × wpdb、`WP_MULTISITE=1`）で実行する。ほかのジョブは single-site |
| **`exit()` / `wp_die()` を含む handler** (`WpDieHandler`, `SamlEntryPoint`) | 例外到達テストで fully cover 不可 | 到達直前までをテスト。`@runInSeparateProcess` は `exit` を PHPUnit が捕捉できないため使わない |
| **DB Driver の低レベル I/O** (`MySQLDriver::doConnect`, `PostgreSQLDriver` の gone-away 判定) | 70-80% | `mysqli_connect` / `pg_connect` のモックは unit では困難。`WpdbIntegrationTestTrait` による各エンジン実接続の integration test でカバー |
| **Drop-in / bootstrap スクリプト** (`db.php`, `object-cache.php`, `fatal-error-handler.php`) | N/A | PHP の require 順・定数解決が `tests/bootstrap.php` とは異なるため従来型 unit test で扱えない。`db.php` は `tests/wp-content/db.php` から読み込まれ、`DATABASE_DSN` を指定した integration test で動く。ほかの動作確認は smoke / 手動 |

### カバレッジ測定方法

ローカルで unit coverage を見るには Xdebug を入れて:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html var/coverage
open var/coverage/index.html
```

Component 単位の生の Clover も出力可能:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit \
    src/Component/Database/tests/ \
    --coverage-clover var/coverage-database.xml
```

CI は、[並列実行](#並列実行)の組ごとの Clover と JUnit XML（test results）を Codecov にアップロードし、Codecov が合算します。PR 上の Codecov コメントで差分ベースの
coverage change が確認できます。

### 新規テストを書く指針

- **ユースケース（public API）優先**: インターフェース実装の contract を
  テスト。private / protected は public 経由で自然にカバーされる
- **Framework の dependency は mock**: `$wpdb`, `WP_Query`,
  `WP_Filesystem_Base` などは DI で注入して mock に差し替え可能な形で
  利用する（該当 Subscriber / Repository のテストを参照）
- **Integration は sparingly**: 可能な限り unit。どうしても現実のエンジン
  挙動が必要な場合のみ `WpdbIntegrationTestTrait` / `wpdb://` DSN で本物を
  叩く
- **低カバレッジ許容の領域**: 上表の領域を触る場合は、新規関数でも unit
  カバレッジは必須ではない。代わりに統合 / smoke / 手動確認を PR で示す

## CI

GitHub Actions のワークフロー（`.github/workflows/ci.yml`）が、`1.x` への push と `1.x` に向けた PR で動きます。

### ジョブ構成

| ジョブ | 内容 | PHP バージョン |
|-------|------|---------------|
| PHPStan | 静的解析 | 8.2 |
| Code Style | php-cs-fixer チェック | 8.2 |
| Compute test matrix | Tests のマトリクスを組み立てる | — |
| Tests | PHPUnit テスト + カバレッジ | 8.2 / 8.3 / 8.4 / 8.5 |

このほかに `.github/workflows/verify-lockfile.yml` が、`actions.lock` とワークフローの内容が一致しているかを検証します。

### Tests ジョブの詳細

**マトリクス（17 ジョブ）:** WordPress 7.2 で PHP 8.2 / 8.3 / 8.4 / 8.5 × DB（wpdb / sqlite / mysql / postgresql）の 16 ジョブと、マルチサイトの 1 ジョブ（PHP 8.2 × wpdb、`WP_MULTISITE=1`）。AWS Emulator と dsqlproxy が必要なテストは、PHP 8.2 × wpdb のジョブだけで実行します。`ci.yml` の `prerelease` に次の WordPress を設定している間は、その確認用に PHP 8.2 × wpdb の 1 ジョブが加わります。手動実行（`workflow_dispatch`）では PHP × DB × WordPress の全組み合わせを実行します。wpdb 以外の DB のジョブは、失敗しても CI 全体は失敗になりません（`continue-on-error`）。

**サービスコンテナ:**

| サービス | イメージ |
|---------|---------|
| MySQL | `mysql:8.4` |
| Valkey | `valkey/valkey:8` |
| DynamoDB Local | `amazon/dynamodb-local:latest` |
| Memcached | `memcached:1.6-alpine` |
| PostgreSQL | `postgres:17` |

**PHP 拡張:** redis, relay, memcached, apcu, pgsql, pdo_sqlite

**追加セットアップ:**
- Valkey Cluster: 3 ノードを `docker run` で個別起動し、`valkey-cli --cluster create` でクラスタ構成
- Valkey Sentinel: master + replica を起動後、3 つの Sentinel プロセスを起動し、master 検出を待機

**並列実行:** テストは `bin/test-parallel` で 4 プロセスに分けて実行。

**カバレッジ:** PCOV でカバレッジを取得し、Codecov OIDC（`use_oidc: true`）でアップロード。テスト結果（JUnit XML）も同様にアップロード。
