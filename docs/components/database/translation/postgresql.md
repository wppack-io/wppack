# Translation for PostgreSQL

English | [日本語](../../../ja/components/database/translation/postgresql.md)

This page describes the translation and the limits specific to PostgreSQL. They also apply to Aurora PostgreSQL (Data API) and Aurora DSQL. For the lists of functions and statements, see [Functions](functions.md) and [Statements](statements.md).

## Limits

### Statements that throw an exception

These throw an `UnsupportedFeatureException`.

- Full-text search (`MATCH ... AGAINST`)
- An `UPDATE` that changes several tables at once
- An `UPDATE` with placeholders in both `ON` and `SET` whose order cannot be kept
- `WEEK()` with the modes 2, 6 and 7, `YEARWEEK()` with the modes 4 to 7, and `%V` and `%X` in `DATE_FORMAT()`

### Statements that cause an SQL error

These run without translation and fail.

- Comparisons of a date or datetime column with a number (`post_date > 20231231`)
- `LOCK IN SHARE MODE`
- `TIMEDIFF()` and `SHA1()`, except for `SHA1()` in the lock name of `GET_LOCK()` and the like
- User variables (`@a := 1`) for anything other than numbering rows and walking a tree
- Saving a value that does not fit the type of the column. MySQL converts the value.
- `JSON_SET()` on a value that is not JSON. MySQL leaves the value unchanged.

### Results that differ from MySQL

| Item | Result on PostgreSQL |
|---|---|
| `=`, `IN`, `ORDER BY`, `GROUP BY` and unique keys | Case-sensitive. `LIKE` and `REGEXP` are not |
| Position of `NULL` when sorting | Last in ascending order (first on MySQL) |
| `b` in `UPDATE t SET a = a + 1, b = a` | The old `a` (the new one on MySQL) |
| Row count of an `UPDATE` | Includes rows whose values did not change |
| Row count of rows updated by `REPLACE` and `ON DUPLICATE KEY UPDATE` | 1 each (2 on MySQL) |
| Row count of a `DELETE` from several tables | Only the last table |
| `FOR UPDATE` together with `LEFT JOIN` | Locks only the rows of the first table |
| `CRC32()` | A different value from MySQL. The same string always gives the same value |
| `LAST_INSERT_ID(expr)` | The value is lost when the transaction is rolled back |
| Row numbers from a user variable | In the order of `ORDER BY`. MySQL can number them in the order they are read |
| Walking a tree with a user variable | Returns all descendants. MySQL misses those read before their parent |
| Strings in double quotes, such as `"publish"` | Strings in `$wpdb`, identifiers in `Connection` and in statements that change the schema |
| A number passed through `Connection`, compared with a string column | Compared as a string. `%d` of `$wpdb->prepare()` is compared as a number |
| Names of indexes copied by `CREATE TABLE ... LIKE` | Chosen by PostgreSQL |

`JSON_VALID()` needs PostgreSQL 16 or later. `JSON_VALID()`, `LAST_INSERT_ID(expr)` and `PROCESSLIST` have not been verified on Aurora DSQL itself.

## How values are stored

Values that PostgreSQL cannot store are replaced when they are saved and restored when they are read. Other clients that connect to PostgreSQL directly see the stored form.

| Value | Stored form |
|---|---|
| Zero date `0000-00-00 00:00:00` | `0001-01-01 00:00:00` |
| NUL byte in a string | `U+FDD0` and `0` |
| `U+FDD0` in a string | `U+FDD0` and `1` |

- PHP writes NUL bytes when it serializes an object with `private` or `protected` properties.
- `LENGTH()` returns the length of the stored form.
- A value with a NUL byte that is written to a `BYTEA` column as a string is not restored. Use `UNHEX()`.
- Aurora PostgreSQL (Data API) does not restore zero dates. They are returned as `0001-01-01 00:00:00`.

## Upper and lower case in identifiers

PostgreSQL treats identifiers without quotes as lower case. WordPress uses `ID` without quotes, so identifiers that contain upper case letters get double quotes.

```sql
-- MySQL
SELECT * FROM wp_posts WHERE ID = 1

-- PostgreSQL
SELECT * FROM wp_posts WHERE "ID" = 1
```

## Escaping values

Strings in the SQL are read by the rules of MySQL and translated to the syntax of the engine without changing the value.

```sql
-- MySQL (the values are c:\dir\ and it's)
SELECT 'c:\\dir\\', 'it\'s'

-- PostgreSQL (translated)
SELECT E'c:\\dir\\', 'it''s'

-- SQLite (translated). A value that contains \ is written in hexadecimal
SELECT CAST(x'633a5c6469725c' AS TEXT), 'it''s'
```

> [!WARNING]
> Escape values with `$wpdb->prepare()` or `esc_sql()`. Values escaped by the rules of the engine, for example with `pg_escape_string()`, can lead to SQL injection.

Comments that contain a quote or `?`, and `#` and `/*! ... */` comments, are removed during translation.

## Conditions and numbers

MySQL does not distinguish conditions from numbers, but PostgreSQL does. They are translated as follows.

| MySQL | PostgreSQL |
|-------|------------|
| `WHERE n`, `NOT n`, `IF(n, ...)` | `n::text ~ '...'` (a regular expression checks whether it starts with a nonzero number) |
| `SUM(status = 'publish')` | `SUM((status = 'publish')::int)` |
| `meta_value > 9`, `SUM(meta_value)` | Calculated with the number at the start of the string (0 if there is none) |
| `posts.ID = meta.meta_value`, `ID IN (SELECT meta_value ...)` | `meta_value` is read as the type of the other column (integer, decimal, date and time) |
| `COALESCE(MAX(meta_value), 0)`, `IF(a = '', '', b - 1)` | When a choice mixes strings and numbers, both become strings |
| `DATE_FORMAT(d, '%H.%i') >= 9.3` | `TO_CHAR(d, 'HH24.MI')::numeric >= 9.3` (times in `WP_Date_Query`) |

`LIKE` becomes `ILIKE`. Its left side is converted to a string with `::text`, so that it also works with date and number columns.

## `ON DUPLICATE KEY UPDATE`

This becomes `ON CONFLICT`.

```sql
-- MySQL (upserts in WordPress update the key column as well)
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON DUPLICATE KEY UPDATE option_name = VALUES(option_name), option_value = VALUES(option_value)

-- PostgreSQL (translated)
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON CONFLICT ("option_name") DO UPDATE SET option_name = excluded.option_name, option_value = excluded.option_value
  RETURNING "wp_options"."option_id" AS "_wppack_insert_id"
```

PostgreSQL requires exactly one target unique key. The translator reads the table definition and picks a unique key made up only of columns that the `INSERT` gives a value. Among several candidates, it prefers a key that is not updated, then the primary key. For a table without a unique key, the statement becomes a plain `INSERT`.

Table definitions are cached until the process ends. In a long-running process where another process may change the schema, call `invalidateConstraintCache()`.

## The ID of an inserted row

`INSERT` and `REPLACE` get a `RETURNING` clause, and `$wpdb->insert_id` and `lastInsertId()` return its value. This is the ID you specified, if you did, and `0` for a table without an ID.

## Support for the SQL of plugins

These patterns work on MySQL but not on PostgreSQL, and are translated.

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
