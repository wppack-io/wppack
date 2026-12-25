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

namespace WPPack\Component\Database\Bridge\PostgreSQL;

use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\TableInspector;
use WPPack\Component\Database\Driver\AbstractDriver;
use WPPack\Component\Database\Driver\MySQLTransactionInterface;
use WPPack\Component\Database\Exception\ConnectionException;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Platform\PlatformInterface;
use WPPack\Component\Database\Result;
use WPPack\Component\Database\Sql\PlaceholderScanner;
use WPPack\Component\Database\Statement;

class PostgreSQLDriver extends AbstractDriver implements MySQLTransactionInterface
{
    /**
     * The column by which a translated INSERT returns the generated ID, or 0
     * for a table that generates none. lastval() would report the ID of an
     * earlier INSERT there, and fails when there was none.
     */
    public const INSERT_ID_COLUMN = '_wppack_insert_id';

    /**
     * The setting of the session in which LAST_INSERT_ID(expr) keeps its
     * value for LAST_INSERT_ID().
     */
    public const INSERT_ID_SETTING = 'wppack.last_insert_id';

    private const STATEMENT_SAVEPOINT = '_wppack_statement';

    private const OID_BOOL = 16;
    private const OID_BYTEA = 17;
    private const OID_TEXT = 25;
    private const OID_UNKNOWN = 705;
    private const OID_BPCHAR = 1042;
    private const OID_VARCHAR = 1043;
    private const OID_DATE = 1082;
    private const OID_TIMESTAMP = 1114;
    private const OID_TIMESTAMPTZ = 1184;

    /** @var \PgSql\Connection|null */
    protected mixed $connection = null;
    protected bool $inTx = false;
    private int $stmtCounter = 0;
    private ?ParameterTypes $parameterTypes = null;
    private ?TableInspector $inspector = null;

    /** null when the last INSERT did not say, and the session has to be asked. */
    private ?int $generatedId = null;

    /** Whether the savepoint of runAsMySQL() is the latest of the open transaction. */
    private bool $hasStatementSavepoint = false;

    /** Whether LAST_INSERT_ID(expr) has set a value, which an ID generated later replaces. */
    private bool $hasInsertIdSetting = false;

    public function __construct(
        protected readonly string $host,
        protected readonly ?string $username,
        #[\SensitiveParameter]
        protected readonly ?string $password,
        protected readonly string $database,
        protected readonly int $port = 5432,
        /**
         * Persistent connection opt-in. When true, doConnect() calls
         * pg_pconnect() instead of pg_connect(), so the connection is
         * recycled from php-fpm's pool between requests. Default false
         * to match wpdb's per-request connection model; opt-in is
         * intended for WP-CLI workers and queue consumers where the TCP
         * + TLS handshake cost dominates.
         */
        protected readonly bool $persistent = false,
        /**
         * PostgreSQL search_path to set immediately after connect. Accepts
         * a single schema name or a comma-separated list (e.g.
         * 'tenant_42,public'). When null, the server-side default applies
         * — usually `"$user", public`. Doctrine DBAL doesn't expose this
         * knob; we do because WordPress multisite frequently wants to
         * isolate schemas per blog or per tenant.
         *
         * @var list<string>|null
         */
        protected readonly ?array $searchPath = null,
    ) {}

    /**
     * A driver with the same settings and a session of its own.
     */
    public function __clone()
    {
        $this->connection = null;
        $this->inTx = $this->hasInsertIdSetting = $this->hasStatementSavepoint = false;
        $this->generatedId = null;
        $this->parameterTypes = null;
        $this->inspector?->forget();
    }

    public function getName(): string
    {
        return 'pgsql';
    }

    public function isConnected(): bool
    {
        return $this->connection !== null;
    }

    /**
     * The server says whether a transaction is open, so one that SQL begins or
     * ends counts as well, such as $wpdb->query('START TRANSACTION').
     */
    public function inTransaction(): bool
    {
        if ($this->connection === null) {
            return $this->inTx;
        }

        return \in_array(pg_transaction_status($this->connection), [\PGSQL_TRANSACTION_INTRANS, \PGSQL_TRANSACTION_INERROR], true);
    }

    public function getPlatform(): PlatformInterface
    {
        return new PostgreSQLPlatform();
    }

    public function getQueryTranslator(): \WPPack\Component\Database\Translator\QueryTranslatorInterface
    {
        return new PostgreSQLQueryTranslator($this, inspector: $this->inspector());
    }

    public function getNativeConnection(): mixed
    {
        return $this->connection;
    }

    public function quoteStringLiteral(string $value): string
    {
        $this->ensureConnected();

        $quoted = pg_escape_literal($this->connection, NulByte::encode($value));
        if ($quoted === false) {
            throw new DriverException('Failed to quote string literal.');
        }

        return $quoted;
    }

    protected function doConnect(): void
    {
        if ($this->connection !== null) {
            return;
        }

        // PHP's pg_connect() normally caches the native resource per
        // connection string — two Driver instances built with the same
        // DSN would otherwise share a single underlying handle, so
        // calling close() on one of them (tests, scripts rotating a
        // driver) would invalidate the other driver mid-query. Force
        // a fresh connection for non-persistent drivers so each
        // Driver::close() is isolated.
        $connectionString = $this->buildConnectionString();
        $reason = '';
        set_error_handler(static function (int $severity, string $message) use (&$reason): bool {
            $reason = $message;

            return true;
        });

        try {
            $connection = $this->persistent
                ? pg_pconnect($connectionString)
                : pg_connect($connectionString, \PGSQL_CONNECT_FORCE_NEW);
        } finally {
            restore_error_handler();
        }

        if ($connection === false) {
            throw new ConnectionException('Failed to connect to PostgreSQL: ' . $this->describeConnectionFailure($reason));
        }

        $this->connection = $connection;

        try {
            $this->applySearchPath();
        } catch (ConnectionException $e) {
            // The next query would take the open connection as ready and run
            // in the default schema.
            $this->doClose();

            throw $e;
        }
    }

    /**
     * What libpq reports tells DNS, TLS and login failures apart. The
     * password is not part of it, but exceptions get logged.
     */
    private function describeConnectionFailure(string $reason): string
    {
        $reason = trim((string) preg_replace('/^pg_p?connect\(\): (?:Unable to connect to PostgreSQL server: )?/', '', $reason));

        $password = $this->connectionPassword();
        if ($password !== null && $password !== '') {
            $reason = str_replace($password, '********', $reason);
        }

        return $reason !== '' ? $reason : 'unknown error';
    }

    protected function connectionPassword(): ?string
    {
        return $this->password;
    }

    /**
     * Emit `SET search_path TO ...` when a schema list was configured.
     * Each entry is quoted as an identifier to accommodate names with
     * uppercase letters, reserved words, or non-ASCII characters.
     * Nothing runs when searchPath is null — PostgreSQL falls back to its
     * role / database default (`"$user", public`).
     *
     * Protected so the Aurora DSQL subclass (which overrides doConnect()
     * for IAM token refresh) can re-apply it after its own connect path.
     */
    protected function applySearchPath(): void
    {
        if ($this->searchPath === null || $this->searchPath === [] || $this->connection === null) {
            return;
        }

        $parts = array_map(
            static function (string $schema): string {
                // libpq treats identifiers as C-strings; a NUL byte truncates
                // silently server-side and the wrong schema gets selected.
                // Reject early rather than let the connection use a mangled
                // path.
                if (strpbrk($schema, "\0\n\r") !== false) {
                    throw new ConnectionException(
                        'search_path entries must not contain NUL / newline / CR characters.',
                    );
                }

                return '"' . str_replace('"', '""', $schema) . '"';
            },
            $this->searchPath,
        );

        $result = @pg_query($this->connection, 'SET search_path TO ' . implode(', ', $parts));
        if ($result === false) {
            throw new ConnectionException(\sprintf(
                'Failed to set search_path to "%s": %s',
                implode(', ', $this->searchPath),
                pg_last_error($this->connection) ?: 'unknown error',
            ));
        }
    }

    /**
     * Build the libpq connection string.
     *
     * Subclasses (e.g., AuroraDSQLDriver) can override to add SSL, sslnegotiation, etc.
     */
    protected function buildConnectionString(): string
    {
        $esc = static fn(string $v): string => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $v) . "'";

        // libpq falls back to $PGUSER / $PGPASSWORD (and .pgpass) when the
        // corresponding key is omitted. Keep nulls out of the conn string
        // so "not provided" and "explicit empty" stay distinguishable.
        $parts = [
            'host=' . $esc($this->host),
            'port=' . $this->port,
            'dbname=' . $esc($this->database),
        ];
        if ($this->username !== null) {
            $parts[] = 'user=' . $esc($this->username);
        }
        if ($this->password !== null) {
            $parts[] = 'password=' . $esc($this->password);
        }
        $parts[] = 'client_encoding=' . $esc('UTF8');

        return implode(' ', $parts);
    }

    /**
     * Check if libpq supports sslnegotiation=direct (libpq 17+).
     */
    protected static function supportsDirectSslNegotiation(): bool
    {
        if (\defined('PGSQL_LIBPQ_VERSION')) {
            return version_compare((string) \PGSQL_LIBPQ_VERSION, '17.0', '>=');
        }

        return false;
    }

    protected function doClose(): void
    {
        if ($this->connection !== null) {
            pg_close($this->connection);
        }

        $this->connection = null;
        $this->inTx = $this->hasStatementSavepoint = false;
        $this->hasInsertIdSetting = false;
    }

    protected function doExecuteQuery(string $sql, array $params = []): Result
    {
        $this->ensureConnected();

        $pgResult = $this->send($sql, $params);
        if ($pgResult === false) {
            $this->throwQueryError();
        }
        $this->noteInsertIdSetting($sql);
        $this->noteSavepoints($sql);

        return $this->createResult($pgResult);
    }

    protected function doExecuteStatement(string $sql, array $params = []): int
    {
        $this->ensureConnected();

        $pgResult = $this->send($sql, $params);
        if ($pgResult === false) {
            $this->throwQueryError();
        }

        if (preg_match('/^\s*(?:CREATE|ALTER|DROP)\b/i', $sql) === 1) {
            $this->inspector?->forget();
        }

        return $this->completeStatement($sql, $pgResult);
    }

    /**
     * @param array<int|string, mixed> $params
     */
    private function send(string $sql, array $params): \PgSql\Result|false
    {
        $connection = $this->connection;
        if ($connection === null) {
            return false;
        }
        if ($params === []) {
            return @pg_query($connection, $sql);
        }

        $statement = $this->convertPlaceholders($sql);
        $params = $this->normalizeParams($sql, $params);
        $result = @pg_query_params($connection, $statement, $params);
        // MySQL reads a number in any text. That is rare enough to look for it only now.
        for ($i = \count($params); $result === false && $i > 0; --$i) {
            $found = preg_match('/invalid input syntax for type (?<type>smallint|integer|bigint|numeric|real|double precision)\b.*parameter \$(?<number>\d+)/s', (string) pg_last_error($connection), $m) === 1;
            $value = $found ? $params[(int) $m['number'] - 1] ?? null : null;
            if (!$found || !\is_string($value) || is_numeric($value) || !$this->undoStatement()) {
                break;
            }
            $params[(int) $m['number'] - 1] = NumericText::read($value, $m['type']);
            $result = @pg_query_params($connection, $statement, $params);
        }

        return $result;
    }

    /**
     * @return bool whether another statement can run after the one that failed
     */
    private function undoStatement(): bool
    {
        return !$this->inTransaction() || ($this->hasStatementSavepoint && $this->control('ROLLBACK TO SAVEPOINT ' . self::STATEMENT_SAVEPOINT));
    }

    /**
     * Values are strings as PostgreSQL writes them, except where MySQL code
     * would read something else: a condition is 1 or 0 rather than t or f
     * (a true "f" in PHP), binary data is not in hexadecimal, a CHAR has no
     * spaces at its end, and a zero date or a NUL byte is what it was when it
     * was written.
     */
    private function createResult(\PgSql\Result $pgResult): Result
    {
        /** @var list<list<mixed>> */
        $rows = pg_fetch_all($pgResult, \PGSQL_NUM) ?: [];

        $names = $convert = $expressions = [];
        for ($i = 0, $count = $rows === [] ? 0 : pg_num_fields($pgResult); $i < $count; ++$i) {
            $converter = match ((int) pg_field_type_oid($pgResult, $i)) {
                self::OID_BOOL => static fn(string $value): string => $value === 't' ? '1' : '0',
                self::OID_BYTEA => pg_unescape_bytea(...),
                // MySQL takes the spaces that fill a CHAR off again.
                self::OID_BPCHAR => static fn(string $value): string => NulByte::decode(rtrim($value, ' ')),
                self::OID_TEXT, self::OID_VARCHAR, self::OID_UNKNOWN => static fn(string $value): string => NulByte::decode(ZeroDate::decode($value)),
                self::OID_DATE, self::OID_TIMESTAMP, self::OID_TIMESTAMPTZ => ZeroDate::decode(...),
                default => null,
            };
            $names[] = pg_field_name($pgResult, $i);
            if (pg_field_table($pgResult, $i, true) === false) {
                $expressions[$i] = true;
            }
            if ($converter !== null) {
                $convert[$i] = $converter;
            }
        }
        pg_free_result($pgResult);

        if ($convert !== []) {
            foreach ($rows as &$row) {
                foreach ($convert as $i => $converter) {
                    if ($row[$i] !== null) {
                        $row[$i] = $converter($row[$i]);
                    }
                }
            }
            unset($row);
        }

        return Result::fromColumns($names, $rows, expressions: $expressions);
    }

    private function completeStatement(string $sql, \PgSql\Result $pgResult): int
    {
        if (preg_match('/^\s*(?:INSERT|WITH)\b/i', $sql)) {
            $this->generatedId = str_contains($sql, self::INSERT_ID_COLUMN)
                ? (pg_num_rows($pgResult) > 0 ? (int) pg_fetch_result($pgResult, 0, self::INSERT_ID_COLUMN) : 0)
                : null;
            // LAST_INSERT_ID() is that of this row from now on.
            if ($this->generatedId > 0 && $this->hasInsertIdSetting && !str_contains($sql, self::INSERT_ID_SETTING) && $this->connection !== null) {
                $reset = @pg_query($this->connection, \sprintf("SELECT SET_CONFIG('%s', '', false)", self::INSERT_ID_SETTING));
                if ($reset !== false) {
                    pg_free_result($reset);
                    $this->hasInsertIdSetting = false;
                }
            }
        }
        $this->noteInsertIdSetting($sql);
        $this->noteSavepoints($sql);

        $affected = pg_affected_rows($pgResult);
        $this->assertCommitted($sql, $pgResult);
        pg_free_result($pgResult);

        return $affected;
    }

    /**
     * PostgreSQL gives up the whole transaction at the first error. A
     * savepoint before each statement keeps it to that statement, and costs
     * one round trip.
     */
    public function runAsMySQL(string $sql, \Closure $statement): mixed
    {
        if (!$this->inTransaction() || preg_match('/^\s*(?:BEGIN|START|COMMIT|END|ROLLBACK|SAVEPOINT|RELEASE)\b/i', $sql) === 1) {
            return $statement();
        }

        $savepoint = 'SAVEPOINT ' . self::STATEMENT_SAVEPOINT;
        $isGuarded = $this->control(($this->hasStatementSavepoint ? 'RELEASE ' . $savepoint . '; ' : '') . $savepoint);
        $this->hasStatementSavepoint = $isGuarded;

        try {
            return $statement();
        } catch (\Throwable $e) {
            // Of these MySQL undoes the transaction as well
            if ($isGuarded && $this->inTransaction() && preg_match('/deadlock detected|could not serialize access|\(OC\d{3}\)/', $e->getMessage()) !== 1) {
                $this->control('ROLLBACK TO ' . $savepoint);
            }

            throw $e;
        }
    }

    /**
     * @return bool false when the transaction had failed already
     */
    private function control(string $sql): bool
    {
        $result = $this->connection !== null ? @pg_query($this->connection, $sql) : false;
        if ($result === false) {
            return false;
        }
        pg_free_result($result);

        return true;
    }

    private function noteSavepoints(string $sql): void
    {
        if ($this->hasStatementSavepoint && (!$this->inTransaction() || preg_match('/^\s*(?:BEGIN|START|SAVEPOINT|RELEASE|ROLLBACK)\b/i', $sql) === 1)) {
            $this->hasStatementSavepoint = false;
        }
    }

    private function noteInsertIdSetting(string $sql): void
    {
        $this->hasInsertIdSetting = $this->hasInsertIdSetting || str_contains($sql, "SET_CONFIG('" . self::INSERT_ID_SETTING . "'");
    }

    /**
     * After an error in a transaction PostgreSQL answers COMMIT with a
     * rollback, and reports no error. MySQL keeps what succeeded, so its
     * callers take a COMMIT without an error as saved.
     */
    private function assertCommitted(string $sql, \PgSql\Result $pgResult): void
    {
        if (pg_result_status($pgResult, \PGSQL_STATUS_STRING) === 'ROLLBACK' && preg_match('/^\s*(?:COMMIT|END)\b/i', $sql)) {
            $this->inTx = $this->hasStatementSavepoint = false;

            throw new DriverException('The transaction was rolled back instead of committed, because an earlier statement in it had failed.');
        }
    }

    /**
     * NUL bytes, at which libpq would end the value, are stored as NulByte
     * says.
     *
     * Coerce MySQL's "zero date" sentinels ('0000-00-00', '0000-00-00
     * 00:00:00') into the earliest value PostgreSQL accepts. The
     * translator already rewrites these when they appear as string
     * literals in the SQL text, but parameter-bound queries never
     * touch that path — the sentinels land in pg_query_params() and
     * PG rejects them as out-of-range. Keep this in sync with
     * PostgreSQLQueryTranslator::translateString().
     *
     * Numbers written as text are what MySQL makes of them ({@see NumericText}).
     *
     * @param array<int|string, mixed> $params
     * @return array<int|string, mixed>
     */
    private function normalizeParams(string $sql, array $params): array
    {
        $this->parameterTypes ??= new ParameterTypes($this->columnTypes(...));
        $params = NumericText::encodeParameters($sql, $params, $this->parameterTypes);
        $params = BinaryValue::encodeParameters($sql, $params, $this->parameterTypes);

        foreach ($params as $key => $value) {
            if (!\is_string($value)) {
                continue;
            }
            $params[$key] = NulByte::encode(ZeroDate::encode($value));
        }

        return $params;
    }

    /**
     * @return array<string, string>
     */
    private function columnTypes(string $table): array
    {
        return array_map(static fn(array $column): string => $column['type'], $this->inspector()->columns($table));
    }

    /**
     * What is read of a table serves the translator as well.
     */
    protected function inspector(): TableInspector
    {
        return $this->inspector ??= $this->createInspector();
    }

    protected function createInspector(): TableInspector
    {
        return new TableInspector($this);
    }

    /**
     * Raise a DriverException carrying the current pg error, dropping the
     * connection handle first when the failure looks like a permanent
     * server-side disconnect. PostgreSQL reports gone-away as a variety of
     * strings — 'server closed the connection unexpectedly' (plain exit),
     * 'SSL SYSCALL error' (TLS read failure), 'terminating connection due
     * to administrator command' (pg_terminate_backend or failover) — none
     * of which map to an errno the way MySQL does, so we pattern-match on
     * the text. A dead connection left in place would fail every
     * subsequent query until the wpdb instance is rebuilt; nulling it lets
     * ensureConnected() re-open transparently on the next call.
     */
    private function throwQueryError(): never
    {
        $message = (string) pg_last_error($this->connection);

        if (self::isConnectionLostError($message) || !self::isConnectionAlive($this->connection)) {
            @pg_close($this->connection);
            $this->connection = null;
            $this->inTx = $this->hasStatementSavepoint = false;
        }

        throw new DriverException($message);
    }

    private static function isConnectionLostError(string $message): bool
    {
        static $needles = [
            'server closed the connection',
            'terminating connection',
            'SSL SYSCALL error',
            'could not receive data from server',
            'connection to server was lost',
        ];

        foreach ($needles as $needle) {
            if (stripos($message, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function isConnectionAlive(mixed $connection): bool
    {
        if ($connection === null) {
            return false;
        }

        $status = @pg_connection_status($connection);

        return $status === \PGSQL_CONNECTION_OK;
    }

    protected function doPrepare(string $sql): Statement
    {
        $this->ensureConnected();

        $stmtName = 'wppack_stmt_' . (++$this->stmtCounter);
        $pgSql = $this->convertPlaceholders($sql);

        $result = @pg_prepare($this->connection, $stmtName, $pgSql);

        if ($result === false) {
            $this->throwQueryError();
        }

        $conn = $this->connection;

        $execute = function (array $params) use ($conn, $stmtName, $sql): \PgSql\Result {
            if ($this->connection !== $conn) {
                throw new DriverException('The connection this statement was prepared on is closed. Prepare it again.');
            }

            $pgResult = @pg_execute($conn, $stmtName, $this->normalizeParams($sql, $params));

            if ($pgResult === false) {
                $this->throwQueryError();
            }

            return $pgResult;
        };

        $executeQuery = function (array $params) use ($execute, $sql): Result {
            $result = $this->createResult($execute($params));
            $this->noteInsertIdSetting($sql);

            return $result;
        };
        $executeStatement = fn(array $params): int => $this->completeStatement($sql, $execute($params));

        $close = function () use ($conn, $stmtName): void {
            // Skip when the connection is already gone — PG servers clean up
            // prepared statements on their side when the session ends, so a
            // best-effort deallocate on a live connection is enough. The
            // error-suppression `@` used to hide even the 'connection
            // closed' case; now we gate on pg_connection_status first and
            // surface any other failure through the normal error channel.
            if ($this->connection !== $conn || pg_connection_status($conn) !== \PGSQL_CONNECTION_OK) {
                return;
            }

            pg_query($conn, "DEALLOCATE \"{$stmtName}\"");
        };

        return new Statement($executeQuery, $executeStatement, $close);
    }

    protected function doLastInsertId(): int
    {
        if ($this->generatedId !== null) {
            return $this->generatedId;
        }

        $this->ensureConnected();

        $result = @pg_query($this->connection, 'SELECT lastval()');

        if ($result === false) {
            return 0;
        }

        $row = pg_fetch_row($result);
        pg_free_result($result);

        return $row !== false ? (int) $row[0] : 0;
    }

    protected function doBeginTransaction(): void
    {
        $this->ensureConnected();

        $result = @pg_query($this->connection, 'BEGIN');

        if ($result === false) {
            $this->throwQueryError();
        }

        pg_free_result($result);
        $this->inTx = true;
        $this->hasStatementSavepoint = false;
    }

    protected function doCommit(): void
    {
        $this->ensureConnected();

        $result = @pg_query($this->connection, 'COMMIT');

        if ($result === false) {
            $this->throwQueryError();
        }

        $this->inTx = $this->hasStatementSavepoint = false;
        $this->assertCommitted('COMMIT', $result);
        pg_free_result($result);
    }

    protected function doRollBack(): void
    {
        $this->ensureConnected();

        $result = @pg_query($this->connection, 'ROLLBACK');

        if ($result === false) {
            $this->throwQueryError();
        }

        pg_free_result($result);
        $this->inTx = $this->hasStatementSavepoint = false;
    }

    /**
     * @phpstan-assert !null $this->connection
     */
    protected function ensureConnected(): void
    {
        if ($this->connection === null) {
            $this->connect();
        }

        if ($this->connection === null) {
            throw new DriverException('Database connection is not established.');
        }
    }

    /**
     * Convert ? placeholders to PostgreSQL $1, $2, ... format.
     *
     * Skips ? characters inside single-quoted string literals to prevent
     * data corruption (e.g., 'What?' must not become 'What$1').
     */
    protected function convertPlaceholders(string $sql): string
    {
        return PlaceholderScanner::replace(
            $sql,
            static fn(int $index): string => '$' . ($index + 1),
        );
    }
}
