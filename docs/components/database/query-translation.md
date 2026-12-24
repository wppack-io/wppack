# Query Translation Architecture

English | [日本語](../../ja/components/database/query-translation.md)

WordPress generates MySQL SQL, so engines other than MySQL (SQLite, PostgreSQL) need query translation. This document compares the translation methods and records the design decisions of WPPack.

## Comparison of translation methods

There are three main approaches to translating MySQL SQL into the SQL of another engine.

### 1. UDFs (user-defined functions)

**Overview:** Keep the MySQL function names in the SQL, and register functions with the same names in the target engine, written in PHP.

```
MySQL:   SELECT NOW(), MONTH(created) FROM posts
SQLite:  SELECT NOW(), MONTH(created) FROM posts  ← SQL is unchanged
         ↑ NOW() and MONTH() are registered as UDFs written in PHP
```

```php
// Register NOW() in SQLite
$pdo->sqliteCreateFunction('NOW', fn() => gmdate('Y-m-d H:i:s'));
$pdo->sqliteCreateFunction('MONTH', fn($d) => (int) gmdate('n', strtotime($d)));
```

**Advantages:**
- No SQL rewriting. The implementation is simple
- PHP can emulate the behavior of MySQL exactly (zero dates and so on)
- No translation errors, because the SQL does not change

**Disadvantages:**
- Performance: each row crosses the PHP ↔ SQLite bridge. Noticeably slow with many rows
- SQLite only: `CREATE FUNCTION` in PostgreSQL needs PL/pgSQL, so PHP UDFs cannot be used
- No index use: the SQLite query optimizer does not understand UDFs, so indexes have no effect
- No structural translation: UDFs cannot handle syntax such as `DATE_ADD(d, INTERVAL 1 DAY)`

**Used by:** the WordPress SQLite Database Integration plugin (registers 46 UDFs)

### 2. Token stream rewriting

**Overview:** Split the SQL into tokens and rewrite them while scanning the list in order. The structure of the syntax is not analyzed.

```
MySQL:   SELECT NOW(), DATE_ADD(d, INTERVAL 1 DAY) FROM posts
         ↓ Lexer → [SELECT] [NOW] [(] [)] [,] [DATE_ADD] [(] [d] [,] [INTERVAL] [1] [DAY] [)] ...
         ↓ Token scan: NOW → datetime('now'), DATE_ADD(...) → datetime(d, '+1 day')
SQLite:  SELECT datetime('now'), datetime(d, '+1 day') FROM posts
```

```php
// QueryRewriter pattern (consume/skip/add)
while ($rw->hasMore()) {
    $token = $rw->peek();
    if ($token->keyword === 'NOW' && nextIsEmptyParens()) {
        $rw->skip(); $rw->skip(); $rw->skip(); // NOW ( )
        $rw->add("datetime('now')");
    } else {
        $rw->consume();
    }
}
```

**Advantages:**
- Fast: translates in a single pass, without the overhead of building an AST
- Flexible: handles any token pattern
- Keeps the original formatting: whitespace and comments stay in the output

**Disadvantages:**
- No structural understanding: you have to track yourself whether you are in the WHERE clause or the SELECT clause
- Context is hard to determine: telling the `LEFT` of `LEFT JOIN` from the `LEFT(s, n)` function needs lookahead
- Weak at DDL: the types of CREATE TABLE cannot be translated correctly without structural understanding
- Protecting string literals requires a token type check (without it, `'NOW()'` is translated)

**Used by:** the WordPress SQLite Database Integration plugin (main method for DML)

### 3. AST (abstract syntax tree)

**Overview:** Parse the SQL with a parser and build an AST (abstract syntax tree). Walk the nodes of the AST and apply the translations.

```
MySQL:   SELECT NOW(), LEFT(title, 3) FROM posts WHERE id > 5 LIMIT 10, 20

         ↓ Parser → AST
         SelectStatement:
           expr: [Expression(function="NOW"), Expression(function="LEFT")]
           from: [Expression(table="posts")]
           where: [Condition(expr="id > 5")]
           limit: Limit(offset=10, rowCount=20)

         ↓ AST routing: SelectStatement → translateSelect()
         ↓ Translation of each component:
            expr[0]: NOW() → datetime('now')               ← translated by QueryRewriter
            expr[1]: LEFT(title, 3) → SUBSTR(title, 1, 3)  ← structural translation
            limit: offset=10, rowCount=20 → LIMIT 20 OFFSET 10  ← directly from the AST

SQLite:  SELECT datetime('now'), SUBSTR(title, 1, 3) FROM posts WHERE id > 5 LIMIT 20 OFFSET 10
```

**Advantages:**
- Structural understanding: knows the statement type (SELECT/INSERT/CREATE), the structure of LIMIT, ON DUPLICATE KEY, and so on
- Strong at DDL: type names, options, and constraints can be handled one by one from `CreateDefinition[]`
- Works for several engines: there is a clear pattern for translating the same AST into different target SQL
- Safe: string literals are structurally distinct as `TokenType::String`

**Disadvantages:**
- Parser overhead: an AST is built for every query
- Limits at the expression level: `Expression.expr` of phpmyadmin/sql-parser is still a string. Function arguments are not broken down into the AST
- Complexity: needs a hybrid of AST and token operations

**Used by:** the WPPack Database component

## Design decisions in WPPack

### Hybrid approach: AST + QueryRewriter

WPPack uses a hybrid approach that combines the AST with token operations.

```mermaid
flowchart TB
    sql["SQL"] --> parser["Parser"]
    parser --> ast["AST (structure)"]
    parser --> tokens["TokensList (token list)"]
    ast --> routing["statement type routing"]
    routing --> handler["handler per statement"]
    tokens --> rewriter["QueryRewriter<br/>(consume / skip / add)"]
    handler <-->|"refers to the AST context"| rewriter
    handler --> target["target SQL"]
```

**Responsibilities by layer:**

| Layer | Role | Technique |
|---------|------|---------|
| Statement routing | Tells SELECT/INSERT/CREATE and so on apart | AST (`$stmt instanceof SelectStatement`) |
| Structural translation | LIMIT, INSERT IGNORE, ON DUPLICATE KEY | AST data (`$stmt->limit`, `$stmt->options`) |
| DDL construction | Types and constraints of CREATE TABLE | Direct walk of the AST `CreateDefinition[]` |
| Expression translation | Function renames, structural translation (LEFT, IF, and so on) | QueryRewriter token operations |
| Literal protection | Function names inside strings are not translated | `TokenType::String` is skipped automatically |
| Identifier translation | Backquotes → double quotes | Automatic in QueryRewriter (on consume) |

### Where UDFs are used

WPPack uses AST translation to replace functions with native SQLite functions wherever SQLite can express them. UDFs (44 of them) cover only what SQLite cannot express or where the result would differ from MySQL.

| Criterion | Implemented as a UDF | Translated with the AST |
|---------|-----------|-----------|
| SQLite has no equivalent | REGEXP (`preg_match`) | — |
| Matching the MySQL result needs a calculation | DATE_ADD (end-of-month clamping), DATE_FORMAT, WEEK | — |
| Maps 1:1 to a native SQLite function | — | NOW → `datetime('now')` |
| The syntax has to change structurally | — | IF → `CASE WHEN ... END` |
| Needed on PostgreSQL as well | — | All functions (UDFs are SQLite only) |

**Performance comparison (rough):**

```
UDF method:  SQL parsing (0) + UDF calls (rows × functions × PHP↔C bridge)
AST method:  SQL parsing (once) + token scan (once) + translated SQL (native speed)
```

For a query with `NOW()` in a SELECT that returns 10,000 rows:
- UDF: PHP is called for NOW() 10,000 times
- AST: translated once to `datetime('now')`, which SQLite runs natively

### Comparison with existing plugins

For a detailed feature comparison with the SQLite Database Integration plugin and PG4WP (PostgreSQL for WordPress), see [plugin-comparison.md](./plugin-comparison.md).

## Translation reference

### Functions

| MySQL | Category | SQLite | PostgreSQL |
|-------|---------|--------|------------|
| `NOW()` | Date/time | `datetime('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)` |
| `CURDATE()` | Date/time | `date('now')` | `CURRENT_DATE` |
| `CURTIME()` | Date/time | `time('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)` |
| `UNIX_TIMESTAMP([d])` | Date/time | `strftime('%s','now')`. With an argument: `CAST(strftime('%s', d) AS INTEGER)` | `FLOOR(EXTRACT(EPOCH FROM NOW()))::bigint`. With an argument: `d::timestamptz` in place of `NOW()` |
| `UTC_TIMESTAMP()` | Date/time | `datetime('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')` |
| `UTC_DATE()` | Date/time | `date('now')` | `(NOW() AT TIME ZONE 'UTC')::date` |
| `UTC_TIME()` | Date/time | `time('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')::time(0)` |
| `FROM_UNIXTIME(t [, fmt])` | Date/time | `datetime(CAST(t AS NUMERIC), 'unixepoch')`. With a format: the `DATE_FORMAT` UDF | `TO_TIMESTAMP(t)::timestamp`. With a format: `TO_CHAR` |
| `DATE_ADD(d, INTERVAL n unit)`, `d + INTERVAL n unit` | Date/time | UDF `_WPPACK_DATE_ADD` (clamps to the end of the month; a value with only a date stays a date) | `d + n * INTERVAL '1 unit'` |
| `DATE_SUB(d, INTERVAL n unit)`, `ADDDATE` / `SUBDATE` | Date/time | UDF `_WPPACK_DATE_ADD` | `d - n * INTERVAL '1 unit'` |
| `DATE_FORMAT(d, fmt)` | Date/time | UDF (all MySQL formats) | `TO_CHAR(d, fmt)` |
| `DATEDIFF(d1, d2)` | Date/time | UDF (difference in days, an integer) | `d1::date - d2::date` |
| `MONTH(d)` | Extraction | `CAST(strftime('%m', d) AS INTEGER)` | `EXTRACT(MONTH FROM d)` |
| `YEAR(d)` | Extraction | `CAST(strftime('%Y', d) AS INTEGER)` | `EXTRACT(YEAR FROM d)` |
| `DAY(d)` | Extraction | `CAST(strftime('%d', d) AS INTEGER)` | `EXTRACT(DAY FROM d)` |
| `HOUR(d)` | Extraction | `CAST(strftime('%H', d) AS INTEGER)` | `EXTRACT(HOUR FROM d)` |
| `MINUTE(d)` | Extraction | `CAST(strftime('%M', d) AS INTEGER)` | `EXTRACT(MINUTE FROM d)` |
| `SECOND(d)` | Extraction | `CAST(strftime('%S', d) AS INTEGER)` | `FLOOR(EXTRACT(SECOND FROM d))` |
| `DAYOFWEEK(d)` | Extraction | `CAST(strftime('%w', d) AS INTEGER) + 1` | `EXTRACT(DOW FROM d) + 1` |
| `DAYOFYEAR(d)` | Extraction | `CAST(strftime('%j', d) AS INTEGER)` | `EXTRACT(DOY FROM d)` |
| `WEEKDAY(d)` | Extraction | `(CAST(strftime('%w', d) AS INTEGER) + 6) % 7` | `EXTRACT(ISODOW FROM d) - 1` |
| `RAND()` | Math | `random()` (a 64-bit integer, not a fraction between 0 and 1; works for `ORDER BY RAND()`) | `random()` |
| `IFNULL(a, b)` | Comparison | Unchanged | `COALESCE(a, b)` |
| `IF(cond, t, f)` | Control | `CASE WHEN cond THEN t ELSE f END` | Same |
| `CAST(x AS SIGNED)` | Type | `CAST(x AS INTEGER)`. `DATETIME` / `DATE` / `TIME` use the UDF `_WPPACK_DATETIME`; `DECIMAL(n, d)` is a number rounded to `d` digits | Extracts the leading integer (0 if there is none) |
| `CONCAT(a, b, ...)` | String | `(a \|\| b \|\| ...)` (`NULL` if any part is `NULL`) | `a::text \|\| b::text` (`NULL` if any part is `NULL`) |
| `CONCAT_WS(sep, a, b)` | String | UDF (skips `NULL` values) | Unchanged |
| `LEFT(s, n)` | String | `SUBSTR(s, 1, n)` | `SUBSTRING(s::text FROM 1 FOR n)` |
| `RIGHT(s, n)` | String | `SUBSTR(s, -n)` | `RIGHT(s::text, n)` |
| `SUBSTRING(s, p, n)` | String | `SUBSTR(s, p, n)` | `SUBSTRING(s::text FROM p FOR n)` (a negative `p` counts from the end) |
| `CHAR_LENGTH(s)` | String | `LENGTH(s)` (number of characters) | `LENGTH(s)` |
| `MID(s, p, n)` | String | `SUBSTR(s, p, n)` | Same as `SUBSTRING` |
| `LOCATE(sub, str [, pos])` | String | UDF (case-insensitive) | `POSITION(sub IN str)` |
| `LCASE(s)` / `UCASE(s)` | String | `lower(s)` / `upper(s)` | Same |
| `GREATEST(a, b)` | Comparison | `MAX(a, b)` | `GREATEST(a, b)` (`NULL` if any value is `NULL`) |
| `LEAST(a, b)` | Comparison | `MIN(a, b)` | `LEAST(a, b)` (`NULL` if any value is `NULL`) |
| `GROUP_CONCAT([DISTINCT] col ORDER BY ... SEPARATOR s)` | Aggregate | Aggregate UDF `_WPPACK_GROUP_CONCAT(col, s, distinct ORDER BY ...)` (SQLite 3.44 or later) | `STRING_AGG(col::text, s)` |
| `LAST_INSERT_ID([expr])` | System | UDF (remembers the value of `expr` if given) | The value set by `LAST_INSERT_ID(expr)`, otherwise `lastval()` |
| `VERSION()` | System | `'10.0.0-wppack'` | `version()` |
| `DATABASE()` | System | `'main'` | `CURRENT_DATABASE()` |
| `FOUND_ROWS()` | System | Intercepted by WPPackWpdb | Same |
| `FIELD(val, 'a', 'b')` | Control | `CASE WHEN val='a' THEN 1 ... END` | Same |
| `CONVERT(val, type)` | Type | `CAST(val AS type)` | Same |
| `CAST(x AS CHAR)` | Type | `CAST(x AS TEXT)` | Same |
| `CAST(x AS BINARY)` | Type | `CAST(x AS BLOB)` | `CAST(x AS TEXT)` |
| `ISNULL(x)` | Comparison | `(x IS NULL)` | Same |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | Extraction | UDF (all MySQL modes) | A formula for each mode (`EXTRACT(WEEK FROM d)` for mode 3). Modes 2, 6, and 7 of `WEEK` and modes 4 to 7 of `YEARWEEK` raise **UnsupportedFeatureException** |
| `LOG(x)` / `LOG(b, x)` | Math | UDF `LOG(x)` / `LOG(x) / LOG(b)` | `LN(x)` / `LOG(b::numeric, x::numeric)` |
| `MD5(s)` | Crypto | UDF | Native |
| `UNHEX(hex)` | Conversion | UDF (`hex2bin`) | `decode(hex, 'hex')` |
| `TO_BASE64(s)` / `FROM_BASE64(s)` | Conversion | UDF | `encode/decode(s, 'base64')` |
| `INET_ATON(ip)` / `INET_NTOA(n)` | Network | UDF | Arithmetic on the `inet` type |
| `GET_LOCK` / `RELEASE_LOCK` | Lock | UDF (`_wppack_locks` table) | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| `IS_FREE_LOCK` | Lock | UDF (`_wppack_locks` table) | Tries to take the advisory lock and releases it at once |
| `LOCALTIME()` / `LOCALTIMESTAMP()` | Date/time | `datetime('now')` (same without parentheses) | Same as `NOW()`. `LOCALTIME` without parentheses is not translated, so PostgreSQL returns only the time |
| `REGEXP` | Operator | Unchanged (UDF) | `~*` (REGEXP BINARY → `~`) |
| `STR_TO_DATE(s, fmt)` | Date/time | `date(s)` / `datetime(s)` (the format is not used; anything not in ISO form such as `2024-01-31` gives `NULL`) | `to_date(s, fmt)` / `to_timestamp(s, fmt)::timestamp` |
| `DAYNAME(d)` | Date/time | `CASE CAST(strftime('%w', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMDay')` |
| `MONTHNAME(d)` | Date/time | `CASE CAST(strftime('%m', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMMonth')` |
| `QUARTER(d)` | Date/time | `(CAST(strftime('%m', d) AS INTEGER) - 1) / 3 + 1` | `EXTRACT(QUARTER FROM d)` |
| `LAST_DAY(d)` | Date/time | `date(d, 'start of month', '+1 month', '-1 day')` | `(DATE_TRUNC('month', d) + INTERVAL '1 month - 1 day')::date` |
| `MAKEDATE(y, doy)` | Date/time | `date(y \|\| '-01-01', (doy - 1) \|\| ' days')` | `MAKE_DATE(y, 1, 1) + doy - 1` |
| `PERIOD_ADD(p, n)` | Date/time | Integer month arithmetic | Integer month arithmetic |
| `PERIOD_DIFF(p1, p2)` | Date/time | Integer month arithmetic | Integer month arithmetic |
| `TIME_TO_SEC(t)` | Date/time | Split with substrings | `EXTRACT(EPOCH FROM t::interval)::int` |
| `SEC_TO_TIME(n)` | Date/time | `printf('%02d:%02d:%02d', ...)` | `to_char(n * interval '1 second', 'HH24:MI:SS')` |
| `SUBSTRING_INDEX(s, d, n)` | String | UDF (supports a negative `n`) | `ARRAY_TO_STRING((STRING_TO_ARRAY(s, d))[1:n], d)`. Supports a negative `n` |
| `FIND_IN_SET(x, csv)` | String | UDF (case-insensitive) | `COALESCE(array_position(string_to_array(csv, ','), x::text), 0)` |
| `SPACE(n)` | String | `replace(hex(zeroblob(n)), '00', ' ')` | `repeat(' ', n)` |
| `LPAD(s, n, pad)` | String | Emulated with zeroblob | Unchanged (native `lpad`) |
| `RPAD(s, n, pad)` | String | Emulated with zeroblob | Unchanged (native `rpad`) |
| `CONVERT(x USING charset)` | String | Inner expression only (no-op) | `(expr)::text` |
| `JSON_EXTRACT(col, '$.a.b')` | JSON | Unchanged (SQLite json1). The results of functions that return JSON are written the way MySQL writes them (`, ` and `: `, order of the keys) | `(col::jsonb #> '{a,b}')` |
| `LENGTH(s)` | String | `length(CAST(s AS BLOB))` (number of bytes) | `OCTET_LENGTH(s)` (number of bytes, as in MySQL) |
| `a <=> b` | Operator | `a IS b` | `a IS NOT DISTINCT FROM b` |
| `a / b` | Operator | `a * 1.0 / b` (integers also give a fraction) | `a * 1.0 / NULLIF(b, 0)` (integers also give a fraction; dividing by 0 gives `NULL`) |
| `FULLTEXT MATCH AGAINST` | Full text | **UnsupportedFeatureException** | **UnsupportedFeatureException** |
| `TIMESTAMPDIFF(unit, a, b)` | Date/time | UDF | A formula with `EXTRACT(EPOCH ...)` or `AGE()` |
| `CONVERT_TZ(d, from, to)` | Date/time | UDF | `d::timestamp AT TIME ZONE from AT TIME ZONE to` |
| `SHA2(s, n)` | Crypto | UDF | `ENCODE(SHA256(...), 'hex')` and so on |
| `UUID()` | System | — | `GEN_RANDOM_UUID()::text` |
| `ST_*` / `GeomFromText` and so on | Spatial | **UnsupportedFeatureException** | Pass-through (requires PostGIS) |

### Statements

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `INSERT IGNORE INTO` | `INSERT OR IGNORE INTO` | `INSERT ... ON CONFLICT DO NOTHING` |
| `REPLACE INTO` | `INSERT OR REPLACE INTO` (with `RETURNING`) | `INSERT ... ON CONFLICT (unique key) DO UPDATE SET`. Columns that are not given go back to `DEFAULT` |
| `VALUES(col)` (in ON DUPLICATE KEY UPDATE) | `excluded.col` | Same |
| `LIMIT offset, count` | `LIMIT count OFFSET offset` | `OFFSET offset LIMIT count` |
| `FOR UPDATE` | Removed | Unchanged |
| `INSERT t`, `REPLACE t` (without `INTO`) | `INTO` is added | Same |
| `START TRANSACTION` | `BEGIN` | `BEGIN` |
| `SAVEPOINT` / `RELEASE SAVEPOINT` / `ROLLBACK TO` | Unchanged | The name is lowercased and quoted (MySQL ignores its case) |
| `TRUNCATE TABLE t` | `DELETE FROM t` + reset of sqlite_sequence | `TRUNCATE ... RESTART IDENTITY` |
| `SQL_CALC_FOUND_ROWS` | Removed (WPPackWpdb stores the count) | Same |
| `UPDATE/DELETE ... [ORDER BY ...] LIMIT N` | `rowid IN (SELECT rowid ... ORDER BY ... LIMIT N)`. `ORDER BY` without `LIMIT` is removed | `primary key IN (SELECT primary key ... ORDER BY ... LIMIT N)` (`ctid` if the primary key is not known). `ORDER BY` without `LIMIT` is removed |
| `LOW_PRIORITY` / `DELAYED` | Removed | Removed |
| `ALTER TABLE ADD INDEX` | `CREATE INDEX` | `CREATE INDEX` |
| `ALTER TABLE DROP INDEX` | `DROP INDEX IF EXISTS` | `DROP CONSTRAINT IF EXISTS` and `DROP INDEX IF EXISTS` |
| `AS 'alias'` (PgSQL) | Unchanged | `AS "alias"` |
| `COUNT(*) ... ORDER BY` (PgSQL) | Unchanged | ORDER BY is removed if there is neither `GROUP BY` nor `LIMIT` |
| `INSERT ... SET col=val` | `INSERT ... VALUES(...)` | Same |
| `GROUP BY x WITH ROLLUP` | With a single expression, the total row is added with `UNION ALL` | `GROUP BY ROLLUP (x)` |
| `RENAME TABLE a TO b` | `ALTER TABLE a RENAME TO b`. The type cache and the index names move along | `ALTER TABLE ... RENAME TO` |
| `(SELECT ...) UNION (SELECT ...)` | The parentheses are removed | Unchanged |
| `SET c = (@n := @n + 1)` with `ORDER BY` | `ROW_NUMBER() OVER (ORDER BY ...)` | Same |
| `DELETE JOIN` | `rowid IN (SELECT ... original JOIN ...)`. Several aliases of one table use `WITH`; a delete from different tables collects the rowids in a temporary table and then deletes table by table | `primary key IN (SELECT ... original JOIN ...)`. A delete from several tables uses CTEs |
| `UPDATE JOIN` / `UPDATE a, b` | `UPDATE ... FROM (SELECT rowid, values ... original JOIN ...)`. Only one table can be updated | `UPDATE ... FROM (SELECT ... original JOIN ...)`. Only one table can be updated |
| `CONVERT(val, type)` | `CAST(val AS type)` | Same |
| `COLLATE clause` | `_bin` / `_cs` become `COLLATE BINARY`, `_ci` becomes `COLLATE NOCASE`, others are removed | Removed |
| `@@SESSION.sql_mode` and so on | A default value for each variable name | Same |
| `IN ()` (empty) | `IN (NULL)` | Same |
| `LIKE` | `LIKE ... ESCAPE` | `::text ILIKE` |
| `LIKE BINARY` | `GLOB` | `::text LIKE` |
| `LOG(x)` | UDF (`LOG(x)`) | `LN(x)` (LOG in MySQL is the natural logarithm) |
| `LOG(b, x)` | `LOG(x) / LOG(b)` | `LOG(b, x)` |
| `ON DUPLICATE KEY UPDATE` | `ON CONFLICT DO UPDATE SET`. `INSERT ... SELECT` gets `WHERE true`. The row alias (`AS new`) becomes `excluded` | `ON CONFLICT (unique key) DO UPDATE SET` |
| `SELECT DISTINCT a ... ORDER BY b` | — | `SELECT a ... GROUP BY 1 ORDER BY MIN(b)` (`MAX(b)` for `DESC`) |
| Columns that are not in `GROUP BY` | Unchanged | `(ARRAY_AGG(col))[1]`. `MIN` / `MAX` in `ORDER BY` |
| `HAVING` without `GROUP BY` | `GROUP BY 1` is added | `WHERE` outside a subquery |
| Aliases in expressions of `HAVING` and `ORDER BY` | Unchanged. A name in `GROUP BY` means the alias, even if a column has the same name | Replaced by the original expression |
| `col + 0`, `CAST(col AS SIGNED)` | Unchanged | Extracts the number at the start of the string (0 if it is not a number) |
| `'0000-00-00 00:00:00'` | Unchanged (TEXT) | `'0001-01-01 00:00:00'` |
| `'datetime' ISO 8601` | `'datetime'` normalized | Unchanged |

### DDL

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `BIGINT(N) UNSIGNED` | `INTEGER` | `BIGINT` |
| `INT(N)` / `INT UNSIGNED` | `INTEGER` | `INTEGER` / `BIGINT` |
| `TINYINT(N)` / `BOOLEAN` | `INTEGER` | `SMALLINT` (`TRUE` / `FALSE` are 1 / 0) |
| `YEAR` | `TEXT` | `SMALLINT` |
| `VARCHAR(N)` | `TEXT COLLATE NOCASE` (`TEXT` with a `_bin` collation) | `VARCHAR(N)` |
| `TEXT` / `LONGTEXT` | `TEXT COLLATE NOCASE` (`TEXT` with a `_bin` collation) | `TEXT` |
| `DATETIME(n)` / `TIMESTAMP(n)` | `TEXT` | `TIMESTAMP(n)` (0 if omitted) |
| `LONGBLOB` | `BLOB` | `BYTEA` |
| `JSON` | `TEXT` | `JSONB` |
| `ENUM(...)` | `TEXT COLLATE NOCASE` | `TEXT` |
| `FLOAT` / `DOUBLE` | `REAL` | `REAL` / `DOUBLE PRECISION` |
| `DECIMAL(N,M)` | `REAL` | `DECIMAL(N,M)` |
| `AUTO_INCREMENT` | `AUTOINCREMENT`. The table option `AUTO_INCREMENT=n` is written to `sqlite_sequence` | `GENERATED BY DEFAULT AS IDENTITY` |
| `UNIQUE KEY` | Split off into `CREATE UNIQUE INDEX IF NOT EXISTS` | `UNIQUE` constraint |
| `FOREIGN KEY` | No constraint is created, only an index on the columns | Kept as a constraint, with an index on the columns |
| `CHECK` | Not created | Kept as a constraint |
| `FULLTEXT KEY` | An ordinary index | Not created |
| `CREATE TEMPORARY TABLE` / `DROP TEMPORARY TABLE` | An ordinary table (it remains after the connection closes) / `DROP TABLE` | Temporary table / `DROP TABLE pg_temp."t"` |
| `CREATE TABLE ... AS SELECT` | Unchanged | `CREATE TABLE ... AS` |
| `CREATE TABLE ... LIKE` | Not translated (causes an SQL error) | `(LIKE ... INCLUDING ALL)` |
| `ON UPDATE CURRENT_TIMESTAMP` | Creates an SQLite trigger | Creates a PgSQL trigger function and a trigger |
| `ENGINE=...` / `CHARSET=...` / `COLLATE=...` | Removed | Removed |
| `PRIMARY KEY (col)` + `AUTOINCREMENT` | Merged into the column definition | N/A |
| `ALTER TABLE ADD COLUMN` | A `NOT NULL` column without a default gets the value for its type (`0`, `''`) as the default | Unchanged. For a `NOT NULL` column without a default, existing rows are filled with the value for its type and the default is then dropped |
| `ALTER TABLE ALTER COLUMN ... SET / DROP DEFAULT` | Ignored | Unchanged |
| `ALTER TABLE DROP COLUMN` | Pass-through (SQLite 3.35.0+) | Pass-through |
| `ALTER TABLE MODIFY COLUMN` | Rewrites only the type cache (dynamic typing) | Whatever differs among type, `NOT NULL`, default value, and identity |
| `ALTER TABLE CHANGE COLUMN` (rename) | `RENAME COLUMN` (3.25.0+) | Whatever differs among type, `NOT NULL`, default value, and identity, plus `RENAME COLUMN` |
| `ALTER TABLE CHANGE COLUMN` (same name) | Rewrites only the type cache | Whatever differs among type, `NOT NULL`, default value, and identity |
| `KEY name (col)` (inline) | Split off into `CREATE INDEX IF NOT EXISTS` | Split off into `CREATE INDEX IF NOT EXISTS` |
| `ALTER TABLE ADD [UNIQUE] INDEX` | `CREATE [UNIQUE] INDEX` | `CREATE [UNIQUE] INDEX` |
| Several operations in one `ALTER TABLE` | Split into one statement per operation. Operations that SQLite lacks raise `UnsupportedFeatureException` | Same |
| `IF NOT EXISTS` | Kept | Kept |
| `DEFAULT '0000-00-00 ...'` (DDL) | Unchanged (TEXT) | Becomes `'0001-01-01 00:00:00'` |
| Identifier case | Unchanged | Unchanged (quoted to preserve it) |
| MySQL data type cache | `_mysql_data_types_cache` table | N/A |

### Important engine-specific behavior

#### Splitting KEY/INDEX into CREATE INDEX

In MySQL, `CREATE TABLE` can define indexes with an inline `KEY`. SQLite and PostgreSQL do not support this syntax.

```sql
-- MySQL (original WordPress DDL)
CREATE TABLE wp_posts (
  ID bigint(20) unsigned NOT NULL auto_increment,
  post_title text NOT NULL,
  post_status varchar(20) NOT NULL,
  post_type varchar(20) NOT NULL,
  PRIMARY KEY (ID),
  KEY post_status (post_status),          -- ← MySQL-only syntax
  KEY type_status (post_type, post_status)
);

-- PostgreSQL (translated). On SQLite the name is "wp_posts__post_status"
CREATE TABLE "wp_posts" (..., PRIMARY KEY ("ID"));
CREATE INDEX IF NOT EXISTS "wp_posts_post_status" ON "wp_posts" ("post_status");
CREATE INDEX IF NOT EXISTS "wp_posts_type_status" ON "wp_posts" ("post_type", "post_status");
```

`PRIMARY KEY` stays inline, and an ordinary `KEY`/`INDEX` is split off into a `CREATE INDEX` statement. `UNIQUE KEY` becomes an inline constraint on PostgreSQL and a `CREATE UNIQUE INDEX` statement on SQLite.

Index names must be unique per table in MySQL but per schema in PostgreSQL (in WordPress, four tables have a `meta_key`). Indexes are therefore created as `<table name>_<key name>` on PostgreSQL and `<table name>__<key name>` on SQLite, and `SHOW INDEX` returns them without the prefix. Renaming a table also renames its indexes. SQLite records which MySQL key name belongs to which index name in `_mysql_data_types_cache`, and uses it for `ALTER TABLE ... DROP INDEX` and `SHOW INDEX`.

SQLite ignores the MySQL prefix length `(col(191))`. On PostgreSQL, a `TEXT` column gets an index on `left(col, 191)`, and a `VARCHAR` column gets an index on the whole column.

#### Identifier case normalization in PostgreSQL

PostgreSQL **normalizes** unquoted identifiers **to lowercase**. It **preserves** the case of double-quoted identifiers.

```sql
-- Unquoted: PostgreSQL normalizes it to id
SELECT * FROM wp_posts WHERE ID = 1;  → treated as id internally

-- Double-quoted: preserved as is
SELECT * FROM wp_posts WHERE "ID" = 1;  → looks for uppercase ID
```

WordPress uses `ID` (uppercase) without quotes. If the DDL creates the column as `"ID"`, it does not match the `ID` (→ `id`) in queries.

**Solution:** DDL preserves identifiers as they are, and queries put double quotes around unquoted identifiers that contain uppercase letters.

```sql
CREATE TABLE "wp_posts" ("ID" BIGINT GENERATED BY DEFAULT AS IDENTITY, ...);
SELECT * FROM wp_posts WHERE "ID" = 1;
```

#### Strings and escaping

The SQL that plugins build is written as MySQL, whatever the engine. `esc_sql()` (`$wpdb->_real_escape()`) turns `\` into `\\` and `'` into `\'`. The translator reads literals by the rules of MySQL and rewrites them for the engine without changing the value.

```sql
-- MySQL (the values are c:\dir\ and it's)
SELECT 'c:\\dir\\', 'it\'s'

-- PostgreSQL (translated)
SELECT E'c:\\dir\\', 'it''s'

-- SQLite (translated). A value that contains \ is written in hexadecimal
SELECT CAST(x'633a5c6469725c' AS TEXT), 'it''s'
```

Do not escape values by the rules of the engine (`pg_escape_string()` and so on). A value that ends in `\` would keep it as is. By the rules of MySQL the string does not end there, so the next value would be read as SQL.

`$wpdb->prepare()` returns the same SQL string as `wpdb` in WordPress. Before translation, `$wpdb->query()` reads the SQL by the same rules, replaces the strings that stand for values (operands of comparisons, `IN` lists, assignments, `VALUES`) with `?`, and binds them to a prepared statement of the driver (`LiteralBinder`). The following stay in the SQL.

- Numbers (including the values of `%d` and `%f`), empty strings, and strings that are function arguments
- Strings in the select list of a `SELECT` and in `GROUP BY`, `HAVING`, and `ORDER BY`
- Every value of a statement that contains `?` or a variable (`@a`, `@@sql_mode`)

`$wpdb->insert()`, `update()`, `replace()`, and `delete()` bind their values directly.

Comments that contain a quote or `?`, and the `#` and `/*! ... */` comments that only MySQL has, become blanks during translation.

#### Escaping in LIKE

`LIKE` in MySQL and PostgreSQL uses `\` as the escape character, so PostgreSQL gets no `ESCAPE`. SQLite has no escape character, so `ESCAPE` is added. If the statement already has an `ESCAPE` clause, no second one is added.

On PostgreSQL, the case-insensitive `ILIKE` is used to match the default collation of MySQL. The left side is cast to `::text` so that it also works with date and number columns (`post_date LIKE '2024-0%'`).

#### Conditions and numbers

In MySQL a condition is a number, and a number is a condition. On PostgreSQL they are translated as follows.

| MySQL | PostgreSQL |
|-------|------------|
| `WHERE n`, `NOT n`, `IF(n, ...)` | `n::text ~ '...'` (a regular expression checks whether it starts with a nonzero number) |
| `SUM(status = 'publish')` | `SUM((status = 'publish')::int)` |
| `meta_value > 9`, `SUM(meta_value)` | Calculated with the number at the start of the string (0 if there is none) |
| `posts.ID = meta.meta_value`, `ID IN (SELECT meta_value ...)` | `meta_value` is read as the type of the other column (integer, decimal, date and time) |
| `COALESCE(MAX(meta_value), 0)`, `IF(a = '', '', b - 1)` | When a choice mixes strings and numbers, both become strings |
| `DATE_FORMAT(d, '%H.%i') >= 9.3` | `TO_CHAR(d, 'HH24.MI')::numeric >= 9.3` (times in `WP_Date_Query`) |

#### Translations for the SQL of plugins

The SQL of 470 widely used plugins was examined, and support was added for what works on MySQL but failed on PostgreSQL. SQL of the same form is kept in `src/Component/Database/tests/Fixtures/plugin-queries.php` and compared with the results of MySQL 8.4.

| MySQL | PostgreSQL | Examples of plugins that use it |
|-------|------------|------------------------|
| `p.id` (the column is `ID`) | `p."ID"`. The result column is named as written | bbPress, Ninja Forms, WooCommerce |
| `meta_key = "_key"` | `meta_key = '_key'` | Elementor, Yoast SEO, WPForms |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` / `KEY_COLUMN_USAGE` / `TABLE_CONSTRAINTS` / `REFERENTIAL_CONSTRAINTS` / `VIEWS` / `ENGINES` / `USER_PRIVILEGES` | Subqueries with the same columns as MySQL. `TABLE_SCHEMA` is the database name | All in One SEO, Wordfence, LiteSpeed Cache |
| `(SELECT @n := 0)` and `@n := @n + 1` | `ROW_NUMBER() OVER (...)`. May come after other columns or inside a subquery. Rows are numbered in the order of `ORDER BY` | Sitemaps of Yoast SEO, All in One SEO, Rank Math, and SEOPress |
| `(SELECT @pv := 5)` and `FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id))` | Collects the descendants with `WITH RECURSIVE` | wpDiscuz |
| `WITH RECURSIVE` | Unchanged | |
| `a INNER JOIN b WHERE ...` | `a INNER JOIN b ON 1=1 WHERE ...` | WooCommerce |
| `SELECT COUNT(a) ... FOR UPDATE` | Count over a subquery that locks the rows | WooCommerce coupons |
| `GET_LOCK(SHA1(name), n)` | `PG_TRY_ADVISORY_LOCK(HASHTEXT(name))` | The Events Calendar |
| `SHOW TRIGGERS`, `SHOW FUNCTION STATUS`, and so on | Empty result | UpdraftPlus |
| `SELECT COUNT(*)` (no alias) | `COUNT(*) AS "COUNT(*)"`, readable as `$row['COUNT(*)']`. Not added to expressions longer than 63 bytes or containing a placeholder | LearnPress, GiveWP |
| `NOT NULL` columns without a default that an `INSERT` leaves out | Filled with the value for the type (`0`, `''`, the zero date), as in the non-strict mode of MySQL | Smash Balloon |
| `commentmeta m JOIN comments c USING(comment_id)` | `ON m."comment_id" = c."comment_ID"` | Akismet |
| `users AS user`, `codes AS do` | `users AS "user"`, `codes AS "do"` | Tutor LMS, Paid Memberships Pro |
| `SELECT a.*, COUNT(*) ... GROUP BY b` | The values of one row of the group | Tutor LMS, WPvivid |
| `CONVERT_TZ(d, '+00:00', @@global.time_zone)` | `d AT TIME ZONE ... AT TIME ZONE ...` | Paid Memberships Pro |
| `SUM(total)` (`total` is a string) | Reads the leading numbers and sums them | Paid Memberships Pro |
| `COUNT(DISTINCT a, b)` | `COUNT(DISTINCT (a, b))`. Rows that contain NULL are not counted | Smash Balloon |
| `option_value < UNIX_TIMESTAMP()`, `SUBSTRING_INDEX(...) + 0` | Compares and calculates with the leading number | WP-Optimize, ProfilePress |
| `JSON_SET(...)`, `COALESCE(JSON_EXTRACT(...), 0)` | `JSONB_SET(...)`, read as a number | Forminator |
| `JSON_EXTRACT(args, '$.n') = 1`, `... = 'red'` | `= TO_JSONB(1)`, `= TO_JSONB('red'::text)` | Action Scheduler |
| `INSERT(s, pos, len, t)`, `SET a = (@i := @i + 1) ORDER BY b` | `OVERLAY(...)`, `ROW_NUMBER()` | Photo Gallery |
| `IS_USED_LOCK(name)` | Reads `pg_locks` | MainWP, Duplicator |
| `HAVING total > 0` in a subquery (`total` is an alias), columns that are not in `GROUP BY` | Rewritten in the same way as in the outer `SELECT` | WP ERP, Facebook for WooCommerce, Download Monitor |
| A correlated subquery of grouped rows that reads an outer column not in the group | Wrapped in `(ARRAY_AGG(...))[1]` | Dokan, WP ERP |
| `GROUP BY form_id` (both a table column and an alias) | Groups by the table column, as MySQL and PostgreSQL read it | Formidable Forms |
| `meta_value + 0.00`, `a.meta_value - b.meta_value`, `COALESCE(NULLIF(meta_value, ''), 0) + 0` | Calculates with the leading number | WP-PostRatings, LifterLMS, WP Travel Engine |
| `meta_value < NOW()`, `meta_value >= UNIX_TIMESTAMP(NOW() - INTERVAL 1 DAY)` | Compared as strings in date and time format (a value that is not a date is the zero date), or by the leading number | Event Tickets, Defender |
| `JSON_VALID()`, `JSON_CONTAINS()`, `JSON_OBJECTAGG()` | `PG_INPUT_IS_VALID(..., 'jsonb')`, `@>`, `JSONB_OBJECT_AGG()` | Advanced Database Cleaner, FiboSearch, CartFlows |
| `MAX(p.ID IS NOT NULL)`, `CASE ... ELSE (LENGTH(a) > 0) END` | The condition becomes the number 0 / 1, or a string when it stands beside string results | WP Recipe Maker, FooGallery |
| `GROUP BY type WITH ROLLUP` | `GROUP BY ROLLUP (type)`. Without `ORDER BY`, the total row is placed where MySQL places it | Defender |
| `order.order_id`, `SELECT start, end`, `DISTINCT` with `ORDER BY year` | Quoted. A `DISTINCT` query can be sorted by an alias | Dokan, WP ERP, Statify |
| `posts.id` with `FROM a AS m, b AS posts` | Aliases of comma-separated tables are resolved too | Product Feed PRO |
| `id` in a plugin's own table (the column is `ID`) | `"ID"` | Download Monitor |
| Values of `CHAR(n)` columns | Trailing spaces are removed on reading (as in MySQL) | LifterLMS |
| `flag = ''` (`flag` is a number) | `flag = 0` | wpDataTables |
| `COALESCE(NULLIF(uid, 0), ip)` (a number column and a string column) | Both become strings | Download Manager |
| `SUBSTRING_INDEX(...) IN (SELECT ID ...)` | Compares by the leading number | WP Travel Engine |
| `COALESCE((SELECT m.meta_value ...), u.user_registered)` | Both become strings | LifterLMS |
| `order_id = orders.ID` on a subquery that selects `meta_value AS order_id`, `expiry_date <= 1` | A column of unknown type is read by its leading number | LifterLMS, Cart Abandonment Recovery |
| `COUNT(*) + 1`, `(a = b)`, `1.5`, `NULL` (no alias) | The column is named as written | Breeze, myCRED |
| `SHOW GLOBAL STATUS`, `@@hostname`, `@@port`, `information_schema.COLLATION_CHARACTER_SET_APPLICABILITY` | Answers 1 for the running threads; the address and port of the server; the collations of `utf8mb4` | Contextual Related Posts, WP Staging, WP Activity Log, Real Cookie Banner |
| `SELECT LAST_INSERT_ID()` after `UPDATE t SET n = LAST_INSERT_ID(n + 1)` | The value is kept in the session setting `wppack.last_insert_id`. If a later `INSERT` creates an ID, that one is returned | Slimstat, Forminator |
| `REPLACE(type, 'a', 1)` | Numbers become strings before the replacement | Quiz and Survey Master |
| `JSON_REMOVE(doc, '$[0]', '$.a')` | `(doc::jsonb #- '{0}' #- '{a}')::text` | Hummingbird |
| `FROM ((SELECT ...) AS a, (SELECT ...) AS b)` | The parentheses are removed | Hummingbird |
| `... LEFT JOIN ... FOR UPDATE` | `FOR UPDATE OF` the first table. Rows that may be missing from the LEFT JOIN are not locked | Featured Image from URL |
| `information_schema.PROCESSLIST`, `SHOW PROCESSLIST` | The connections to this database in `pg_stat_activity` | Backup Migration |
| `VALUES (NULLIF(?, ''))` (date and time or number columns) | Cast to the type of the column | Easy MCP AI |
| `UPDATE t SET t.pos = (@n := @n + 1) ... ORDER BY FIELD(ID, ...)` after `SELECT @n := 0` | Returns only the value; `ROW_NUMBER()`. The order of the placeholders is kept | Enhanced Media Library |
| Comparison of `p.id` (the column is `ID`) with `meta_value` | The column type is looked up without regard to case | Featured Image from URL |
| `CRC32(s)` | A 32-bit number derived from `MD5`. The same string gives the same value, but not the value of `CRC32` in MySQL | Advanced Database Cleaner |

#### Translations for the SQL of plugins on SQLite

The same fixtures (`plugin-queries.php` and `mysql-results.php`) also run on SQLite, to verify that the results match MySQL 8.4.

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

Result values are returned as strings, as in MySQL (`NULL` stays `NULL`). Floating-point numbers are bound as `REAL`.

When a statement fails inside a transaction, only that statement is undone and the transaction continues, as in MySQL (a later `COMMIT` saves the statements before it). When SQLite itself rolls back the whole transaction (`ON CONFLICT ROLLBACK`, a full disk, and so on), the exception of the failed statement says so, and a later `COMMIT` throws an exception.

#### What cannot be translated on SQLite

- `WITH ROLLUP` is translated only with a single `GROUP BY` expression and without `HAVING`, `ORDER BY`, or `LIMIT`. Otherwise it raises `UnsupportedFeatureException`
- `GROUP_CONCAT(... ORDER BY ...)` requires SQLite 3.44 or later, `RETURNING` 3.35 or later, and `DROP COLUMN` 3.35 or later
- A number bound through `Connection` is compared with a string column as a string. The `%d` of `$wpdb->prepare()` is written into the SQL as a number, so it is compared as a number
- A column that gets a `CAST` for a comparison as a number does not use its index
- `=` and `ORDER BY` on strings ignore the case of ASCII letters only (`COLLATE NOCASE`)
- An `UPDATE` that changes several tables at once raises `UnsupportedFeatureException`
- The current time, such as `NOW()`, is UTC
- `RAND()` returns a 64-bit integer, not a fraction between 0 and 1
- `STR_TO_DATE()` does not use the format, and a date that is not in ISO form becomes `NULL`
- `JSON_UNQUOTE()`, `EXTRACT(unit FROM d)`, `UUID()`, `CRC32()`, `TO_DAYS()`, `REGEXP_REPLACE()`, and `SLEEP()` are not translated and cause an SQL error. `TIMEDIFF()` runs as the SQLite function of that name, which returns a different format from MySQL
- `LOCK IN SHARE MODE`, `CREATE TABLE ... LIKE`, a prefix length in `CREATE INDEX` (`a(10)`), and `DROP INDEX i ON t` are not translated and cause an SQL error. Use `ALTER TABLE ... ADD INDEX` / `DROP INDEX` for indexes
- `COLLATE` together with an alias in the select list of a `SELECT` (`SELECT a COLLATE utf8mb4_bin AS x`) causes an SQL error
- `CREATE TEMPORARY TABLE` creates an ordinary table
- `JSON_EXTRACT()` stays the `json_extract()` of SQLite, which returns strings without quotes
- `MATCH ... AGAINST` for `FULLTEXT` and spatial functions raise `UnsupportedFeatureException`

#### Zero dates in PostgreSQL DDL

The MySQL zero date `'0000-00-00 00:00:00'` is not valid for the `TIMESTAMP` type of PostgreSQL. When a `DEFAULT` clause in DDL uses the zero date, it is translated to `'0001-01-01 00:00:00'`.

```sql
-- MySQL DDL
post_date datetime NOT NULL DEFAULT '0000-00-00 00:00:00'

-- PostgreSQL DDL (translated)
"post_date" TIMESTAMP(0) NOT NULL DEFAULT '0001-01-01 00:00:00'
```

Literals in DML and bound values are translated in the same way, and turned back into `'0000-00-00 00:00:00'` when results are read. The Data API driver does not turn results back.

#### The meaning of LOG() in PostgreSQL

`LOG()` has different meanings in MySQL and PostgreSQL:

| Function | MySQL | PostgreSQL |
|------|-------|-----------|
| `LOG(x)` | Natural logarithm (ln) | Common logarithm (log₁₀) |
| `LOG(b, x)` | Logarithm to base b | Logarithm to base b |

`LOG(x)` with one argument is translated to `LN(x)`. `LOG(b, x)` with two arguments has the same meaning, and only its arguments are cast to `numeric`. On SQLite, `LOG(x)` with one argument is a UDF for the natural logarithm, and the form with two arguments becomes `LOG(x) / LOG(b)`.

#### The conflict target of ON DUPLICATE KEY UPDATE

`ON CONFLICT DO UPDATE SET` in PostgreSQL takes exactly one target unique key (MySQL updates on a conflict with any key). The translator reads the table definition and picks a unique key made up only of columns that the INSERT gives a value. If there are several candidates, it prefers one that is not updated, and then the primary key. For a table without a unique key, the statement becomes a plain `INSERT`.

```sql
-- MySQL (upserts in WordPress update the key column as well)
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON DUPLICATE KEY UPDATE option_name = VALUES(option_name), option_value = VALUES(option_value)

-- PostgreSQL (translated)
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON CONFLICT ("option_name") DO UPDATE SET option_name = excluded.option_name, option_value = excluded.option_value
  RETURNING "wp_options"."option_id" AS "_wppack_insert_id"
```

A translator created without a driver cannot read the definition. It takes the inserted columns that are not updated as the key. If no column is left, the statement becomes `ON CONFLICT DO NOTHING`.

Definitions are cached for the life of the process and dropped whenever the translator translates a statement that changes the schema. In a long-running process where another process may change the schema, call `invalidateConstraintCache()`.

#### insert_id

`INSERT` and `REPLACE` into a table whose definition the driver can read get a `RETURNING` clause, and the driver returns its value from `lastInsertId()`. Unlike `lastval()`, this gives the ID you specified if you specified one, and 0 for a table without an ID. `NULL` and `0` for an `AUTO_INCREMENT` column are replaced by `DEFAULT`.

#### What cannot be translated

- A string in double quotes (`"publish"`) is a string in `$wpdb` and an identifier in `Connection`. In statements that change the schema, it is an identifier in `$wpdb` too
- `=`, `IN`, `ORDER BY`, `GROUP BY`, and unique keys are case-sensitive on PostgreSQL (`LIKE` and `REGEXP` are not)
- A text column of PostgreSQL cannot hold a NUL byte, which PHP writes into a serialized object with private or protected properties. The driver and the translator store it as `U+FDD0` and `0`, and the driver turns it back into a NUL byte when it reads the value (`U+FDD0` itself is stored as `U+FDD0` and `1`). Other clients see the stored form, and `LENGTH()` counts it. A value with a NUL byte that is written to a `BYTEA` column as a string is not turned back; write it with `UNHEX()`
- `NULL` sorts last in ascending order on PostgreSQL, and first on MySQL
- A value that does not fit the type of the column is converted and saved by MySQL, and rejected with an error by PostgreSQL
- In `UPDATE t SET a = a + 1, b = a`, `b` gets the new `a` on MySQL and the old `a` on PostgreSQL
- The row count of an `UPDATE` on PostgreSQL includes rows whose values did not change. A row rewritten by `REPLACE` or `ON DUPLICATE KEY UPDATE` counts as 1, not 2 as on MySQL
- User variables (`@a := 1`) are translated only when they count rows or walk a tree
- Rows are numbered in the order of `ORDER BY`. MySQL numbers them in the order they are read, so the numbers differ when it sorts without an index
- With a variable that walks a tree, MySQL misses descendants that are read before their parent; the translated query finds all of them. If you bind the starting value, the column of the variable is named `@pv`. Nothing is translated if the table side contains a placeholder
- `TIMEDIFF()` and `SHA1()` are not translated (`SHA1()` in the lock name of `GET_LOCK()` and the like is removed)
- The value of `CRC32()` differs from MySQL
- `JSON_VALID()` uses `PG_INPUT_IS_VALID()`, which needs PostgreSQL 16 or later. `LAST_INSERT_ID(expr)` uses a session setting. Neither has been verified on Aurora DSQL itself
- The value of `LAST_INSERT_ID(expr)` is lost when the transaction is rolled back. On MySQL it remains
- `FOR UPDATE` together with a LEFT JOIN locks only the rows of the first table
- `PROCESSLIST` reads `pg_stat_activity`. This has not been verified on Aurora DSQL itself
- `JSON_SET()` on a value that is not JSON leaves the value unchanged on MySQL, and causes an error on PostgreSQL
- `GET_LOCK()` ignores the timeout and tries only once
- A number bound through `Connection` is compared with a string column as a string. The `%d` of `$wpdb->prepare()` is written into the SQL as a number, so it is compared as a number
- Comparisons of a date or datetime column with a number (`post_date > 20231231`) and `LOCK IN SHARE MODE` are not translated. They cause an error on PostgreSQL
- An `UPDATE` that changes several tables at once, and an `UPDATE` with placeholders in both `ON` and `SET` whose order cannot be kept, raise `UnsupportedFeatureException`
- The row count of a `DELETE` from several tables covers only the last table
- Indexes copied by `CREATE TABLE ... LIKE` are named by PostgreSQL

#### How GET_LOCK / RELEASE_LOCK work

The named lock functions of MySQL are implemented for each engine:

| | SQLite | PostgreSQL |
|---|--------|-----------|
| GET_LOCK | INSERT into the `_wppack_locks` table (PDO is used directly inside the UDF) | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| RELEASE_LOCK | DELETE from the `_wppack_locks` table | `pg_advisory_unlock(hashtext(name)::bigint)` |
| IS_FREE_LOCK | Checks whether the `_wppack_locks` table has a row | Tries to take the advisory lock and releases it at once |
| Reentrant | ✅ (returns 1 when it finds its own lock) | ✅ (native PostgreSQL behavior) |

**Note:** The official WordPress SQLite Database Integration plugin and PG4WP both implement GET_LOCK/RELEASE_LOCK as dummies (always 1). WPPack provides a real locking mechanism.

- **SQLite:** The UDF works on the `_wppack_locks` table directly through PDO. It does not go through `$wpdb`, so there is no circular dependency
- **PostgreSQL:** `hashtext()` converts the name to a bigint key, and native PostgreSQL advisory locks are used. The scope is the session

### SHOW statements

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `SHOW TABLES` | `sqlite_master` (without internal tables) | `information_schema.tables` |
| `SHOW COLUMNS FROM t` | `pragma_table_info` + cache (with MySQL type names, Key, and Extra) | `pg_attribute` (with MySQL type names, Key, and Extra) |
| `SHOW CREATE TABLE t` | `pragma_table_info` + cache | `pg_attribute` (with MySQL type names, Key, and Extra) |
| `SHOW INDEX FROM t` | `pragma_index_list` + cache (MySQL key names) | `pg_index` |
| `SHOW TABLE STATUS [LIKE]` | `sqlite_master` (MySQL-compatible columns) | `pg_class` (with estimated row counts) |
| `SHOW VARIABLES` | A default value for each variable name | A default value for each variable name |
| `SHOW DATABASES` | `'main'` | `pg_database` |
| `DESCRIBE t` | `pragma_table_info` + cache (with MySQL type names, Key, and Extra) | `pg_attribute` (with MySQL type names, Key, and Extra) |

On SQLite and PostgreSQL, `SHOW FIELDS`, `SHOW INDEXES` / `KEYS`, and `DESC` return the same form, and `LIKE` and `WHERE` conditions are applied. A condition on a column that is not in the result raises `UnsupportedFeatureException`.

### Ignored statements and dummy results

| MySQL | Behavior |
|-------|------|
| `SET NAMES` / `SET SESSION` / `SET GLOBAL` | Ignored (the character set is already set through the connection API of the driver) |
| `LOCK TABLES` / `UNLOCK TABLES` | Ignored (returns an empty array) |
| `OPTIMIZE TABLE` | Ignored (returns an empty array) |
| `CREATE DATABASE` / `DROP DATABASE` | Ignored (returns an empty array) |
| `CHECK TABLE t` | Returns a dummy success (`OK` status row) |
| `ANALYZE TABLE t` | Returns a dummy success (`OK` status row) |
| `REPAIR TABLE t` | Returns a dummy success (`OK` status row) |
| `SHOW GRANTS` | Returns a dummy GRANT statement |
| `SHOW CREATE PROCEDURE` | Returns an empty result |
| `SELECT @@SESSION.sql_mode` and so on | Returns the MySQL default value for the variable name |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` and so on | SQLite: subqueries built from `sqlite_master` and the cache / PgSQL: subqueries with the same columns |
| `SELECT GET_LOCK(...)` | SQLite: UDF on the `_wppack_locks` table / PgSQL: `pg_try_advisory_lock()` |
| `SELECT RELEASE_LOCK(...)` | SQLite: UDF on the `_wppack_locks` table / PgSQL: `pg_advisory_unlock()` |

### DATE_FORMAT conversion map

PostgreSQL uses the formats of `TO_CHAR`. On SQLite, the UDF interprets the MySQL format directly (`%U` / `%u` / `%V` / `%v` / `%X` / `%x` are calculated in the same way as `WEEK()`).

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

### List of SQLite UDFs

Functions implemented in PHP and registered by `SqliteDriver::registerFunctions()`:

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
| `GET_LOCK(name, timeout)` | 2 | Named lock in the `_wppack_locks` table (reentrant) |
| `RELEASE_LOCK(name)` | 1 | Releases a lock from the `_wppack_locks` table |
| `IS_FREE_LOCK(name)` | 1 | Checks in the `_wppack_locks` table whether a lock is free |
| `IS_USED_LOCK(name)` / `CONNECTION_ID()` | 1 / 0 | ID of the connection that holds the lock / ID of this connection |
| `LAST_INSERT_ID([expr])` | 0-1 | The last created ID. With `expr`, remembers and returns its value |
| `SHA1(s)` / `SHA(s)` / `SHA2(s, n)` | 1-2 | Hash |
| `CONVERT_TZ(d, from, to)` | 3 | Time zone conversion with offsets such as `+09:00` and IANA names |
| `TIMESTAMPDIFF(unit, a, b)` | 3 | Difference in the units of MySQL (months are rounded by day and time) |
| `DATEDIFF(a, b)` | 2 | Difference in days |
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

## Translation specific to Aurora DSQL

Aurora DSQL is compatible with the PostgreSQL wire protocol, but supports only
a subset of PostgreSQL's SQL. `AuroraDSQLQueryTranslator` translates statements
that change the schema with `AuroraDSQLSchemaTranslator`, which extends
`PostgreSQLSchemaTranslator`, and passes everything else to
`PostgreSQLQueryTranslator`. DSQL runs only one DDL statement per transaction,
so a translation into several statements runs one statement at a time.

### Translations

| MySQL | Aurora DSQL |
|-------|-------------|
| `AUTO_INCREMENT` | `BIGINT GENERATED BY DEFAULT AS IDENTITY (CACHE 1)`. The DSN option `identityCache` changes the `CACHE` value (1, or 65536 and above) |
| `UNIQUE KEY` in `CREATE TABLE` | `UNIQUE` constraint |
| Other indexes | `CREATE [UNIQUE] INDEX ASYNC` (built in the background) |
| `FULLTEXT` / `SPATIAL KEY` | Not created |
| `FOREIGN KEY` in `CREATE TABLE` | Kept, with an index on the columns |
| `ADD CONSTRAINT … FOREIGN KEY` | `… NOT VALID`, followed by `ALTER TABLE ASYNC … VALIDATE CONSTRAINT` |
| `ADD COLUMN c … NOT NULL DEFAULT d` | Adds the column and its default value, and updates existing rows with `UPDATE`. `NOT NULL` is not set. For `NOT NULL` without a default, rows are filled with the value for the type (`0`, `''`, the zero date) |
| `DROP COLUMN`, `RENAME`, `ALTER COLUMN … SET / DROP DEFAULT` | Unchanged |
| `MODIFY` / `CHANGE COLUMN` | Applies the column name, the default value, the removal of `NOT NULL`, and adding or removing `AUTO_INCREMENT`. Type changes are rejected |
| `CHECK` in `CREATE TABLE` | Kept, with its expression translated. `NOT ENFORCED` checks are not created |
| `ADD … CHECK` | `… NOT VALID`, followed by `ALTER TABLE ASYNC … VALIDATE CONSTRAINT` |
| Generated columns in `CREATE TABLE` | `GENERATED ALWAYS AS (…) STORED` (`VIRTUAL` also becomes `STORED`) |
| Expression index `KEY k ((lower(c)))` | `CREATE INDEX ASYNC … ((lower(c)))`. The function must be immutable |
| `RENAME TABLE a TO b, c TO d` | `ALTER TABLE … RENAME TO` for each table. The indexes are renamed too |
| `ALGORITHM` / `DEFINER` of `CREATE VIEW` | Removed. `SQL SECURITY INVOKER` becomes `WITH (security_invoker = true)` |
| `ON UPDATE CURRENT_TIMESTAMP` | Creates a PL/pgSQL trigger, as on PostgreSQL (DSQL supports triggers since 2026-12-18) |
| `TRUNCATE TABLE t` | `DELETE FROM "t"`, after which the identity is set back to 1 |
| `DROP TEMPORARY TABLE IF EXISTS t` | Ignored |
| `LOCK IN SHARE MODE` / `FOR SHARE` | `FOR UPDATE` |
| `NOWAIT` / `SKIP LOCKED` | Removed. DSQL does not wait for locks, and reports conflicts at `COMMIT` |

DSQL statements that MySQL does not have, such as `CREATE INDEX ASYNC`, `CREATE SEQUENCE`,
`CREATE STATISTICS`, `SET CONSTRAINTS`, and `DO $$ … $$`, run unchanged.

Index names must be unique per table in MySQL but per schema in DSQL (in
WordPress, four tables have a `meta_key`). Indexes are therefore created as
`<table name>_<key name>`, and `SHOW INDEX` returns them without the prefix.

### Notes

- A transaction can change at most 3,000 rows. On larger tables `TRUNCATE` fails,
  so delete in batches. An `ADD COLUMN` that fills existing rows (with `DEFAULT`
  or `NOT NULL`) raises `UnsupportedFeatureException` before the column is
  added
- `CREATE INDEX ASYNC` returns without waiting for the index to be complete. A
  UNIQUE index does not reject duplicates until it is complete. If existing rows
  contain duplicates, creation fails and an invalid index remains. While it remains,
  duplicate writes are rejected too, so fix the duplicates, run `DROP INDEX`, and create
  it again. To wait for completion, use `CALL sys.wait_for_job('<job_id>')` ([AWS documentation][dsql-create-index])
- `DESC` in an index is removed. `CREATE INDEX` in DSQL has no sort order
- `BINARY` / `VARBINARY` / `BLOB` become `bytea`, and `JSON` becomes `jsonb`. In DSQL,
  neither can be used in a primary key or an index

Limits of DSQL itself, such as sizes and counts, are described in
[Aurora DSQL](./aurora-dsql-database.md).

### Cases that raise UnsupportedFeatureException

| Input | Reason |
|------|------|
| `CREATE TEMPORARY TABLE …` | There are no temporary tables. Reading it as a permanent table would change its intent |
| `CREATE TRIGGER …` with a MySQL body | The body cannot be translated. One written for PostgreSQL (`EXECUTE FUNCTION`) runs unchanged |
| `CREATE FUNCTION` / `CREATE PROCEDURE` with a MySQL body | The body cannot be translated. One written for PostgreSQL (`LANGUAGE sql` / `plpgsql`) runs unchanged |
| `GET_LOCK()` / `RELEASE_LOCK()` and so on | There are no advisory locks |
| `CREATE TABLE … AS SELECT` | Not supported. Create the table, then use `INSERT … SELECT` |
| Changing the type of a column | Not supported (migrate with the steps below) |
| Adding a primary key, an `AUTO_INCREMENT` column, or a generated column to an existing table | Not supported |
| Primary keys and indexes with more than 8 columns | A limit of DSQL. If it is part of a `CREATE TABLE`, the table is not created either |
| `CREATE TABLE` with a definition that cannot be parsed | The table is not created with a part missing |

To change the type of a column, run these steps in order:

1. `ALTER TABLE t ADD COLUMN c_new …`
2. Run `UPDATE t SET c_new = c` in batches of 3,000 rows or fewer
3. `ALTER TABLE t DROP COLUMN c`
4. `ALTER TABLE t RENAME COLUMN c_new TO c`

### Driver features specific to DSQL

| Feature | Description |
|------|------|
| IAM token authentication | Generated automatically as a SigV4 presigned URL (`async-aws/core`) |
| SSL verify-full | Forces `sslmode=verify-full` on connections and verifies with the root certificates of the OS (libpq 16+) |
| OCC retry | Exponential backoff + jitter for SQLSTATE 40001/OC000/OC001 |
| Retry of `server unavailable` (XX000) | Only for reads, and for `transaction()` before its `COMMIT`. A failure during `COMMIT` is not retried, because the changes may have been saved |
| Reconnection | Reconnects outside a transaction after 55 minutes, before DSQL ends the session at 60 minutes |

### OCC (optimistic concurrency control) retry

Aurora DSQL manages transactions with OCC. When it detects a conflict at commit, it returns one of these SQLSTATE codes:

- `40001` — serialization failure
- `OC000` — DSQL-specific OCC conflict
- `OC001` — DSQL-specific OCC conflict

The driver automatically retries `executeQuery` and `executeStatement` outside a transaction, and `transaction()`:

```
Initial wait: 100ms
Multiplier: 2.0
Maximum: 5,000ms
Jitter: a random value between 1/2 of the wait and the full wait
```

Inside a transaction, single statements are not retried. `transaction()` and
`Connection::transactional()` run the whole callback again.

`occMaxRetries=0` in the DSN disables retries.

## Unsupported features

The following sections list what is not translated and what raises `UnsupportedFeatureException`.

- [What cannot be translated on SQLite](#what-cannot-be-translated-on-sqlite)
- [What cannot be translated (PostgreSQL)](#what-cannot-be-translated)
- [Cases that raise UnsupportedFeatureException (Aurora DSQL)](#cases-that-raise-unsupportedfeatureexception)

## Related documents

- [Plugin comparison: SQLite Database Integration / PG4WP](./plugin-comparison.md) — feature and architecture comparison with existing plugins

### Official Aurora DSQL documentation

- [Overview of PostgreSQL compatibility][dsql-compat]
- [Supported SQL features][dsql-sql-support]
- [Differences from PostgreSQL][dsql-unsupported]
- [`CREATE INDEX ASYNC` syntax][dsql-create-index]
- [OCC (optimistic concurrency control) model][dsql-concurrency]

[dsql-compat]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility.html
[dsql-sql-support]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html
[dsql-unsupported]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-migration-guide.html#working-with-postgresql-compatibility-unsupported-limitations
[dsql-create-index]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-create-index-async.html
[dsql-concurrency]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-concurrency-control.html
