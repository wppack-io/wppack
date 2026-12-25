# Translation for SQLite

English | [日本語](../../../ja/components/database/translation/sqlite.md)

This page describes the translation and the limits specific to SQLite. For the lists of functions and statements, see [Functions](functions.md) and [Statements](statements.md).

## Matching the behavior of MySQL

Where the rules for types and comparisons differ from MySQL, statements are translated so that the results match.

| MySQL | SQLite |
|-------|--------|
| `meta_value > 9`, `meta_value IN (1, 2)`, `meta_value BETWEEN 1 AND 5` | The string column becomes `CAST(col AS NUMERIC)` and is compared as a number |
| `meta_value < NOW()`, `post_date >= DATE_SUB(...)` | The string column becomes `_WPPACK_DATETIME(col)` and is compared as a date and time |
| `post_date > 20231231`, `d BETWEEN 230101 AND 20231231235959` (date and datetime columns) | The number is converted to a date and time (`'2023-12-31 00:00:00'`) and compared with `_WPPACK_DATETIME(col)`. `0` is the zero date. For a number that is not a date, the column is turned into a number of the form `20231231235959` and compared |
| `x + INTERVAL n unit` | `DATE_ADD(x, INTERVAL n unit)`. String literals, quoted identifiers, and comments are not rewritten |
| `DELETE a, b FROM a JOIN b ...` | The target rows are collected in a temporary table, then deleted from each table with `DELETE`. The driver runs this as one statement within a savepoint and restores everything on failure. The temporary table is always dropped. The number of affected rows is the total over all tables, as in MySQL |
| `flag = 'abc'` (`flag` is a number) | The string is converted to a number and compared |
| `p.id` (the column is `ID`), `COUNT(*)`, `(a = b)` | Result columns are named as written, as in MySQL |
| `a / b`, `a DIV b`, `a MOD b` | `a * 1.0 / b`, integer division, `%` |
| `!a`, `a && b`, `a \|\| b`, `a <=> b` | `NOT a`, `AND`, `OR`, `IS` |
| System variables such as `@@sql_mode` | A literal value |
| `NOT NULL` columns without a default that an `INSERT` leaves out | Filled with the value for the type (`0`, `''`, the zero date) |
| `0` / `'0'` for an `AUTO_INCREMENT` column | `NULL` (creates a new ID) |
| A string with a NUL byte or a backslash (a serialized object, and so on) | `CAST(x'...' AS TEXT)` |
| `INSERT` / `REPLACE` | `RETURNING` returns the created ID (SQLite 3.35 or later) |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` and so on | Subqueries built from `sqlite_master` and `pragma_*` |

- **Result values** are returned as strings, as in MySQL. `NULL` stays `NULL`.
- **`LIKE`**: SQLite has no default escape character, so `ESCAPE` is added.
- **Failures inside a transaction**: as in MySQL, only the failed statement is undone and the transaction continues. If SQLite itself rolls back the whole transaction, for example because the disk is full, the exception says so and a later `COMMIT` fails.

## Limits

### Statements that throw an exception

These throw an `UnsupportedFeatureException`.

- Full-text search (`MATCH ... AGAINST`)
- Spatial functions of anything but a point (`POINT`)
- An `UPDATE` that changes several tables at once
- `WITH ROLLUP`, except with a single `GROUP BY` expression and without `HAVING`, `ORDER BY` and `LIMIT`

### Statements that cause an SQL error

These run without translation and fail.

- `JSON_UNQUOTE()`, `EXTRACT(unit FROM d)`, `UUID()`, `TO_DAYS()`, `REPEAT()`, `CONV()`, `ASCII()`, `SLEEP()`
- `LOCK IN SHARE MODE`, `XOR`
- `COLLATE` together with an alias in the columns of a `SELECT` (`SELECT a COLLATE utf8mb4_bin AS x`)

### Results that differ from MySQL

| Item | Result on SQLite |
|---|---|
| `=` and `ORDER BY` on strings | Case is ignored only for ASCII letters |
| The current time, such as `NOW()` | UTC |
| `RAND(n)` | A fraction between 0 and 1. The same `n` gives the same values, but not those of MySQL |
| `JSON_EXTRACT()` | Strings are returned without quotes |
| `CREATE TEMPORARY TABLE` | Creates an ordinary table, which stays after the connection closes (`CREATE TEMPORARY TABLE ... SELECT` creates a temporary one) |
| Generated columns | Creates an ordinary column, whose value is `NULL` |
| A number passed through `Connection`, compared with a string column | Compared as a string. `%d` of `$wpdb->prepare()` is compared as a number |

Columns that are converted for a comparison as a number do not use their index.

### Required SQLite versions

| Feature | Version |
|---|---|
| The ID of a row added with `INSERT`, `DROP COLUMN` | 3.35 or later |
| `GROUP_CONCAT(... ORDER BY ...)` | 3.44 or later |

## Registered functions

These functions are implemented in PHP and registered with SQLite. Functions that start with `_WPPACK_` are used internally by the translation.

| UDF | Arguments | Purpose |
|-----|------|------|
| `REGEXP(pattern, value)` | 2 | Regular expression match with `preg_match` |
| `CONCAT(a, b, ...)` | Variable | String concatenation (NULL → empty string; the translator uses `\|\|`, so this runs only when called directly) |
| `CONCAT_WS(sep, a, b, ...)` | Variable | Concatenation with a separator (skips `NULL` values; `NULL` if the separator is `NULL`) |
| `CHAR_LENGTH(value)` | 1 | Number of multibyte characters with `mb_strlen` (the translator uses `LENGTH()`, so this runs only when called directly) |
| `FIELD(search, val1, val2, ...)` | Variable | Position in a list of values (from 1; 0 = no match). The translator uses `CASE`, so this runs only when called directly |
| `MD5(value)` | 1 | `md5()` hash |
| `LOG(x)` / `LOG(b, x)` | Variable | Natural logarithm / logarithm to a given base |
| `UNHEX(hex)` | 1 | Hexadecimal string → binary (`hex2bin`) |
| `FROM_BASE64(str)` | 1 | Base64 decoding |
| `TO_BASE64(str)` | 1 | Base64 encoding |
| `INET_ATON(ip)` | 1 | IP address → integer |
| `INET_NTOA(num)` | 1 | Integer → IP address |
| `REGEXP_REPLACE` / `REGEXP_SUBSTR` / `REGEXP_INSTR` / `REGEXP_LIKE` | 2–6 | Replaces and searches with a regular expression, with the arguments of MySQL 8 |
| `REVERSE(s)` | 1 | Reverses a string |
| `CRC32(s)` | 1 | The same value as MySQL |
| `STR_TO_DATE(s, fmt)` | 2 | Reads a date and time in a format of MySQL |
| `ST_GeomFromText(s)` / `ST_PointFromText(s)` / `ST_AsText(p)` / `ST_X(p)` / `ST_Y(p)` | 1 | Make and read a point, which is stored as the text `POINT(x y)`. The names without `ST_` work as well |
| `GET_LOCK(name, timeout)` | 2 | Named lock in the `_wppack_locks` table (reentrant) |
| `RELEASE_LOCK(name)` | 1 | Releases a lock from the `_wppack_locks` table |
| `IS_FREE_LOCK(name)` | 1 | Checks in the `_wppack_locks` table whether a lock is free |
| `IS_USED_LOCK(name)` / `CONNECTION_ID()` | 1 / 0 | ID of the connection that holds the lock / ID of this connection |
| `LAST_INSERT_ID([expr])` | 0-1 | The last created ID. With `expr`, remembers and returns its value |
| `SHA1(s)` / `SHA(s)` / `SHA2(s, n)` | 1-2 | Hash |
| `CONVERT_TZ(d, from, to)` | 3 | Time zone conversion with offsets such as `+09:00` and IANA names |
| `TIMESTAMPDIFF(unit, a, b)` | 3 | Difference in the units of MySQL (months are rounded by day and time) |
| `DATEDIFF(a, b)` | 2 | Difference in days |
| `_WPPACK_TIMEDIFF(a, b)` | 2 | `TIMEDIFF()`. Difference between times, in the form `26:30:05` |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | 1-2 | MySQL week modes 0 to 7 |
| `DATE_FORMAT(d, fmt)` | 2 | MySQL formats |
| `SUBSTRING_INDEX(s, d, n)` | 3 | Supports a negative `n` |
| `FIND_IN_SET(x, csv)` / `LOCATE(sub, s [, pos])` | 2-3 | Case-insensitive |
| `STRCMP` / `FORMAT` / `ELT` / `TRUNCATE` | Variable | Same as MySQL |
| `LN` / `LOG2` / `LOG10` | 1 | Logarithms |
| `JSON_CONTAINS(doc, val [, path])` | 2-3 | Same containment check as MySQL |
| `_WPPACK_GROUP_CONCAT(v, sep, distinct)` | Aggregate | Target of `GROUP_CONCAT`. `ORDER BY` is passed with the in-aggregate `ORDER BY` of SQLite 3.44 or later |
| `JSON_OBJECTAGG(k, v)` | Aggregate | A JSON object written as MySQL writes it |
| `_WPPACK_JSON(json)` | 1 | Rewrites JSON the way MySQL writes it (order of the keys, `, ` and `: `) |
| `_WPPACK_DATETIME(v [, 'date'\|'time'])` | 1-2 | Target of `CAST(... AS DATETIME)` and of date and time comparisons. `NULL` for a value that is not a date and time |
| `_WPPACK_DATE_ADD(d, n, unit, sign, keepsDate)` | 5 | Target of `DATE_ADD` / `DATE_SUB` / `+ INTERVAL` |
| `_WPPACK_INSERT(s, pos, len, t)` | 4 | The string function `INSERT()` of MySQL |
| `_WPPACK_NUMBER(v, isInteger)` | 2 | Takes the number at the start of a string |
| `_WPPACK_TRIM(x, s, side)` | 3 | What `TRIM(LEADING / TRAILING / BOTH x FROM s)` becomes |
| `_WPPACK_RAND(n)` | 1 | What `RAND(n)` becomes |
| `_WPPACK_SET_VARIABLE(name, v)` / `_WPPACK_VARIABLE(name)` | 2 / 1 | Sets and reads a user variable (`@x`). The connection keeps the value |
| `_WPPACK_NEXT_ID(table, create)` | 2 | Makes the value of `AUTO_INCREMENT` on a column other than the primary key |
| `_WPPACK_CONSTRAINTS(create)` | 1 | Lists the constraints for `information_schema` |
