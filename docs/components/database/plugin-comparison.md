# Plugin comparison: SQLite Database Integration / PG4WP

English | [日本語](../../ja/components/database/plugin-comparison.md)

A comparison with two plugins that run WordPress on a database other than MySQL. The same SQL and the same plugins were run on each of them in December 2026.

| | SQLite Database Integration | PG4WP | WPPack |
|---|---|---|---|
| Version compared | 3.2.1 | Commit of May 6, 2025 (`ea843d1`) | `1.x` branch |
| Databases | SQLite 3.37 or later | PostgreSQL | SQLite, PostgreSQL, Aurora DSQL |
| Requirements | WordPress 6.4 or later, PHP 7.2 or later | Up to WordPress 6.5.3 | WordPress 7.2 or later, PHP 8.2 or later |
| How SQL is translated | Its own parser for the grammar of MySQL | Replacement with regular expressions | Parsing with [`phpmyadmin/sql-parser`](https://github.com/phpmyadmin/sql-parser) |
| How values are passed | Embedded in the SQL | Embedded in the SQL | Prepared statements |
| License | GPL-2.0 or later | GPL-2.0 | MIT |

PG4WP fails to connect on WordPress 7.2. Its results below were measured on WordPress 6.5.3, and all others on WordPress 7.2.

## SQL compatibility

SQL statements whose results are known from MySQL 8.4 were run, and the ones with the same result were counted.

| | SQLite Database Integration | PG4WP | WPPack (SQLite) | WPPack (PostgreSQL) |
|---|---:|---:|---:|---:|
| SQL that plugins run (200) | 147 | 11 | 200 | 200 |
| Rules for types, comparisons, dates and so on (41) | 24 | 1 | 41 | 41 |

- These statements are part of the tests of WPPack and were used to develop it, so the result favors WPPack.
- When a test table cannot be created, the statements that use it also count as different. This is the main reason for the low numbers of PG4WP.

For the behavior of each plugin with WPPack, see [Tested plugins](tested-plugins.md).

## What is supported

- ✅: The same result as MySQL
- △: Only some forms work, or the result differs
- —: Not available

### Functions

| MySQL function | SQLite Database Integration | PG4WP | WPPack (SQLite) | WPPack (PostgreSQL) |
|---|:---:|:---:|:---:|:---:|
| `NOW()` | ✅ | ✅ | ✅ | ✅ |
| `CURDATE()` | ✅ | — | ✅ | ✅ |
| `CURTIME()` | — | — | ✅ | ✅ |
| `UNIX_TIMESTAMP()` | ✅ | △ columns only | ✅ | ✅ |
| `FROM_UNIXTIME()`, `UTC_TIMESTAMP()` | ✅ | — | ✅ | ✅ |
| `DATE_ADD()`, `DATE_SUB()` | △ end of a month | △ columns only | ✅ | ✅ |
| `DATE_FORMAT()` | △ `%s`, `%M` and others | — | ✅ | △ `%V`, `%X` |
| `YEAR()`, `MONTH()`, `DAY()` | ✅ | ✅ | ✅ | ✅ |
| `HOUR()`, `MINUTE()`, `SECOND()` | ✅ | — | ✅ | ✅ |
| `DAYOFWEEK()`, `WEEKDAY()`, `DATEDIFF()` | ✅ | — | ✅ | ✅ |
| `WEEK()` | △ mode 0 | — | ✅ | ✅ |
| `TIMESTAMPDIFF()`, `CONVERT_TZ()`, `LAST_DAY()`, `SEC_TO_TIME()` | — | — | ✅ | ✅ |
| `STR_TO_DATE()` | — | — | ✅ | ✅ |
| `EXTRACT()`, `TO_DAYS()` | — | — | — | ✅ |
| `CONCAT()`, `CONCAT_WS()` | ✅ | △ `NULL` | ✅ | ✅ |
| `LEFT()` / `RIGHT()` | ✅ / — | ✅ | ✅ | ✅ |
| `SUBSTRING()`, `CHAR_LENGTH()` | ✅ | ✅ | ✅ | ✅ |
| `LENGTH()` | △ counts characters | △ counts characters | ✅ | ✅ |
| `LCASE()` and `UCASE()`, the other names of `LOWER()` and `UPPER()` | △ | — | ✅ | ✅ |
| `LOCATE()` | △ case-sensitive | — | ✅ | △ case-sensitive |
| `LPAD()`, `RPAD()` | — | ✅ | ✅ | ✅ |
| `REPEAT()`, `ASCII()` | — | ✅ | — | ✅ |
| `SUBSTRING_INDEX()`, `FIND_IN_SET()`, `ELT()` | — | — | ✅ | ✅ |
| `IF()`, `FIELD()` | ✅ | ✅ | ✅ | ✅ |
| `IFNULL()`, `ISNULL()` | ✅ | — | ✅ | ✅ |
| `GREATEST()`, `LEAST()` | △ `NULL` | △ `NULL` | ✅ | ✅ |
| `CAST()`, `CONVERT()` | ✅ | △ strings that are not numbers | ✅ | ✅ |
| `GROUP_CONCAT()` | △ `DISTINCT` with `SEPARATOR` | △ `SEPARATOR` | ✅ | ✅ |
| `REGEXP` | ✅ | △ case-sensitive | ✅ | ✅ |
| `REGEXP_REPLACE()`, `REGEXP_SUBSTR()` | ✅ | — | ✅ | ✅ |
| `RAND()` | ✅ | ✅ | ✅ | ✅ |
| `LOG()` | △ two arguments | △ one argument | ✅ | ✅ |
| `MD5()` | ✅ | ✅ | ✅ | ✅ |
| `SHA1()` | — | — | ✅ | — |
| `SHA2()` | — | — | ✅ | ✅ |
| `HEX()`, `UNHEX()`, `INET_ATON()` | ✅ | — | ✅ | ✅ |
| `JSON_EXTRACT()` | ✅ | — | ✅ | ✅ |
| `JSON_CONTAINS()` | — | — | ✅ | ✅ |
| `JSON_UNQUOTE()`, `UUID()` | — | — | — | ✅ |
| `CRC32()` | — | — | ✅ | △ a value other than that of MySQL |
| `FOUND_ROWS()` | ✅ | ✅ | ✅ | ✅ |
| `LAST_INSERT_ID()`, `CONNECTION_ID()` | — | — | ✅ | ✅ |
| `GET_LOCK()`, `RELEASE_LOCK()` | △ does not lock | — | ✅ | ✅ |
| `IS_FREE_LOCK()` | — | — | ✅ | ✅ |

### Reading and changing data

| MySQL syntax | SQLite Database Integration | PG4WP | WPPack (SQLite) | WPPack (PostgreSQL) |
|---|:---:|:---:|:---:|:---:|
| `INSERT IGNORE`, `REPLACE` | ✅ | △ writes the row, but reports an error | ✅ | ✅ |
| `INSERT ... SET` | ✅ | — | ✅ | ✅ |
| `ON DUPLICATE KEY UPDATE` | ✅ | △ expressions with the value of a column | ✅ | ✅ |
| `LIMIT offset, count` | ✅ | △ | ✅ | ✅ |
| `LIMIT` of `UPDATE` / `DELETE` | ✅ | △ together with `ORDER BY` | ✅ | ✅ |
| `JOIN` of `DELETE` / `UPDATE` | ✅ | — | ✅ | ✅ |
| `SQL_CALC_FOUND_ROWS` | ✅ | ✅ | ✅ | ✅ |
| `FROM DUAL`, index hints | ✅ | — | ✅ | ✅ |
| Case-insensitive `LIKE` | ✅ | ✅ | ✅ | ✅ |
| `LIKE BINARY` | ✅ | — | ✅ | ✅ |
| `COLLATE` | — | — | ✅ | ✅ |
| `HAVING` without `GROUP BY` | ✅ | — | ✅ | ✅ |
| Empty `IN ()` | — | ✅ | ✅ | ✅ |
| A string column compared with a number | ✅ | — | ✅ | ✅ |
| Zero dates (`0000-00-00`) | ✅ | △ not found by a search | ✅ | ✅ |
| `<=>` | — | — | ✅ | ✅ |
| `LOW_PRIORITY` | — | — | ✅ | ✅ |
| `WITH` (CTE) | ✅ | — | ✅ | ✅ |
| User variables (`SET @x`, `SELECT @x`) | ✅ | — | ✅ | — |
| `START TRANSACTION`, `SAVEPOINT` | ✅ | — | ✅ | ✅ |
| Strict `sql_mode` | ✅ | — | — | — |
| Full-text search (`MATCH ... AGAINST`) | — | — | — | — |

### Creating and changing tables

| MySQL syntax | SQLite Database Integration | PG4WP | WPPack (SQLite) | WPPack (PostgreSQL) |
|---|:---:|:---:|:---:|:---:|
| `CREATE TABLE` of WordPress | ✅ | ✅ | ✅ | ✅ |
| `CREATE TABLE` with `ENGINE=...`, `DOUBLE` or `COMMENT` | ✅ | — | ✅ | ✅ |
| `FOREIGN KEY`, `CHECK` | ✅ | ✅ | ✅ | ✅ |
| `ON UPDATE CURRENT_TIMESTAMP` | ✅ | — | ✅ | ✅ |
| Generated columns | △ the value is `NULL` | — | △ the value is `NULL` | ✅ |
| `ADD` / `CHANGE` / `MODIFY` / `DROP COLUMN` of `ALTER TABLE` | ✅ | △ | ✅ | ✅ |
| `ALTER TABLE ... SET DEFAULT`, `RENAME COLUMN` | — | ✅ | ✅ | ✅ |
| `RENAME TABLE` | — | — | ✅ | ✅ |
| `CREATE TABLE ... LIKE` | — | — | ✅ | ✅ |
| `CREATE TABLE ... AS SELECT` | — | ✅ | ✅ | ✅ |
| `CREATE VIEW` | — | — | ✅ | ✅ |
| `TRUNCATE TABLE` | ✅ | — | ✅ | ✅ |

### `SHOW` and `information_schema`

| MySQL syntax | SQLite Database Integration | PG4WP | WPPack (SQLite) | WPPack (PostgreSQL) |
|---|:---:|:---:|:---:|:---:|
| `SHOW TABLES` | ✅ | △ | ✅ | ✅ |
| `SHOW COLUMNS`, `DESCRIBE` | ✅ | △ returns the type names of PostgreSQL | ✅ | ✅ |
| `SHOW CREATE TABLE`, `SHOW INDEX` | ✅ | — | ✅ | ✅ |
| `SHOW TABLE STATUS` | ✅ | △ some values are missing | ✅ | ✅ |
| `SHOW VARIABLES` | △ empty result | ✅ | ✅ | ✅ |
| `SHOW DATABASES`, `SHOW GRANTS` | ✅ | — | ✅ | ✅ |
| `SHOW PROCESSLIST`, `SHOW ENGINES` | — | — | ✅ | ✅ |
| `CHECK` / `ANALYZE` / `REPAIR TABLE` | ✅ | — | ✅ | ✅ |
| `TABLES`, `COLUMNS` and `STATISTICS` of `information_schema` | ✅ | — | ✅ | ✅ |

## Other differences

| | SQLite Database Integration | PG4WP | WPPack |
|---|---|---|---|
| Installation | The admin screen of WordPress | Placing files | Composer and placing `db.php` |
| Connection settings | Constants | Constants | A DSN (environment variable or constant) |
| Read/write splitting | — | — | [Supported](operations.md) |
| API that works without WordPress | — | — | [`Connection` and `Driver`](reference.md) |
