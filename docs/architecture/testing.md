# Testing

English | [日本語](../ja/architecture/testing.md)

How to run and write the tests of WPPack, the coverage policy, and the CI setup.

The tests use PHPUnit 11 and wp-phpunit. WordPress is always loaded, so every test can use the WordPress functions.

## Where to start

| Goal | Page |
|---|---|
| Run the tests | [Run the tests](#run-the-tests) on this page |
| Change the database engine or run as a multisite | [Environment variables](#environment-variables) on this page |
| Check which services are needed | [Test services](#test-services) on this page |
| Add a test | [Writing tests](#writing-tests) on this page |
| Check the coverage targets and how to measure coverage | [Coverage](#coverage) on this page |
| Check the CI setup | [CI](#ci) on this page |

## Run the tests

```bash
# 1. Start the services (uses Apple container)
bin/test-services up
eval "$(bin/test-services env)"   # Sets the database address and enables the AWS Emulator and dsqlproxy tests

# 2. Run the tests
vendor/bin/phpunit

# 3. Stop the services
bin/test-services down
```

Without Apple container, start the services with `docker compose up -d --wait`. `docker-compose.yml` has no aws-emulator and dsql, so the tests that use them are skipped.

### Running some of the tests

```bash
# By test suite
vendor/bin/phpunit --testsuite Component

# By file
vendor/bin/phpunit src/Component/HttpClient/tests/HttpClientTest.php
```

`phpunit.xml.dist` defines the test suites.

| Suite | Directory |
|---|---|
| Component | `src/Component/*/tests` |
| Bridge | `src/Component/*/Bridge/*/tests` |
| Plugin | `src/Plugin/*/tests` |
| MuPlugin | `src/MuPlugin/*/tests` |

### Running in parallel

```bash
bin/test-parallel
```

This runs all tests at once in 4 groups. The output of each group is saved in `var/tests/<group>.txt`.

| Group | Tests |
|---|---|
| `data` | Database, Cache, Scim, RedisCachePlugin |
| `security` | Security, Debug, Rest |
| `plugin` | The other plugins |
| `other` | The other components, including new ones |

Each group has its own database and `wp-content`, and shares the other services. Tests that flush the same cache must be in the same group. `GROUPS` in `bin/test-parallel` defines the groups.

### Environment variables

| Variable | Default | Purpose |
|---|---|---|
| `DATABASE_DSN` | (none) | The database engine that WordPress uses. If unset, the WPPack driver connects to the MySQL in `DB_*`. With `wpdb://`, the `$wpdb` of WordPress itself is used |
| `WP_MULTISITE` | `0` | `1` installs WordPress as a multisite |
| `WPPACK_TEST_DB_HOST` | (none) | Address of MySQL (`host:port`). Takes precedence over `WPPACK_TEST_DB_PORT` |
| `WPPACK_TEST_DB_PORT` | `3307` | Port of MySQL on `127.0.0.1` |
| `WPPACK_TEST_PGSQL_HOST` / `_PORT` / `_USER` / `_PASSWORD` / `_DATABASE` | (none) / `5432` / `wppack` / `wppack` / `wppack_test` | Address for the tests that connect to PostgreSQL directly. They are skipped without a host |
| `WPPACK_TEST_AWS_ENDPOINT` / `WPPACK_TEST_AWS_CA` | (none) | URL and CA certificate of AWS Emulator |
| `WPPACK_TEST_DSQL_DSN` | (none) | DSN of dsqlproxy |

```bash
# Choose the database engine
DATABASE_DSN='wpdb://' vendor/bin/phpunit
DATABASE_DSN='sqlite:///tmp/wppack-test.db' vendor/bin/phpunit
DATABASE_DSN='mysql://root:password@127.0.0.1:3307/wppack_test' vendor/bin/phpunit
DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit

# Run as a multisite
WP_MULTISITE=1 vendor/bin/phpunit
```

## Test environment

### Test services

`bin/test-services` starts these services with [Apple container](https://github.com/apple/container). All containers are named `wppack-test-*`, and other containers are left alone. The ports are open on `127.0.0.1` only, and the data is kept in memory.

| Service | Image | Port | Purpose |
|---|---|---|---|
| mysql | `mysql:8.4` | 3307 | WordPress database (required) |
| postgres | `postgres:17` | 5433 | PostgreSQL driver |
| valkey | `valkey/valkey:8` | 6379 | RedisCache |
| valkey-cluster | `valkey/valkey:8` | 7010-7012 | Cluster mode of RedisCache (3 nodes, no replicas) |
| valkey-sentinel | `valkey/valkey:8` | 6380-6381, 26379-26381 | Sentinel mode of RedisCache (1 master, 1 replica, 3 Sentinels) |
| memcached | `memcached:1.6` | 11211 | MemcachedCache |
| dynamodb | `amazon/dynamodb-local` | 8000 | DynamoDbCache |
| aws-emulator | `docker/aws-emulator` | 9297 | S3, SQS, SES, EventBridge Scheduler, CloudWatch, RDS Data API |
| dsql | `docker/dsqlproxy` | 5434 | Aurora DSQL driver |

### Loading WordPress

`tests/bootstrap.php` loads wp-phpunit with `tests/wp-config.php` as its configuration and initializes WordPress. It then loads the admin files that the tests need, such as `wp-admin/includes/dashboard.php`. `tests/wp-config.php` is in the repository, so you do not have to create it from a copy.

| Package | Version | Purpose |
|---|---|---|
| `phpunit/phpunit` | `^11.5` | Test framework |
| `wp-phpunit/wp-phpunit` | `>=7.2 <8.0` | WordPress test library |
| `yoast/phpunit-polyfills` | `^4.0` | Compatibility between PHPUnit versions |
| `roots/wordpress-full` | `>=7.2 <8.0` | WordPress itself. Prereleases such as `7.3-beta1` can be installed too |

## Writing tests

Tests go in `tests/` of each package, with the same layout as `src/`.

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

Extend `PHPUnit\Framework\TestCase` and use the PHPUnit attributes (`#[Test]`, `#[CoversClass]`).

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

### Guidelines

- Test the behavior of the public API. Private and protected methods are covered through it.
- Inject `$wpdb`, `WP_Query`, `WP_Filesystem_Base` and the like through DI, and replace them with mocks.
- Prefer unit tests. Write integration tests, with `WpdbIntegrationTestTrait` or the `wpdb://` DSN, only to check the behavior of a real database engine.

### Mocking HTTP requests

Return the response from the `pre_http_request` filter of WordPress.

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

- For an HTTP error, set `code` in `response` to 400 or higher.
- For a connection error, return `new \WP_Error('http_request_failed', 'Could not resolve host')`. Add `\WP_Error` to the return type of the method in that case.
- Do not mock with an anonymous class that extends `HttpClient`. `withHeaders()` and `timeout()` return a clone, so values that the clone records cannot be read from the original object.

### Tests against AWS

`WPPack\Tests\Support\AwsEmulatorTrait` creates AsyncAWS clients that connect to [AWS Emulator](https://github.com/aws/aws-emulator). Name the class `*EmulatorTest`. The tests are skipped unless `WPPACK_TEST_AWS_ENDPOINT` and `WPPACK_TEST_AWS_CA` are set.

Sending through SES with an unverified address and setting an ACL on a bucket with ACLs disabled fail with the same errors as on AWS. On the other hand, the RDS Data API accepts only part of the Aurora syntax, and signatures are not checked (`--auth off`).

### Test classes

| Class | Purpose |
|---|---|
| `WPPack\Component\EventDispatcher\Test\EventDispatcherTestTrait` | Checks which events were dispatched |
| `WPPack\Component\Messenger\Test\TestMessageBus` | Message bus for tests |
| `WPPack\Component\Mailer\Test\TestMailer`, `MailerAssertions` | Record emails without sending them and check their contents |
| `WPPack\Component\Logger\Test\TestHandler` | Log handler for tests |
| `WPPack\Component\Storage\Test\InMemoryStorageAdapter` | Storage adapter that keeps files in memory |

## Coverage

### Targets

| Scope | Target |
|---|---|
| Overall | 85% or higher |
| Files that you change | 90% or higher |
| Core interfaces and services of a component | 95% or higher |
| Bridge | 80% with unit tests. Integration tests check compatibility |

### Areas exempt from the targets

These areas depend on the runtime environment or external services, and unit tests help little, so low coverage is accepted. When you change them, show the result of integration tests, smoke tests or manual checks in the pull request.

| Area | Reason and how it is checked |
|---|---|
| API calls of AWS bridges (`S3StorageAdapter`, `CloudWatchMetricProvider`, `MySQLDataApiDriver`, `PostgreSQLDataApiDriver`, `SesApiTransport`) | Unit tests check the parameters, error classification and retries with mocks. `*EmulatorTest` checks that requests are accepted. Signing and region resolution are left to the tests of the AWS SDK |
| WebAuthn cryptography (`Security/Bridge/Passkey/src/Ceremony/*`) | `web-auth/webauthn-lib` verifies the signatures. WPPack tests user resolution, session management and RP ID mapping |
| Adapters that depend on PHP extensions (`ApcuAdapter`, `RelayAdapter`) | Skipped without `ext-apcu` (which also needs `apc.enable_cli=1`) and `ext-relay`. CI installs both and runs them |
| Multisite-only code (`Site`, `Security/Bridge/SAML/src/Multisite`) | Runs in the multisite job of CI |
| Code with `exit()` and `wp_die()` (`WpDieHandler`, `SamlEntryPoint`) | Tested up to the point before it ends. `@runInSeparateProcess` is not used, because PHPUnit cannot catch `exit` |
| Connection code of database drivers (`MySQLDriver::doConnect`, detection of lost connections in `PostgreSQLDriver`) | `mysqli_connect` and `pg_connect` are hard to mock, so `WpdbIntegrationTestTrait` connects to each engine |
| Drop-ins and startup scripts (`db.php`, `object-cache.php`, `fatal-error-handler.php`) | The load order and constants differ from `tests/bootstrap.php`, so unit tests cannot cover them. `db.php` is loaded from `tests/wp-content/db.php` and checked by the integration tests with `DATABASE_DSN`. The others are checked by smoke tests or by hand |

### Measuring coverage

Measuring locally requires Xdebug.

```bash
# Output as HTML
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html var/coverage
open var/coverage/index.html

# Output one component as Clover
XDEBUG_MODE=coverage vendor/bin/phpunit \
    src/Component/Database/tests/ \
    --coverage-clover var/coverage-database.xml
```

Codecov shows the results of CI. It records the overall coverage, the coverage per component (`individual_components` in `codecov.yml`) and the change made by a pull request.

## CI

`.github/workflows/ci.yml` runs on pushes to `1.x` and on pull requests against `1.x`.

| Job | Work | PHP |
|---|---|---|
| PHPStan | Static analysis | 8.2 |
| Code Style | Check with php-cs-fixer | 8.2 |
| Compute test matrix | Builds the matrix for Tests | — |
| Tests | Tests and coverage | 8.2 / 8.3 / 8.4 / 8.5 |

`.github/workflows/verify-lockfile.yml` checks that `actions.lock` matches the workflows.

### Test matrix

These 17 jobs run against WordPress 7.2.

| Jobs | PHP | Database | Number |
|---|---|---|---|
| Single site | 8.2 / 8.3 / 8.4 / 8.5 | wpdb / sqlite / mysql / postgresql | 16 |
| Multisite (`WP_MULTISITE=1`) | 8.2 | wpdb | 1 |

- A failure in a job for a database other than wpdb does not fail the whole CI run (`continue-on-error`).
- The tests that use AWS Emulator and dsqlproxy run only in the single-site PHP 8.2 × wpdb job.
- Setting `prerelease` in `ci.yml` to the next WordPress version adds one PHP 8.2 × wpdb job.
- A manual run (`workflow_dispatch`) covers every combination of PHP, database and WordPress.

### Environment of the test jobs

| Item | Details |
|---|---|
| Service containers | `mysql:8.4`, `valkey/valkey:8`, `amazon/dynamodb-local:latest`, `memcached:1.6-alpine`, `postgres:17` |
| Valkey Cluster | Starts 3 nodes with `docker run` and forms a cluster with `valkey-cli --cluster create` |
| Valkey Sentinel | Starts a master, a replica and 3 Sentinels, and waits until the master is found |
| PHP extensions | redis, relay, memcached, apcu, pgsql, pdo_sqlite |
| Execution | [In parallel](#running-in-parallel) with `bin/test-parallel` |
| Coverage | Measured with PCOV. The Clover and JUnit XML files of each group are uploaded to Codecov with OIDC authentication |
