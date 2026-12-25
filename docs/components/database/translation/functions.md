# Functions

English | [日本語](../../../ja/components/database/translation/functions.md)

This page lists how MySQL functions are translated for SQLite and PostgreSQL. On Aurora DSQL, the translation is the same as for PostgreSQL, except for named locks.

"UDF" is a function implemented in PHP and registered with SQLite ([list](sqlite.md#registered-functions)).

## Dates and times

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `NOW()` | `datetime('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)` |
| `CURDATE()` | `date('now')` | `CURRENT_DATE` |
| `CURTIME()` | `time('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)` |
| `UNIX_TIMESTAMP([d])` | `strftime('%s','now')`. With an argument: `CAST(strftime('%s', d) AS INTEGER)` | `FLOOR(EXTRACT(EPOCH FROM NOW()))::bigint`. With an argument: `d::timestamptz` in place of `NOW()` |
| `UTC_TIMESTAMP` / `UTC_TIMESTAMP()` | `datetime('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')` |
| `UTC_DATE()` | `date('now')` | `(NOW() AT TIME ZONE 'UTC')::date` |
| `UTC_TIME()` | `time('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')::time(0)` |
| `FROM_UNIXTIME(t [, fmt])` | `datetime(CAST(t AS NUMERIC), 'unixepoch')`. With a format: the `DATE_FORMAT` UDF | `TO_TIMESTAMP(t)::timestamp`. With a format: `TO_CHAR` |
| `DATE_ADD(d, INTERVAL n unit)`, `d + INTERVAL n unit` | UDF `_WPPACK_DATE_ADD` (clamps to the end of the month; a value with only a date stays a date) | `d + n * INTERVAL '1 unit'` |
| `DATE_SUB(d, INTERVAL n unit)`, `ADDDATE` / `SUBDATE` | UDF `_WPPACK_DATE_ADD` | `d - n * INTERVAL '1 unit'` |
| `DATE_FORMAT(d, fmt)` | UDF (all MySQL formats) | `TO_CHAR(d, fmt)` |
| `DATEDIFF(d1, d2)` | UDF (difference in days, an integer) | `d1::date - d2::date` |
| `LOCALTIME()` / `LOCALTIMESTAMP()` | `datetime('now')` (same without parentheses) | Same as `NOW()`. `LOCALTIME` without parentheses is not translated, so PostgreSQL returns only the time |
| `STR_TO_DATE(s, fmt)` | UDF | `to_date(s, fmt)` / `to_timestamp(s, fmt)::timestamp` |
| `DAYNAME(d)` | `CASE CAST(strftime('%w', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMDay')` |
| `MONTHNAME(d)` | `CASE CAST(strftime('%m', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMMonth')` |
| `QUARTER(d)` | `(CAST(strftime('%m', d) AS INTEGER) - 1) / 3 + 1` | `EXTRACT(QUARTER FROM d)` |
| `LAST_DAY(d)` | `date(d, 'start of month', '+1 month', '-1 day')` | `(DATE_TRUNC('month', d) + INTERVAL '1 month - 1 day')::date` |
| `MAKEDATE(y, doy)` | `date(y \|\| '-01-01', (doy - 1) \|\| ' days')` | `MAKE_DATE(y, 1, 1) + doy - 1` |
| `PERIOD_ADD(p, n)` | Integer month arithmetic | Integer month arithmetic |
| `PERIOD_DIFF(p1, p2)` | Integer month arithmetic | Integer month arithmetic |
| `TIME_TO_SEC(t)` | Split with substrings | `EXTRACT(EPOCH FROM t::interval)::int` |
| `SEC_TO_TIME(n)` | `printf('%02d:%02d:%02d', ...)` | `to_char(n * interval '1 second', 'HH24:MI:SS')` |
| `TIMESTAMPDIFF(unit, a, b)` | UDF | A formula with `EXTRACT(EPOCH ...)` or `AGE()` |
| `TIMEDIFF(a, b)` | UDF | `TO_CHAR(ABS(EXTRACT(EPOCH FROM a - b)) * INTERVAL '1 second', 'HH24:MI:SS')`, with `-` before a negative difference |
| `CONVERT_TZ(d, from, to)` | UDF | `d::timestamp AT TIME ZONE from AT TIME ZONE to` |
| `MONTH(d)` | `CAST(strftime('%m', d) AS INTEGER)` | `EXTRACT(MONTH FROM d)` |
| `YEAR(d)` | `CAST(strftime('%Y', d) AS INTEGER)` | `EXTRACT(YEAR FROM d)` |
| `DAY(d)` | `CAST(strftime('%d', d) AS INTEGER)` | `EXTRACT(DAY FROM d)` |
| `HOUR(d)` | `CAST(strftime('%H', d) AS INTEGER)` | `EXTRACT(HOUR FROM d)` |
| `MINUTE(d)` | `CAST(strftime('%M', d) AS INTEGER)` | `EXTRACT(MINUTE FROM d)` |
| `SECOND(d)` | `CAST(strftime('%S', d) AS INTEGER)` | `FLOOR(EXTRACT(SECOND FROM d))` |
| `DAYOFWEEK(d)` | `CAST(strftime('%w', d) AS INTEGER) + 1` | `EXTRACT(DOW FROM d) + 1` |
| `DAYOFYEAR(d)` | `CAST(strftime('%j', d) AS INTEGER)` | `EXTRACT(DOY FROM d)` |
| `WEEKDAY(d)` | `(CAST(strftime('%w', d) AS INTEGER) + 6) % 7` | `EXTRACT(ISODOW FROM d) - 1` |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | UDF (all MySQL modes) | A formula for each mode (`EXTRACT(WEEK FROM d)` for mode 3). Modes 2, 6, and 7 of `WEEK` and modes 4 to 7 of `YEARWEEK` raise **UnsupportedFeatureException** |

## Strings

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `CONCAT(a, b, ...)` | `(a \|\| b \|\| ...)` (`NULL` if any part is `NULL`) | `a::text \|\| b::text` (`NULL` if any part is `NULL`) |
| `CONCAT_WS(sep, a, b)` | UDF (skips `NULL` values) | Unchanged |
| `LEFT(s, n)` | `SUBSTR(s, 1, n)` | `SUBSTRING(s::text FROM 1 FOR n)` |
| `RIGHT(s, n)` | `SUBSTR(s, -n)` | `RIGHT(s::text, n)` |
| `SUBSTRING(s, p, n)` | `SUBSTR(s, p, n)` | `SUBSTRING(s::text FROM p FOR n)` (a negative `p` counts from the end) |
| `CHAR_LENGTH(s)` | `LENGTH(s)` (number of characters) | `LENGTH(s)` |
| `MID(s, p, n)` | `SUBSTR(s, p, n)` | Same as `SUBSTRING` |
| `LOCATE(sub, str [, pos])` | UDF (case-insensitive) | `POSITION(sub IN str)` |
| `LCASE(s)` / `UCASE(s)` | `lower(s)` / `upper(s)` | Same |
| `SUBSTRING_INDEX(s, d, n)` | UDF (supports a negative `n`) | `ARRAY_TO_STRING((STRING_TO_ARRAY(s, d))[1:n], d)`. Supports a negative `n` |
| `FIND_IN_SET(x, csv)` | UDF (case-insensitive) | `COALESCE(array_position(string_to_array(csv, ','), x::text), 0)` |
| `SPACE(n)` | `replace(hex(zeroblob(n)), '00', ' ')` | `repeat(' ', n)` |
| `LPAD(s, n, pad)` | Emulated with zeroblob | Unchanged (native `lpad`) |
| `RPAD(s, n, pad)` | Emulated with zeroblob | Unchanged (native `rpad`) |
| `CONVERT(x USING charset)` | Inner expression only (no-op) | `(expr)::text` |
| `LENGTH(s)` | `length(CAST(s AS BLOB))` (number of bytes) | `OCTET_LENGTH(s)` (number of bytes, as in MySQL) |

## Comparisons and conditions

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `IFNULL(a, b)` | Unchanged | `COALESCE(a, b)` |
| `GREATEST(a, b)` | `MAX(a, b)` | `GREATEST(a, b)` (`NULL` if any value is `NULL`) |
| `LEAST(a, b)` | `MIN(a, b)` | `LEAST(a, b)` (`NULL` if any value is `NULL`) |
| `ISNULL(x)` | `(x IS NULL)` | Same |
| `IF(cond, t, f)` | `CASE WHEN cond THEN t ELSE f END` | Same |
| `FIELD(val, 'a', 'b')` | `CASE WHEN val='a' THEN 1 ... END` | Same |
| `REGEXP` | Unchanged (UDF) | `~*` (REGEXP BINARY → `~`) |
| `a <=> b` | `a IS b` | `a IS NOT DISTINCT FROM b` |
| `a / b` | `a * 1.0 / b` (integers also give a fraction) | `a * 1.0 / NULLIF(b, 0)` (integers also give a fraction; dividing by 0 gives `NULL`) |

## Numbers

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `RAND()` | `0.5 + random() / 18446744073709551616.0`. `RAND(n)` is a UDF | `random()` |
| `LOG(x)` / `LOG(b, x)` | UDF `LOG(x)` / `LOG(x) / LOG(b)` | `LN(x)` / `LOG(b::numeric, x::numeric)` |

## Aggregation

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `GROUP_CONCAT([DISTINCT] col ORDER BY ... SEPARATOR s)` | Aggregate UDF `_WPPACK_GROUP_CONCAT(col, s, distinct ORDER BY ...)` (SQLite 3.44 or later) | `STRING_AGG(col::text, s)` |

## Type conversion

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `CAST(x AS SIGNED)` | `CAST(x AS INTEGER)`. `DATETIME` / `DATE` / `TIME` use the UDF `_WPPACK_DATETIME`; `DECIMAL(n, d)` is a number rounded to `d` digits | Extracts the leading integer (0 if there is none) |
| `CONVERT(val, type)` | `CAST(val AS type)` | Same |
| `CAST(x AS CHAR)` | `CAST(x AS TEXT)` | Same |
| `CAST(x AS BINARY)` | `CAST(x AS BLOB)` | `CAST(x AS TEXT)` |

## JSON

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `JSON_EXTRACT(col, '$.a.b')` | Unchanged (SQLite json1). The results of functions that return JSON are written the way MySQL writes them (`, ` and `: `, order of the keys) | `(col::jsonb #> '{a,b}')` |

## Hashes and encodings

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `MD5(s)` | UDF | Native |
| `SHA2(s, n)` | UDF | `ENCODE(SHA256(...), 'hex')` and so on |
| `UNHEX(hex)` | UDF (`hex2bin`) | `decode(hex, 'hex')` |
| `TO_BASE64(s)` / `FROM_BASE64(s)` | UDF | `encode/decode(s, 'base64')` |
| `INET_ATON(ip)` / `INET_NTOA(n)` | UDF | Arithmetic on the `inet` type |

## Named locks

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `GET_LOCK` / `RELEASE_LOCK` | UDF (`_wppack_locks` table) | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| `IS_FREE_LOCK` | UDF (`_wppack_locks` table) | Tries to take the advisory lock and releases it at once |

## System

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `LAST_INSERT_ID([expr])` | UDF (remembers the value of `expr` if given) | The value set by `LAST_INSERT_ID(expr)`, otherwise `lastval()` |
| `VERSION()` | `'10.0.0-wppack'` | `version()` |
| `DATABASE()` | `'main'` | `CURRENT_DATABASE()` |
| `FOUND_ROWS()` | Intercepted by WPPackWpdb | Same |
| `UUID()` | — | `GEN_RANDOM_UUID()::text` |

## Full-text search and spatial functions

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `FULLTEXT MATCH AGAINST` | **UnsupportedFeatureException** | **UnsupportedFeatureException** |
| `ST_GeomFromText(s)` / `ST_AsText(p)` / `ST_X(p)` / `ST_Y(p)` (points) | UDF. A point is stored as the text `POINT(x y)` | The same. Not translated for a table with a `geometry` column of PostGIS |
| Other `ST_*` | **UnsupportedFeatureException** | Pass-through (requires PostGIS) |

### How named locks work

| | SQLite | PostgreSQL |
|---|--------|-----------|
| GET_LOCK | INSERT into the `_wppack_locks` table (PDO is used directly inside the UDF) | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| RELEASE_LOCK | DELETE from the `_wppack_locks` table | `pg_advisory_unlock(hashtext(name)::bigint)` |
| IS_FREE_LOCK | Checks whether the `_wppack_locks` table has a row | Tries to take the advisory lock and releases it at once |
| Reentrant | ✅ (returns 1 when it finds its own lock) | ✅ (native PostgreSQL behavior) |

- On SQLite, locks are kept in the table `_wppack_locks`.
- On PostgreSQL, advisory locks are used. Their scope is the session. `GET_LOCK()` ignores the timeout and tries only once.
- On Aurora DSQL, locks are kept in the table `_wppack_locks`, which is created with the first lock. `GET_LOCK()` tries only once. Locks are released when the connection is closed or PHP ends, and those of a process that was killed expire after 60 minutes.

## The meaning of `LOG()`

`LOG()` with one argument has different meanings in MySQL and PostgreSQL and is therefore translated.

| Function | MySQL | PostgreSQL |
|------|-------|-----------|
| `LOG(x)` | Natural logarithm (ln) | Common logarithm (log₁₀) |
| `LOG(b, x)` | Logarithm to base b | Logarithm to base b |

## Formats of `DATE_FORMAT()`

On PostgreSQL, the formats are translated to those of `TO_CHAR()`. On SQLite, the UDF interprets the MySQL formats directly.

| MySQL | Description | PostgreSQL (TO_CHAR) |
|-------|------|---------------------|
| `%Y` | 4-digit year | `YYYY` |
| `%y` | 2-digit year | `YY` |
| `%m` | Month 01-12 | `MM` |
| `%c` | Month 1-12 | `FMMM` |
| `%d` | Day 01-31 | `DD` |
| `%e` | Day 1-31 | `FMDD` |
| `%H` | Hour 00-23 | `HH24` |
| `%h` / `%I` | Hour 01-12 | `HH12` |
| `%k` | Hour 0-23 (no padding) | `FMHH24` |
| `%l` | Hour 1-12 (no padding) | `FMHH12` |
| `%i` | Minutes | `MI` |
| `%s` / `%S` | Seconds | `SS` |
| `%j` | Day of the year | `DDD` |
| `%W` | Weekday name | `FMDay` |
| `%w` | Weekday number 0-6 (0 = Sunday) | `EXTRACT(DOW FROM d)` |
| `%p` | AM/PM | `AM` |
| `%T` | HH:MM:SS | `HH24:MI:SS` |
| `%r` | 12h HH:MM:SS AM | `HH12:MI:SS AM` |
| `%a` | Abbreviated weekday name | `Dy` |
| `%b` | Abbreviated month name | `Mon` |
| `%M` | Month name | `FMMonth` |
| `%D` | Day with ordinal suffix | `FMDDth` |
| `%U` / `%u` | Week number (starting on Sunday / Monday) | Same formula as `WEEK(d, 0)` / `WEEK(d, 1)` |
| `%v` | ISO week number | `IW` |
| `%x` | ISO year (used with `%v`) | `IYYY` |
| `%V` / `%X` | Number of a week starting on Sunday / its year | **UnsupportedFeatureException** |
| `%f` | Microseconds | `US` |
