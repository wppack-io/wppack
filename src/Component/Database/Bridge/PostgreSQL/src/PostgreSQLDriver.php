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
use WPPack\Component\Database\Driver\AbstractDriver;
use WPPack\Component\Database\Exception\ConnectionException;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Platform\PlatformInterface;
use WPPack\Component\Database\Result;
use WPPack\Component\Database\Sql\PlaceholderScanner;
use WPPack\Component\Database\Statement;

class PostgreSQLDriver extends AbstractDriver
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

    private const OID_BOOL = 16;
    private const OID_BYTEA = 17;
    private const OID_BPCHAR = 1042;
    private const OID_DATE = 1082;
    private const OID_TIMESTAMP = 1114;
    private const OID_TIMESTAMPTZ = 1184;

    /** @var \PgSql\Connection|null */
    protected mixed $connection = null;
    protected bool $inTx = false;
    private bool $ownsConnection;
    private int $stmtCounter = 0;

    /** null when the last INSERT did not say, and the session has to be asked. */
    private ?int $generatedId = null;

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
    ) {
        $this->ownsConnection = true;
    }

    /**
     * Wrap an existing PgSql connection.
     */
    public static function fromPostgreSQLConnection(\PgSql\Connection $connection): self
    {
        $driver = new self(host: '', username: null, password: null, database: '');
        $driver->connection = $connection;
        $driver->ownsConnection = false;

        return $driver;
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
        return new PostgreSQLQueryTranslator($this);
    }

    public function getNativeConnection(): mixed
    {
        return $this->connection;
    }

    public function quoteStringLiteral(string $value): string
    {
        $this->ensureConnected();

        $quoted = pg_escape_literal($this->connection, $value);
        if ($quoted === false) {
            throw new DriverException('Failed to quote string literal.');
        }

        return $quoted;
    }

    public function escapeStringContent(string $value): string
    {
        $this->ensureConnected();

        // pg_escape_string returns a value suitable for splicing inside a
        // single-quoted literal, honouring the current connection's
        // standard_conforming_strings setting. Unlike pg_escape_literal,
        // it never adds the E'...' prefix, so the caller's own outer
        // quotes stay valid.
        return pg_escape_string($this->connection, $value);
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
        if ($this->connection !== null && $this->ownsConnection) {
            pg_close($this->connection);
        }

        $this->connection = null;
        $this->inTx = false;
        $this->hasInsertIdSetting = false;
    }

    protected function doExecuteQuery(string $sql, array $params = []): Result
    {
        $this->ensureConnected();

        if ($params === []) {
            $pgResult = @pg_query($this->connection, $sql);
        } else {
            $pgResult = @pg_query_params($this->connection, $this->convertPlaceholders($sql), $this->normalizeZeroDateParams($sql, $params));
        }

        if ($pgResult === false) {
            $this->throwQueryError();
        }
        $this->noteInsertIdSetting($sql);

        return $this->createResult($pgResult);
    }

    protected function doExecuteStatement(string $sql, array $params = []): int
    {
        $this->ensureConnected();

        if ($params === []) {
            $pgResult = @pg_query($this->connection, $sql);
        } else {
            $pgResult = @pg_query_params($this->connection, $this->convertPlaceholders($sql), $this->normalizeZeroDateParams($sql, $params));
        }

        if ($pgResult === false) {
            $this->throwQueryError();
        }

        return $this->completeStatement($sql, $pgResult);
    }

    /**
     * Values are strings as PostgreSQL writes them, except where MySQL code
     * would read something else: a condition is 1 or 0 rather than t or f
     * (a true "f" in PHP), binary data is not in hexadecimal, a CHAR has no
     * spaces at its end, and a zero date is what it was when it was written.
     */
    private function createResult(\PgSql\Result $pgResult): Result
    {
        /** @var list<array<string, mixed>> */
        $rows = pg_fetch_all($pgResult, \PGSQL_ASSOC) ?: [];

        $convert = [];
        for ($i = 0, $count = $rows === [] ? 0 : pg_num_fields($pgResult); $i < $count; ++$i) {
            $converter = match ((int) pg_field_type_oid($pgResult, $i)) {
                self::OID_BOOL => static fn(string $value): string => $value === 't' ? '1' : '0',
                self::OID_BYTEA => pg_unescape_bytea(...),
                // MySQL takes the spaces that fill a CHAR off again.
                self::OID_BPCHAR => static fn(string $value): string => rtrim($value, ' '),
                self::OID_DATE, self::OID_TIMESTAMP, self::OID_TIMESTAMPTZ => self::restoreZeroDate(...),
                default => null,
            };
            $name = pg_field_name($pgResult, $i);
            // The last of several columns of the same name is the one in the row.
            unset($convert[$name]);
            if ($converter !== null) {
                $convert[$name] = $converter;
            }
        }
        pg_free_result($pgResult);

        if ($convert !== []) {
            foreach ($rows as &$row) {
                foreach ($convert as $name => $converter) {
                    if ($row[$name] !== null) {
                        $row[$name] = $converter($row[$name]);
                    }
                }
            }
            unset($row);
        }

        return new Result($rows);
    }

    private static function restoreZeroDate(string $value): string
    {
        return match ($value) {
            '0001-01-01 00:00:00' => '0000-00-00 00:00:00',
            '0001-01-01' => '0000-00-00',
            default => $value,
        };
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

        $affected = pg_affected_rows($pgResult);
        $this->assertCommitted($sql, $pgResult);
        pg_free_result($pgResult);

        return $affected;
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
            $this->inTx = false;

            throw new DriverException('The transaction was rolled back instead of committed, because an earlier statement in it had failed.');
        }
    }

    /**
     * MySQL's zero dates, bound, become the earliest date PostgreSQL has,
     * which has no year 0. Only a placeholder that the translator marks as
     * text (?::text, CAST(? AS TEXT)) keeps what it is given, as a column of text does in
     * MySQL. See PostgreSQLQueryTranslator::translateZeroDate().
     *
     * @param array<int|string, mixed> $params
     * @return array<int|string, mixed>
     */
    private function normalizeZeroDateParams(string $sql, array $params): array
    {
        $zero = array_filter($params, static fn(mixed $value): bool => \is_string($value) && isset(PostgreSQLQueryTranslator::ZERO_DATES[$value]));
        if ($zero === []) {
            return $params;
        }

        $marked = PlaceholderScanner::replace($sql, static fn(int $index): string => "\x00{$index}\x00");
        preg_match_all('/\x00(\d+)\x00(?:::text\b|\s+AS\s+TEXT\b)/i', $marked, $matches);
        $keys = array_keys($params);
        $text = array_flip(array_map(static fn(string $index): int|string => $keys[(int) $index] ?? -1, $matches[1]));

        foreach ($zero as $key => $value) {
            if (!isset($text[$key])) {
                $params[$key] = PostgreSQLQueryTranslator::ZERO_DATES[$value];
            }
        }

        return $params;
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
            if ($this->ownsConnection) {
                @pg_close($this->connection);
            }

            $this->connection = null;
            $this->inTx = false;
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

            $pgResult = @pg_execute($conn, $stmtName, $this->normalizeZeroDateParams($sql, $params));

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
    }

    protected function doCommit(): void
    {
        $this->ensureConnected();

        $result = @pg_query($this->connection, 'COMMIT');

        if ($result === false) {
            $this->throwQueryError();
        }

        $this->inTx = false;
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
        $this->inTx = false;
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
