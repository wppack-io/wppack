# Plugin comparison: SQLite Database Integration / PG4WP

English | [日本語](../../ja/components/database/plugin-comparison.md)

Compares the MySQL→SQLite / MySQL→PostgreSQL query translation of the WPPack Database component with existing plugins in the WordPress ecosystem.

## Overview

| | SQLite Database Integration | PG4WP | WPPack |
|---|---|---|---|
| Repository | wordpress/sqlite-database-integration | PostgreSQL-For-Wordpress/postgresql-for-wordpress | wppack-io/wppack |
| Engine | SQLite | PostgreSQL | SQLite + PostgreSQL + Aurora DSQL |
| Architecture | Own lexer + token rewriting + 46 UDFs | Regex-based string replacement | AST (phpmyadmin/sql-parser) + QueryRewriter + 44 UDFs (SQLite) |
| Tests | Rely on WordPress e2e | 504 stub-based tests | ~10,000 tests in the whole monorepo. CI runs them in 16 combinations of wpdb/mysql/sqlite/postgresql × PHP 8.2/8.3/8.4/8.5 |

## Coverage at a glance

What each of the four implementations supports.

- ✅ = supported
- N/A = not needed on that engine (native, or does not apply)
- — = not supported

### Functions

| MySQL function | SQLite plugin | PG4WP | WPPack SQLite | WPPack PgSQL |
|-----------|:---:|:---:|:---:|:---:|
| NOW() | ✅ UDF | N/A native | ✅ AST | ✅ AST |
| CURDATE() / CURTIME() | ✅ UDF | — | ✅ AST | ✅ AST |
| UNIX_TIMESTAMP() | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| FROM_UNIXTIME() | ✅ UDF | — | ✅ AST | ✅ AST |
| UTC_TIMESTAMP/DATE/TIME | ✅ UDF | — | ✅ AST | ✅ AST |
| DATE_ADD / DATE_SUB | ✅ tokens | ✅ | ✅ AST→UDF | ✅ AST |
| DATE_FORMAT | ✅ tokens | — | ✅ UDF (all 31 specifiers) | ✅ AST (except `%V` and `%X`) |
| MONTH/YEAR/DAY | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| HOUR/MINUTE/SECOND | ✅ UDF | — | ✅ AST | ✅ AST |
| DAYOFWEEK/WEEKDAY | ✅ UDF | — | ✅ AST | ✅ AST |
| WEEK(d, mode) | ✅ UDF | — | ✅ UDF | ✅ AST |
| DATEDIFF | ✅ UDF | — | ✅ UDF | ✅ AST |
| RAND() | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| CONCAT / CONCAT_WS | ✅ tokens | N/A native | ✅ AST / UDF | ✅ AST / native |
| LEFT / RIGHT | ✅ tokens | N/A native | ✅ AST | ✅ AST/native |
| SUBSTRING / CHAR_LENGTH | ✅ tokens | N/A native | ✅ AST | ✅ AST |
| LOCATE | ✅ UDF | — | ✅ UDF | ✅ AST |
| MID / LCASE / UCASE | ✅ UDF (LCASE/UCASE) | — | ✅ AST | ✅ AST |
| IF() | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| IFNULL | ✅ native | N/A COALESCE | ✅ native | ✅ AST→COALESCE |
| ISNULL | ✅ UDF | — | ✅ AST | ✅ AST |
| GREATEST / LEAST | ✅ UDF | N/A native | ✅ AST | ✅ AST (matches how MySQL treats `NULL`) |
| FIELD() | ✅ UDF | ✅ | ✅ AST→CASE | ✅ AST→CASE |
| CONVERT() | — | ✅ | ✅ AST | ✅ AST |
| CAST(AS SIGNED/CHAR/BINARY) | — | ✅ | ✅ AST | ✅ AST |
| GROUP_CONCAT | ✅ native | ✅ | ✅ AST→UDF (aggregate) | ✅ AST→STRING_AGG |
| VERSION / DATABASE | ✅ UDF | N/A native | ✅ AST | ✅ AST |
| FOUND_ROWS() | ✅ | ✅ | ✅ | ✅ |
| LAST_INSERT_ID | — | ✅ | ✅ UDF | ✅ AST |
| REGEXP | ✅ UDF | ✅ | ✅ UDF | ✅ AST→~* |
| MD5 | ✅ UDF | N/A native | ✅ UDF | N/A native |
| LOG | ✅ UDF | N/A native | ✅ UDF | ✅ AST→LN (fixes the difference in meaning) |
| UNHEX / BASE64 / INET | ✅ UDF | N/A | ✅ UDF | ✅ AST (decode/encode) |
| GET_LOCK / RELEASE_LOCK | ✅ UDF (dummy: always 1) | N/A | ✅ UDF (`_wppack_locks` table) | ✅ `pg_try_advisory_lock` (not on DSQL) |
| IS_FREE_LOCK | — | N/A | ✅ UDF (`_wppack_locks` table) | ✅ advisory lock check (not on DSQL) |

### DML statements

| Feature | SQLite plugin | PG4WP | WPPack SQLite | WPPack PgSQL |
|------|:---:|:---:|:---:|:---:|
| INSERT IGNORE | ✅ | ✅ | ✅ | ✅ |
| REPLACE INTO | ✅ | ✅ | ✅ | ✅ |
| INSERT ... SET | — | — | ✅ | ✅ |
| ON DUPLICATE KEY UPDATE | ✅ | ✅ | ✅ | ✅ |
| LIMIT offset, count | ✅ | ✅ | ✅ | ✅ |
| UPDATE/DELETE LIMIT | ✅ | ⚠️ removed | ✅ rowid | ✅ primary key / ctid |
| DELETE JOIN | ✅ | — | ✅ rowid | ✅ subquery |
| FOR UPDATE | N/A | N/A | ✅ removed | N/A native |
| SQL_CALC_FOUND_ROWS | ✅ | ✅ | ✅ | ✅ |
| FROM DUAL | ✅ | — | ✅ | ✅ |
| INDEX HINTS | ✅ | — | ✅ | ✅ |
| LIKE → ILIKE (PgSQL) | N/A | ✅ | N/A | ✅ |
| LIKE BINARY → GLOB | ✅ | — | ✅ | ✅ LIKE |
| Escapes in LIKE | ✅ | — | ✅ adds `ESCAPE` | ✅ same default |
| HAVING without GROUP BY | ✅ | ✅ | ✅ | ✅ |
| CONVERT → CAST | — | ✅ | ✅ | ✅ |
| Conversion of COLLATE | — | — | ✅ `BINARY` / `NOCASE` | ✅ removed |
| @@variables → default values | — | — | ✅ | ✅ |
| Empty IN () → IN (NULL) | — | — | ✅ | ✅ |
| DISTINCT + ORDER BY of an unselected column | N/A | ✅ injects the column | N/A | ✅ `GROUP BY` |
| meta_value + 0 → CAST | N/A | ✅ | N/A | ✅ |
| Zero dates | ✅ | — | ✅ text | ✅ → '0001-01-01' |
| LOW_PRIORITY / DELAYED | ✅ | — | ✅ | ✅ |
| START TRANSACTION | ✅ | — | ✅ | ✅ |
| SAVEPOINT | — | — | ✅ | ✅ |

### DDL

| Feature | SQLite plugin | PG4WP | WPPack SQLite | WPPack PgSQL |
|------|:---:|:---:|:---:|:---:|
| Types in CREATE TABLE | ✅ | ✅ | ✅ AST | ✅ AST |
| Merging PRIMARY KEY | ✅ | N/A | ✅ AST | N/A |
| AUTO_INCREMENT | N/A | ✅ SERIAL | ✅ AUTOINCREMENT | ✅ IDENTITY |
| ON UPDATE CURRENT_TIMESTAMP | ✅ trigger | — | ✅ trigger | ✅ trigger |
| ALTER ADD/DROP/CHANGE | ✅ | ✅ | ✅ | ✅ |
| KEY/INDEX split into CREATE INDEX | ✅ | ✅ | ✅ AST | ✅ AST |
| Removing ENGINE/CHARSET/COLLATE | ✅ | ✅ | ✅ AST | ✅ AST |
| IF NOT EXISTS | ✅ | ✅ | ✅ | ✅ |
| Zero dates in DDL DEFAULT | — | — | — (TEXT) | ✅ → '0001-01-01' |
| Identifier case | — | ✅ | — (not needed) | ✅ quotes names with upper case letters |
| Data type cache | ✅ | N/A | ✅ | N/A |
| information_schema | ✅ | N/A | ✅ → sqlite_master | ✅ same columns as MySQL |
| Normalizing ISO 8601 dates | ✅ | N/A | ✅ | N/A PgSQL-compatible |

### SHOW statements

| Feature | SQLite plugin | PG4WP | WPPack SQLite | WPPack PgSQL |
|------|:---:|:---:|:---:|:---:|
| SHOW TABLES [LIKE] | ✅ | ✅ | ✅ | ✅ |
| SHOW FULL TABLES | ✅ | — | ✅ | ✅ |
| SHOW COLUMNS FROM | ✅ | ✅ | ✅ | ✅ |
| SHOW CREATE TABLE | ✅ | — | ✅ | ✅ |
| SHOW INDEX FROM | ✅ | ✅ | ✅ | ✅ |
| SHOW TABLE STATUS [LIKE] | ✅ | ✅ | ✅ | ✅ |
| SHOW VARIABLES | ✅ | ✅ | ✅ | ✅ |
| SHOW DATABASES | — | — | ✅ | ✅ |
| SHOW COLLATION | — | — | ✅ empty result | ✅ empty result |
| SHOW GRANTS | ✅ | — | ✅ dummy | ✅ dummy |
| DESCRIBE | — | ✅ | ✅ | ✅ |
| CHECK/ANALYZE/REPAIR TABLE | ✅ | — | ✅ dummy | ✅ dummy |

## Compared with SQLite Database Integration

### Code size

| | SQLite plugin | WPPack SQLite | WPPack PgSQL |
|---|---:|---:|---:|
| Translator | 4,543 lines | 4,237 lines | 7,165 lines |
| QueryRewriter (shared) | 343 lines | 256 lines | 256 lines |
| UDF / Driver | 899 lines (46 functions) | 1,341 lines (44 functions, driver included) | 657 lines (driver) |
| **Total** | **5,785 lines** | **5,834 lines** | **8,078 lines** |

The plugin's figures do not include its own lexer (2,997 lines). WPPack leaves parsing to phpmyadmin/sql-parser and has no parser of its own.

### Architecture

| | SQLite plugin | WPPack |
|---|---|---|
| Parser | Own WP_MySQL_Lexer (2,997 lines) | phpmyadmin/sql-parser v6.0 (a standard library) |
| Method | Token stream rewriting + 46 UDFs | AST routing + QueryRewriter + 44 UDFs |
| DDL | AST → SQL with its own parser | Built directly from phpmyadmin's AST `CreateDefinition[]` |
| Functions | Mostly run as UDFs (a PHP call per row) | Converted at the AST level where a native function can express them; the rest run as UDFs |
| Protecting string literals | By token type | Guaranteed structurally by `TokenType::String` |
| Prepared statements | String concatenation (based on vsprintf) | Native `?` parameters (separated by the Driver) |
| Engines | SQLite only | SQLite + PostgreSQL + Aurora DSQL |

### Converting functions: UDF vs AST

The plugin registers 46 UDFs with SQLite. WPPack converts what native SQLite functions can express at the AST level, and runs only the rest (`DATE_FORMAT`, `DATEDIFF`, `WEEK` and so on) as UDFs. It registers 44 UDFs, including internal ones used by the conversion.

| Method | Advantages | Disadvantages |
|------|------|------|
| UDF | Reproduces MySQL's behavior exactly | A PHP call per row → slower. Defeats indexes |
| AST conversion | Runs natively in SQLite → fast. Indexes work | Cannot guarantee 100% MySQL compatibility |

Example: using NOW() in a SELECT of 10,000 rows
- UDF: NOW() is called in PHP 10,000 times
- AST: converted once to `datetime('now')`, which SQLite runs natively

### Feature coverage: functions

| Function | Plugin | WPPack | Difference |
|------|:---:|:---:|---|
| NOW() | UDF | **AST** | Plugin: PHP `gmdate()` / WPPack: `datetime('now')` native |
| CURDATE() / CURTIME() | UDF | **AST** | Same as above |
| UNIX_TIMESTAMP() | UDF | **AST** | WPPack: `strftime('%s','now')` |
| FROM_UNIXTIME() | UDF | **AST** | WPPack: `datetime(t, 'unixepoch')` |
| UTC_TIMESTAMP/DATE/TIME | UDF | **AST** | Same as above |
| DATE_ADD / DATE_SUB | tokens | **AST→UDF** | WPPack: turns `INTERVAL` into arguments of an internal UDF (rounds at the end of a month as MySQL does) |
| DATE_FORMAT | tokens | **UDF** | Supports all 31 MySQL specifiers (the plugin has its own map, which includes PHP date() formats) |
| MONTH / YEAR / DAY | UDF | **AST** | WPPack: `strftime()` → `CAST AS INTEGER` |
| HOUR / MINUTE / SECOND | UDF | **AST** | Same as above |
| DAYOFWEEK / WEEKDAY | UDF | **AST** | WPPack: arithmetic on `strftime('%w')` |
| WEEK | UDF | **UDF** | WPPack: supports all MySQL modes |
| DATEDIFF | UDF | **UDF** | Same method |
| CONCAT | tokens→\|\| | **AST**→\|\| | Same output |
| LEFT / RIGHT | tokens | **AST** | WPPack: supports RIGHT too |
| SUBSTRING / CHAR_LENGTH | tokens | **AST** | Equivalent |
| MID / LCASE / UCASE | UDF (LCASE/UCASE) | **AST** | Plugin: UDF / WPPack: `lower()`/`upper()` native |
| LOCATE | UDF | **UDF** | WPPack: case-insensitive |
| IF | UDF | **AST** | WPPack: `CASE WHEN ... END` native |
| IFNULL | native | native | Equivalent |
| GREATEST / LEAST | UDF | **AST** | WPPack: `MAX/MIN` native |
| RAND | UDF | **AST** | WPPack: `random()` native |
| VERSION | UDF | **AST** | Plugin: '5.5' / WPPack: '10.0.0-wppack' |
| LAST_INSERT_ID | — | **UDF** | WPPack only |
| CONVERT | — | **AST** | WPPack: → `CAST(... AS ...)` |
| ISNULL | UDF | **AST** | WPPack: structural conversion to `(x IS NULL)` |
| MD5 / REGEXP | UDF | **UDF** | Same method |
| FIELD | UDF | **AST** | WPPack: `CASE WHEN ... END` native |
| LOG | UDF | **UDF** | WPPack: UDF + structural conversion of the two-argument form |
| UNHEX / BASE64 / INET | UDF | **UDF** | Same method |
| GET_LOCK / RELEASE_LOCK | UDF (no-op) | **UDF** | WPPack: manages real locks in the `_wppack_locks` table |
| GROUP_CONCAT | ✅ native | **AST→UDF** | WPPack: an aggregate UDF that supports `DISTINCT` / `ORDER BY` / `SEPARATOR` (SQLite 3.44 or later) |

### Feature coverage: statements

| Feature | Plugin | WPPack |
|------|:---:|:---:|
| INSERT IGNORE | ✅ | ✅ |
| REPLACE INTO | ✅ | ✅ |
| ON DUPLICATE KEY UPDATE | ✅ (detects PK/UNIQUE) | ✅ (`ON CONFLICT DO UPDATE`; SQLite finds the key) |
| VALUES(col) → excluded.col | ✅ | ✅ |
| INSERT ... SET | — | ✅ |
| LIMIT offset, count | ✅ | ✅ |
| UPDATE/DELETE ... LIMIT N | ✅ (rowid subquery) | ✅ (rowid subquery) |
| DELETE JOIN | ✅ | ✅ (rowid subquery) |
| FOR UPDATE | — | ✅ (removed) |
| SQL_CALC_FOUND_ROWS | ✅ (stores the count) | ✅ (stores the count) |
| FOUND_ROWS() | ✅ (returns the stored value) | ✅ (returns the stored value) |
| FROM DUAL | ✅ | ✅ |
| INDEX HINTS | ✅ | ✅ |
| HAVING without GROUP BY | ✅ | ✅ |
| LIKE BINARY → GLOB | ✅ | ✅ |
| LIKE ESCAPE | ✅ | ✅ |
| CONVERT → CAST | — | ✅ |
| Conversion of COLLATE | — | ✅ (`BINARY` / `NOCASE`) |
| @@variables → default values | — | ✅ |
| Empty IN () → IN (NULL) | — | ✅ |
| information_schema → sqlite_master | ✅ | ✅ |
| START TRANSACTION / SAVEPOINT | ✅ / — | ✅ / ✅ |
| LOW_PRIORITY / DELAYED | ✅ | ✅ |

### Feature coverage: DDL

| Feature | Plugin | WPPack |
|------|:---:|:---:|
| Types in CREATE TABLE | ✅ | ✅ (AST-based) |
| Merging PRIMARY KEY | ✅ | ✅ (AST-based) |
| ON UPDATE CURRENT_TIMESTAMP → trigger | ✅ | ✅ |
| ALTER TABLE ADD/DROP/CHANGE COLUMN | ✅ | ✅ |
| Removing ENGINE / CHARSET / COLLATE | ✅ | ✅ (AST-based) |
| IF NOT EXISTS | ✅ | ✅ |
| Cache of MySQL data types | ✅ | ✅ |

### Feature coverage: SHOW statements

| Feature | Plugin | WPPack |
|------|:---:|:---:|
| SHOW TABLES [LIKE] | ✅ | ✅ |
| SHOW FULL TABLES | ✅ | ✅ |
| SHOW COLUMNS FROM | ✅ | ✅ |
| SHOW CREATE TABLE | ✅ | ✅ (pragma + cache) |
| SHOW INDEX FROM | ✅ | ✅ |
| SHOW TABLE STATUS [LIKE] | ✅ | ✅ |
| SHOW VARIABLES | ✅ | ✅ |
| SHOW DATABASES | — | ✅ |
| SHOW COLLATION | — | ✅ (empty result) |
| SHOW GRANTS / CREATE PROCEDURE | ✅ | ✅ (dummy) |
| DESCRIBE | — | ✅ |
| CHECK / ANALYZE / REPAIR TABLE | ✅ | ✅ (dummy) |

### Advantages of WPPack

| Feature | Description |
|------|------|
| **PostgreSQL + Aurora DSQL** | The plugin is for SQLite only. WPPack supports three engines |
| **AST-based DDL** | Built type-safely from `CreateDefinition[]`. The plugin works on tokens |
| **Native functions first** | `NOW()`, `YEAR()`, `IF()`, `LEFT()` and others run without a PHP call per row |
| **Real prepared statements** | `?` parameters go to the Driver separately, which prevents SQL injection by design |
| **Reader/writer split** | `DATABASE_READER_DSN` separates reads from writes |
| **~10,000 tests (whole monorepo)** | CI runs 16 combinations of PHP 8.2/8.3/8.4/8.5 × wpdb/mysql/sqlite/postgresql. The plugin relies on WordPress e2e tests |
| **Safe string literals** | Guaranteed structurally by `TokenType::String` |

### Advantages of the plugin

| Feature | Description |
|------|------|
| **WordPress hook integration** | Hooks such as `pre_query_sqlite_db` allow custom processing before and after a query |

## Compared with PG4WP

### Code size

| | PG4WP | WPPack PgSQL |
|---|---:|---:|
| Translator/driver | ~4,000 lines | 7,822 lines |
| QueryRewriter (shared) | — | 256 lines |
| **Total** | **~4,000 lines** | **8,078 lines** |

### Architecture

| | PG4WP | WPPack |
|---|---|---|
| Parsing | Regex-based string replacement | phpmyadmin/sql-parser AST |
| Functions | ~20 functions | 50+ functions |
| Type mapping | Basic (~15 types) | Comprehensive (25+ types, JSONB included) |
| Prepared statements | None | Native `?` parameters |
| Reader/writer split | None | DATABASE_READER_DSN |

### Features only WPPack has (not in PG4WP)

More than 50 features are supported by WPPack only.

#### Functions (not in PG4WP, supported by WPPack)

| MySQL | WPPack PgSQL | Category |
|-------|-------------------|---------|
| `CURDATE()` / `CURTIME()` | `CURRENT_DATE` / `DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)` | Date and time |
| `UTC_TIMESTAMP()` / `UTC_DATE()` / `UTC_TIME()` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')` and so on | Date and time |
| `LOCALTIME()` / `LOCALTIMESTAMP()` | `DATE_TRUNC('second', LOCALTIMESTAMP)` | Date and time |
| `DATE_FORMAT(d, fmt)` | `TO_CHAR(d, fmt)` (`%V` and `%X` throw an `UnsupportedFeatureException`) | Date and time |
| `FROM_UNIXTIME(t)` | `TO_TIMESTAMP(t)::timestamp` | Date and time |
| `DATEDIFF(d1, d2)` | `d1::date - d2::date` | Date and time |
| `HOUR(d)` / `MINUTE(d)` / `SECOND(d)` | `EXTRACT(HOUR/MINUTE/SECOND FROM d)` | Extraction |
| `DAYOFWEEK(d)` / `WEEKDAY(d)` / `WEEK(d)` | Expressions with `EXTRACT(DOW/ISODOW FROM d)`; for `WEEK`, a formula per mode | Extraction |
| `DAYOFYEAR(d)` | `EXTRACT(DOY FROM d)` | Extraction |
| `CONCAT(a, b)` / `CONCAT_WS(sep, a, b)` | <code>a::text &#124;&#124; b::text</code> / native | Strings |
| `LEFT(s, n)` | `SUBSTRING(s::text FROM 1 FOR n)` | Strings |
| `LOCATE(sub, str)` | `POSITION(sub IN str)` | Strings |
| `CHAR_LENGTH(s)` / `MID(s, p, n)` | `LENGTH(s)` / `SUBSTRING(s::text FROM p FOR n)` | Strings |
| `LCASE(s)` / `UCASE(s)` | `lower(s)` / `upper(s)` | Strings |
| `ISNULL(x)` | `(x IS NULL)` | Comparison |
| `IFNULL(a, b)` | `COALESCE(a, b)` | Comparison |
| `VERSION()` / `DATABASE()` | `version()` / `CURRENT_DATABASE()` | System |
| `CONVERT(val, type)` | `CAST(val AS type)` | Type conversion |
| `CAST(AS CHAR)` | `CAST(AS TEXT)` | Type conversion |

#### DML statements (not in PG4WP, supported by WPPack)

| MySQL syntax | WPPack PgSQL |
|-----------|-----------------|
| `TRUNCATE TABLE t` | `TRUNCATE ... RESTART IDENTITY` |
| `START TRANSACTION` | `BEGIN` |
| `SAVEPOINT / RELEASE / ROLLBACK TO` | native |
| `INSERT ... SET col=val` | `INSERT INTO (col) VALUES (val)` |
| `DELETE JOIN` | `primary key IN (SELECT ... JOIN ...)` |
| `UPDATE/DELETE ... LIMIT N` | `primary key IN (SELECT primary key ... LIMIT N)` (`ctid` if the primary key is not known) |
| `LIKE` | `ILIKE` (case-insensitive) |
| `CONVERT(val, type)` | `CAST(val AS type)` |
| `COLLATE utf8mb4_*` | removed |
| `SELECT @@SESSION.sql_mode` | Returns a default value by variable name |
| `IN ()` (empty) | `IN (NULL)` |
| `LOW_PRIORITY` / `DELAYED` | removed |
| `'0000-00-00 00:00:00'` | `'0001-01-01 00:00:00'` |

#### SHOW statements (not in PG4WP, supported by WPPack)

| MySQL SHOW | WPPack PgSQL |
|-----------|-------------------|
| `SHOW CREATE TABLE t` | Rebuilt from `pg_attribute` and `pg_index` |
| `SHOW DATABASES` | Query on `pg_database` |
| `SHOW COLLATION` | Empty result |
| `SHOW GRANTS` | Dummy GRANT statement |
| `SHOW CREATE PROCEDURE` | Empty result |
| `CHECK / ANALYZE / REPAIR TABLE` | Dummy OK result |

#### Infrastructure (not in PG4WP)

| Feature | Description |
|------|------|
| **Native prepared statements** | `?` parameters go to the Driver separately. PG4WP concatenates strings |
| **Reader/writer split** | `DATABASE_READER_DSN` separates reads from writes |
| **AST-based parsing** | phpmyadmin/sql-parser. PG4WP uses regular expressions |
| **JSON → JSONB** | PG4WP does not support the JSON type |
| **BLOB → BYTEA** | PG4WP does not support the BLOB type |
| **DISTINCT + ORDER BY of an unselected column** | Converted to `GROUP BY` and `MIN` / `MAX`. No column is added, so no rows are added either |
| **meta_value + 0** | Takes the number at the start of the string. Rows that are not numeric do not make it fail |
| **Automatic sequence sync** | After an INSERT with an explicit ID, setval() moves the next value past the IDs in use |
| **TRUNCATE RESTART IDENTITY** | TRUNCATE resets the sequence to 1 (as in MySQL) |
| **AS 'alias' → AS "alias"** | PgSQL does not accept identifiers in single quotes. For compatibility with plugins |
| **ALTER TABLE ADD/DROP INDEX** | Converted to `CREATE INDEX` and `DROP CONSTRAINT` / `DROP INDEX IF EXISTS` |
| **Removing ORDER BY from COUNT(*)** | Removes a needless ORDER BY for performance |
| **~10,000 tests (whole monorepo)** | PG4WP has 504 stub tests. WPPack runs 16 combinations in CI |

### Features only PG4WP has (not in WPPack)

| Feature | Description | Effect on WordPress | Needed? |
|------|------|---------------|-----------|
| Normalizing Akismet's comment_ID | Lower case `comment_id` → upper case `comment_ID` | Low | No (a bug specific to the Akismet plugin; WP core always uses the correct case) |
| Multi-row INSERT into wp_options | Runs the rows of an INSERT one by one | None | No (PgSQL supports multi-row INSERT natively) |

Note: the AS quoting of NextGen Gallery (`AS 'alias'` → `AS "alias"`) is handled generically by WPPack.

## Overall assessment

| Criterion | SQLite plugin | PG4WP | WPPack |
|--------|:---:|:---:|:---:|
| Function coverage | ★★★ (46 UDFs) | ★★ (~20) | ★★★★ (50+ AST conversions + 44 UDFs) |
| Performance | ★★ (UDF overhead) | ★★★ | ★★★★ (native functions first) |
| DDL support | ★★★★ | ★★★ | ★★★★ |
| SHOW support | ★★★ | ★★★ | ★★★★ |
| Type safety | ★★ (string concatenation) | ★★ | ★★★★ (prepared statements) |
| Multi-engine | ★ (SQLite only) | ★ (PgSQL only) | ★★★★★ (SQLite + PgSQL + DSQL) |
| Tests | ★★ (relies on e2e) | ★★★ (504 stubs) | ★★★★★ (~10,000 tests in the whole monorepo, 16 combinations in CI) |
| WordPress-specific support | ★★★★★ | ★★★★ | ★★★★★ |
