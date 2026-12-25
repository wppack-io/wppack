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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Translator;

use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Sql\MySQLStringLiteral;
use WPPack\Component\Database\Sql\QueryRewriter;
use WPPack\Component\Database\Translator\QueryTranslatorHelpersTrait;

/**
 * Translates calls of MySQL functions.
 *
 * Placeholders are bound by position: the arguments keep their order, and one
 * that is needed twice is given a name in a query of its own, see once().
 */
final class PostgreSQLFunctionTranslator
{
    use QueryTranslatorHelpersTrait;

    private const UNITS = [
        'MICROSECOND' => [1, 'microsecond'],
        'SECOND' => [1, 'second'],
        'MINUTE' => [1, 'minute'],
        'HOUR' => [1, 'hour'],
        'DAY' => [1, 'day'],
        'WEEK' => [7, 'day'],
        'MONTH' => [1, 'month'],
        'QUARTER' => [3, 'month'],
        'YEAR' => [1, 'year'],
    ];

    private const COMPOUND_UNITS = [
        'MINUTE_SECOND' => ['minute', 'second'],
        'HOUR_MINUTE' => ['hour', 'minute'],
        'HOUR_SECOND' => ['hour', 'minute', 'second'],
        'DAY_HOUR' => ['day', 'hour'],
        'DAY_MINUTE' => ['day', 'hour', 'minute'],
        'DAY_SECOND' => ['day', 'hour', 'minute', 'second'],
        'YEAR_MONTH' => ['year', 'month'],
    ];

    private const DATE_FORMATS = [
        '%Y' => 'YYYY', '%y' => 'YY', '%m' => 'MM', '%c' => 'FMMM', '%d' => 'DD', '%e' => 'FMDD',
        '%H' => 'HH24', '%k' => 'FMHH24', '%h' => 'HH12', '%I' => 'HH12', '%l' => 'FMHH12',
        '%i' => 'MI', '%s' => 'SS', '%S' => 'SS', '%f' => 'US', '%p' => 'AM',
        '%T' => 'HH24:MI:SS', '%r' => 'HH12:MI:SS AM', '%j' => 'DDD',
        '%W' => 'FMDay', '%a' => 'Dy', '%M' => 'FMMonth', '%b' => 'Mon', '%D' => 'FMDDth',
        '%v' => 'IW', '%x' => 'IYYY',
    ];

    private const NUMERIC = ['ABS', 'ACOS', 'ASIN', 'ATAN', 'CEIL', 'CEILING', 'COS', 'DEGREES', 'EXP', 'FLOOR', 'RADIANS', 'ROUND', 'SIGN', 'SIN', 'SQRT', 'TAN'];

    /** What to_date() and to_timestamp() can read. */
    private const PARSED_FORMATS = [
        '%Y', '%y', '%m', '%c', '%d', '%e', '%H', '%k', '%h', '%I', '%l', '%i', '%s', '%S', '%f', '%p', '%T', '%r', '%j', '%W', '%a', '%M', '%b', '%D',
    ];

    /** The time of a date, in a pattern. */
    private const TIME = '([ T]([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9]){0,1}){0,1}';

    private const DATE_RESULTS = ['CURDATE', 'CURRENT_DATE', 'DATE', 'LAST_DAY', 'MAKEDATE', 'UTC_DATE', 'FROM_DAYS'];

    public function __construct(
        private readonly PostgreSQLQueryTranslator $expressions,
    ) {}

    /**
     * @param string            $name upper case
     * @param list<list<Token>> $args
     *
     * @return string|null null for a function that PostgreSQL has as well
     */
    public function translate(string $name, array $args): ?string
    {
        if ($args === [[]]) {
            $args = [];
        }
        $count = \count($args);
        $sql = fn(int $i): string => $this->expressions->translateTokens($args[$i]);

        if ($count === 0) {
            return self::withoutArguments($name);
        }

        if ($count === 1) {
            $result = match ($name) {
                'CAST' => $this->cast($args[0]),
                'CONVERT' => $this->convertUsing($args[0]),
                'DATE' => \sprintf('%s::date', $this->operand($args[0])),
                'TIME' => \sprintf('%s::time(0)', $this->operand($args[0])),
                'TIMESTAMP' => \sprintf('%s::timestamp', $this->operand($args[0])),
                'YEAR', 'MONTH', 'QUARTER', 'HOUR', 'MINUTE' => \sprintf('EXTRACT(%s FROM %s)', $name, $this->temporal($args[0])),
                'DAY', 'DAYOFMONTH' => \sprintf('EXTRACT(DAY FROM %s)', $this->temporal($args[0])),
                'DAYOFYEAR' => \sprintf('EXTRACT(DOY FROM %s)', $this->temporal($args[0])),
                'SECOND' => \sprintf('FLOOR(EXTRACT(SECOND FROM %s))', $this->temporal($args[0])),
                'MICROSECOND' => \sprintf('(EXTRACT(MICROSECONDS FROM %s)::bigint %% 1000000)', $this->temporal($args[0])),
                'DAYOFWEEK' => \sprintf('(EXTRACT(DOW FROM %s) + 1)', $this->temporal($args[0])),
                'WEEKDAY' => \sprintf('(EXTRACT(ISODOW FROM %s) - 1)', $this->temporal($args[0])),
                'WEEKOFYEAR' => \sprintf('EXTRACT(WEEK FROM %s)', $this->temporal($args[0])),
                'WEEK' => $this->week($args[0], 0),
                'YEARWEEK' => $this->yearWeek($args[0], 0),
                'DAYNAME' => \sprintf("TO_CHAR(%s, 'FMDay')", $this->temporal($args[0])),
                'MONTHNAME' => \sprintf("TO_CHAR(%s, 'FMMonth')", $this->temporal($args[0])),
                'LAST_DAY' => \sprintf("(DATE_TRUNC('month', %s) + INTERVAL '1 month - 1 day')::date", $this->temporal($args[0])),
                'TO_DAYS' => \sprintf("(%s::date - DATE '0001-01-01' + 366)", $this->operand($args[0])),
                'FROM_DAYS' => \sprintf("(DATE '0001-01-01' + %s::int - 366)", $this->operand($args[0])),
                'EXTRACT' => $this->extract($args[0]),
                'UNIX_TIMESTAMP' => \sprintf('FLOOR(EXTRACT(EPOCH FROM %s::timestamptz))::bigint', $this->operand($args[0])),
                'FROM_UNIXTIME' => \sprintf('TO_TIMESTAMP(%s)::timestamp', $this->numeric($args[0])),
                'SEC_TO_TIME' => \sprintf("TO_CHAR(%s * INTERVAL '1 second', 'HH24:MI:SS')", $this->operand($args[0])),
                'TIME_TO_SEC' => \sprintf('EXTRACT(EPOCH FROM %s::interval)::int', $this->operand($args[0])),
                'NOW', 'CURRENT_TIMESTAMP', 'SYSDATE', 'LOCALTIMESTAMP' => \sprintf('LOCALTIMESTAMP(%s)', $sql(0)),
                'UTC_TIMESTAMP' => \sprintf("(NOW() AT TIME ZONE 'UTC')::timestamp(%s)", $sql(0)),
                // Bytes in MySQL.
                'LENGTH' => \sprintf('OCTET_LENGTH(%s)', self::isName($args[0]) ? $sql(0) : $this->operand($args[0]) . '::text'),
                'OCTET_LENGTH' => self::isName($args[0]) ? null : \sprintf('OCTET_LENGTH(%s::text)', $this->operand($args[0])),
                'CHAR_LENGTH', 'CHARACTER_LENGTH' => \sprintf('LENGTH(%s)', $sql(0)),
                'LCASE' => \sprintf('LOWER(%s)', $sql(0)),
                'UCASE' => \sprintf('UPPER(%s)', $sql(0)),
                'ORD' => \sprintf('ASCII(%s)', $sql(0)),
                'CHAR' => \sprintf('CHR(%s)', $sql(0)),
                'SPACE' => \sprintf("REPEAT(' ', %s)", $sql(0)),
                'CONCAT' => \sprintf('%s::text', $this->operand($args[0])),
                'HEX' => \sprintf(self::isNumber($args[0]) ? 'UPPER(TO_HEX(%s))' : "UPPER(ENCODE(%s, 'hex'))", self::isNumber($args[0]) ? $sql(0) : $this->bytes($args[0])),
                'UNHEX' => \sprintf("DECODE(%s, 'hex')", $sql(0)),
                'TO_BASE64' => \sprintf("ENCODE(%s, 'base64')", $this->bytes($args[0])),
                'FROM_BASE64' => \sprintf("DECODE(%s, 'base64')", $sql(0)),
                'LOG' => \sprintf('LN(%s)', $sql(0)),
                'LOG2' => \sprintf('LOG(2, %s)', $sql(0)),
                'RAND' => 'RANDOM()',
                'ISNULL' => \sprintf('(%s IS NULL)', $sql(0)),
                'MD5' => \sprintf('MD5(%s::text)', $this->operand($args[0])),
                'IS_USED_LOCK' => \sprintf(
                    '(SELECT pid FROM pg_locks WHERE locktype = \'advisory\' AND granted AND objsubid = 1 AND ((classid::bigint << 32) | objid::bigint) = HASHTEXT(%s)::bigint LIMIT 1)',
                    $this->lockName($args[0]),
                ),
                'SUM', 'AVG' => $this->aggregate($name, $args[0]),
                // MAX(p.ID IS NOT NULL): a condition is a number in MySQL.
                'MAX', 'MIN' => $this->expressions->isCondition($args[0]) ? \sprintf('%s((%s)::int)', $name, $this->expressions->translateCondition($args[0])) : null,
                // UPDATE t SET n = LAST_INSERT_ID(n + 1): a sequence of one's own.
                'LAST_INSERT_ID' => $this->once($args, static fn(string $value): string => \sprintf(
                    "(CASE WHEN SET_CONFIG('%s', (%s)::bigint::text, false) IS NOT NULL THEN %s END)",
                    PostgreSQLDriver::INSERT_ID_SETTING,
                    $value,
                    $value,
                )),
                'JSON_VALID' => $this->once($args, static fn(string $value): string => \sprintf(
                    "(CASE WHEN %1\$s IS NULL THEN NULL WHEN PG_INPUT_IS_VALID(%1\$s::text, 'jsonb') THEN 1 ELSE 0 END)",
                    $value,
                )),
                // Not CRC32, but a number of 32 bits that is the same for the same text.
                'CRC32' => \sprintf("('x' || SUBSTRING(MD5(%s::text) FROM 1 FOR 8))::bit(32)::bigint", $this->operand($args[0])),
                'STD', 'STDDEV' => \sprintf('STDDEV_POP(%s)', $sql(0)),
                'VARIANCE' => \sprintf('VAR_POP(%s)', $sql(0)),
                'ANY_VALUE' => \sprintf('(ARRAY_AGG(%s))[1]', $sql(0)),
                'GROUP_CONCAT' => $this->groupConcat($args),
                'INET_ATON' => \sprintf("(%s::inet - '0.0.0.0'::inet)", $this->operand($args[0])),
                'INET_NTOA' => \sprintf("HOST('0.0.0.0'::inet + %s::bigint)", $this->operand($args[0])),
                'JSON_UNQUOTE' => \sprintf("(%s #>> '{}')", ($args[0][0] ?? null) !== null && self::keyword($args[0][0]) === 'JSON_EXTRACT' ? $sql(0) : $this->operand($args[0]) . '::jsonb'),
                'JSON_ARRAY' => \sprintf('JSON_BUILD_ARRAY(%s)', $sql(0)),
                'SLEEP' => \sprintf('(SELECT 0 FROM PG_SLEEP(%s))', $sql(0)),
                'RELEASE_LOCK' => \sprintf('PG_ADVISORY_UNLOCK(HASHTEXT(%s)::bigint)::int', $this->lockName($args[0])),
                'IS_FREE_LOCK' => $this->once([$this->unhashed($args[0])], static fn(string $lock): string => \sprintf(
                    '(CASE WHEN PG_TRY_ADVISORY_LOCK(HASHTEXT(%1$s)::bigint) THEN PG_ADVISORY_UNLOCK(HASHTEXT(%1$s)::bigint)::int ELSE 0 END)',
                    $lock,
                )),
                'GEOMFROMTEXT', 'POINTFROMTEXT', 'ASTEXT', 'X', 'Y', 'ST_GEOMFROMTEXT', 'ST_POINTFROMTEXT', 'ST_ASTEXT', 'ST_X', 'ST_Y' => $this->point(str_replace('ST_', '', $name), $this->operand($args[0])),
                default => \in_array($name, self::NUMERIC, true) && $this->isText($args[0]) ? \sprintf('%s(%s)', $name, $this->numeric($args[0])) : null,
            };

            return $result;
        }

        return match (true) {
            $name === 'GROUP_CONCAT' => $this->groupConcat($args),
            $name === 'COUNT' && self::keyword($args[0][0] ?? null) === 'DISTINCT' => $this->countRows($args),
            $name === 'CONVERT_TZ' && $count === 3 => \sprintf(
                '(%s AT TIME ZONE %s AT TIME ZONE %s)',
                $this->timestamp($args[0]),
                $this->timeZone($args[1]),
                $this->timeZone($args[2]),
            ),
            $name === 'INSERT' && $count === 4 => $this->once($args, static fn(string $text, string $from, string $length, string $new): string => \sprintf(
                '(CASE WHEN %2$s BETWEEN 1 AND LENGTH(%1$s) THEN OVERLAY(%1$s PLACING %4$s FROM %2$s FOR %3$s) ELSE %1$s END)',
                $text,
                $from,
                $length,
                $new,
            )),
            $name === 'JSON_SET' && $count % 2 === 1 => $this->jsonSet($args),
            $name === 'JSON_REMOVE' => $this->jsonRemove($args),
            $name === 'NULLIF' && $count === 2 && $this->expressions->isCondition($args[0]) && \count($args[1]) === 1 && $args[1][0]->type === TokenType::Bool
                => \sprintf('NULLIF(%s, %s)', $this->expressions->translateCondition($args[0]), strtoupper($args[1][0]->token)),
            \in_array($name, ['IFNULL', 'COALESCE'], true) => \sprintf('COALESCE(%s)', implode(', ', $this->results($args))),
            $name === 'IF' && $count === 3 => \sprintf('CASE WHEN %s THEN %s ELSE %s END', $this->expressions->translateCondition($args[0]), ...$this->results([$args[1], $args[2]])),
            $name === 'FIELD' => $this->field($args),
            $name === 'ELT' => $this->elt($args),
            \in_array($name, ['GREATEST', 'LEAST'], true) => $this->extreme($name, $args),
            $name === 'CONCAT' => $this->concat($args),
            $name === 'CONVERT' && $count === 2 => $this->castTo($args[0], $args[1]),
            $name === 'ROUND' && $count === 2 => \sprintf('ROUND(%s::numeric, %s)', $this->numeric($args[0]), $sql(1)),
            $name === 'TRUNCATE' && $count === 2 => \sprintf('TRUNC(%s::numeric, %s)', $this->numeric($args[0]), $sql(1)),
            $name === 'FORMAT' && $count === 2 => $this->format($args[0], $args[1]),
            $name === 'LEFT' && $count === 2 => \sprintf('SUBSTRING(%s::text FROM 1 FOR %s)', $this->operand($args[0]), $sql(1)),
            $name === 'RIGHT' && $count === 2 => \sprintf('RIGHT(%s::text, %s)', $this->operand($args[0]), $sql(1)),
            \in_array($name, ['SUBSTRING', 'SUBSTR', 'MID'], true) => $this->substring($args),
            $name === 'SUBSTRING_INDEX' && $count === 3 => $this->substringIndex($args),
            $name === 'INSTR' && $count === 2 => \sprintf('STRPOS(%s, %s)', $sql(0), $sql(1)),
            $name === 'LOCATE' && $count === 2 => \sprintf('POSITION(%s IN %s)', $sql(0), $sql(1)),
            $name === 'LOCATE' && $count === 3 => $this->once($args, static fn(string $part, string $text, string $from): string => \sprintf(
                'COALESCE(NULLIF(POSITION(%1$s IN SUBSTRING(%2$s FROM %3$s::int)), 0) + %3$s::int - 1, 0)',
                $part,
                $text,
                $from,
            )),
            $name === 'STRCMP' && $count === 2 => $this->once($args, static fn(string $a, string $b): string => \sprintf('(CASE WHEN %1$s = %2$s THEN 0 WHEN %1$s < %2$s THEN -1 ELSE 1 END)', $a, $b)),
            $name === 'FIND_IN_SET' && $count === 2 => $this->once(
                $args,
                static fn(string $value, string $set): string => \sprintf("COALESCE(ARRAY_POSITION(STRING_TO_ARRAY(%s, ','), %s::text), 0)", $set, $value),
                \count(array_filter(array_merge(...$args), static fn(Token $t): bool => $t->token === '?')) > 1,
            ),
            $name === 'SHA2' && $count === 2 => $this->sha2($args[0], $args[1]),
            $name === 'LOG' && $count === 2 => \sprintf('LOG(%s::numeric, %s::numeric)', $this->operand($args[0]), $this->operand($args[1])),
            $name === 'REGEXP_REPLACE' && $count === 3 => \sprintf("REGEXP_REPLACE(%s, %s, %s, 'gi')", $sql(0), $sql(1), $this->replacement($args[2])),
            $name === 'REGEXP_LIKE' && $count === 2 => \sprintf('(%s ~* %s)', $sql(0), $sql(1)),
            \in_array($name, ['DATE_ADD', 'ADDDATE'], true) && $count === 2 => $this->dateAdd($args[0], '+', $args[1]),
            \in_array($name, ['DATE_SUB', 'SUBDATE'], true) && $count === 2 => $this->dateAdd($args[0], '-', $args[1]),
            $name === 'ADDTIME' && $count === 2 => \sprintf('(%s + %s::interval)', $this->temporal($args[0]), $this->operand($args[1])),
            $name === 'SUBTIME' && $count === 2 => \sprintf('(%s - %s::interval)', $this->temporal($args[0]), $this->operand($args[1])),
            $name === 'DATEDIFF' && $count === 2 => \sprintf('(%s::date - %s::date)', $this->operand($args[0]), $this->operand($args[1])),
            $name === 'TIMESTAMPDIFF' && $count === 3 => $this->timestampDiff($args),
            $name === 'TIMEDIFF' && $count === 2 => $this->timeDiff($args[0], $args[1]),
            $name === 'TIMESTAMPADD' && $count === 3 => \sprintf('(%s + %s)', $this->interval($args[1], self::keyword($args[0][0] ?? null)), $this->timestamp($args[2])),
            $name === 'DATE_FORMAT' && $count === 2 => $this->dateFormat($this->temporal($args[0]), $args[1], $name),
            $name === 'TIME_FORMAT' && $count === 2 => $this->dateFormat($this->temporal($args[0]), $args[1], $name),
            $name === 'FROM_UNIXTIME' && $count === 2 => $this->dateFormat(\sprintf('TO_TIMESTAMP(%s)', $this->numeric($args[0])), $args[1], $name),
            $name === 'STR_TO_DATE' && $count === 2 => $this->strToDate($args[0], $args[1]),
            $name === 'WEEK' && $count === 2 => $this->week($args[0], $this->mode($name, $args[1])),
            $name === 'YEARWEEK' && $count === 2 => $this->yearWeek($args[0], $this->mode($name, $args[1])),
            $name === 'MAKEDATE' && $count === 2 => \sprintf("(MAKE_DATE(%s::int, 1, 1) + %s::int - 1)", $this->operand($args[0]), $this->operand($args[1])),
            $name === 'PERIOD_ADD' && $count === 2 => $this->once($args, static fn(string $period, string $months): string => \sprintf(
                '(((%1$s / 100) * 12 + %1$s %% 100 - 1 + %2$s) / 12 * 100 + ((%1$s / 100) * 12 + %1$s %% 100 - 1 + %2$s) %% 12 + 1)',
                $period . '::int',
                $months . '::int',
            )),
            $name === 'PERIOD_DIFF' && $count === 2 => $this->once($args, static fn(string $a, string $b): string => \sprintf(
                '((%1$s / 100) * 12 + %1$s %% 100 - (%2$s / 100) * 12 - %2$s %% 100)',
                $a . '::int',
                $b . '::int',
            )),
            $name === 'JSON_EXTRACT' && $count === 2 => $this->jsonExtract($args[0], $args[1]),
            $name === 'JSON_CONTAINS' && $count === 2 => \sprintf('(%s::jsonb @> %s::jsonb)::int', $this->operand($args[0]), $this->operand($args[1])),
            $name === 'JSON_CONTAINS' && $count === 3 => \sprintf('((%s)::jsonb @> %s::jsonb)::int', $this->jsonExtract($args[0], $args[2]), $this->operand($args[1])),
            $name === 'JSON_OBJECTAGG' && $count === 2 => \sprintf('JSONB_OBJECT_AGG(%s, %s)', $sql(0), $sql(1)),
            // REPLACE(type, 'a', 1): MySQL replaces with the text of a number.
            $name === 'REPLACE' && $count === 3 && array_filter($args, self::isNumber(...)) !== []
                => \sprintf('REPLACE(%s::text, %s::text, %s::text)', $this->operand($args[0]), $this->operand($args[1]), $this->operand($args[2])),
            $name === 'JSON_ARRAY_APPEND' && $count === 3 && trim($sql(1), "'") === '$' => \sprintf('(%s::jsonb || JSONB_BUILD_ARRAY(%s))::text', $this->operand($args[0]), $sql(2)),
            $name === 'JSON_ARRAY' => \sprintf('JSON_BUILD_ARRAY(%s)', implode(', ', array_map($this->expressions->translateTokens(...), $args))),
            $name === 'JSON_OBJECT' => \sprintf('JSON_BUILD_OBJECT(%s)', implode(', ', array_map($this->expressions->translateTokens(...), $args))),
            // The lock is tried once; a timeout that is bound has to be used.
            $name === 'GET_LOCK' && str_contains($sql(1), '?') => \sprintf(
                '(CASE WHEN PG_TRY_ADVISORY_LOCK(HASHTEXT(%s)::bigint) THEN 1 ELSE 0 * %s::int END)',
                $this->lockName($args[0]),
                $this->operand($args[1]),
            ),
            $name === 'GET_LOCK' => \sprintf('PG_TRY_ADVISORY_LOCK(HASHTEXT(%s)::bigint)::int', $this->lockName($args[0])),
            default => null,
        };
    }

    /**
     * Functions of a point, which a column of MySQL's type POINT holds as its
     * text here: POINT(35.6 139.7). With a column of PostGIS they are its own.
     */
    private function point(string $name, string $value): ?string
    {
        if ($this->expressions->hasColumnOfType('geometry')) {
            return null;
        }

        return match ($name) {
            'X' => \sprintf("SUBSTRING(%s FROM '\\(([^ ]+) ')::double precision", $value),
            'Y' => \sprintf("SUBSTRING(%s FROM ' ([^ ]+)\\)')::double precision", $value),
            default => $value,
        };
    }

    /**
     * Functions and keywords that take no argument, or none here.
     */
    public static function withoutArguments(string $name): ?string
    {
        return match ($name) {
            // Without fractions of a second and without a time zone.
            'NOW', 'CURRENT_TIMESTAMP', 'SYSDATE', 'LOCALTIME', 'LOCALTIMESTAMP' => "DATE_TRUNC('second', LOCALTIMESTAMP)",
            'UTC_TIMESTAMP' => "DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')",
            'UTC_DATE' => "(NOW() AT TIME ZONE 'UTC')::date",
            'UTC_TIME' => "DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')::time(0)",
            'CURDATE', 'CURRENT_DATE' => 'CURRENT_DATE',
            'CURTIME', 'CURRENT_TIME' => "DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)",
            'UNIX_TIMESTAMP' => 'FLOOR(EXTRACT(EPOCH FROM NOW()))::bigint',
            'RAND' => 'RANDOM()',
            'UUID' => 'GEN_RANDOM_UUID()::text',
            'VERSION' => 'VERSION()',
            'DATABASE', 'SCHEMA' => 'CURRENT_DATABASE()',
            'USER', 'CURRENT_USER', 'SESSION_USER', 'SYSTEM_USER' => 'CURRENT_USER',
            'CONNECTION_ID' => 'PG_BACKEND_PID()',
            'LAST_INSERT_ID' => \sprintf("COALESCE(NULLIF(CURRENT_SETTING('%s', true), '')::bigint, LASTVAL())", PostgreSQLDriver::INSERT_ID_SETTING),
            'FOUND_ROWS' => '-1',
            default => null,
        };
    }

    /**
     * `INTERVAL 1 DAY`.
     *
     * @param list<Token> $value
     */
    public function interval(array $value, string $unit): string
    {
        $value = $this->trimTokens($value);
        $literal = null;
        $text = implode('', array_map(static fn(Token $t): string => $t->token, $value));
        if (preg_match('/^[-+]{0,1}[\d.]+$/', $text)) {
            $literal = $text;
        } elseif (\count($value) === 1 && $value[0]->type === TokenType::String) {
            $literal = MySQLStringLiteral::decode($value[0]->token);
        }

        if (isset(self::COMPOUND_UNITS[$unit]) && $literal !== null) {
            $fields = self::COMPOUND_UNITS[$unit];
            preg_match_all('/\d+/', $literal, $numbers);
            $numbers = \array_slice($numbers[0], 0, \count($fields));
            $fields = \array_slice($fields, -\count($numbers), null);
            $sign = str_starts_with(ltrim($literal), '-') ? '-' : '';

            return \sprintf("INTERVAL '%s'", implode(' ', array_map(static fn(string $n, string $field): string => $sign . (int) $n . ' ' . $field, $numbers, $fields)));
        }

        if (!isset(self::UNITS[$unit])) {
            throw $this->unsupported('INTERVAL ' . $text . ' ' . $unit, 'This unit of an interval is not supported here.');
        }

        [$factor, $name] = self::UNITS[$unit];
        if ($literal !== null && is_numeric($literal)) {
            // Only seconds have fractions.
            $number = $unit === 'SECOND' ? $literal + 0 : (int) round((float) $literal) * $factor;

            return \sprintf("INTERVAL '%s %s'", $number, $name);
        }

        return \sprintf("%s * INTERVAL '%d %s'", $this->numeric($value), $factor, $name);
    }

    /**
     * Whether the tokens name a unit of an interval.
     */
    public static function isUnit(?Token $token): bool
    {
        $name = self::keyword($token);

        return isset(self::UNITS[$name]) || isset(self::COMPOUND_UNITS[$name]);
    }

    // ── Dates ──

    /**
     * A value that fields of a date can be taken from. A column is left as it
     * is, so that an index on it stays of use.
     *
     * @param list<Token> $tokens
     */
    public function temporal(array $tokens): string
    {
        $tokens = $this->trimTokens($tokens);
        $sql = $this->expressions->translateTokens($tokens);

        if (self::isName($tokens)) {
            return $this->expressions->isTextColumn($tokens) ? $sql . '::timestamp' : $sql;
        }

        if (\count($tokens) === 1 && $tokens[0]->type === TokenType::String) {
            return $sql . (preg_match('/^.\d{1,2}:\d/', $tokens[0]->token) ? '::time' : '::timestamp');
        }

        return $this->timestamp($tokens);
    }

    /**
     * @param list<Token> $tokens
     */
    private function timestamp(array $tokens): string
    {
        return $this->operand($tokens) . '::timestamp';
    }

    /**
     * The hours of a difference go beyond a day.
     *
     * @param list<Token> $to
     * @param list<Token> $from
     */
    private function timeDiff(array $to, array $from): string
    {
        $isTime = static fn(array $tokens): bool => \count($tokens) === 1 && preg_match('/^[\'"]\d{1,3}:\d{2}(?::\d{2})?[\'"]$/', $tokens[0]->token) === 1;
        $type = $isTime($this->trimTokens($to)) ? 'interval' : 'timestamp';
        [$to, $from] = [$this->operand($to) . '::' . $type, $this->operand($from) . '::' . $type];

        return \sprintf(
            "(CASE WHEN %1\$s < %2\$s THEN '-' ELSE '' END || TO_CHAR(ABS(EXTRACT(EPOCH FROM %1\$s - %2\$s)) * INTERVAL '1 second', 'HH24:MI:SS'))",
            $to,
            $from,
        );
    }

    /**
     * @param list<Token> $date
     * @param list<Token> $interval
     */
    private function dateAdd(array $date, string $sign, array $interval): string
    {
        $unit = 'DAY';
        if (self::keyword($interval[0] ?? null) === 'INTERVAL') {
            $unit = self::keyword($interval[\count($interval) - 1]);
            $interval = \array_slice($interval, 1, -1);
        }

        // A date stays one unless a time is added to it.
        $isDate = (\count($date) === 1 && $date[0]->type === TokenType::String && preg_match('/^.\d{4}-\d{1,2}-\d{1,2}.$/', $date[0]->token) === 1)
            || \in_array(self::keyword($date[0] ?? null), self::DATE_RESULTS, true);
        $staysDate = $isDate && \in_array($unit, ['DAY', 'WEEK', 'MONTH', 'QUARTER', 'YEAR', 'YEAR_MONTH'], true);

        $sql = \sprintf('(%s %s %s)', $this->temporal($date), $sign, $this->interval($interval, $unit));

        return $staysDate ? $sql . '::date' : $sql;
    }

    /**
     * @param list<list<Token>> $args
     */
    private function timestampDiff(array $args): string
    {
        $unit = self::keyword($args[0][0] ?? null);
        $seconds = ['MICROSECOND' => '0.000001', 'SECOND' => '1', 'MINUTE' => '60', 'HOUR' => '3600', 'DAY' => '86400', 'WEEK' => '604800'];

        if (isset($seconds[$unit])) {
            return \sprintf(
                'TRUNC(EXTRACT(EPOCH FROM %s - %s) / -%s)::bigint',
                $this->timestamp($args[1]),
                $this->timestamp($args[2]),
                $seconds[$unit],
            );
        }

        $months = match ($unit) {
            'MONTH' => 1,
            'QUARTER' => 3,
            'YEAR' => 12,
            default => throw $this->unsupported('TIMESTAMPDIFF(' . $unit . ', ...)', 'This unit is not supported here.'),
        };

        return $this->once([$args[1], $args[2]], static fn(string $from, string $to): string => \sprintf(
            '((EXTRACT(YEAR FROM AGE(%2$s::timestamp, %1$s::timestamp)) * 12 + EXTRACT(MONTH FROM AGE(%2$s::timestamp, %1$s::timestamp)))::int / %3$d)',
            $from,
            $to,
            $months,
        ));
    }

    /**
     * @param list<Token> $tokens `unit FROM expression`
     */
    private function extract(array $tokens): ?string
    {
        $unit = self::keyword($tokens[0] ?? null);
        $from = $this->trimTokens(\array_slice($tokens, 1));
        if (self::keyword($from[0] ?? null) !== 'FROM') {
            return null;
        }

        $value = $this->trimTokens(\array_slice($from, 1));
        $sql = \count($value) === 1 ? $this->temporal($value) : $this->expressions->translateTokens($value);

        return match ($unit) {
            'SECOND' => \sprintf('FLOOR(EXTRACT(SECOND FROM %s))', $sql),
            'YEAR_MONTH' => \sprintf("TO_CHAR(%s, 'YYYYMM')::int", $sql),
            default => \sprintf('EXTRACT(%s FROM %s)', $unit, $sql),
        };
    }

    /**
     * Weeks as of MySQL's modes: they start on Sunday or Monday, and the
     * first one has four days of the year or is the first whole one.
     *
     * @param list<Token> $date
     */
    private function week(array $date, int $mode): string
    {
        if ($mode === 3) {
            return \sprintf('EXTRACT(WEEK FROM %s)', $this->temporal($date));
        }

        return $this->once([$date], fn(string $d): string => $this->weekOf($d, $mode), true, $this->temporal(...));
    }

    private function weekOf(string $date, int $mode): string
    {
        $formula = match ($mode) {
            0 => '((EXTRACT(DOY FROM %1$s) + 6 - EXTRACT(DOW FROM %1$s))::int / 7)',
            1 => '((EXTRACT(DOY FROM %1$s) + 10 - EXTRACT(ISODOW FROM %1$s))::int / 7)',
            4 => '((EXTRACT(DOY FROM %1$s) + 9 - EXTRACT(DOW FROM %1$s))::int / 7)',
            5 => '((EXTRACT(DOY FROM %1$s) + 7 - EXTRACT(ISODOW FROM %1$s))::int / 7)',
            default => throw $this->unsupported('WEEK(..., ' . $mode . ')', 'The modes 2, 6 and 7 of WEEK() are not supported.'),
        };

        return \sprintf($formula, $date);
    }

    /**
     * @param list<Token> $date
     */
    private function yearWeek(array $date, int $mode): string
    {
        return match ($mode) {
            1, 3 => \sprintf("TO_CHAR(%s, 'IYYYIW')::int", $this->temporal($date)),
            // The days before the first Sunday are part of the last week of
            // the year before: those of the Sunday that started it.
            0, 2 => $this->once([$date], static fn(string $d): string => \sprintf(
                '(EXTRACT(YEAR FROM %1$s) * 100 + (EXTRACT(DOY FROM %1$s) + 6)::int / 7)::int',
                \sprintf('(%1$s::date - EXTRACT(DOW FROM %1$s)::int)', $d),
            ), true, $this->temporal(...)),
            default => throw $this->unsupported('YEARWEEK(..., ' . $mode . ')', 'Only the modes 0 to 3 of YEARWEEK() are supported.'),
        };
    }

    /**
     * @param list<Token> $tokens
     */
    private function mode(string $name, array $tokens): int
    {
        if (!self::isNumber($tokens)) {
            throw $this->unsupported($name . '(...)', 'The mode has to be a number.');
        }

        return (int) $tokens[0]->token;
    }

    /**
     * @param list<Token> $format
     */
    private function dateFormat(string $date, array $format, string $name): string
    {
        // Placeholders, which prepare() makes of every %s, are only known to
        // PostgreSQL.
        if (\count($format) !== 1 || $format[0]->type !== TokenType::String) {
            $template = $this->operand($format) . '::text';
            foreach (self::DATE_FORMATS as $specifier => $pattern) {
                $template = \sprintf("REPLACE(%s, '%s', '%s')", $template, $specifier, $pattern);
            }

            return \sprintf('TO_CHAR(%s, %s)', $date, $template);
        }

        $parts = [];
        $template = '';
        $text = static fn(string $template): array => $template === ''
            ? []
            : [\sprintf('TO_CHAR(%s, %s)', $date, PostgreSQLQueryTranslator::quoteLiteral($template))];

        foreach ($this->formatPieces($format, $name) as $piece) {
            if (isset(self::DATE_FORMATS[$piece])) {
                $template .= self::DATE_FORMATS[$piece];
            } elseif (\in_array($piece, ['%w', '%u', '%U'], true)) {
                $parts = [...$parts, ...$text($template)];
                $template = '';
                $parts[] = $piece === '%w'
                    ? \sprintf('EXTRACT(DOW FROM %s)::text', $date)
                    : \sprintf("LPAD(%s::text, 2, '0')", $this->weekOf($date, $piece === '%u' ? 1 : 0));
            } elseif (preg_match('/^%[VX]$/', $piece)) {
                throw $this->unsupported($name . '(..., ' . $piece . ')', 'The specifier ' . $piece . ' has no PostgreSQL equivalent.');
            } else {
                $template .= self::templateText($piece);
            }
        }

        $parts = [...$parts, ...$text($template)] ?: ["''"];
        if (\count($parts) > 1 && str_contains($date, '?')) {
            throw $this->unsupported($name . '(?, ...)', 'The specifiers %w, %u and %U need the date twice, which a placeholder cannot give.');
        }

        return \count($parts) === 1 ? $parts[0] : '(' . implode(' || ', $parts) . ')';
    }

    /**
     * Makes `9.3` and `09.30` the same, and their order as text that of the
     * times. Any other text is left as it is.
     */
    public static function comparableTime(string $sql): string
    {
        return \sprintf(
            <<<'SQL'
                REGEXP_REPLACE(REGEXP_REPLACE(%s, '^([0-9])(\.|$)', '0\1\2'), '^([0-9]{2}(\.[0-9]*[1-9]){0,1})\.{0,1}0*$', '\1')
                SQL,
            $sql,
        );
    }

    /**
     * @param list<Token> $string
     * @param list<Token> $format
     */
    private function strToDate(array $string, array $format): string
    {
        $template = '';
        $hasTime = false;
        foreach ($this->formatPieces($format, 'STR_TO_DATE') as $piece) {
            if (\in_array($piece, self::PARSED_FORMATS, true)) {
                $template .= str_replace(['FMDay', 'FMMonth'], ['Day', 'Month'], self::DATE_FORMATS[$piece]);
                $hasTime = $hasTime || preg_match('/%[HkhIlisSfpTr]/', $piece) === 1;
            } elseif (preg_match('/^%[a-zA-Z]$/', $piece)) {
                // Read wrongly or not at all, without an error.
                throw $this->unsupported('STR_TO_DATE(..., ' . $piece . ')', \sprintf('STR_TO_DATE format specifier %s has no PostgreSQL equivalent', $piece));
            } else {
                $template .= self::templateText($piece);
            }
        }

        return \sprintf(
            $hasTime ? 'TO_TIMESTAMP(%s, %s)::timestamp' : 'TO_DATE(%s, %s)',
            $this->expressions->translateTokens($string),
            PostgreSQLQueryTranslator::quoteLiteral($template),
        );
    }

    /**
     * @param list<Token> $format
     *
     * @return list<string> specifiers such as %Y, and the text between them
     */
    private function formatPieces(array $format, string $name): array
    {
        if (\count($format) !== 1 || $format[0]->type !== TokenType::String) {
            throw $this->unsupported($name . '(...)', 'The format has to be a string in the SQL itself, to be translated.');
        }

        preg_match_all('/%%|%.|[^%]+|%$/su', MySQLStringLiteral::decode($format[0]->token), $m);

        return $m[0];
    }

    private static function templateText(string $piece): string
    {
        // An unknown specifier is its letter.
        $text = preg_match('/^%(.)$/su', $piece, $m) ? $m[1] : $piece;

        return preg_match('/^[^\p{L}"\\\\]*$/u', $text) ? $text : '"' . addcslashes($text, '"\\') . '"';
    }

    // ── Strings ──

    /**
     * NULL if any of the parts is, unlike PostgreSQL's CONCAT().
     *
     * @param list<list<Token>> $args
     */
    private function concat(array $args): string
    {
        return '(' . implode(' || ', array_map(
            fn(array $arg): string => \count($arg) === 1 && $arg[0]->type === TokenType::String
                ? $this->expressions->translateTokens($arg)
                : $this->operand($arg) . '::text',
            $args,
        )) . ')';
    }

    /**
     * @param list<list<Token>> $args
     */
    private function substring(array $args): string
    {
        $text = $this->operand($args[0]) . '::text';
        $start = $this->expressions->translateTokens($args[1]);
        $length = isset($args[2]) ? $this->expressions->translateTokens($args[2]) : null;

        // Counted from the end.
        if (preg_match('/^-\s*(\d+)$/', $start, $m)) {
            $end = \sprintf('RIGHT(%s, %d)', $text, $m[1]);

            return $length === null ? $end : \sprintf('SUBSTRING(%s FROM 1 FOR %s)', $end, $length);
        }

        return \sprintf('SUBSTRING(%s FROM %s%s)', $text, $start, $length === null ? '' : ' FOR ' . $length);
    }

    /**
     * @param list<list<Token>> $args
     */
    private function substringIndex(array $args): string
    {
        $text = implode('', array_map(static fn(Token $t): string => $t->token, $args[2]));
        if (!preg_match('/^([-+]{0,1})\s*(\d+)$/', $text, $m)) {
            throw $this->unsupported('SUBSTRING_INDEX(..., ' . $text . ')', 'The count has to be a number in the SQL itself.');
        }

        $count = (int) $m[2];
        $isReverse = $m[1] === '-';
        $pieces = static fn(string $s, string $d): string => $count === 1
            ? \sprintf('SPLIT_PART(%s, %s, 1)', $s, $d)
            : \sprintf('ARRAY_TO_STRING((STRING_TO_ARRAY(%1$s, %2$s))[1:%3$d], %2$s)', $s, $d, $count);

        if ($count === 0) {
            return "''";
        }

        return $this->once([$args[0], $args[1]], static fn(string $s, string $d): string => $isReverse
            ? \sprintf('REVERSE(%s)', $pieces('REVERSE(' . $s . ')', 'REVERSE(' . $d . ')'))
            : $pieces($s, $d), $count > 1);
    }

    /**
     * @param list<Token> $number
     * @param list<Token> $decimals
     */
    private function format(array $number, array $decimals): string
    {
        if (!self::isNumber($decimals)) {
            throw $this->unsupported('FORMAT(...)', 'The number of decimals has to be a number in the SQL itself.');
        }

        $count = (int) $decimals[0]->token;

        return \sprintf(
            "TO_CHAR(%s::numeric, 'FM999,999,999,999,999,990%s')",
            $this->operand($number),
            $count > 0 ? '.' . str_repeat('0', $count) : '',
        );
    }

    /**
     * @param list<Token> $text
     * @param list<Token> $length
     */
    private function sha2(array $text, array $length): string
    {
        $bits = self::isNumber($length) ? (int) $length[0]->token : -1;
        $bits = $bits === 0 ? 256 : $bits;
        if (!\in_array($bits, [224, 256, 384, 512], true)) {
            throw $this->unsupported('SHA2(...)', 'The length has to be 224, 256, 384 or 512 in the SQL itself.');
        }

        return \sprintf("ENCODE(SHA%d(%s), 'hex')", $bits, $this->bytes($text));
    }

    /**
     * @param list<Token> $tokens
     */
    private function bytes(array $tokens): string
    {
        $tokens = $this->trimTokens($tokens);

        return \in_array(self::keyword($tokens[0] ?? null), ['UNHEX', 'FROM_BASE64', 'X'], true) || (self::isName($tokens) && $this->expressions->columnType($tokens) === 'bytea')
            ? $this->expressions->translateTokens($tokens)
            : \sprintf("CONVERT_TO(%s::text, 'UTF8')", $this->operand($tokens));
    }

    // ── Types ──

    /**
     * @param list<Token> $tokens `expression AS type`
     */
    private function cast(array $tokens): ?string
    {
        $depth = 0;
        foreach ($tokens as $i => $token) {
            $depth += $token->type === TokenType::Operator ? match ($token->token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            } : 0;

            if ($depth === 0 && self::keyword($token) === 'AS') {
                return $this->castTo($this->trimTokens(\array_slice($tokens, 0, $i)), $this->trimTokens(\array_slice($tokens, $i + 1)));
            }
        }

        return null;
    }

    /**
     * MySQL reads what it can of a value that does not have the type, and
     * takes 0 or NULL for the rest. A cast of PostgreSQL would fail on the
     * first meta value like that.
     *
     * @param list<Token> $value
     * @param list<Token> $type
     */
    private function castTo(array $value, array $type): string
    {
        $type = strtoupper(trim(implode('', array_map(static fn(Token $t): string => $t->token, $type))));
        $sql = $this->expressions->translateTokens($value);
        $isPlain = self::isName($value) || (\count($value) === 1 && $value[0]->type === TokenType::String);
        $name = (string) preg_replace('/[\s(].*$/s', '', $type);
        $precision = preg_match('/\(\s*[\d\s,]+\)/', $type, $m) ? (string) preg_replace('/\s/', '', $m[0]) : '';

        if ($isPlain) {
            $coerced = match ($name) {
                'SIGNED', 'UNSIGNED' => $this->integer($sql),
                'DECIMAL', 'FLOAT', 'DOUBLE', 'REAL' => $this->number($sql),
                'DATE' => $this->date($sql, '', 'date'),
                'DATETIME' => $this->date($sql, self::TIME, 'timestamp' . $precision),
                default => null,
            };
            if ($coerced !== null) {
                return $name === 'DECIMAL' ? $coerced . '::numeric' . ($precision !== '' ? $precision : '(10,0)') : $coerced;
            }
        }

        $target = match ($name) {
            'SIGNED', 'UNSIGNED' => 'BIGINT',
            'CHAR', 'NCHAR' => $precision !== '' ? 'VARCHAR' . $precision : 'TEXT',
            // Binary strings are cast to be compared case by case, as text is here.
            'BINARY' => 'TEXT',
            'DATETIME' => 'TIMESTAMP' . ($precision !== '' ? $precision : '(0)'),
            'TIME' => 'TIME' . ($precision !== '' ? $precision : '(0)'),
            'DOUBLE', 'FLOAT', 'REAL' => 'DOUBLE PRECISION',
            'JSON' => 'JSONB',
            default => $type,
        };

        return \sprintf('CAST(%s AS %s)', $sql, $target);
    }

    /**
     * The number a value starts with, or 0.
     */
    public function number(string $sql): string
    {
        return $this->leading($sql, '[-+]{0,1}([0-9]+\.{0,1}[0-9]*|\.[0-9]+)', 'numeric');
    }

    public function integer(string $sql): string
    {
        return $this->leading($sql, '[-+]{0,1}[0-9]+', 'bigint');
    }

    private function leading(string $sql, string $pattern, string $type): string
    {
        $format = "(CASE WHEN %1\$s IS NOT NULL THEN COALESCE(SUBSTRING(%1\$s::text FROM '^[[:space:]]*(%2\$s)')::%3\$s, 0) END)";

        return \sprintf($format, $sql, $pattern, $type);
    }

    /**
     * A time in text, which MySQL also reads without separators: 20260105.
     */
    private function date(string $sql, string $time, string $type): string
    {
        return \sprintf(
            "SUBSTRING(REGEXP_REPLACE(%s::text, '^([0-9]{4})([0-9]{2})([0-9]{2})(([0-9]{2})([0-9]{2})([0-9]{2})){0,1}$', '\\1-\\2-\\3 \\5:\\6:\\7') FROM '^([0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])%s)')::%s",
            $sql,
            $time,
            $type,
        );
    }

    /**
     * Reads text as a value of a column's type, if that is not text itself.
     */
    public function readAs(?string $type, string $sql): ?string
    {
        return match (true) {
            $type === null => null,
            \in_array($type, ['bigint', 'integer', 'smallint'], true) => $this->integer($sql),
            preg_match('/^(?:numeric|real|double)/', $type) === 1 => $this->number($sql),
            str_starts_with($type, 'timestamp') => $this->date($sql, self::TIME, 'timestamp'),
            $type === 'date' => $this->date($sql, '', 'date'),
            default => null,
        };
    }

    /**
     * The number an expression starts with.
     *
     * @param list<Token> $tokens
     */
    public function numberOf(array $tokens): string
    {
        return $this->once([$tokens], $this->number(...));
    }

    /**
     * An operand that is read as a number if it is text.
     *
     * @internal
     *
     * @param list<Token> $tokens
     */
    public function numeric(array $tokens): string
    {
        return $this->isText($tokens) ? $this->once([$tokens], $this->number(...)) : $this->operand($tokens);
    }

    /**
     * Whether an expression gives text: a meta value, or a choice among
     * values that has one.
     *
     * @param list<Token> $tokens
     */
    private function isText(array $tokens): bool
    {
        $tokens = $this->trimTokens($tokens);
        if ($tokens === []) {
            return false;
        }

        if (self::isName($tokens)) {
            return $this->expressions->isTextColumn($tokens);
        }

        if (\count($tokens) === 1) {
            return $tokens[0]->type === TokenType::String && !is_numeric(MySQLStringLiteral::decode($tokens[0]->token));
        }

        $name = self::keyword($tokens[0]);
        if ($name === 'CASE' && self::keyword($tokens[\count($tokens) - 1]) === 'END') {
            return array_filter(PostgreSQLQueryTranslator::resultsOfCase(\array_slice($tokens, 1)), $this->isText(...)) !== [];
        }

        $isChoice = \in_array($name, ['IF', 'IFNULL', 'COALESCE', 'NULLIF', 'MAX', 'MIN', 'ANY_VALUE'], true);
        if (!$isChoice && $name !== '(') {
            return false;
        }

        $rw = new QueryRewriter($tokens, \count($tokens));
        if ($name === '(') {
            $inner = \array_slice($tokens, 1, -1);

            return $tokens[\count($tokens) - 1]->token === ')' && self::keyword($this->trimTokens($inner)[0] ?? null) !== 'SELECT' && $this->isText($inner);
        }
        $args = $this->extractFunctionArgs($rw);
        if ($args === null || $rw->peek() !== null) {
            return false;
        }

        return array_filter($name === 'IF' ? \array_slice($args, 1) : $args, $this->isText(...)) !== [];
    }

    /**
     * Whether text and something else are among the values to choose from.
     * MySQL gives text then, and PostgreSQL refuses.
     *
     * @param list<list<Token>> $results
     */
    public function hasMixedResults(array $results): bool
    {
        $count = \count(array_filter($results, fn(array $result): bool => $this->isText($result) || $this->selectsText($result)));

        return $count > 0 && $count < \count($results);
    }

    /**
     * Whether the tokens are a subquery that selects a text column:
     * `(SELECT m.meta_value FROM ... LIMIT 1)`.
     *
     * @param list<Token> $tokens
     */
    private function selectsText(array $tokens): bool
    {
        $tokens = $this->trimTokens($tokens);
        if (($tokens[0]->token ?? '') !== '(' || ($tokens[\count($tokens) - 1]->token ?? '') !== ')') {
            return false;
        }

        $inner = $this->trimTokens(\array_slice($tokens, 1, -1));
        if (self::keyword($inner[0] ?? null) !== 'SELECT') {
            return false;
        }

        $selected = [];
        foreach (\array_slice($inner, 1) as $token) {
            if (self::keyword($token) === 'FROM') {
                return self::isName($selected) && $this->expressions->isTextColumn($selected);
            }
            if (!$this->isSemanticVoid($token)) {
                $selected[] = $token;
            }
        }

        return false;
    }

    /**
     * @param list<list<Token>> $args
     *
     * @return list<string>
     */
    private function results(array $args): array
    {
        // COALESCE(JSON_EXTRACT(a, '$.count'), 0)
        $documents = array_filter($args, self::isJson(...));
        $others = array_diff_key($args, $documents);
        if ($documents !== [] && $others !== []) {
            $areNumbers = array_filter($others, static fn(array $arg): bool => !self::isNumber($arg)) === [];

            return array_map(fn(array $arg): string => match (true) {
                !self::isJson($arg) => $areNumbers ? $this->expressions->translateTokens($arg) : $this->asText($arg),
                $areNumbers => $this->number('(' . $this->expressions->translateTokens($arg) . " #>> '{}')"),
                default => '(' . $this->expressions->translateTokens($arg) . " #>> '{}')",
            }, $args);
        }

        return array_map($this->hasMixedResults($args) ? $this->asText(...) : $this->expressions->translateTokens(...), $args);
    }

    /**
     * @param list<Token> $tokens
     */
    private static function isJson(array $tokens): bool
    {
        return self::keyword($tokens[0] ?? null) === 'JSON_EXTRACT' && ($tokens[\count($tokens) - 1]->token ?? '') === ')';
    }

    /**
     * Translates one of several values to choose from, as text.
     *
     * @param list<Token> $tokens
     */
    public function asText(array $tokens): string
    {
        $tokens = $this->trimTokens($tokens);
        $sql = $this->expressions->translateTokens($tokens);

        return match (true) {
            \count($tokens) === 1 && $tokens[0]->type === TokenType::Number => "'" . $sql . "'",
            \count($tokens) === 1 && (\in_array($tokens[0]->type, [TokenType::String, TokenType::Bool], true) || \in_array(self::keyword($tokens[0]), ['NULL', '?'], true)),
            $this->isText($tokens),
            self::isName($tokens) && $this->expressions->isTextColumn($tokens) => $sql,
            default => $this->operand($tokens) . '::text',
        };
    }

    /**
     * Only the value of a lock's name matters, so SHA1(), which PostgreSQL
     * does not have, can be left out.
     *
     * @param list<Token> $name
     *
     * @return list<Token>
     */
    private function unhashed(array $name): array
    {
        return self::keyword($name[0] ?? null) === 'SHA1' ? $this->trimTokens(\array_slice($name, 1)) : $name;
    }

    /**
     * @param list<Token> $name
     */
    private function lockName(array $name): string
    {
        return $this->expressions->translateTokens($this->unhashed($name));
    }

    /**
     * @param list<Token> $tokens `expression USING charset`
     */
    private function convertUsing(array $tokens): ?string
    {
        foreach ($tokens as $i => $token) {
            if (self::keyword($token) === 'USING') {
                return $this->operand($this->trimTokens(\array_slice($tokens, 0, $i))) . '::text';
            }
        }

        return null;
    }

    /**
     * The replacement of REGEXP_REPLACE(): $1 is a group in MySQL, \\1 here.
     *
     * @param list<Token> $tokens
     */
    private function replacement(array $tokens): string
    {
        $tokens = $this->trimTokens($tokens);
        if (\count($tokens) !== 1 || $tokens[0]->type !== TokenType::String) {
            return $this->expressions->translateTokens($tokens);
        }

        return PostgreSQLQueryTranslator::quoteLiteral((string) preg_replace_callback(
            '/\\\\(.)|\$(\d)/su',
            static fn(array $m): string => isset($m[2]) ? '\\' . $m[2] : ($m[1] === '\\' ? '\\\\' : $m[1]),
            MySQLStringLiteral::decode($tokens[0]->token),
        ));
    }

    // ── Choices ──

    /**
     * @param list<list<Token>> $args
     */
    private function field(array $args): string
    {
        $values = array_map($this->expressions->translateTokens(...), \array_slice($args, 1));
        $cases = static fn(string $search): string => 'CASE ' . implode(' ', array_map(
            static fn(string $value, int $i): string => \sprintf('WHEN %s = %s THEN %d', $search, $value, $i + 1),
            $values,
            array_keys($values),
        )) . ' ELSE 0 END';

        return $this->once([$args[0]], $cases);
    }

    /**
     * @param list<list<Token>> $args
     */
    private function elt(array $args): string
    {
        $sql = '(CASE ' . $this->expressions->translateTokens($args[0]);
        foreach (\array_slice($args, 1) as $i => $value) {
            $sql .= \sprintf(' WHEN %d THEN %s', $i + 1, $this->expressions->translateTokens($value));
        }

        return $sql . ' END)';
    }

    /**
     * NULL if any of the values is, unlike in PostgreSQL.
     *
     * @param list<list<Token>> $args
     */
    private function extreme(string $name, array $args): ?string
    {
        $checked = array_filter($args, static fn(array $arg): bool => !(\count($arg) === 1 && \in_array($arg[0]->type, [TokenType::Number, TokenType::String], true)));
        foreach ($checked as $arg) {
            foreach ($arg as $token) {
                if ($token->token === '?') {
                    return null;
                }
            }
        }

        $values = array_map($this->expressions->translateTokens(...), $args);
        $call = \sprintf('%s(%s)', $name, implode(', ', $values));
        if ($checked === []) {
            return $call;
        }

        return \sprintf('(CASE WHEN %s THEN %s END)', implode(' AND ', array_map(
            static fn(int $i): string => $values[$i] . ' IS NOT NULL',
            array_keys($checked),
        )), $call);
    }

    /**
     * @param list<Token> $arg
     */
    private function aggregate(string $name, array $arg): string
    {
        $distinct = '';
        if (self::keyword($arg[0] ?? null) === 'DISTINCT') {
            $distinct = 'DISTINCT ';
            $arg = $this->trimTokens(\array_slice($arg, 1));
        }

        $sql = $this->expressions->translateTokens($arg);

        return \sprintf('%s(%s%s)', $name, $distinct, match (true) {
            // Counts the rows that meet a condition.
            $this->expressions->isCondition($arg) => \sprintf('(%s)::int', $this->expressions->translateCondition($arg)),
            $this->isText($arg) => $this->numeric($arg),
            self::isName($arg) && ($this->expressions->mayBeSelectedText($arg) || $this->expressions->isTextColumn($arg)) => $this->number($sql),
            default => $sql,
        });
    }

    /**
     * COUNT(DISTINCT a, b) leaves out the rows where any of them is NULL.
     *
     * @param list<list<Token>> $args
     */
    private function countRows(array $args): string
    {
        $args[0] = \array_slice($args[0], 1);
        $values = array_map($this->operand(...), $args);
        $row = '(' . implode(', ', $values) . ')';

        // A placeholder cannot be repeated.
        return \sprintf('COUNT(DISTINCT %s)', str_contains($row, '?') ? $row : \sprintf('CASE WHEN %s IS NOT NULL THEN %s END', implode(' IS NOT NULL AND ', $values), $row));
    }

    /**
     * @param list<Token> $zone
     */
    private function timeZone(array $zone): string
    {
        $text = implode('', array_map(static fn(Token $t): string => $t->token, $zone));
        $name = \count($zone) === 1 && $zone[0]->type === TokenType::String ? MySQLStringLiteral::decode($zone[0]->token) : null;
        if (($name !== null && strcasecmp($name, 'SYSTEM') === 0) || preg_match('/^@@(?:(?:global|session)\s*\.\s*)?(?:system_)?time_zone$/i', $text) === 1) {
            return "CURRENT_SETTING('TimeZone')";
        }
        if ($name !== null && preg_match('/^[-+]\d{1,2}:\d{2}$/', $name) === 1) {
            return "INTERVAL '" . $name . "'";
        }

        // As text, an offset counts to the west in PostgreSQL.
        return $name !== null ? PostgreSQLQueryTranslator::quoteLiteral($name) : $this->once(
            [$zone],
            static fn(string $z): string => \sprintf("(CASE WHEN %1\$s::text ~ '^[-+]' THEN TRANSLATE(%1\$s::text, '+-', '-+') ELSE %1\$s::text END)", $z),
        );
    }

    /**
     * GROUP_CONCAT([DISTINCT] a, b [ORDER BY c] [SEPARATOR ''])
     *
     * @param list<list<Token>> $args
     */
    private function groupConcat(array $args): string
    {
        $parts = ['' => []];
        $current = '';
        $number = -1;
        foreach ($args as $arg) {
            $parts[$current][++$number] = [];
            $depth = 0;
            foreach ($arg as $token) {
                $depth += $token->type === TokenType::Operator ? match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                } : 0;
                $keyword = $depth === 0 ? self::keyword($token) : '';
                if (\in_array($keyword, ['ORDER BY', 'SEPARATOR'], true)) {
                    $current = $keyword;
                    $parts[$current] = [];
                    $number = 0;
                } else {
                    $parts[$current][$number][] = $token;
                }
            }
        }

        $values = array_map($this->trimTokens(...), array_values($parts['']));
        $isDistinct = self::keyword($values[0][0] ?? null) === 'DISTINCT';
        if ($isDistinct) {
            $values[0] = $this->trimTokens(\array_slice($values[0], 1));
        }

        $value = \count($values) === 1 ? $this->operand($values[0]) . '::text' : $this->concat($values);
        $separator = $this->trimTokens($parts['SEPARATOR'][0] ?? []);
        $order = '';
        foreach ($parts['ORDER BY'] ?? [] as $tokens) {
            $direction = '';
            $tokens = $this->trimTokens($tokens);
            if (\in_array(self::keyword($tokens[array_key_last($tokens)] ?? null), ['ASC', 'DESC'], true)) {
                $direction = ' ' . self::keyword(array_pop($tokens));
            }
            $sql = $this->expressions->translateTokens($this->trimTokens($tokens));
            // With DISTINCT, PostgreSQL only orders by the value itself.
            $order .= ($order === '' ? ' ORDER BY ' : ', ')
                . ($isDistinct && \count($values) === 1 && $sql === $this->expressions->translateTokens($values[0]) ? $value : $sql) . $direction;
        }

        return \sprintf(
            'STRING_AGG(%s%s, %s%s)',
            $isDistinct ? 'DISTINCT ' : '',
            $value,
            $separator !== [] ? $this->expressions->translateTokens($separator) : "','",
            $order,
        );
    }

    /**
     * JSON_EXTRACT(col, '$.a.b[0]') → (col::jsonb #> '{a,b,0}')
     *
     * @param list<Token> $document
     * @param list<Token> $path
     */
    private function jsonExtract(array $document, array $path): string
    {
        $column = $this->operand($document) . '::jsonb';
        $keys = $this->jsonPath('JSON_EXTRACT', $path);

        return $keys === null ? $column : \sprintf('(%s #> %s)', $column, $keys);
    }

    /**
     * JSON_SET(col, '$.a', 1, '$.b', 'c')
     *
     * @param list<list<Token>> $args
     */
    private function jsonSet(array $args): string
    {
        $sql = $this->operand($args[0]) . '::jsonb';
        for ($i = 1, $count = \count($args); $i < $count; $i += 2) {
            $arg = $args[$i + 1];
            $value = match (true) {
                // Whether a number or a string was bound is not known here.
                \count($arg) === 1 && $arg[0]->token === '?' => $this->once([$arg], static fn(string $v): string => \sprintf(
                    "(CASE WHEN %1\$s::text ~ '^-{0,1}(0|[1-9][0-9]*)(\\.[0-9]+){0,1}$' THEN %1\$s::text::jsonb ELSE TO_JSONB(%1\$s::text) END)",
                    $v,
                )),
                \count($arg) === 1 && $arg[0]->type === TokenType::String => \sprintf('TO_JSONB(%s::text)', $this->expressions->translateTokens($arg)),
                default => \sprintf('TO_JSONB(%s)', $this->expressions->translateTokens($arg)),
            };
            $sql = \sprintf('JSONB_SET(%s, %s, %s)', $sql, $this->jsonPath('JSON_SET', $args[$i]) ?? "'{}'", $value);
        }

        return $sql . '::text';
    }

    /**
     * JSON_REMOVE(col, '$[0]', '$.a'): one after the other, as in MySQL.
     *
     * @param list<list<Token>> $args
     */
    private function jsonRemove(array $args): string
    {
        $sql = '(' . $this->operand($args[0]) . '::jsonb';
        foreach (\array_slice($args, 1) as $path) {
            $sql .= ' #- ' . ($this->jsonPath('JSON_REMOVE', $path) ?? throw $this->unsupported('JSON_REMOVE(..., \'$\')', 'The document itself cannot be removed.'));
        }

        return $sql . ')::text';
    }

    /**
     * @param list<Token> $path
     *
     * @return string|null null for the document itself
     */
    private function jsonPath(string $function, array $path): ?string
    {
        $text = \count($path) === 1 && $path[0]->type === TokenType::String ? MySQLStringLiteral::decode($path[0]->token) : null;
        if ($text === null || !preg_match('/^\$(?:\.(?:[^\s."\[\]*{}]+|"(?:[^"\\\\]|\\\\.)*")|\[\d+\])*$/', $text)) {
            throw $this->unsupported($function . '(..., ' . ($text ?? '?') . ')', $function . ' takes a path of keys and numbers in the SQL itself, without wildcards.');
        }

        preg_match_all('/\.(?:"((?:[^"\\\\]|\\\\.)*)"|([^\s."\[\]]+))|\[(\d+)\]/', $text, $segments, \PREG_SET_ORDER);
        if ($segments === []) {
            return null;
        }

        $keys = array_map(static function (array $m): string {
            $key = $m[3] ?? (($m[2] ?? '') !== '' ? $m[2] : stripcslashes($m[1] ?? ''));

            return preg_match('/^[\w$-]+$/', $key) && strcasecmp($key, 'NULL') !== 0 ? $key : '"' . addcslashes($key, '"\\') . '"';
        }, $segments);

        return PostgreSQLQueryTranslator::quoteLiteral('{' . implode(',', $keys) . '}');
    }

    // ── Helpers ──

    /**
     * Passes the SQL of the arguments to $build, which may use each of them
     * more than once or in another order. Placeholders cannot be repeated, so
     * arguments that have any become the columns of a query.
     *
     * @param list<list<Token>>                 $args
     * @param \Closure                          $build     takes the values as strings and returns SQL
     * @param (callable(list<Token>): string)|null $translate
     */
    private function once(array $args, \Closure $build, bool $isRepeated = true, ?callable $translate = null): string
    {
        $values = array_map($translate ?? $this->operand(...), $args);
        if (!$isRepeated || !str_contains(implode('', array_map($this->withoutLiterals(...), $values)), '?')) {
            return $build(...$values);
        }

        $names = $columns = [];
        foreach ($values as $i => $value) {
            $names[] = $name = \sprintf('"_args"."a%d"', $i);
            $columns[] = \sprintf('%s AS "a%d"', $value, $i);
        }

        return \sprintf('(SELECT %s FROM (SELECT %s) AS "_args")', $build(...$names), implode(', ', $columns));
    }

    private function withoutLiterals(string $sql): string
    {
        return (string) preg_replace("/'(?:[^'\\\\]|''|\\\\.)*'/s", "''", $sql);
    }

    /**
     * An expression to be followed by a cast or an operator.
     *
     * @param list<Token> $tokens
     */
    private function operand(array $tokens): string
    {
        $tokens = $this->trimTokens($tokens);
        $sql = $this->expressions->translateTokens($tokens);

        return self::isName($tokens) || (\count($tokens) === 1 && !str_starts_with($sql, '-')) || preg_match('/^\w+\([^()]*\)$/', $sql) ? $sql : '(' . $sql . ')';
    }

    /**
     * Whether the tokens are the name of a column.
     *
     * @param list<Token> $tokens
     */
    public static function isName(array $tokens): bool
    {
        foreach ($tokens as $i => $token) {
            $isPart = $i % 2 === 1
                ? $token->token === '.'
                : ($token->type === TokenType::None && $token->token !== '?')
                    || ($token->type === TokenType::Symbol && ($token->flags & Token::FLAG_SYMBOL_BACKTICK) !== 0)
                    || ($token->type === TokenType::Keyword && ($token->flags & Token::FLAG_KEYWORD_RESERVED) === 0);
            if (!$isPart) {
                return false;
            }
        }

        return \count($tokens) % 2 === 1;
    }

    /**
     * @param list<Token> $tokens
     */
    private static function isNumber(array $tokens): bool
    {
        return \count($tokens) === 1 && $tokens[0]->type === TokenType::Number;
    }

    private static function keyword(?Token $token): string
    {
        return $token === null || $token->type === TokenType::String ? '' : (string) preg_replace('/\s+/', ' ', strtoupper($token->token));
    }

    private function unsupported(string $sql, string $reason): UnsupportedFeatureException
    {
        return new UnsupportedFeatureException($sql, 'pgsql', [$reason]);
    }
}
