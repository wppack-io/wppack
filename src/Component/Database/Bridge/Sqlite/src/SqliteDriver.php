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

namespace WPPack\Component\Database\Bridge\Sqlite;

use WPPack\Component\Database\Bridge\Sqlite\SqlitePlatform;
use WPPack\Component\Database\Driver\AbstractDriver;
use WPPack\Component\Database\Exception\ConnectionException;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Platform\PlatformInterface;
use WPPack\Component\Database\Result;
use WPPack\Component\Database\Statement;

final class SqliteDriver extends AbstractDriver
{
    /** Rows of a statement whose first column is the ID that an INSERT generated. */
    public const INSERT_ID = '_wppack_insert_id';

    /**
     * Begins statements, separated by semicolons, that run as one, for what
     * SQLite has no single statement for: within a savepoint, so that all or
     * none of them take effect. The first prepares and takes the parameters;
     * the rows that those after it change are counted together; the last
     * cleans up, and runs whether the others succeed or not.
     */
    private static ?string $scriptMarker = null;

    private const ROLLED_BACK = 'The transaction was not committed: SQLite had rolled it back after an error in it.';

    private ?\Pdo\Sqlite $pdo;
    private bool $inTx = false;

    /** Whether a transaction begun by SQL is open. */
    private bool $inSqlTransaction = false;

    /** Whether SQLite rolled back the open transaction after an error, which COMMIT then reports. */
    private bool $failedInTransaction = false;

    /** The ID of the last INSERT that reported it, see INSERT_ID. */
    private ?int $insertId = null;

    /** What LAST_INSERT_ID() returns: the first ID the last INSERT generated, or what LAST_INSERT_ID(expr) set. */
    private ?int $lastInsertIdValue = null;

    /** @var array<string, mixed> those of SET @name */
    private array $variables = [];

    private readonly SeededRandom $random;

    /** The number CONNECTION_ID() gives this connection, which owns its named locks. */
    private int $connectionId = 0;

    public function __construct(
        private readonly string $path,
    ) {
        $this->pdo = null;
        $this->random = new SeededRandom();
    }

    public function getName(): string
    {
        return 'sqlite';
    }

    public function isConnected(): bool
    {
        return $this->pdo !== null;
    }

    /**
     * A transaction begun by SQL counts as well, such as
     * $wpdb->query('START TRANSACTION').
     */
    public function inTransaction(): bool
    {
        return $this->inTx || $this->inSqlTransaction;
    }

    public function getPlatform(): PlatformInterface
    {
        return new SqlitePlatform();
    }

    public function getQueryTranslator(): \WPPack\Component\Database\Translator\QueryTranslatorInterface
    {
        return new \WPPack\Component\Database\Bridge\Sqlite\Translator\SqliteQueryTranslator(driver: $this);
    }

    public function getNativeConnection(): ?\PDO
    {
        return $this->pdo;
    }

    public function quoteStringLiteral(string $value): string
    {
        $this->ensureConnected();

        // PDO::quote() refuses a NUL byte from PHP 8.5, and SQLite reads a
        // literal with one only up to there
        if (str_contains($value, "\0")) {
            return \sprintf("CAST(X'%s' AS TEXT)", bin2hex($value));
        }

        try {
            $quoted = $this->pdo->quote($value);
        } catch (\Throwable $e) {
            throw new DriverException($e->getMessage(), 0, $e);
        }

        if ($quoted === false) {
            throw new DriverException('PDO::quote() is not supported by the current SQLite PDO driver');
        }

        return $quoted;
    }

    protected function doConnect(): void
    {
        if ($this->pdo !== null) {
            return;
        }

        try {
            // Pdo\Sqlite is native from PHP 8.4 and polyfilled by
            // symfony/polyfill-php84 on 8.2–8.3. Its createFunction() method
            // replaces PDO::sqliteCreateFunction() which is deprecated in 8.5.
            $this->pdo = new \Pdo\Sqlite('sqlite:' . $this->path);
            $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            // MySQL returns every value as text; so does $wpdb.
            $this->pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
            $this->pdo->exec('PRAGMA journal_mode=WAL');
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS _mysql_data_types_cache ('
                . '"table" TEXT NOT NULL, '
                . '"column_or_index" TEXT NOT NULL, '
                . '"mysql_type" TEXT NOT NULL, '
                . 'PRIMARY KEY("table", "column_or_index"))');
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS _wppack_locks ('
                . 'lock_name TEXT PRIMARY KEY, '
                . 'lock_time INTEGER NOT NULL, '
                . 'owner INTEGER NOT NULL DEFAULT 0)');
            // Databases made before locks had an owner.
            $owner = $this->pdo->query("SELECT 1 FROM pragma_table_info('_wppack_locks') WHERE name = 'owner'");
            if ($owner !== false && $owner->fetchColumn() === false) {
                $this->pdo->exec('ALTER TABLE _wppack_locks ADD COLUMN owner INTEGER NOT NULL DEFAULT 0');
            }
            $this->connectionId = random_int(1, 2147483647);
            $this->registerFunctions($this->pdo);
        } catch (\PDOException $e) {
            throw new ConnectionException($e->getMessage(), 0, $e);
        }
    }

    /**
     * Before PHP 8.4, PDO cuts an integer that a function returns to 32 bits.
     * One that is larger is returned as text, which a column of integers takes
     * as a number; the translator casts CRC32() and INET_ATON().
     */
    private static function createNumberFunction(\Pdo\Sqlite $pdo, string $name, \Closure $function, int $arguments = -1): void
    {
        $pdo->createFunction($name, \PHP_VERSION_ID >= 80400 ? $function : static function (mixed ...$args) use ($function): mixed {
            $value = $function(...$args);

            return \is_int($value) && ($value > 2147483647 || $value < -2147483648) ? (string) $value : $value;
        }, $arguments);
    }

    /**
     * Register MySQL-compatible user-defined functions for SQLite.
     *
     * Uses Pdo\Sqlite::createFunction() — native on PHP 8.4+, polyfilled by
     * symfony/polyfill-php84 on 8.2–8.3 — so we never touch
     * PDO::sqliteCreateFunction() deprecated in 8.5.
     */
    private function registerFunctions(\Pdo\Sqlite $pdo): void
    {
        $pdo->createFunction('REGEXP', static function (?string $pattern, ?string $value): int {
            if ($pattern === null || $value === null) {
                return 0;
            }

            return @preg_match('/' . str_replace('/', '\\/', $pattern) . '/iu', $value) ? 1 : 0;
        }, 2);

        RegexpFunctions::register($pdo);
        PointFunctions::register($pdo);

        self::createNumberFunction($pdo, 'CRC32', static fn(mixed $value): ?int => $value === null ? null : crc32((string) $value), 1);

        $pdo->createFunction('REVERSE', static fn(?string $value): ?string => $value === null ? null : implode('', array_reverse(mb_str_split($value))), 1);

        $pdo->createFunction('_WPPACK_RAND', fn(mixed $seed, mixed $call): float => $this->random->next((int) $seed, (int) $call), 2);

        self::createNumberFunction($pdo, '_WPPACK_SET_VARIABLE', fn(string $name, mixed $value): mixed => $this->variables[$name] = $value, 2);
        self::createNumberFunction($pdo, '_WPPACK_VARIABLE', fn(string $name): mixed => $this->variables[$name] ?? null, 1);

        // For SHOW and information_schema
        $pdo->createFunction('_WPPACK_CONSTRAINTS', static fn(?string $create): string => json_encode($create !== null && str_contains($create, '(') ? SqliteTableDefinition::constraints($create) : [], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE), 1);
        self::createNumberFunction($pdo, '_WPPACK_NEXT_ID', static function (string $table, ?string $create) use ($pdo): ?int {
            if (stripos((string) $create, 'AUTOINCREMENT') === false) {
                return null;
            }
            $sequence = $pdo->prepare('SELECT seq FROM sqlite_sequence WHERE name = ?');
            $sequence->execute([$table]);

            return (int) $sequence->fetchColumn() + 1;
        }, 2);

        $pdo->createFunction('CONCAT', static function (...$args): string {
            return implode('', array_map(static fn($v) => (string) ($v ?? ''), $args));
        });

        // CONCAT_WS skips NULL values, but not a NULL separator.
        $pdo->createFunction('CONCAT_WS', static function (mixed $separator, mixed ...$args): ?string {
            if ($separator === null) {
                return null;
            }

            return implode((string) $separator, array_map('strval', array_filter($args, static fn(mixed $v): bool => $v !== null)));
        });

        // What a column of numbers stores: '' is 0, '5 apples' is 5, and an
        // integer is rounded. SQLite keeps the text.
        self::createNumberFunction($pdo, '_WPPACK_NUMBER', static function (mixed $value, mixed $isInteger): int|float|string|null {
            if (!\is_string($value)) {
                return $isInteger && \is_float($value) ? (int) round($value) : $value;
            }

            preg_match('/^\s*[-+]?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', $value, $m);
            $number = trim($m[0] ?? '0');

            return match (true) {
                filter_var($number, \FILTER_VALIDATE_INT) !== false => (int) $number,
                preg_match('/^([-+]?\d+)\.0*$/', $number, $m) === 1 && filter_var($m[1], \FILTER_VALIDATE_INT) !== false => $isInteger ? (int) $m[1] : (float) $number,
                // An unsigned bigint above what an integer holds
                preg_match('/^\+?\d+$/', $number) === 1 => $number,
                default => $isInteger ? (int) round((float) $number) : (float) $number,
            };
        }, 2);

        // TRIM(LEADING 'wc-' FROM a) removes the whole text, as often as it is there
        $pdo->createFunction('_WPPACK_TRIM', static function (?string $removed, ?string $text, string $side): ?string {
            if ($removed === null || $text === null || $removed === '') {
                return $removed === null ? null : $text;
            }
            $length = \strlen($removed);
            while ($side !== 'TRAILING' && str_starts_with($text, $removed)) {
                $text = substr($text, $length);
            }
            while ($side !== 'LEADING' && str_ends_with($text, $removed)) {
                $text = substr($text, 0, -$length);
            }

            return $text;
        }, 3);

        $pdo->createFunction('CHAR_LENGTH', static function (?string $value): int {
            return $value === null ? 0 : mb_strlen($value);
        }, 1);

        $pdo->createFunction('FIELD', static function (mixed $search, mixed ...$values): int {
            $i = 1;
            foreach ($values as $val) {
                if ((string) $val === (string) $search) {
                    return $i;
                }
                ++$i;
            }

            return 0;
        });

        $pdo->createFunction('MD5', static function (?string $value): ?string {
            return $value === null ? null : md5($value);
        }, 1);

        $pdo->createFunction('LOG', static function (null|int|float|string ...$args): null|float {
            if ($args === [] || $args[0] === null) {
                return null;
            }

            if (\count($args) === 1) {
                return log((float) $args[0]);
            }

            // LOG(base, value)
            $base = (float) $args[0];
            $value = (float) ($args[1] ?? 0);

            return $base > 0 && $base !== 1.0 && $value > 0
                ? log($value) / log($base)
                : null;
        });

        $pdo->createFunction('UNHEX', static function (?string $hex): ?string {
            if ($hex === null) {
                return null;
            }

            $result = @hex2bin($hex);

            return $result === false ? null : $result;
        }, 1);

        $pdo->createFunction('FROM_BASE64', static function (?string $str): ?string {
            if ($str === null) {
                return null;
            }

            $result = base64_decode($str, true);

            return $result === false ? null : $result;
        }, 1);

        $pdo->createFunction('TO_BASE64', static function (?string $str): ?string {
            return $str === null ? null : base64_encode($str);
        }, 1);

        self::createNumberFunction($pdo, 'INET_ATON', static function (?string $ip): ?int {
            if ($ip === null) {
                return null;
            }

            $long = ip2long($ip);

            if ($long === false) {
                return null;
            }

            // Ensure unsigned result (ip2long returns signed on 32-bit PHP)
            return $long < 0 ? (int) sprintf('%u', $long) : $long;
        }, 1);

        $pdo->createFunction('INET_NTOA', static function (null|int|float|string $num): ?string {
            if ($num === null) {
                return null;
            }

            // Cast to string: older PHPStan stubs (PHP 8.2) declare
            // long2ip() as string|false, newer stubs (PHP 8.4) as string.
            // An explicit cast is a no-op on string and maps false → "",
            // keeping the callback ?string under both stub versions.
            return (string) long2ip((int) $num);
        }, 1);

        // Note: CHECK → INSERT is not atomic across processes (TOCTOU).
        // Acceptable for SQLite's typical single-server/dev usage.
        $pdo->createFunction('GET_LOCK', function (?string $name, mixed $timeout) use ($pdo): ?int {
            if ($name === null) {
                return null;
            }

            $owner = $this->lockOwner($pdo, $name);
            if ($owner !== null) {
                // Re-entrant for the connection that holds it (MySQL 8.0).
                return $owner === $this->connectionId ? 1 : 0;
            }

            $stmt = $pdo->prepare('INSERT OR IGNORE INTO _wppack_locks (lock_name, lock_time, owner) VALUES (?, strftime(\'%s\', \'now\'), ?)');
            $stmt->execute([$name, $this->connectionId]);

            return $stmt->rowCount() > 0 ? 1 : 0;
        }, 2);

        $pdo->createFunction('RELEASE_LOCK', function (?string $name) use ($pdo): ?int {
            if ($name === null) {
                return null;
            }

            $owner = $this->lockOwner($pdo, $name);
            if ($owner === null) {
                return null;
            }

            if ($owner !== $this->connectionId && $owner !== 0) {
                return 0;
            }

            $pdo->prepare('DELETE FROM _wppack_locks WHERE lock_name = ?')->execute([$name]);

            return 1;
        }, 1);

        $pdo->createFunction('IS_FREE_LOCK', function (?string $name) use ($pdo): ?int {
            if ($name === null) {
                return null;
            }

            return $this->lockOwner($pdo, $name) === null ? 1 : 0;
        }, 1);

        $pdo->createFunction('IS_USED_LOCK', function (?string $name) use ($pdo): ?int {
            return $name === null ? null : $this->lockOwner($pdo, $name);
        }, 1);

        $pdo->createFunction('CONNECTION_ID', fn(): int => $this->connectionId, 0);

        // LAST_INSERT_ID(expr) returns expr, and LAST_INSERT_ID() returns it
        // until the next INSERT that generates an ID.
        self::createNumberFunction($pdo, 'LAST_INSERT_ID', function (mixed ...$args) use ($pdo): mixed {
            if ($args !== []) {
                $this->lastInsertIdValue = $args[0] === null ? null : (int) $args[0];

                return $args[0];
            }

            return $this->lastInsertIdValue ?? (int) $pdo->lastInsertId();
        });

        $pdo->createFunction('SHA1', static fn(?string $value): ?string => $value === null ? null : sha1($value), 1);
        $pdo->createFunction('SHA', static fn(?string $value): ?string => $value === null ? null : sha1($value), 1);

        $pdo->createFunction('CONVERT_TZ', static function (?string $value, ?string $from, ?string $to): ?string {
            if ($value === null || $from === null || $to === null) {
                return null;
            }

            try {
                $date = new \DateTimeImmutable($value, new \DateTimeZone($from === 'SYSTEM' ? 'UTC' : $from));

                return $date->setTimezone(new \DateTimeZone($to === 'SYSTEM' ? 'UTC' : $to))->format('Y-m-d H:i:s');
            } catch (\Exception) {
                return null;
            }
        }, 3);

        self::createNumberFunction($pdo, 'TIMESTAMPDIFF', static function (?string $unit, ?string $from, ?string $to): ?int {
            if ($unit === null || $from === null || $to === null) {
                return null;
            }

            try {
                $start = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
                $end = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
            } catch (\Exception) {
                return null;
            }

            $seconds = $end->getTimestamp() - $start->getTimestamp();
            // Whole months: from the 31st of January to the 1st of March is one.
            [$early, $late] = $seconds < 0 ? [$end, $start] : [$start, $end];
            $months = ((int) $late->format('Y') * 12 + (int) $late->format('n')) - ((int) $early->format('Y') * 12 + (int) $early->format('n'));
            if ($late->format('dHis.u') < $early->format('dHis.u')) {
                --$months;
            }
            $months *= $seconds < 0 ? -1 : 1;

            // Whole units, toward zero.
            return match (strtoupper($unit)) {
                'MICROSECOND' => $seconds * 1000000,
                'SECOND' => $seconds,
                'MINUTE' => intdiv($seconds, 60),
                'HOUR' => intdiv($seconds, 3600),
                'DAY' => intdiv($seconds, 86400),
                'WEEK' => intdiv($seconds, 604800),
                'MONTH' => $months,
                'QUARTER' => intdiv($months, 3),
                'YEAR' => intdiv($months, 12),
                default => null,
            };
        }, 3);

        // INSERT(str, pos, len, newstr), which the translator names apart from the statement.
        $pdo->createFunction('_WPPACK_INSERT', static function (?string $string, mixed $position, mixed $length, ?string $new): ?string {
            if ($string === null || $position === null || $length === null || $new === null) {
                return null;
            }

            $position = (int) $position;
            $size = mb_strlen($string);
            if ($position < 1 || $position > $size) {
                return $string;
            }

            $length = (int) $length;
            $rest = $length < 0 || $position - 1 + $length > $size ? '' : mb_substr($string, $position - 1 + $length);

            return mb_substr($string, 0, $position - 1) . $new . $rest;
        }, 4);

        // JSON_CONTAINS(target, candidate[, path])
        $pdo->createFunction('JSON_CONTAINS', static function (?string $target, ?string $candidate, ?string $path = null) use ($pdo): ?int {
            if ($target === null || $candidate === null) {
                return null;
            }

            if ($path !== null) {
                $stmt = $pdo->prepare('SELECT json(?) -> ?');
                $stmt->execute([$target, $path]);
                $target = $stmt->fetchColumn();
                if (!\is_string($target)) {
                    return null;
                }
            }

            try {
                $haystack = json_decode($target, true, 512, \JSON_THROW_ON_ERROR);
                $needle = json_decode($candidate, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return null;
            }

            return self::jsonContains($haystack, $needle) ? 1 : 0;
        });

        // JSON_OBJECTAGG(key, value)
        $pdo->createAggregate(
            'JSON_OBJECTAGG',
            static function (mixed $context, int $row, mixed $key, mixed $value): array {
                $pairs = \is_array($context) ? $context : [];
                $pairs[(string) $key] = $value;

                return $pairs;
            },
            static fn(mixed $context): string => self::mysqlJson((object) (\is_array($context) ? $context : [])),
            2,
        );

        // GROUP_CONCAT: in the order of ORDER BY within the call, which SQLite passes on.
        $pdo->createAggregate(
            '_WPPACK_GROUP_CONCAT',
            static function (mixed $context, int $row, mixed $value, mixed $separator, mixed $distinct): array {
                $state = \is_array($context) ? $context : ['values' => [], 'separator' => (string) $separator];
                if ($value !== null && ((int) $distinct === 0 || !\in_array((string) $value, $state['values'], true))) {
                    $state['values'][] = (string) $value;
                }

                return $state;
            },
            static fn(mixed $context): ?string => \is_array($context) && $context['values'] !== [] ? implode($context['separator'], $context['values']) : null,
            3,
        );

        // DATEDIFF counts days, without the times.
        $pdo->createFunction('DATEDIFF', static function (mixed $end, mixed $start): ?int {
            $a = self::mysqlDateTime($end);
            $b = self::mysqlDateTime($start);
            if ($a === null || $b === null || $a[1] === 0 || $a[2] === 0 || $b[1] === 0 || $b[2] === 0) {
                return null;
            }

            $utc = new \DateTimeZone('UTC');

            return (int) round(((new \DateTimeImmutable('now', $utc))->setDate($a[0], $a[1], $a[2])->setTime(0, 0)->getTimestamp()
                - (new \DateTimeImmutable('now', $utc))->setDate($b[0], $b[1], $b[2])->setTime(0, 0)->getTimestamp()) / 86400);
        }, 2);

        $pdo->createFunction('SUBSTRING_INDEX', static function (?string $string, ?string $delimiter, mixed $count): ?string {
            if ($string === null || $delimiter === null || $count === null) {
                return null;
            }

            $count = (int) $count;
            if ($delimiter === '' || $count === 0) {
                return '';
            }

            $parts = explode($delimiter, $string);

            return implode($delimiter, $count > 0 ? \array_slice($parts, 0, $count) : \array_slice($parts, $count));
        }, 3);

        // Texts are compared without case, as by the collations of WordPress.
        $pdo->createFunction('FIND_IN_SET', static function (mixed $needle, mixed $list): ?int {
            if ($needle === null || $list === null) {
                return null;
            }

            $needle = mb_strtolower((string) $needle);
            if (str_contains($needle, ',')) {
                return 0;
            }
            $position = array_search($needle, explode(',', mb_strtolower((string) $list)), true);

            return $position === false ? 0 : $position + 1;
        }, 2);

        $pdo->createFunction('LOCATE', static function (mixed $needle, mixed $haystack, mixed $start = 1): ?int {
            if ($needle === null || $haystack === null || $start === null) {
                return null;
            }

            $start = (int) $start;
            if ($start < 1 || $start > mb_strlen((string) $haystack) + 1) {
                return 0;
            }
            $position = mb_stripos((string) $haystack, (string) $needle, $start - 1);

            return $position === false ? 0 : $position + 1;
        });

        $pdo->createFunction('SHA2', static function (?string $value, mixed $length): ?string {
            $algorithm = match ((int) $length) {
                0, 256 => 'sha256',
                224 => 'sha224',
                384 => 'sha384',
                512 => 'sha512',
                default => null,
            };

            return $value === null || $algorithm === null ? null : hash($algorithm, $value);
        }, 2);

        $pdo->createFunction('STRCMP', static fn(?string $a, ?string $b): ?int => $a === null || $b === null ? null : max(-1, min(1, strcasecmp($a, $b))), 2);

        $pdo->createFunction('FORMAT', static fn(mixed $number, mixed $decimals): ?string => $number === null || $decimals === null ? null : number_format((float) $number, max(0, min(30, (int) $decimals)), '.', ','), 2);

        $pdo->createFunction('ELT', static function (mixed $n, mixed ...$values): mixed {
            return $n === null ? null : $values[(int) $n - 1] ?? null;
        });

        self::createNumberFunction($pdo, 'TRUNCATE', static function (mixed $number, mixed $decimals): int|float|null {
            if ($number === null || $decimals === null) {
                return null;
            }

            $factor = 10 ** (int) $decimals;
            $value = (float) $number * $factor;
            $value = ($value < 0 ? ceil($value) : floor($value)) / $factor;

            return (int) $decimals <= 0 ? (int) $value : $value;
        }, 2);

        $pdo->createFunction('LOG2', static fn(mixed $x): ?float => $x === null || (float) $x <= 0 ? null : log((float) $x, 2), 1);
        $pdo->createFunction('LOG10', static fn(mixed $x): ?float => $x === null || (float) $x <= 0 ? null : log10((float) $x), 1);
        $pdo->createFunction('LN', static fn(mixed $x): ?float => $x === null || (float) $x <= 0 ? null : log((float) $x), 1);

        // JSON as MySQL writes it: {"a": 1, "b": [1, 2]}, keys by their length.
        $pdo->createFunction('_WPPACK_JSON', static function (mixed $json): mixed {
            if (!\is_string($json) || $json === '') {
                return $json;
            }

            try {
                return self::mysqlJson(json_decode($json, false, 512, \JSON_THROW_ON_ERROR));
            } catch (\JsonException) {
                return $json;
            }
        }, 1);

        $pdo->createFunction('_WPPACK_DATETIME', static function (mixed $value, string $kind = 'datetime'): ?string {
            if ($kind === 'time' && \is_string($value) && preg_match('/^\s*(-?)(\d{1,3}):([0-5]?\d)(?::([0-5]?\d))?/', $value, $m) === 1) {
                return \sprintf('%s%02d:%02d:%02d', $m[1], $m[2], $m[3], $m[4] ?? 0);
            }

            $parts = self::mysqlDateTime($value);
            if ($parts === null) {
                return null;
            }

            [$y, $m, $d, $h, $i, $s] = $parts;

            return match ($kind) {
                'date' => \sprintf('%04d-%02d-%02d', $y, $m, $d),
                'time' => \sprintf('%02d:%02d:%02d', $h, $i, $s),
                // What a date is compared with: a time is after the day alone
                'day' => \sprintf($h + $i + $s > 0 ? '%04d-%02d-%02d %02d:%02d:%02d' : '%04d-%02d-%02d', $y, $m, $d, $h, $i, $s),
                default => \sprintf('%04d-%02d-%02d %02d:%02d:%02d', $y, $m, $d, $h, $i, $s),
            };
        });

        $pdo->createFunction('_WPPACK_DATE_ADD', static fn(mixed $date, mixed $value, string $unit, int $sign, int $keepsDate): ?string => self::dateAdd($date, $value, $unit, $sign, $keepsDate === 1), 5);

        $pdo->createFunction('WEEK', static fn(mixed $date, mixed $mode = 0): ?int => self::week($date, (int) $mode, false));
        $pdo->createFunction('YEARWEEK', static fn(mixed $date, mixed $mode = 0): ?int => self::week($date, (int) $mode, true));

        $pdo->createFunction('STR_TO_DATE', DateParser::parse(...), 2);
        $pdo->createFunction('_WPPACK_TIMEDIFF', DateParser::difference(...), 2);
        $pdo->createFunction('DATE_FORMAT', static fn(mixed $date, ?string $format): ?string => $format === null ? null : self::dateFormat($date, $format), 2);

        // Note: ISNULL is not registered as UDF because SQLite uses ISNULL as a
        // postfix operator (expr ISNULL). The translator transforms ISNULL(x) → (x IS NULL).
    }

    /**
     * JSON as MySQL writes it.
     */
    private static function mysqlJson(mixed $value): string
    {
        if ($value instanceof \stdClass) {
            $members = get_object_vars($value);
            uksort($members, static fn(int|string $a, int|string $b): int => [\strlen((string) $a), (string) $a] <=> [\strlen((string) $b), (string) $b]);
            $pairs = [];
            foreach ($members as $key => $member) {
                $pairs[] = self::mysqlJson((string) $key) . ': ' . self::mysqlJson($member);
            }

            return '{' . implode(', ', $pairs) . '}';
        }

        if (\is_array($value)) {
            return '[' . implode(', ', array_map(self::mysqlJson(...), $value)) . ']';
        }

        return json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION) ?: 'null';
    }

    /**
     * Reads a date and time as MySQL reads a text: 2024-05-01 10:00:00,
     * 2024-05-01T10:00, 20240501, 2024-05-01.
     *
     * @return array{int, int, int, int, int, int, int, bool}|null year to second, microseconds, and whether a time was given
     */
    private static function mysqlDateTime(mixed $value): ?array
    {
        if (!\is_string($value) && !\is_int($value)) {
            return null;
        }

        $value = trim((string) $value);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:(?:T|\s+)(\d{1,2}):(\d{1,2})(?::(\d{1,2})(?:\.(\d{1,6}))?)?)?(?!\d)/', $value, $m) !== 1
            && preg_match('/^(\d{4})(\d{2})(\d{2})(?:(\d{2})(\d{2})(\d{2})(?:\.(\d{1,6}))?)?$/', $value, $m) !== 1) {
            return null;
        }

        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        [$h, $i, $s] = [(int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0)];
        $micro = (int) str_pad($m[7] ?? '', 6, '0');
        if ($mo > 12 || $d > 31 || $h > 23 || $i > 59 || $s > 59 || ($mo > 0 && $d > 0 && !checkdate($mo, $d, $y))) {
            return null;
        }

        return [$y, $mo, $d, $h, $i, $s, $micro, ($m[4] ?? '') !== ''];
    }

    private const MONTHS = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    private const INTERVAL_PARTS = [
        'MICROSECOND' => ['MICROSECOND'], 'SECOND' => ['SECOND'], 'MINUTE' => ['MINUTE'], 'HOUR' => ['HOUR'], 'DAY' => ['DAY'],
        'WEEK' => ['WEEK'], 'MONTH' => ['MONTH'], 'QUARTER' => ['QUARTER'], 'YEAR' => ['YEAR'],
        'SECOND_MICROSECOND' => ['SECOND', 'MICROSECOND'], 'MINUTE_MICROSECOND' => ['MINUTE', 'SECOND', 'MICROSECOND'],
        'MINUTE_SECOND' => ['MINUTE', 'SECOND'], 'HOUR_MICROSECOND' => ['HOUR', 'MINUTE', 'SECOND', 'MICROSECOND'],
        'HOUR_SECOND' => ['HOUR', 'MINUTE', 'SECOND'], 'HOUR_MINUTE' => ['HOUR', 'MINUTE'],
        'DAY_MICROSECOND' => ['DAY', 'HOUR', 'MINUTE', 'SECOND', 'MICROSECOND'], 'DAY_SECOND' => ['DAY', 'HOUR', 'MINUTE', 'SECOND'],
        'DAY_MINUTE' => ['DAY', 'HOUR', 'MINUTE'], 'DAY_HOUR' => ['DAY', 'HOUR'], 'YEAR_MONTH' => ['YEAR', 'MONTH'],
    ];

    /**
     * DATE_ADD as MySQL adds: to a date, a date, unless the interval has a
     * time; months to the last day of a shorter month. A date compared with
     * a time or stored in a column of times is that day at midnight: unless
     * $keepsDate, the time is written.
     */
    private static function dateAdd(mixed $date, mixed $value, string $unit, int $sign, bool $keepsDate): ?string
    {
        $parts = self::mysqlDateTime($date);
        $fields = self::INTERVAL_PARTS[strtoupper($unit)] ?? null;
        if ($parts === null || $fields === null || $value === null || $parts[1] === 0 || $parts[2] === 0) {
            return null;
        }

        [$y, $mo, $d, $h, $i, $s, $micro, $hasTime] = $parts;
        $text = trim((string) $value);
        if (str_starts_with($text, '-')) {
            $sign = -$sign;
            $text = substr($text, 1);
        }

        $amounts = array_fill_keys($fields, 0.0);
        if (\count($fields) === 1) {
            $amounts[$fields[0]] = $fields[0] === 'SECOND' ? (float) $text : round((float) $text);
        } else {
            $numbers = preg_split('/\D+/', $text, -1, \PREG_SPLIT_NO_EMPTY) ?: [];
            $numbers = \array_slice($numbers, -\count($fields));
            foreach (array_reverse($numbers) as $k => $number) {
                $amounts[$fields[\count($fields) - 1 - $k]] = (float) $number;
            }
        }

        $months = $sign * (int) (($amounts['YEAR'] ?? 0) * 12 + ($amounts['QUARTER'] ?? 0) * 3 + ($amounts['MONTH'] ?? 0));
        $micros = $sign * (int) round(((($amounts['WEEK'] ?? 0) * 7 + ($amounts['DAY'] ?? 0)) * 86400 + ($amounts['HOUR'] ?? 0) * 3600
            + ($amounts['MINUTE'] ?? 0) * 60 + ($amounts['SECOND'] ?? 0)) * 1000000 + ($amounts['MICROSECOND'] ?? 0));

        if ($months !== 0) {
            $total = $y * 12 + $mo - 1 + $months;
            $y = intdiv($total, 12);
            $mo = $total % 12 + 1;
            $d = min($d, (int) (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setDate($y, $mo, 1)->format('t'));
        }

        $moment = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setDate($y, $mo, $d)->setTime($h, $i, $s, $micro);
        if ($micros !== 0) {
            $moment = $moment->modify(\sprintf('%+d seconds %+d microseconds', intdiv($micros, 1000000), $micros % 1000000));
        }

        if ((int) $moment->format('Y') < 1000 || (int) $moment->format('Y') > 9999) {
            return null;
        }

        $isDate = $keepsDate && !$hasTime && array_intersect($fields, ['HOUR', 'MINUTE', 'SECOND', 'MICROSECOND']) === [];

        return $moment->format(match (true) {
            $isDate => 'Y-m-d',
            $moment->format('u') !== '000000' || \in_array('MICROSECOND', $fields, true) => 'Y-m-d H:i:s.u',
            default => 'Y-m-d H:i:s',
        });
    }

    /**
     * WEEK(date, mode) and YEARWEEK(date, mode) as MySQL counts weeks.
     */
    private static function week(mixed $date, int $mode, bool $withYear): ?int
    {
        $parts = self::mysqlDateTime($date);
        if ($parts === null || $parts[1] === 0 || $parts[2] === 0) {
            return null;
        }

        [$y, $m, $d] = $parts;
        $behaviour = $mode & 7;
        if (($behaviour & 1) === 0) {
            $behaviour ^= 4;
        }
        if ($withYear) {
            $behaviour |= 2;
        }
        $mondayFirst = ($behaviour & 1) !== 0;
        $weekYear = ($behaviour & 2) !== 0;
        $firstWeekday = ($behaviour & 4) !== 0;

        $dayOf = static fn(int $year, int $month, int $day): int => (int) floor((new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setDate($year, $month, $day)->setTime(0, 0)->getTimestamp() / 86400);
        $daysIn = static fn(int $year): int => checkdate(2, 29, $year) ? 366 : 365;
        $daynr = $dayOf($y, $m, $d);
        $first = $dayOf($y, 1, 1);
        // 1970-01-01 was a Thursday.
        $weekday = $mondayFirst ? (($first % 7) + 7 + 3) % 7 : (($first % 7) + 7 + 4) % 7;
        $year = $y;

        if ($m === 1 && $d <= 7 - $weekday) {
            if (!$weekYear && (($firstWeekday && $weekday !== 0) || (!$firstWeekday && $weekday >= 4))) {
                return 0;
            }
            $weekYear = true;
            --$year;
            $days = $daysIn($year);
            $first -= $days;
            $weekday = ($weekday + 53 * 7 - $days) % 7;
        }

        $days = ($firstWeekday && $weekday !== 0) || (!$firstWeekday && $weekday >= 4)
            ? $daynr - ($first + (7 - $weekday))
            : $daynr - ($first - $weekday);

        $week = intdiv($days, 7) + 1;
        if ($weekYear && $days >= 52 * 7) {
            $weekday = ($weekday + $daysIn($year)) % 7;
            if ((!$firstWeekday && $weekday < 4) || ($firstWeekday && $weekday === 0)) {
                ++$year;
                $week = 1;
            }
        }

        return $withYear ? $year * 100 + $week : $week;
    }

    /**
     * DATE_FORMAT with the specifiers of MySQL.
     */
    private static function dateFormat(mixed $date, string $format): ?string
    {
        $parts = self::mysqlDateTime($date);
        if ($parts === null) {
            return null;
        }

        [$y, $mo, $d, $h, $i, $s, $micro] = $parts;
        $moment = $mo > 0 && $d > 0 ? (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setDate($y, $mo, $d)->setTime($h, $i, $s) : null;
        $result = '';
        $length = \strlen($format);

        for ($k = 0; $k < $length; ++$k) {
            if ($format[$k] !== '%' || $k + 1 === $length) {
                $result .= $format[$k];

                continue;
            }

            $specifier = $format[++$k];
            $needsDay = str_contains('aDjUuVvWwXx', $specifier);
            if ($needsDay && $moment === null) {
                return null;
            }

            $result .= match ($specifier) {
                'a' => $moment?->format('D'),
                'b' => substr(self::MONTHS[$mo], 0, 3),
                'c' => (string) $mo,
                'D' => $moment?->format('jS'),
                'd' => \sprintf('%02d', $d),
                'e' => (string) $d,
                'f' => \sprintf('%06d', $micro),
                'H' => \sprintf('%02d', $h),
                'h', 'I' => \sprintf('%02d', ($h % 12) ?: 12),
                'i' => \sprintf('%02d', $i),
                'j' => \sprintf('%03d', (int) $moment?->format('z') + 1),
                'k' => (string) $h,
                'l' => (string) (($h % 12) ?: 12),
                'M' => self::MONTHS[$mo],
                'm' => \sprintf('%02d', $mo),
                'p' => $h < 12 ? 'AM' : 'PM',
                'r' => \sprintf('%02d:%02d:%02d %s', ($h % 12) ?: 12, $i, $s, $h < 12 ? 'AM' : 'PM'),
                'S', 's' => \sprintf('%02d', $s),
                'T' => \sprintf('%02d:%02d:%02d', $h, $i, $s),
                'U' => \sprintf('%02d', self::sundayWeek($moment)),
                'u' => \sprintf('%02d', self::mondayWeek($moment)),
                'V' => \sprintf('%02d', self::sundayWeek($moment, true)[0]),
                'v' => $moment?->format('W'),
                'W' => $moment?->format('l'),
                'w' => $moment?->format('w'),
                'X' => \sprintf('%04d', self::sundayWeek($moment, true)[1]),
                'x' => $moment?->format('o'),
                'Y' => \sprintf('%04d', $y),
                'y' => \sprintf('%02d', $y % 100),
                default => $specifier,
            };
        }

        return $result;
    }

    /**
     * The week of a year whose weeks begin on Sunday: 0 before the first
     * Sunday, or, as %V counts, the last week of the year before.
     *
     * @return ($ofYear is true ? array{int, int} : int)
     */
    private static function sundayWeek(?\DateTimeImmutable $moment, bool $ofYear = false): int|array
    {
        if ($moment === null) {
            return $ofYear ? [0, 0] : 0;
        }

        $week = intdiv((int) $moment->format('z') + 7 - (int) $moment->format('w'), 7);
        if (!$ofYear) {
            return $week;
        }

        if ($week === 0) {
            $last = $moment->setDate((int) $moment->format('Y') - 1, 12, 31);

            return [intdiv((int) $last->format('z') + 7 - (int) $last->format('w'), 7), (int) $last->format('Y')];
        }

        return [$week, (int) $moment->format('Y')];
    }

    /**
     * The week of a year whose weeks begin on Monday, the first with four
     * days of the year: 0 before it.
     */
    private static function mondayWeek(?\DateTimeImmutable $moment): int
    {
        if ($moment === null) {
            return 0;
        }

        $year = (int) $moment->format('Y');
        $isoYear = (int) $moment->format('o');

        return match (true) {
            $isoYear < $year => 0,
            $isoYear > $year => (int) $moment->modify('-7 days')->format('W') + 1,
            default => (int) $moment->format('W'),
        };
    }

    /**
     * The connection that holds a named lock: 0 for a lock taken before locks
     * had an owner.
     */
    private function lockOwner(\Pdo\Sqlite $pdo, string $name): ?int
    {
        $stmt = $pdo->prepare('SELECT owner FROM _wppack_locks WHERE lock_name = ?');
        $stmt->execute([$name]);
        $owner = $stmt->fetchColumn();

        return $owner === false ? null : (int) $owner;
    }

    /**
     * Whether a JSON value contains another as MySQL's JSON_CONTAINS() decides.
     */
    private static function jsonContains(mixed $target, mixed $candidate): bool
    {
        if (\is_array($target) && array_is_list($target)) {
            if (\is_array($candidate) && array_is_list($candidate)) {
                foreach ($candidate as $item) {
                    if (!self::jsonContains($target, $item)) {
                        return false;
                    }
                }

                return true;
            }

            foreach ($target as $item) {
                if (self::jsonContains($item, $candidate)) {
                    return true;
                }
            }

            return false;
        }

        if (\is_array($target)) {
            if (!\is_array($candidate) || array_is_list($candidate)) {
                return false;
            }

            foreach ($candidate as $key => $value) {
                if (!\array_key_exists($key, $target) || !self::jsonContains($target[$key], $value)) {
                    return false;
                }
            }

            return true;
        }

        if (\is_array($candidate)) {
            return false;
        }

        return \is_numeric($target) && \is_numeric($candidate) ? (float) $target === (float) $candidate : $target === $candidate;
    }

    protected function doClose(): void
    {
        $this->pdo = null;
        $this->inTx = $this->inSqlTransaction = false;
    }

    protected function doExecuteQuery(string $sql, array $params = []): Result
    {
        $this->ensureConnected();

        if (str_starts_with($sql, self::scriptMarker())) {
            $this->runScript($sql, $params);

            return new Result([]);
        }

        if (($change = SqliteColumnChange::fromStatement($sql) ?? SqliteConstraintChange::fromStatement($sql)) !== null) {
            $this->changeTable($change);

            return new Result([]);
        }

        try {
            $pdoStmt = $this->run($sql, $params);

            /** @var list<array<string, mixed>> */
            $rows = $pdoStmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw $this->failure($e);
        }

        $this->trackSqlTransaction($sql);

        return new Result($rows);
    }

    protected function doExecuteStatement(string $sql, array $params = []): int
    {
        $this->ensureConnected();

        if ($this->failedInTransaction && preg_match('/^\s*(?:COMMIT|END)\b/i', $sql) === 1) {
            $this->endSqlTransaction('ROLLBACK');

            throw new DriverException(self::ROLLED_BACK);
        }

        if (str_starts_with($sql, self::scriptMarker())) {
            return $this->runScript($sql, $params);
        }

        if (($change = SqliteColumnChange::fromStatement($sql) ?? SqliteConstraintChange::fromStatement($sql)) !== null) {
            $this->changeTable($change);

            return 0;
        }

        // MySQL ends no transaction without an error
        if (preg_match('/^\s*(?:COMMIT|END|ROLLBACK)(?:\s+(?:WORK|TRANSACTION))?\s*;?\s*$/i', $sql) === 1 && !$this->inTransaction()) {
            return 0;
        }

        // ... and starting one commits the one before it
        if (preg_match('/^\s*(?:BEGIN|START\s+TRANSACTION)\b/i', $sql) === 1 && $this->inTransaction()) {
            $this->doExecuteStatement('COMMIT');
        }

        try {
            $pdoStmt = $this->run($sql, $params);
        } catch (\PDOException $e) {
            throw $this->failure($e);
        }

        $this->trackSqlTransaction($sql);

        if (str_contains($sql, self::INSERT_ID)) {
            $ids = $pdoStmt->fetchAll(\PDO::FETCH_COLUMN);
            $first = $ids[0] ?? null;
            $this->insertId = $first === null ? 0 : (int) $first;
            if ($first !== null && preg_match('/^\s*(?:INSERT|REPLACE)\b/i', $sql) === 1) {
                $this->lastInsertIdValue = $this->insertId;
            }

            return \count($ids);
        }

        return $pdoStmt->rowCount();
    }

    /**
     * The comment that starts a multi-statement script built by the
     * translator.
     *
     * It is random per process: a query's leading comment survives
     * translation, so a fixed marker would let SQL from outside run as a
     * script of several statements.
     */
    public static function scriptMarker(): string
    {
        return self::$scriptMarker ??= '/* _wppack_script_' . bin2hex(random_bytes(16)) . ' */';
    }

    /**
     * Runs the statements of a script that the translator built.
     *
     * @param list<mixed> $params
     *
     * @return int the rows that the statements after the first changed
     */
    private function runScript(string $sql, array $params): int
    {
        $this->ensureConnected();
        $statements = self::split(substr($sql, \strlen(self::scriptMarker())));
        $cleanup = \count($statements) > 1 ? array_pop($statements) : null;
        $changed = 0;

        try {
            $this->pdo->exec('SAVEPOINT _wppack_script');

            try {
                foreach ($statements as $i => $statement) {
                    $pdoStmt = $this->run($statement, $i === 0 ? $params : []);
                    $changed += $i === 0 ? 0 : $pdoStmt->rowCount();
                }
                $this->pdo->exec('RELEASE _wppack_script');
            } catch (\PDOException $e) {
                try {
                    $this->pdo->exec('ROLLBACK TO _wppack_script');
                    $this->pdo->exec('RELEASE _wppack_script');
                } catch (\PDOException) {
                    // SQLite has ended the transaction already.
                }

                throw $this->failure($e);
            }
        } catch (\PDOException $e) {
            throw $this->failure($e);
        } finally {
            if ($cleanup !== null) {
                try {
                    $this->pdo->exec($cleanup);
                } catch (\PDOException) {
                    // What was to be cleaned up was rolled back.
                }
            }
        }

        return $changed;
    }

    private function changeTable(SqliteColumnChange|SqliteConstraintChange $change): void
    {
        $pdo = $this->pdo ?? throw new DriverException('The database is not open.');

        try {
            $change->apply($pdo, $pdo->inTransaction() || $this->inTransaction());
        } catch (\PDOException $e) {
            throw $this->failure($e);
        }
    }

    /**
     * The statements of a script, split at the semicolons outside literals,
     * identifiers and comments.
     *
     * @return list<string>
     */
    private static function split(string $script): array
    {
        preg_match_all('~\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|`[^`]*`|/\*.*?\*/|--[^\n]*|;~s', $script, $matches, \PREG_OFFSET_CAPTURE);
        $statements = [];
        $start = 0;
        foreach ($matches[0] as [$match, $offset]) {
            if ($match === ';') {
                $statements[] = trim(substr($script, $start, $offset - $start));
                $start = $offset + 1;
            }
        }
        $statements[] = trim(substr($script, $start));

        return array_values(array_filter($statements, static fn(string $statement): bool => $statement !== ''));
    }

    /**
     * Prepares and runs a statement. Integers are bound as integers, so that
     * they compare as numbers where MySQL compares them as numbers.
     *
     * @param list<mixed> $params
     */
    private function run(string $sql, array $params): \PDOStatement
    {
        $this->ensureConnected();
        $this->insertId = null;
        $this->random->reset();

        $pdoStmt = $this->pdo->prepare(self::withRealPlaceholders($sql, $params));
        $this->bind($pdoStmt, $params);
        $pdoStmt->execute();

        return $pdoStmt;
    }

    /**
     * @param array<mixed> $params
     */
    private function bind(\PDOStatement $pdoStmt, array $params): void
    {
        foreach (array_values($params) as $i => $value) {
            $pdoStmt->bindValue($i + 1, \is_bool($value) ? (int) $value : $value, match (true) {
                $value === null => \PDO::PARAM_NULL,
                \is_int($value), \is_bool($value) => \PDO::PARAM_INT,
                default => \PDO::PARAM_STR,
            });
        }
    }

    /**
     * PDO binds a float as text: its placeholder is read as a number.
     *
     * @param array<mixed> $params
     */
    private static function withRealPlaceholders(string $sql, array $params): string
    {
        $floats = array_keys(array_filter(array_values($params), '\is_float'));
        if ($floats === []) {
            return $sql;
        }

        $floats = array_flip(array_map(static fn(int $i): int => $i + 1, $floats));
        $next = 0;

        return (string) preg_replace_callback(
            '~\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|`[^`]*`|/\*.*?\*/|--[^\n]*|\?(\d*)~s',
            static function (array $m) use ($floats, &$next): string {
                if (!str_starts_with($m[0], '?')) {
                    return $m[0];
                }

                $number = ($m[1] ?? '') !== '' ? (int) $m[1] : ++$next;
                $next = max($next, $number);

                return isset($floats[$number]) ? 'CAST(?' . $number . ' AS REAL)' : $m[0];
            },
            $sql,
        );
    }

    /**
     * As on MySQL, a statement that fails in a transaction is undone, and the
     * transaction goes on. Some errors make SQLite roll back the whole
     * transaction, though (ON CONFLICT ROLLBACK, a full disk, no memory):
     * then the error says so, and COMMIT fails.
     */
    private function failure(\PDOException $e): DriverException
    {
        if (($this->inSqlTransaction || $this->inTx) && !$this->failedInTransaction && $this->transactionEnded()) {
            $this->failedInTransaction = true;

            return new DriverException($e->getMessage() . ' SQLite rolled back the transaction, which COMMIT will report.', 0, $e);
        }

        return new DriverException($e->getMessage(), 0, $e);
    }

    /**
     * Whether SQLite ended the transaction that is open for PDO or for SQL.
     * PDO before PHP 8.4 does not ask SQLite: BEGIN succeeds only outside a
     * transaction, and the one it begins keeps PDO and SQLite in step until
     * COMMIT or ROLLBACK ends it.
     */
    private function transactionEnded(): bool
    {
        if ($this->pdo === null) {
            return false;
        }

        try {
            $this->pdo->exec('BEGIN');
        } catch (\PDOException) {
            return false;
        }

        return true;
    }

    /**
     * Follows the transactions that SQL begins and ends, and whether SQLite
     * rolled back the open one, unless a savepoint was rolled back to since.
     */
    private function trackSqlTransaction(string $sql): void
    {
        if (preg_match('/^\s*(BEGIN|START\s+TRANSACTION|COMMIT|END|ROLLBACK)\b(\s+(?:WORK\s+|TRANSACTION\s+)?TO\b)?/i', $sql, $m) !== 1) {
            return;
        }

        if (($m[2] ?? '') !== '') {
            $this->failedInTransaction = false;

            return;
        }

        $begins = \in_array(strtoupper($m[1][0]), ['B', 'S'], true);
        $this->inSqlTransaction = $begins;
        $this->failedInTransaction = false;
    }

    private function endSqlTransaction(string $sql): void
    {
        $this->ensureConnected();

        try {
            $this->pdo->exec($sql);
        } catch (\PDOException) {
            // No transaction was left to end.
        }

        $this->inSqlTransaction = false;
        $this->failedInTransaction = false;
    }

    protected function doPrepare(string $sql): Statement
    {
        $this->ensureConnected();
        $pdo = $this->pdo;
        $prepared = [];

        // PDO binds a float as text, which takes another statement.
        $statementFor = static function (array $params) use ($pdo, $sql, &$prepared): \PDOStatement {
            $text = self::withRealPlaceholders($sql, $params);

            return $prepared[$text] ??= $pdo->prepare($text);
        };

        try {
            $statementFor([]);
        } catch (\PDOException $e) {
            throw new DriverException($e->getMessage(), 0, $e);
        }

        $executeQuery = function (array $params) use ($statementFor): Result {
            try {
                $pdoStmt = $statementFor($params);
                $this->bind($pdoStmt, $params);
                $pdoStmt->execute();

                /** @var list<array<string, mixed>> */
                $rows = $pdoStmt->fetchAll(\PDO::FETCH_ASSOC);

                return new Result($rows);
            } catch (\PDOException $e) {
                throw $this->failure($e);
            }
        };

        $executeStatement = function (array $params) use ($statementFor): int {
            try {
                $pdoStmt = $statementFor($params);
                $this->bind($pdoStmt, $params);
                $pdoStmt->execute();

                return $pdoStmt->rowCount();
            } catch (\PDOException $e) {
                throw $this->failure($e);
            }
        };

        $close = static function () use (&$prepared): void {
            foreach ($prepared as $pdoStmt) {
                $pdoStmt->closeCursor();
            }
        };

        return new Statement($executeQuery, $executeStatement, $close);
    }

    protected function doLastInsertId(): int
    {
        $this->ensureConnected();

        return $this->insertId ?? (int) $this->pdo->lastInsertId();
    }

    protected function doBeginTransaction(): void
    {
        $this->ensureConnected();
        $this->pdo->beginTransaction();
        $this->inTx = true;
        $this->failedInTransaction = false;
    }

    protected function doCommit(): void
    {
        $this->ensureConnected();

        if ($this->failedInTransaction) {
            $this->pdo->rollBack();
            $this->inTx = false;
            $this->failedInTransaction = false;

            throw new DriverException(self::ROLLED_BACK);
        }

        $this->pdo->commit();
        $this->inTx = false;
    }

    protected function doRollBack(): void
    {
        $this->ensureConnected();
        $this->pdo->rollBack();
        $this->inTx = false;
        $this->failedInTransaction = false;
    }

    /**
     * @phpstan-assert !null $this->pdo
     */
    private function ensureConnected(): void
    {
        if ($this->pdo === null) {
            $this->connect();
        }

        if ($this->pdo === null) {
            throw new DriverException('Database connection is not established.');
        }
    }
}
