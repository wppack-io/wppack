# Testing

English | [日本語](../ja/architecture/testing.md)

The testing strategy of WPPack and how to run the tests.

## Overview

WPPack uses a WordPress integration test environment built on **PHPUnit 11 + wp-phpunit + MySQL**. `tests/bootstrap.php` always loads WordPress in full, so WordPress functions are available in every test.

| Item | Details |
|------|------|
| Test framework | PHPUnit 11 (attribute-based) |
| WordPress integration | wp-phpunit + roots/wordpress-full |
| Required service | MySQL 8.4 |
| Optional services | Valkey, DynamoDB Local, Memcached, Valkey Cluster, Valkey Sentinel, PostgreSQL, AWS Emulator, dsqlproxy |

## Running the Tests

### Running Locally

```bash
# 1. Start the services (uses Apple container)
bin/test-services up
eval "$(bin/test-services env)"   # sets the DB host and enables the AWS Emulator and dsqlproxy tests

# 2. Run the tests
vendor/bin/phpunit

# 3. Stop the services
bin/test-services down
```

### Running a Specific Test Suite or File

```bash
# By suite
vendor/bin/phpunit --testsuite Component

# By file
vendor/bin/phpunit src/Component/HttpClient/tests/HttpClientTest.php
```

### Parallel Runs

```bash
bin/test-parallel
```

Runs all tests in four groups of components at a time. It takes the same environment variables as `vendor/bin/phpunit` and writes the output of each group to `var/tests/<group>.txt`.

| Group | Covers |
|---|---|
| `data` | Database, Cache, Scim, RedisCachePlugin |
| `security` | Security, Debug, Rest |
| `plugin` | The other plugins |
| `other` | The other components, including new ones |

Each group has its own database and `wp-content`. The other services are shared, so tests that empty the same cache have to be in the same group. The groups are defined in `GROUPS` in `bin/test-parallel`.

### Environment Variables

| Variable | Default | Purpose |
|------|--------|------|
| `DATABASE_DSN` | (none; connects to the MySQL in `DB_*` with the WPPack driver) | Selects the database engine that runs all of WordPress. With `wpdb://`, WordPress's own `$wpdb` is used |
| `WP_MULTISITE` | `0` | Set to `1` to install and run WordPress as a multisite |
| `WPPACK_TEST_DB_HOST` | (none) | MySQL address (`host:port`). Takes precedence over `WPPACK_TEST_DB_PORT` |
| `WPPACK_TEST_DB_PORT` | `3307` | Port of MySQL on `127.0.0.1` |
| `WPPACK_TEST_PGSQL_HOST` / `_PORT` / `_USER` / `_PASSWORD` / `_DATABASE` | (no host) / `5432` / `wppack` / `wppack` / `wppack_test` | Tests that connect to PostgreSQL directly. Skipped without a host |
| `WPPACK_TEST_AWS_ENDPOINT` / `WPPACK_TEST_AWS_CA` | (none) | URL and CA certificate of AWS Emulator |
| `WPPACK_TEST_DSQL_DSN` | (none) | DSN of dsqlproxy |

```bash
# Choose the database engine
DATABASE_DSN='wpdb://' vendor/bin/phpunit   # WordPress's own $wpdb
DATABASE_DSN='sqlite:///tmp/wppack-test.db' vendor/bin/phpunit
DATABASE_DSN='mysql://root:password@127.0.0.1:3307/wppack_test' vendor/bin/phpunit
DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit

# Run as a multisite
WP_MULTISITE=1 vendor/bin/phpunit
```

## Architecture

### Bootstrap

`tests/bootstrap.php` does the following:

1. Loads the Composer autoloader
2. Sets `WP_PHPUNIT__TESTS_CONFIG` to `tests/wp-config.php`
3. Loads `functions.php` and `bootstrap.php` from wp-phpunit, which initialises WordPress
4. Loads the additional admin includes the tests need

```php
// tests/bootstrap.php (excerpt)
putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-config.php');

$_tests_dir = dirname(__DIR__) . '/vendor/wp-phpunit/wp-phpunit';
require_once $_tests_dir . '/includes/functions.php';
require_once $_tests_dir . '/includes/bootstrap.php';

// Admin includes (needed by the DashboardWidget, Filesystem, and other tests)
$extraIncludes = [
    ABSPATH . 'wp-admin/includes/dashboard.php',
    ABSPATH . 'wp-admin/includes/template.php',
    ABSPATH . 'wp-admin/includes/screen.php',
    ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php',
    ABSPATH . WPINC . '/class-wp-admin-bar.php',
];
```

### Test Dependencies

| Package | Version | Purpose |
|-----------|-----------|------|
| `phpunit/phpunit` | `^11.5` | Test framework |
| `wp-phpunit/wp-phpunit` | `>=7.2 <8.0` | WordPress test bootstrap |
| `yoast/phpunit-polyfills` | `^4.0` | Compatibility between PHPUnit versions |
| `roots/wordpress-full` | `>=7.2 <8.0` | WordPress core files (ABSPATH). The `-full` variant makes it possible to resolve beta/RC tags (such as 7.3-beta1) |

### Database and Service Configuration

`tests/wp-config.php` is committed to the repository directly (there is no `.dist` file to copy).

```php
// tests/wp-config.php (excerpt)
define('ABSPATH', dirname(__DIR__) . '/web/wp/');
define('DB_NAME', 'wppack_test' . ($wppackTestGroup === '' ? '' : '_' . $wppackTestGroup));
define('DB_USER', 'root');
define('DB_PASSWORD', 'password');
define('DB_HOST', ($_SERVER['WPPACK_TEST_DB_HOST'] ?? '') ?: '127.0.0.1:' . ($_SERVER['WPPACK_TEST_DB_PORT'] ?? '3307'));

// WP 6.8+: avoid the _doing_it_wrong notice from wp_is_block_theme()
$GLOBALS['wp_theme_directories'] = [
    __DIR__ . '/../vendor/wp-phpunit/wp-phpunit/data/themedir1',
];
```

### Test Services

`bin/test-services` starts them with [Apple container](https://github.com/apple/container). All containers are named `wppack-test-*`, and no other container is touched. Ports are published on `127.0.0.1` only, and data is kept in memory.

| Service | Image | Port | Purpose |
|---------|---------|--------|------|
| mysql | `mysql:8.4` | 3307 | WordPress DB (required) |
| postgres | `postgres:17` | 5433 | PostgreSQL driver |
| valkey | `valkey/valkey:8` | 6379 | RedisCache |
| valkey-cluster | `valkey/valkey:8` | 7010-7012 | RedisCache in Cluster mode (3 nodes, no replicas) |
| valkey-sentinel | `valkey/valkey:8` | 6380-6381, 26379-26381 | RedisCache in Sentinel mode (1 master, 1 replica, 3 sentinels) |
| memcached | `memcached:1.6` | 11211 | MemcachedCache |
| dynamodb | `amazon/dynamodb-local` | 8000 | DynamoDbCache |
| aws-emulator | `docker/aws-emulator` | 9297 | S3, SQS, SES, EventBridge Scheduler, CloudWatch, RDS Data API |
| dsql | `docker/dsqlproxy` | 5434 | Aurora DSQL driver |

Where Apple container is not available, use `docker compose up -d --wait`. `docker-compose.yml` has no aws-emulator or dsql, so their tests are skipped.

#### AWS Tests

`WPPack\Tests\Support\AwsEmulatorTrait` creates async-aws clients that connect to [AWS Emulator](https://github.com/aws/aws-emulator). The tests are skipped without the environment variables `WPPACK_TEST_AWS_ENDPOINT` and `WPPACK_TEST_AWS_CA`. The test classes are named `*EmulatorTest`.

AWS Emulator refuses SES sending to unverified addresses, and ACL settings on buckets with ACLs disabled, with the same errors as real AWS. On the other hand, the SQL engine of its RDS Data API accepts only part of Aurora's syntax, and signatures are not checked (`--auth off`).

## Test Suites

`phpunit.xml.dist` defines 4 test suites:

| Suite | Directory | Scope |
|---------|-------------|------|
| Component | `src/Component/*/tests` | Component tests |
| Bridge | `src/Component/*/Bridge/*/tests` | Bridge package tests |
| Plugin | `src/Plugin/*/tests` | Plugin tests |
| MuPlugin | `src/MuPlugin/*/tests` | Must-use plugin tests |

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

## Writing Tests

### File Layout

The tests of each component go in `src/Component/{Name}/tests/`:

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

### Basic Structure of a Test Class

Use PHPUnit 11 attributes (`#[Test]`, `#[CoversClass]`) and extend `PHPUnit\Framework\TestCase`. The bootstrap loads WordPress in full, so `function_exists()` guards are unnecessary.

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

### Mocking HTTP Calls

Mock HTTP calls with the WordPress `pre_http_request` filter.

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

**Important**: do not mock `HttpClient` by extending it with an anonymous class. `HttpClient` uses clone-based immutability, and methods such as `withHeaders()` and `timeout()` return a clone. Variables captured in an overridden `post()` of the anonymous class are set on the clone, so the original instance cannot see them.

### Format of Mock Responses

Responses returned from the `pre_http_request` filter follow the internal format of WordPress:

```php
// Successful response
[
    'headers'  => ['content-type' => 'application/json'],
    'body'     => '{"id": "msg-123"}',
    'response' => ['code' => 200, 'message' => 'OK'],
    'cookies'  => [],
    'filename' => null,
]

// Error response (HTTP status error)
[
    'headers'  => [],
    'body'     => '{"error": "Bad Request"}',
    'response' => ['code' => 400, 'message' => 'Bad Request'],
    'cookies'  => [],
    'filename' => null,
]

// Connection error (WP_Error)
new \WP_Error('http_request_failed', 'Could not resolve host')
```

### Test Utilities

| Utility | Purpose |
|--------------|------|
| `WPPack\Component\EventDispatcher\Test\EventDispatcherTestTrait` | Dispatches events and asserts whether they were dispatched |
| `WPPack\Component\Messenger\Test\TestMessageBus` | Message bus for tests |
| `WPPack\Component\Mailer\Test\TestMailer`, `MailerAssertions` | Mailer for tests, and assertions on what was sent |
| `WPPack\Component\Logger\Test\TestHandler` | Log handler for tests |
| `WPPack\Component\Storage\Test\InMemoryStorageAdapter` | In-memory storage adapter |

## Coverage Policy

### Targets

- **Overall**: keep at 85% or higher
- **New code**: 90% or higher for each file you touch
- **Component core**: 95% or higher for interfaces / services / use cases
- **Bridge**: engine-specific implementations. 80% with unit tests; integration tests ensure compatibility

Codecov also records coverage per component
(see `individual_components` in `codecov.yml`).

### Areas with Intentionally Low Coverage

The following areas **depend on the runtime environment or external services, so unit tests
have little value** there. Coverage is kept low on purpose, and integration tests, smoke
tests, or manual checks cover them instead.

| Area | Typical uncovered ratio | Reason and alternative |
|------|-------------------|--------------|
| **Live calls of AWS bridges** (`S3StorageAdapter`, `CloudWatchMetricProvider`, `MySQLDataApiDriver` / `PostgreSQLDataApiDriver`, `SesApiTransport`) | 60-80% | Unit tests use mocks to cover building the call parameters, classifying errors, and the retry loop. Whether a request is accepted is checked with `*EmulatorTest`, which run in the one CI job that starts AWS Emulator. Signing and region resolution are left to the AWS SDK's own tests |
| **WebAuthn crypto flow** (`Security/Bridge/Passkey/src/Ceremony/*`) | 50-70% | `web-auth/webauthn-lib` is responsible for WebAuthn ECDSA / RSA verification. WPPack tests only its own business logic, such as user resolution, session management, and RP ID mapping |
| **Adapters that depend on PHP extensions** (`ApcuAdapter`, `RelayAdapter`) | 30-50% | Skipped if `ext-apcu` (which also needs `apc.enable_cli=1`) or `ext-relay` is not installed on the host. CI installs both and runs them |
| **Multisite-only branches** (`Site`, `Security/Bridge/SAML/src/Multisite`) | About 60% in a single-site run | Run by the multisite job in CI (PHP 8.2 × wpdb, `WP_MULTISITE=1`). The other jobs are single-site |
| **Handlers that contain `exit()` / `wp_die()`** (`WpDieHandler`, `SamlEntryPoint`) | Cannot be fully covered by tests that reach the exception | Tested up to the point just before. `@runInSeparateProcess` is not used because PHPUnit cannot catch `exit` |
| **Low-level I/O of DB drivers** (`MySQLDriver::doConnect`, gone-away detection in `PostgreSQLDriver`) | 70-80% | `mysqli_connect` / `pg_connect` are hard to mock in unit tests. Covered by integration tests that connect to each engine with `WpdbIntegrationTestTrait` |
| **Drop-in / bootstrap scripts** (`db.php`, `object-cache.php`, `fatal-error-handler.php`) | N/A | The PHP require order and constant resolution differ from `tests/bootstrap.php`, so conventional unit tests cannot handle them. `db.php` is loaded from `tests/wp-content/db.php` and exercised by the integration tests that set `DATABASE_DSN`. The others are checked by smoke tests or by hand |

### Measuring Coverage

To see unit coverage locally, install Xdebug and run:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html var/coverage
open var/coverage/index.html
```

You can also output raw Clover for a single component:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit \
    src/Component/Database/tests/ \
    --coverage-clover var/coverage-database.xml
```

CI uploads the Clover and JUnit XML files (test results) of each [parallel group](#parallel-runs)
to Codecov, which adds them up. The Codecov comment on a PR shows the coverage change for the diff.

### Guidelines for New Tests

- **Use cases (public API) first**: test the contract of interface implementations.
  Private / protected code is covered naturally through the public API
- **Mock framework dependencies**: inject `$wpdb`, `WP_Query`, `WP_Filesystem_Base`,
  and so on through DI, so that they can be replaced with mocks
  (see the tests of the relevant Subscriber / Repository)
- **Use integration tests sparingly**: prefer unit tests wherever possible. Use
  `WpdbIntegrationTestTrait` / the `wpdb://` DSN to reach the real thing only when you
  need the behaviour of a real engine
- **Areas where low coverage is acceptable**: when you touch an area in the table above,
  unit coverage is not required even for new functions. Show integration, smoke, or
  manual checks in the PR instead

## CI

The GitHub Actions workflow (`.github/workflows/ci.yml`) runs on pushes to `1.x` and on PRs that target `1.x`.

### Jobs

| Job | Details | PHP version |
|-------|------|---------------|
| PHPStan | Static analysis | 8.2 |
| Code Style | php-cs-fixer check | 8.2 |
| Compute test matrix | Builds the matrix for Tests | — |
| Tests | PHPUnit tests + coverage | 8.2 / 8.3 / 8.4 / 8.5 |

In addition, `.github/workflows/verify-lockfile.yml` verifies that `actions.lock` matches the workflows.

### Details of the Tests Job

**Matrix (17 jobs):** 16 jobs for WordPress 7.2 with PHP 8.2 / 8.3 / 8.4 / 8.5 × DB (wpdb / sqlite / mysql / postgresql), plus 1 multisite job (PHP 8.2 × wpdb, `WP_MULTISITE=1`). The tests that need AWS Emulator and dsqlproxy run in the single-site PHP 8.2 × wpdb job only. While `prerelease` in `ci.yml` is set to the next WordPress version, 1 more job (PHP 8.2 × wpdb) checks it. A manual run (`workflow_dispatch`) covers every combination of PHP × DB × WordPress. Jobs for databases other than wpdb do not fail the whole CI run when they fail (`continue-on-error`).

**Service containers:**

| Service | Image |
|---------|---------|
| MySQL | `mysql:8.4` |
| Valkey | `valkey/valkey:8` |
| DynamoDB Local | `amazon/dynamodb-local:latest` |
| Memcached | `memcached:1.6-alpine` |
| PostgreSQL | `postgres:17` |

**PHP extensions:** redis, relay, memcached, apcu, pgsql, pdo_sqlite

**Additional setup:**
- Valkey Cluster: starts 3 nodes individually with `docker run` and forms a cluster with `valkey-cli --cluster create`
- Valkey Sentinel: starts a master and a replica, then 3 Sentinel processes, and waits for them to discover the master

**Parallel runs:** `bin/test-parallel` runs the tests in 4 processes.

**Coverage:** collected with PCOV and uploaded with Codecov OIDC (`use_oidc: true`). Test results (JUnit XML) are uploaded the same way.
