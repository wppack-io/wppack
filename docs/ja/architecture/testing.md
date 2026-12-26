# テスト

[English](../../architecture/testing.md) | 日本語

WPPack のテストの実行方法、記述方法、カバレッジの方針、CI の構成を説明します。

テストには PHPUnit 11 と wp-phpunit を使用します。WordPress を常に読み込むため、すべてのテストで WordPress の関数を使用できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| テストを実行する | このページの[テストを実行する](#テストを実行する) |
| データベースエンジンを変更する、マルチサイトで実行する | このページの[環境変数](#環境変数) |
| 必要なサービスを確認する | このページの[テスト用サービス](#テスト用サービス) |
| テストを追加する | このページの[テストを記述する](#テストを記述する) |
| カバレッジの目標と測定方法を確認する | このページの[カバレッジ](#カバレッジ) |
| CI の構成を確認する | このページの [CI](#ci) |

## テストを実行する

```bash
# 1. サービスを起動する（Apple container を使用）
bin/test-services up
eval "$(bin/test-services env)"   # データベースの接続先を設定し、AWS Emulator と dsqlproxy のテストを有効にする

# 2. テストを実行する
vendor/bin/phpunit

# 3. サービスを停止する
bin/test-services down
```

Apple container がない環境では、`docker compose up -d --wait` でサービスを起動します。`docker-compose.yml` には aws-emulator と dsql がないため、これらを使用するテストはスキップされます。

### 一部のテストを実行する

```bash
# テストスイートを指定する
vendor/bin/phpunit --testsuite Component

# ファイルを指定する
vendor/bin/phpunit src/Component/HttpClient/tests/HttpClientTest.php
```

テストスイートは `phpunit.xml.dist` で定義しています。

| スイート | ディレクトリ |
|---|---|
| Component | `src/Component/*/tests` |
| Bridge | `src/Component/*/Bridge/*/tests` |
| Plugin | `src/Plugin/*/tests` |
| MuPlugin | `src/MuPlugin/*/tests` |

### 並列実行

```bash
bin/test-parallel
```

すべてのテストを 4 つのグループに分けて、同時に実行します。グループごとの出力は `var/tests/<グループ>.txt` に保存されます。

| グループ | 対象 |
|---|---|
| `data` | Database、Cache、Scim、RedisCachePlugin |
| `security` | Security、Debug、Rest |
| `plugin` | そのほかのプラグイン |
| `other` | そのほかのコンポーネント（新しいコンポーネントも含む） |

データベースと `wp-content` はグループごとに分かれ、そのほかのサービスは共有します。同じキャッシュを空にするテストは、同じグループに含めてください。グループは `bin/test-parallel` の `GROUPS` で定義しています。

### 環境変数

| 変数 | デフォルト | 用途 |
|---|---|---|
| `DATABASE_DSN` | （なし） | WordPress が使用するデータベースエンジン。指定しない場合は、WPPack のドライバーで `DB_*` の MySQL に接続する。`wpdb://` の場合は、WordPress 標準の `$wpdb` を使用する |
| `WP_MULTISITE` | `0` | `1` の場合は、WordPress をマルチサイトとしてインストールする |
| `WPPACK_TEST_DB_HOST` | （なし） | MySQL の接続先（`ホスト:ポート`）。`WPPACK_TEST_DB_PORT` より優先される |
| `WPPACK_TEST_DB_PORT` | `3307` | `127.0.0.1` の MySQL のポート |
| `WPPACK_TEST_PGSQL_HOST` / `_PORT` / `_USER` / `_PASSWORD` / `_DATABASE` | （なし）/ `5432` / `wppack` / `wppack` / `wppack_test` | PostgreSQL に直接接続するテストの接続先。ホストがない場合はスキップする |
| `WPPACK_TEST_AWS_ENDPOINT` / `WPPACK_TEST_AWS_CA` | （なし） | AWS Emulator の URL と CA 証明書 |
| `WPPACK_TEST_DSQL_DSN` | （なし） | dsqlproxy の DSN |

```bash
# データベースエンジンを指定する
DATABASE_DSN='wpdb://' vendor/bin/phpunit
DATABASE_DSN='sqlite:///tmp/wppack-test.db' vendor/bin/phpunit
DATABASE_DSN='mysql://root:password@127.0.0.1:3307/wppack_test' vendor/bin/phpunit
DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit

# マルチサイトで実行する
WP_MULTISITE=1 vendor/bin/phpunit
```

## テスト環境

### テスト用サービス

`bin/test-services` は、[Apple container](https://github.com/apple/container) で次のサービスを起動します。コンテナ名はすべて `wppack-test-*` で、ほかのコンテナは変更しません。ポートは `127.0.0.1` だけに公開し、データはメモリに保存します。

| サービス | イメージ | ポート | 用途 |
|---|---|---|---|
| mysql | `mysql:8.4` | 3307 | WordPress のデータベース（必須） |
| postgres | `postgres:17` | 5433 | PostgreSQL のドライバー |
| valkey | `valkey/valkey:8` | 6379 | RedisCache |
| valkey-cluster | `valkey/valkey:8` | 7010-7012 | RedisCache の Cluster モード（3 ノード、レプリカなし） |
| valkey-sentinel | `valkey/valkey:8` | 6380-6381, 26379-26381 | RedisCache の Sentinel モード（マスター 1、レプリカ 1、Sentinel 3） |
| memcached | `memcached:1.6` | 11211 | MemcachedCache |
| dynamodb | `amazon/dynamodb-local` | 8000 | DynamoDbCache |
| aws-emulator | `docker/aws-emulator` | 9297 | S3、SQS、SES、EventBridge Scheduler、CloudWatch、RDS Data API |
| dsql | `docker/dsqlproxy` | 5434 | Aurora DSQL のドライバー |

### WordPress の読み込み

`tests/bootstrap.php` は、`tests/wp-config.php` を設定ファイルとして wp-phpunit を読み込み、WordPress を初期化します。その後、テストに必要な管理画面のファイル（`wp-admin/includes/dashboard.php` など）を読み込みます。`tests/wp-config.php` はリポジトリに含まれているため、コピーして作成する必要はありません。

| パッケージ | バージョン | 用途 |
|---|---|---|
| `phpunit/phpunit` | `^11.5` | テストフレームワーク |
| `wp-phpunit/wp-phpunit` | `>=7.2 <8.0` | WordPress のテスト用ライブラリ |
| `yoast/phpunit-polyfills` | `^4.0` | PHPUnit のバージョン間の互換性 |
| `roots/wordpress-full` | `>=7.2 <8.0` | WordPress 本体。`7.3-beta1` のようなプレリリース版もインストールできる |

## テストを記述する

テストは、各パッケージの `tests/` に、`src/` と同じ構成で配置します。

```
src/Component/Mailer/
├── src/
├── tests/
│   └── MailerTest.php
└── Bridge/
    └── Azure/
        └── tests/
            └── Transport/
                └── AzureApiTransportTest.php
```

`PHPUnit\Framework\TestCase` を継承し、PHPUnit のアトリビュート（`#[Test]`、`#[CoversClass]`）を使用します。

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
    #[Test]
    public function registerLocationAddsSingleLocation(): void
    {
        $registry = new MenuRegistry();
        $registry->registerLocation('sidebar', 'Sidebar Menu');

        self::assertTrue($registry->hasLocation('sidebar'));
        self::assertSame('Sidebar Menu', $registry->all()['sidebar']);
    }
}
```

### 方針

- 公開 API の動作をテストします。private と protected のメソッドは、公開 API を通じて確認します。
- `$wpdb`、`WP_Query`、`WP_Filesystem_Base` などは、DI で注入してモックに置き換えます。
- 単体テストを優先します。実際のデータベースエンジンの動作を確認する必要がある場合だけ、`WpdbIntegrationTestTrait` または `wpdb://` の DSN で統合テストを記述します。

### HTTP リクエストをモックする

WordPress の `pre_http_request` フィルターで、レスポンスを返します。

```php
final class MyTransportTest extends TestCase
{
    private ?string $capturedBody = null;

    protected function setUp(): void
    {
        parent::setUp();
        add_filter('pre_http_request', [$this, 'mockHttpResponse'], 10, 3);
    }

    protected function tearDown(): void
    {
        remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $parsedArgs
     *
     * @return array<string, mixed>
     */
    public function mockHttpResponse(mixed $preempt, array $parsedArgs, string $url): array
    {
        $this->capturedBody = $parsedArgs['body'] ?? '';

        return [
            'headers' => ['content-type' => 'application/json'],
            'body' => '{"id": "msg-123"}',
            'response' => ['code' => 202, 'message' => 'Accepted'],
            'cookies' => [],
            'filename' => null,
        ];
    }

    #[Test]
    public function sendBuildsPayload(): void
    {
        $phpMailer = new PhpMailer(true); // WPPack\Component\Mailer\PhpMailer
        $phpMailer->addAddress('user@example.com');

        $transport = new MyTransport();
        $transport->send($phpMailer);

        $payload = json_decode($this->capturedBody, true);
        self::assertArrayHasKey('to', $payload);
    }
}
```

- HTTP のエラーは、`response` の `code` に 400 以上の値を指定します。
- 接続エラーは、`new \WP_Error('http_request_failed', 'Could not resolve host')` を返します。この場合は、メソッドの戻り値の型に `\WP_Error` を追加します。
- `HttpClient` を継承した匿名クラスでは、モックしないでください。`withHeaders()` や `timeout()` は複製したオブジェクトを返すため、記録した値を元のオブジェクトから参照できません。

### AWS のテスト

`WPPack\Tests\Support\AwsEmulatorTrait` は、[AWS Emulator](https://github.com/aws/aws-emulator) に接続する AsyncAWS のクライアントを作成します。クラス名は `*EmulatorTest` とします。`WPPACK_TEST_AWS_ENDPOINT` と `WPPACK_TEST_AWS_CA` が設定されていない場合は、スキップされます。

検証していないアドレスからの SES の送信や、ACL が無効なバケットへの ACL の設定は、AWS と同じエラーになります。一方、RDS Data API で使用できるのは Aurora の構文の一部だけで、署名は検証されません（`--auth off`）。

### テスト用のクラス

| クラス | 用途 |
|---|---|
| `WPPack\Component\EventDispatcher\Test\EventDispatcherTestTrait` | ディスパッチされたイベントを検証する |
| `WPPack\Component\Messenger\Test\TestMessageBus` | テスト用のメッセージバス |
| `WPPack\Component\Mailer\Test\TestMailer`、`MailerAssertions` | メールを送信せずに記録し、内容を検証する |
| `WPPack\Component\Logger\Test\TestHandler` | テスト用のログハンドラー |
| `WPPack\Component\Storage\Test\InMemoryStorageAdapter` | メモリに保存するストレージアダプター |

## カバレッジ

### 目標

| 対象 | 目標 |
|---|---|
| 全体 | 85% 以上 |
| 変更したファイル | 90% 以上 |
| コンポーネントの中心となるインターフェースとサービス | 95% 以上 |
| Bridge | 単体テストで 80%。互換性は統合テストで確認する |

### 目標の対象外とする領域

次の領域は、実行環境や外部サービスに依存し、単体テストの効果が低いため、カバレッジが低くても許容します。変更する場合は、統合テスト、スモークテスト、または手動で確認した結果を Pull Request に記載してください。

| 領域 | 理由と確認方法 |
|---|---|
| AWS の Bridge の API 呼び出し（`S3StorageAdapter`、`CloudWatchMetricProvider`、`MySQLDataApiDriver`、`PostgreSQLDataApiDriver`、`SesApiTransport`） | 単体テストでは、パラメータの作成、エラーの分類、再試行をモックで確認する。リクエストが受け付けられることは、`*EmulatorTest` で確認する。署名とリージョンの解決は、AWS SDK のテストの対象とする |
| WebAuthn の暗号処理（`Security/Bridge/Passkey/src/Ceremony/*`） | 署名の検証は `web-auth/webauthn-lib` が担う。WPPack では、ユーザーの解決、セッションの管理、RP ID の対応付けを確認する |
| PHP 拡張に依存するアダプター（`ApcuAdapter`、`RelayAdapter`） | `ext-apcu`（`apc.enable_cli=1` も必要）と `ext-relay` がない環境ではスキップする。CI では、両方をインストールして実行する |
| マルチサイト専用の処理（`Site`、`Security/Bridge/SAML/src/Multisite`） | CI のマルチサイトのジョブで実行する |
| `exit()` と `wp_die()` を含む処理（`WpDieHandler`、`SamlEntryPoint`） | 終了の直前までを確認する。PHPUnit は `exit` を捕捉できないため、`@runInSeparateProcess` は使用しない |
| データベースのドライバーの接続処理（`MySQLDriver::doConnect`、`PostgreSQLDriver` の切断の判定） | `mysqli_connect` と `pg_connect` はモックが難しいため、`WpdbIntegrationTestTrait` で各エンジンに接続して確認する |
| ドロップインと起動用のスクリプト（`db.php`、`object-cache.php`、`fatal-error-handler.php`） | 読み込みの順序と定数が `tests/bootstrap.php` と異なるため、単体テストでは確認できない。`db.php` は `tests/wp-content/db.php` から読み込み、`DATABASE_DSN` を指定した統合テストで確認する。そのほかは、スモークテストまたは手動で確認する |

### 測定する

ローカルでの測定には Xdebug が必要です。

```bash
# HTML で出力する
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html var/coverage
open var/coverage/index.html

# 1 つのコンポーネントを Clover 形式で出力する
XDEBUG_MODE=coverage vendor/bin/phpunit \
    src/Component/Database/tests/ \
    --coverage-clover var/coverage-database.xml
```

CI で測定した結果は、Codecov で確認できます。全体のほか、コンポーネントごとのカバレッジ（`codecov.yml` の `individual_components`）と、Pull Request による変化が記録されます。

## CI

`.github/workflows/ci.yml` は、`1.x` への push と、`1.x` への Pull Request で実行されます。

| ジョブ | 内容 | PHP |
|---|---|---|
| PHPStan | 静的解析 | 8.2 |
| Code Style | php-cs-fixer による確認 | 8.2 |
| Compute test matrix | Tests のマトリクスの作成 | — |
| Tests | テストとカバレッジの測定 | 8.2 / 8.3 / 8.4 / 8.5 |

`.github/workflows/verify-lockfile.yml` は、`actions.lock` とワークフローの内容が一致することを確認します。

### テストのマトリクス

WordPress 7.2 に対して、次の 17 ジョブを実行します。

| ジョブ | PHP | データベース | 数 |
|---|---|---|---|
| シングルサイト | 8.2 / 8.3 / 8.4 / 8.5 | wpdb / sqlite / mysql / postgresql | 16 |
| マルチサイト（`WP_MULTISITE=1`） | 8.2 | wpdb | 1 |

- wpdb 以外のジョブが失敗しても、CI 全体は失敗になりません（`continue-on-error`）。
- AWS Emulator と dsqlproxy を使用するテストは、シングルサイトの PHP 8.2 × wpdb のジョブだけで実行します。
- `ci.yml` の `prerelease` に次の WordPress のバージョンを設定すると、PHP 8.2 × wpdb のジョブを 1 つ追加します。
- 手動で実行した場合（`workflow_dispatch`）は、PHP、データベース、WordPress のすべての組み合わせを実行します。

### テストの実行環境

| 項目 | 内容 |
|---|---|
| サービスコンテナ | `mysql:8.4`、`valkey/valkey:8`、`amazon/dynamodb-local:latest`、`memcached:1.6-alpine`、`postgres:17` |
| Valkey Cluster | `docker run` で 3 ノードを起動し、`valkey-cli --cluster create` で構成する |
| Valkey Sentinel | マスター、レプリカ、3 つの Sentinel を起動し、マスターが検出されるまで待機する |
| PHP 拡張 | redis、relay、memcached、apcu、pgsql、pdo_sqlite |
| 実行方法 | `bin/test-parallel` による[並列実行](#並列実行) |
| カバレッジ | PCOV で測定し、グループごとの Clover と JUnit XML を OIDC 認証で Codecov にアップロードする |
