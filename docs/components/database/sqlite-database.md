# SQLite Database Bridge

English | [日本語](../../ja/components/database/sqlite-database.md)

**Package:** `wppack/sqlite-database`
**Namespace:** `WPPack\Component\Database\Bridge\Sqlite\`
**Category:** Data

The SQLite driver of the WPPack Database component. Together with the `db.php` drop-in, it translates WordPress's MySQL queries to the SQLite dialect at the AST level and runs them. WordPress then runs without installing MySQL, for local development, CI, small sites, WP-CLI and so on.

## Installation

```bash
composer require wppack/sqlite-database
```

The PHP extension `ext-pdo_sqlite` is required (it is bundled with PHP).

## Configuring the DSN

```php
// wp-config.php

// File-based
define('DATABASE_DSN', 'sqlite:///path/to/database.db');

// In memory (for tests)
define('DATABASE_DSN', 'sqlite:///:memory:');

// Stored below wp-content/
define('DATABASE_DSN', 'sqlite://' . __DIR__ . '/wp-content/database.db');
```

### DSN format

```
sqlite://<path>
```

The path is absolute (it starts with `/`). Relative paths do not work (`sqlite://./x/y.db` becomes `/x/y.db`). `/:memory:` gives an in-memory database (it is gone when the process ends).

## Query translation

With the `db.php` drop-in, `SqliteQueryTranslator` converts the MySQL queries that WordPress generates to the SQLite dialect automatically. The main conversions:

| MySQL | SQLite |
|-------|--------|
| `NOW()` | `datetime('now')` |
| `AUTO_INCREMENT` | `AUTOINCREMENT` |
| `BIGINT` / `INT(N)` | `INTEGER` |
| `VARCHAR(N)` | `TEXT` |
| `DATETIME` | `TEXT` |
| `LIMIT offset, count` | `LIMIT count OFFSET offset` |
| `INSERT IGNORE` | `INSERT OR IGNORE` |
| `ON DUPLICATE KEY UPDATE` | `ON CONFLICT DO UPDATE SET` |

Translation works on the AST of `phpmyadmin/sql-parser` and leaves string literals alone.

### User-Defined Functions

MySQL-compatible functions are registered as SQLite UDFs.

- **Strings:** `CONCAT`, `CONCAT_WS`, `CHAR_LENGTH`, `FIELD`, `ELT`, `FORMAT`, `LOCATE`, `STRCMP`, `SUBSTRING_INDEX`, `FIND_IN_SET`, `REGEXP`
- **Date and time:** `DATE_FORMAT`, `DATEDIFF`, `TIMESTAMPDIFF`, `WEEK`, `YEARWEEK`, `CONVERT_TZ`
- **Numbers:** `LOG`, `LOG2`, `LOG10`, `LN`, `TRUNCATE`
- **Hashes / conversion:** `MD5`, `SHA`, `SHA1`, `SHA2`, `UNHEX`, `FROM_BASE64`, `TO_BASE64`, `INET_ATON`, `INET_NTOA`
- **JSON:** `JSON_CONTAINS`, `JSON_OBJECTAGG` (aggregate)
- **Locks / session:** `GET_LOCK`, `RELEASE_LOCK`, `IS_FREE_LOCK`, `IS_USED_LOCK`, `CONNECTION_ID`, `LAST_INSERT_ID`

There are also internal functions (their names start with `_WPPACK_`) for the conversion of `DATE_ADD` / `DATE_SUB`, `GROUP_CONCAT`, the string function `INSERT()`, `CAST(... AS DATETIME)` and others. `GROUP_CONCAT` requires SQLite 3.44 or later.

For details, see [src/Component/Database/Bridge/Sqlite/README.md](../../../src/Component/Database/Bridge/Sqlite/README.md) and [query-translation.md](./query-translation.md).

## Use cases

- **Local development**: an instant environment like `wp-env`, with no MySQL to set up
- **CI**: run tests without containers or other dependencies
- **Small sites**: practical up to about 10,000 posts
- **WP-CLI scripts**: fixture-based tests with an in-memory DSN

The translation layer limits compatibility with MySQL / PostgreSQL (see what cannot be converted on SQLite in [Query translation](./query-translation.md)). For production scale, Aurora / PostgreSQL is recommended.

## Related documentation

- [Database component](./README.md) — the core abstraction
- [Query translation deep-dive](./query-translation.md)
- [Plugin comparison](./plugin-comparison.md) — comparison with existing plugins (SQLite Database Integration and others)

## License

MIT
