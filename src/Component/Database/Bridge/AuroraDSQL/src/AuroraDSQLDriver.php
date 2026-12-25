<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use AsyncAws\Core\Configuration;
use AsyncAws\Core\Credentials\ChainProvider;
use AsyncAws\Core\Credentials\CredentialProvider;
use AsyncAws\Core\Request;
use AsyncAws\Core\RequestContext;
use AsyncAws\Core\Signer\SignerV4;
use AsyncAws\Core\Stream\StringStream;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\AuroraDSQL\Translator\AuroraDSQLQueryTranslator;
use WPPack\Component\Database\Bridge\AuroraDSQL\Translator\AuroraDSQLSchemaTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\TableInspector;
use WPPack\Component\Database\Driver\TransactionRetryInterface;
use WPPack\Component\Database\Exception\ConnectionException;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Exception\QueryException;
use WPPack\Component\Database\Result;
use WPPack\Component\Database\Statement;
use WPPack\Component\Database\Translator\QueryTranslatorInterface;

/**
 * Aurora DSQL driver — extends PostgreSQLDriver with IAM token auth, SSL, and OCC retry.
 *
 * Features (aligned with awslabs/aurora-dsql-php-pdo-pgsql):
 * - SigV4 presigned IAM tokens (auto-generated via async-aws/core)
 * - SSL verify-full with the CAs of the system (libpq 16+) + sslnegotiation=direct (libpq 17+)
 * - OCC retry with exponential backoff + jitter (single statements only)
 * - transaction() for retrying entire transaction blocks on OCC conflict
 * - New token and session before DSQL ends the session at 60 minutes
 */
class AuroraDSQLDriver extends PostgreSQLDriver implements TransactionRetryInterface
{
    private const OCC_INITIAL_WAIT_MS = 100;
    private const OCC_MAX_WAIT_MS = 5000;
    private const OCC_MULTIPLIER = 2.0;
    /**
     * We rotate the IAM token this many seconds before the actual expiry
     * returned by SigV4 presigning. The margin has to cover:
     *   - SigV4 server-side clock skew (AWS allows ±5 min, we cap at 60s).
     *   - async-aws/core credential fetch latency (≤ ~2s from IMDSv2,
     *     much higher from STS AssumeRole on first call).
     *   - Worst-case pg_connect() round trip on a saturated VPC.
     * 60s was tight for high-load production — 120s gives real headroom
     * without shortening the effective token lifetime much (default
     * duration is 900s).
     */
    private const TOKEN_REFRESH_MARGIN_SECS = 120;
    private const MAX_CONNECTION_AGE_SECS = 3300;

    private ?\DateTimeImmutable $tokenExpiresAt = null;
    private ?int $connectedAt = null;

    /** Whether transaction() has got as far as COMMIT. */
    private bool $committing = false;

    /** What CONNECTION_ID() returns, as DSQL does not number its sessions; owns the named locks. */
    private int $connectionId;
    private ?NamedLocks $locks = null;
    private ?TemporaryTables $temporaryTables = null;

    /** Runs the statements of the locks while a transaction is open. */
    private ?self $lockSession = null;

    private ?LoggerInterface $logger;
    private string $currentToken;
    private readonly string $region;
    private readonly int $tokenDurationSecs;
    private readonly int $occMaxRetries;
    private readonly ?CredentialProvider $credentialProvider;
    private readonly bool $hasStaticToken;

    /**
     * @param list<string>|null $searchPath
     */
    public function __construct(
        string $endpoint,
        string $region,
        string $database,
        string $username = 'admin',
        #[\SensitiveParameter]
        ?string $token = null,
        int $tokenDurationSecs = 900,
        int $occMaxRetries = 3,
        ?CredentialProvider $credentialProvider = null,
        ?LoggerInterface $logger = null,
        ?array $searchPath = null,
        /** CACHE of AUTO_INCREMENT columns; see AuroraDSQLSchemaTranslator. */
        private readonly int $identityCache = 1,
    ) {
        $this->region = $region;
        $this->tokenDurationSecs = $tokenDurationSecs;
        $this->occMaxRetries = $occMaxRetries;
        $this->credentialProvider = $credentialProvider;
        $this->logger = $logger;
        $this->hasStaticToken = $token !== null;
        $this->connectionId = random_int(1, 2147483647);

        $this->currentToken = $token ?? $this->generateToken($endpoint, $region, $username, $tokenDurationSecs, $credentialProvider);

        parent::__construct(
            host: $endpoint,
            username: $username,
            password: $this->currentToken,
            database: $database,
            port: 5432,
            searchPath: $searchPath,
        );
    }

    public function getPlatform(): \WPPack\Component\Database\Platform\PlatformInterface
    {
        return new DSQLPlatform();
    }

    protected function doConnect(): void
    {
        if ($this->connection !== null) {
            return;
        }

        // The token is checked when the session opens and not after, so an
        // expired one only matters here.
        if (!$this->hasStaticToken && $this->tokenExpiresAt !== null
            && new \DateTimeImmutable() >= $this->tokenExpiresAt) {
            $this->currentToken = $this->generateToken(
                $this->host,
                $this->region,
                $this->username ?? 'admin',
                $this->tokenDurationSecs,
                $this->credentialProvider,
            );
        }

        parent::doConnect();
        $this->connectedAt = time();
    }

    protected function buildConnectionString(): string
    {
        $esc = static fn(string $v): string => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $v) . "'";

        $connStr = \sprintf(
            'host=%s port=%d dbname=%s user=%s password=%s client_encoding=%s sslmode=%s',
            $esc($this->host),
            $this->port,
            $esc($this->database),
            $esc($this->username ?? 'admin'),
            $esc($this->currentToken),
            $esc('UTF8'),
            $esc('verify-full'),
        );

        // verify-full checks the certificate of DSQL, apart from the IAM token,
        // and libpq looks for the CA in ~/.postgresql/root.crt unless told to
        // use those of the system. PGSSLROOTCERT names another file.
        if (static::supportsSystemRootCertificates() && \in_array(getenv('PGSSLROOTCERT'), [false, ''], true)) {
            $connStr .= ' sslrootcert=system';
        }

        return static::supportsDirectSslNegotiation() ? $connStr . ' sslnegotiation=direct' : $connStr;
    }

    /**
     * Check if libpq supports sslrootcert=system (libpq 16+).
     */
    protected static function supportsSystemRootCertificates(): bool
    {
        return version_compare(\PGSQL_LIBPQ_VERSION, '16.0', '>=');
    }

    protected function connectionPassword(): string
    {
        return $this->currentToken;
    }

    public function getName(): string
    {
        return 'dsql';
    }

    public function getQueryTranslator(): QueryTranslatorInterface
    {
        return new AuroraDSQLQueryTranslator($this, $this->logger, $this->identityCache, $this->connectionId, $this->temporaryTables(), $this->inspector());
    }

    protected function createInspector(): TableInspector
    {
        return AuroraDSQLQueryTranslator::createInspector($this, $this->logger);
    }

    /**
     * Execute query with OCC retry (only outside transactions).
     *
     * Inside a transaction, individual statements are not retried — the
     * entire transaction must be retried via transaction(). This matches
     * the AWS DSQLPdo::exec() semantics. It holds for a transaction opened
     * with a plain BEGIN as well: a conflict is reported by COMMIT, and a
     * second COMMIT would succeed with the changes already rolled back.
     */
    protected function doExecuteQuery(string $sql, array $params = []): Result
    {
        [$sql, $params] = $this->withLocks($sql, $params);
        $this->renewAgedConnection();

        if ($this->occMaxRetries === 0 || $this->inTransaction()) {
            return parent::doExecuteQuery($sql, $params);
        }

        return $this->executeWithOccRetry(
            fn(): Result => parent::doExecuteQuery($sql, $params),
            static fn(): bool => preg_match('/^\s*(?:SELECT|EXPLAIN|SHOW)\b/i', $sql) === 1,
        );
    }

    protected function doExecuteStatement(string $sql, array $params = []): int
    {
        $marker = AuroraDSQLSchemaTranslator::batchMarker();
        if (str_starts_with($sql, $marker)) {
            return $this->executeInBatches(substr($sql, \strlen($marker)));
        }

        $typeChange = ColumnTypeChange::fromStatement($sql);
        if ($typeChange !== null) {
            $typeChange->apply($this, $this->executeInBatches(...));

            return 0;
        }

        $temporaryTable = TemporaryTableStatement::fromStatement($sql);
        if ($temporaryTable !== null) {
            return $temporaryTable->apply(
                $this->temporaryTables(),
                fn(string $sql, array $params): array => $this->executeQuery($sql, $params)->fetchAllAssociative(),
                $this->executeStatement(...),
                $params,
                $this->inTransaction(),
            );
        }

        [$sql, $params] = $this->withLocks($sql, $params);

        $this->renewAgedConnection();

        if ($this->occMaxRetries === 0 || $this->inTransaction()) {
            return parent::doExecuteStatement($sql, $params);
        }

        try {
            return $this->executeWithOccRetry(fn(): int => parent::doExecuteStatement($sql, $params));
        } catch (DriverException $e) {
            if (!$this->waitForIndexes($sql, $e)) {
                throw $e;
            }

            return $this->executeWithOccRetry(fn(): int => parent::doExecuteStatement($sql, $params));
        }
    }

    /**
     * Unique indexes are built in the background, and ON CONFLICT is refused
     * until they are complete.
     *
     * @return bool whether there was one to wait for
     */
    private function waitForIndexes(string $sql, DriverException $e): bool
    {
        if (preg_match('/no unique or exclusion constraint matching the ON CONFLICT|ON CONFLICT does not support deferrable/', $e->getMessage()) !== 1
            || preg_match('/\bINSERT\s+INTO\s+(?:"((?:[^"]|"")+)"|(\w+))/i', $sql, $m) !== 1) {
            return false;
        }

        $table = $m[1] !== '' ? str_replace('""', '"', $m[1]) : $m[2];
        $indexes = 'FROM pg_index i JOIN pg_class t ON t.oid = i.indrelid WHERE t.relname = ? AND pg_table_is_visible(t.oid) AND NOT i.indisvalid';
        $jobs = parent::doExecuteQuery(
            "SELECT job_id FROM sys.jobs WHERE status <> 'failed' AND object_id IN (SELECT i.indexrelid $indexes)",
            [$table],
        )->fetchAllAssociative();
        foreach ($jobs as $job) {
            parent::doExecuteQuery(\sprintf('CALL sys.wait_for_job(%s)', $this->quoteStringLiteral((string) $job['job_id'])));
        }

        // The index is marked as valid a moment after its job
        for ($i = 0; $jobs !== [] && $i < 50 && parent::doExecuteQuery('SELECT 1 ' . $indexes, [$table])->fetchOne() !== false; ++$i) {
            usleep(100000);
        }

        return $jobs !== [];
    }

    /**
     * Repeats an UPDATE that only finds rows it has not changed yet. Wide rows
     * reach the 10 MiB of a transaction before its 3,000 rows: then fewer are
     * taken at a time.
     *
     * @return int the number of rows changed
     */
    private function executeInBatches(string $sql): int
    {
        $size = AuroraDSQLSchemaTranslator::MAX_CHANGED_ROWS;
        $total = 0;

        do {
            $this->renewAgedConnection();

            try {
                $changed = $this->executeWithOccRetry(
                    fn(): int => $this->executeBatch(\sprintf($sql, $size)),
                    static fn(): bool => true,
                );
            } catch (DriverException $e) {
                if ($size === 1 || preg_match('/\btransaction (?:size|row) limit\b/i', self::primaryMessage($e)) !== 1) {
                    throw $e;
                }

                $size = intdiv($size, 2);
                $changed = $size;

                continue;
            }

            $total += $changed;
        } while ($changed >= $size);

        return $total;
    }

    protected function executeBatch(string $sql): int
    {
        return parent::doExecuteStatement($sql);
    }

    protected function doPrepare(string $sql): Statement
    {
        $this->renewAgedConnection();

        return parent::doPrepare($sql);
    }

    protected function doBeginTransaction(): void
    {
        $this->renewAgedConnection();

        parent::doBeginTransaction();
    }

    /**
     * MySQL commits the open transaction before a statement that changes the
     * schema. DSQL takes one such statement in a transaction, and none along
     * with changes of rows.
     */
    public function runAsMySQL(string $sql, \Closure $statement): mixed
    {
        if ($this->inTransaction() && preg_match('/^\s*(?:(?:CREATE|DROP)\b(?!\s+TEMPORARY\b)|(?:ALTER|TRUNCATE|RENAME)\b)/i', $sql) === 1) {
            $this->executeStatement('COMMIT');
        }

        return parent::runAsMySQL($sql, $statement);
    }

    // ── Named locks ──

    public function __clone()
    {
        parent::__clone();
        $this->connectedAt = null;
        $this->connectionId = random_int(1, 2147483647);
        $this->locks = $this->lockSession = $this->temporaryTables = null;
    }

    public function close(): void
    {
        try {
            $this->locks?->releaseAll();
        } catch (DriverException $e) {
            $this->logger?->warning(\sprintf('[AuroraDSQL] The locks were not released: %s', $e->getMessage()));
        }
        $this->lockSession?->close();
        $this->lockSession = null;

        try {
            $this->temporaryTables?->dropAll();
        } catch (DriverException $e) {
            $this->logger?->warning(\sprintf('[AuroraDSQL] The temporary tables were not dropped: %s', $e->getMessage()));
        }

        parent::close();
    }

    /**
     * @param list<mixed> $params
     *
     * @return array{string, list<mixed>}
     */
    private function withLocks(string $sql, array $params): array
    {
        $statement = LockStatement::fromStatement($sql);
        if ($statement === null) {
            return [$sql, $params];
        }

        $this->locks ??= new NamedLocks(function (string $sql, array $params): array {
            // A lock takes effect at once, and stays when the transaction is undone
            $session = $this->inTransaction() ? $this->lockSession ??= clone $this : $this;

            return $session->executeQuery($sql, $params)->fetchAllAssociative();
        }, $this->connectionId);

        return $statement->resolve($this->locks, $params);
    }

    private function temporaryTables(): TemporaryTables
    {
        return $this->temporaryTables ??= new TemporaryTables(function (string $sql, array $params): array {
            if (preg_match('/^SELECT\b/', $sql) === 1) {
                return $this->executeQuery($sql, $params)->fetchAllAssociative();
            }
            $this->executeStatement($sql, $params);

            return [];
        }, $this->connectionId);
    }

    // ── Transaction with OCC retry ──

    /**
     * Execute a callback inside a transaction with automatic OCC retry.
     *
     * On OCC conflict (SQLSTATE 40001, OC000, OC001), the transaction is
     * rolled back and the entire callback is re-executed with exponential
     * backoff. This matches the AWS DSQLPdo::transaction() pattern.
     *
     * "server unavailable" is retried as well, unless it comes from COMMIT:
     * the changes may have been saved then, and would be made twice.
     *
     * The callback should NOT call beginTransaction() or commit(). Not to be
     * called inside an open transaction: Connection::transactional() runs the
     * callback as part of it instead.
     *
     * @template T
     *
     * @param callable(self): T $callback
     *
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $operation = function () use ($callback): mixed {
            $this->committing = false;
            $this->beginTransaction();

            try {
                $result = $callback($this);
                $this->committing = true;
                $this->commit();

                return $result;
            } catch (\Throwable $e) {
                if ($this->inTransaction()) {
                    try {
                        $this->rollBack();
                    } catch (DriverException $rollbackEx) {
                        $this->logger?->error(\sprintf(
                            '[AuroraDSQL] rollBack() failed during OCC retry: %s',
                            $rollbackEx->getMessage(),
                        ));
                    }
                }

                throw $e;
            }
        };

        return $this->executeWithOccRetry($operation, fn(): bool => !$this->committing);
    }

    // ── Token management ──

    /**
     * DSQL ends a session after 60 minutes. Long-running workers reconnect a
     * little earlier, between transactions, rather than lose a query to it. A
     * token given to the constructor has usually expired by then, so such a
     * connection is used for as long as it lasts.
     */
    private function renewAgedConnection(): void
    {
        if ($this->connection !== null
            && $this->connectedAt !== null
            && time() - $this->connectedAt >= self::MAX_CONNECTION_AGE_SECS
            && !$this->hasStaticToken
            && !$this->inTransaction()) {
            // The locks are not those of the session, and are kept
            $this->doClose();
        }
    }

    /**
     * Generate IAM authentication token via SigV4 presigned URL.
     *
     * Uses the same pattern as ElastiCacheIamTokenGenerator.
     */
    private function generateToken(
        string $endpoint,
        string $region,
        string $username,
        int $tokenDurationSecs,
        ?CredentialProvider $credentialProvider,
    ): string {
        if (!class_exists(Configuration::class)) {
            throw new ConnectionException(
                'Aurora DSQL requires async-aws/core for IAM token generation. '
                . 'Install it via: composer require async-aws/core. '
                . 'Alternatively, provide a pre-generated token via the constructor.',
            );
        }

        $provider = $credentialProvider ?? ChainProvider::createDefaultChain();
        $credentials = $provider->getCredentials(
            Configuration::create(['region' => $region]),
        );

        if ($credentials === null) {
            throw new ConnectionException(
                'Unable to resolve AWS credentials for Aurora DSQL.',
            );
        }

        $action = $username === 'admin' ? 'DbConnectAdmin' : 'DbConnect';

        $request = new Request('GET', '/', [], [], StringStream::create(''));
        $request->setEndpoint(\sprintf('https://%s', $endpoint));
        $request->setQueryAttribute('Action', $action);

        $expiresAt = new \DateTimeImmutable(\sprintf('+%d seconds', $tokenDurationSecs));
        $context = new RequestContext([
            'expirationDate' => $expiresAt,
        ]);

        $signer = new SignerV4('dsql', $region);
        $signer->presign($request, $credentials, $context);

        // Track token expiry with refresh margin
        $this->tokenExpiresAt = $expiresAt->modify(
            \sprintf('-%d seconds', self::TOKEN_REFRESH_MARGIN_SECS),
        );

        return str_replace('https://', '', $request->getEndpoint());
    }

    // ── OCC Retry ──

    /**
     * Execute an operation with OCC retry (exponential backoff + jitter).
     *
     * @template T
     *
     * @param \Closure(): T         $operation
     * @param (\Closure(): bool)|null $repeatable whether the failed operation has certainly changed
     *                                            nothing, so that it can follow a "server unavailable"
     *
     * @return T
     */
    private function executeWithOccRetry(\Closure $operation, ?\Closure $repeatable = null): mixed
    {
        if ($this->occMaxRetries === 0) {
            return $operation();
        }

        $waitMs = self::OCC_INITIAL_WAIT_MS;

        // Attempts = initial call + up to $occMaxRetries retries. The loop
        // is bounded by `<` so with occMaxRetries=3 we get exactly 4 total
        // calls (1 + 3), not 5. Previously `<=` produced one too many.
        for ($attempt = 0; $attempt < $this->occMaxRetries + 1; ++$attempt) {
            try {
                return $operation();
            } catch (DriverException|QueryException $e) {
                $isLastAttempt = $attempt === $this->occMaxRetries;
                $isRetryable = self::isOccError($e)
                    || ($repeatable !== null && self::isServerUnavailable($e) && $repeatable());
                if (!$isRetryable || $isLastAttempt) {
                    throw $e;
                }

                // Decorrelated jitter between waitMs/2 and waitMs so we
                // always back off at least half the base wait — the old
                // `random_int(0, waitMs) + waitMs` form could emit the
                // same lower bound as the cumulative wait, producing a
                // retry storm on synchronised client clocks.
                $sleepMs = random_int((int) ($waitMs / 2), $waitMs);

                $this->logger?->warning(\sprintf(
                    '[AuroraDSQL] %s, retrying (attempt %d/%d, wait %.2fs)',
                    self::isOccError($e) ? 'OCC conflict' : 'Server unavailable',
                    $attempt + 1,
                    $this->occMaxRetries,
                    $sleepMs / 1000.0,
                ));

                usleep($sleepMs * 1000);
                $waitMs = (int) min($waitMs * self::OCC_MULTIPLIER, self::OCC_MAX_WAIT_MS);
            }
        }

        throw new DriverException('OCC max retries exceeded');
    }

    /**
     * Check if an exception is an OCC conflict error.
     *
     * DSQL reports SQLSTATE 40001 with its own code in the text: "ERROR:
     * change conflicts with another transaction (OC000)", or OC001 when the
     * schema has changed. libpq leaves the SQLSTATE itself out by default, so
     * it is looked for only where the other forms of a message put it: the
     * same digits can be part of a value.
     */
    private static function isOccError(\Throwable $e): bool
    {
        return preg_match(
            '/\(OC\d{3}\)|SQLSTATE[ \[]40001\b|^(?:\w+:\s+)?(?:(?:40001|OC\d{3}):|could not serialize access\b)/',
            self::primaryMessage($e),
        ) === 1;
    }

    /**
     * The first line of what the server reported. Those after it (DETAIL,
     * CONTEXT) quote values. Connection wraps the exception of the driver.
     */
    private static function primaryMessage(\Throwable $e): string
    {
        return explode("\n", $e instanceof QueryException ? $e->dbError : $e->getMessage(), 2)[0];
    }

    /**
     * A temporary condition (SQLSTATE XX000) that leaves the connection open.
     *
     * @see https://docs.aws.amazon.com/aurora-dsql/latest/userguide/troubleshooting.html
     */
    private static function isServerUnavailable(\Throwable $e): bool
    {
        return preg_match('/^(?:\w+:\s+)?(?:XX000:\s+)?server unavailable\b/', self::primaryMessage($e)) === 1;
    }
}
