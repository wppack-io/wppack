# Statements

English | [日本語](../../../ja/components/database/translation/statements.md)

This page lists how MySQL statements are translated for SQLite and PostgreSQL. For statements that change the schema on Aurora DSQL, see [Translation for Aurora DSQL](aurora-dsql.md).

## Reading and changing data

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

## Creating and altering tables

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
| `FOREIGN KEY` | Kept as a constraint, with an index on the columns | Kept as a constraint, with an index on the columns |
| `CHECK` | Kept as a constraint | Kept as a constraint |
| `FULLTEXT KEY` | An ordinary index | Not created |
| `CREATE TEMPORARY TABLE` / `DROP TEMPORARY TABLE` | An ordinary table (it remains after the connection closes) / `DROP TABLE` | Temporary table / `DROP TABLE pg_temp."t"` |
| `CREATE TABLE ... AS SELECT` | Unchanged | `CREATE TABLE ... AS` |
| `CREATE TABLE ... LIKE` | Created with the definition of the original table, without its foreign keys | `(LIKE ... INCLUDING ALL)` |
| `ON UPDATE CURRENT_TIMESTAMP` | Creates an SQLite trigger | Creates a PgSQL trigger function and a trigger |
| `ENGINE=...` / `CHARSET=...` / `COLLATE=...` | Removed | Removed |
| `PRIMARY KEY (col)` + `AUTOINCREMENT` | Merged into the column definition | N/A |
| `ALTER TABLE ADD COLUMN` | A `NOT NULL` column without a default gets the value for its type (`0`, `''`) as the default | Unchanged. For a `NOT NULL` column without a default, existing rows are filled with the value for its type and the default is then dropped |
| `ALTER TABLE ALTER COLUMN ... SET / DROP DEFAULT` | Makes the table again with the new default | Unchanged |
| `ALTER TABLE DROP COLUMN` | Takes the column out of the indexes that contain it, then drops it (SQLite 3.35.0+) | Pass-through |
| `ALTER TABLE MODIFY COLUMN` | Rewrites the type cache. Makes the table again when the type, `NOT NULL` or default value differs | Whatever differs among type, `NOT NULL`, default value, and identity |
| `ALTER TABLE CHANGE COLUMN` (rename) | `RENAME COLUMN` (3.25.0+), then as `MODIFY COLUMN` | Whatever differs among type, `NOT NULL`, default value, and identity, plus `RENAME COLUMN` |
| `ALTER TABLE CHANGE COLUMN` (same name) | As `MODIFY COLUMN` | Whatever differs among type, `NOT NULL`, default value, and identity |
| `KEY name (col)` (inline) | Split off into `CREATE INDEX IF NOT EXISTS` | Split off into `CREATE INDEX IF NOT EXISTS` |
| `ALTER TABLE ADD [UNIQUE] INDEX` | `CREATE [UNIQUE] INDEX` | `CREATE [UNIQUE] INDEX` |
| Several operations in one `ALTER TABLE` | Split into one statement per operation. Operations that SQLite lacks raise `UnsupportedFeatureException` | Same |
| `IF NOT EXISTS` | Kept | Kept |
| `DEFAULT '0000-00-00 ...'` (DDL) | Unchanged (TEXT) | Becomes `'0001-01-01 00:00:00'` |
| Identifier case | Unchanged | Unchanged (quoted to preserve it) |
| MySQL data type cache | `_mysql_data_types_cache` table | N/A |

### Indexes

A `KEY` in `CREATE TABLE` becomes a separate `CREATE INDEX`.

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

- **Names**: `<table name>_<key name>` on PostgreSQL and `<table name>__<key name>` on SQLite. MySQL requires unique names per table, PostgreSQL per schema. `SHOW INDEX` returns the original key name. Renaming a table also renames its indexes.
- **Prefix lengths** (`col(191)`): ignored on SQLite. On PostgreSQL, the index covers `left(col, 191)` for a `TEXT` column and the whole column for `VARCHAR`.
- **Unique keys**: a constraint on PostgreSQL and `CREATE UNIQUE INDEX` on SQLite.

## `SHOW` and `DESCRIBE`

The results have the same column names and type names as in MySQL.

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `SHOW TABLES` | `sqlite_master` (without internal tables) | `information_schema.tables` |
| `SHOW COLUMNS FROM t` | `pragma_table_info` + cache (with MySQL type names, Key, and Extra) | `pg_attribute` (with MySQL type names, Key, and Extra) |
| `SHOW CREATE TABLE t` | `pragma_table_info` + cache | `pg_attribute` (with MySQL type names, Key, and Extra) |
| `SHOW INDEX FROM t` | `pragma_index_list` + cache (MySQL key names) | `pg_index` |
| `SHOW TABLE STATUS [LIKE]` | `sqlite_master` (MySQL-compatible columns) | `pg_class` (with estimated row counts) |
| `SHOW VARIABLES` | A default value for each variable name | A default value for each variable name |
| `SHOW DATABASES` | `information_schema` and `main` | `pg_database` |
| `DESCRIBE t` | `pragma_table_info` + cache (with MySQL type names, Key, and Extra) | `pg_attribute` (with MySQL type names, Key, and Extra) |

`SHOW FIELDS`, `SHOW INDEXES`, `SHOW KEYS` and `DESC` are supported too. Conditions with `LIKE` and `WHERE` apply. A condition on a column that is not in the result throws an `UnsupportedFeatureException`.

## Statements that are not run

These statements are not run by the engine and return a fixed result.

| MySQL | Behavior |
|-------|------|
| `SET NAMES` / `SET SESSION` / `SET GLOBAL` | Ignored (the character set is already set through the connection API of the driver) |
| `LOCK TABLES` / `UNLOCK TABLES` | Ignored (returns an empty array) |
| `OPTIMIZE TABLE` | Ignored (returns an `OK` status row on SQLite and an empty array on PostgreSQL) |
| `CREATE DATABASE` / `DROP DATABASE` | Ignored (returns an empty array) |
| `CHECK TABLE t` | Returns a dummy success (`OK` status row) |
| `ANALYZE TABLE t` | Returns a dummy success (`OK` status row) |
| `REPAIR TABLE t` | Returns a dummy success (`OK` status row) |
| `SHOW GRANTS` | Returns a dummy GRANT statement |
| `SHOW CREATE PROCEDURE` | Returns an empty result |
| `SELECT @@SESSION.sql_mode` and so on | Returns the MySQL default value for the variable name |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` and so on | SQLite: subqueries built from `sqlite_master` and the cache / PgSQL: subqueries with the same columns |
| `SELECT GET_LOCK(...)` | SQLite: UDF on the `_wppack_locks` table / PgSQL: `pg_try_advisory_lock()` / Aurora DSQL: `_wppack_locks` table |
| `SELECT RELEASE_LOCK(...)` | SQLite: UDF on the `_wppack_locks` table / PgSQL: `pg_advisory_unlock()` / Aurora DSQL: `_wppack_locks` table |
