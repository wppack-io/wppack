# SQLite

English | [日本語](../../../ja/components/database/engines/sqlite.md)

Runs WordPress without MySQL. It suits local development, CI and small sites with up to about 10,000 posts.

## Setup

```bash
composer require wppack/sqlite-database
```

The PHP extension `pdo_sqlite` is required. Queries with `GROUP_CONCAT` need SQLite 3.44 or later.

[Install the drop-in](README.md#setup) and specify the path of the database file.

```php
define('DATABASE_DSN', 'sqlite:///path/to/database.db');
```

- Specify an absolute path. Relative paths are not supported.
- Place the database file outside the public directory of the web server. If it is inside, access to it must be denied.
- For tests, you can use `sqlite:///:memory:`. The data is discarded when the process ends.

## Differences from MySQL

| Item | Behavior |
|---|---|
| Upper and lower case | Not distinguished in string columns, as in MySQL, but only for ASCII letters. Columns with `BINARY` or a `_bin` collation do distinguish them. This is set when a table is created, so tables created earlier are not affected |
| Changing the type of a column | Changes only the type reported by `SHOW COLUMNS`. SQLite keeps a type for each value, so stored values do not change |
| Full-text search (`MATCH ... AGAINST`) | Not supported. Throws an `UnsupportedFeatureException` |
| Spatial functions (`ST_*` and so on) | Not supported. Throw an `UnsupportedFeatureException` |

MySQL functions that SQLite lacks, such as `REGEXP`, `DATE_FORMAT`, `CONCAT_WS`, `MD5` and `GET_LOCK`, are implemented in PHP and registered. For the list and the details of the translation, see [Query translation](../query-translation.md#list-of-sqlite-udfs). What cannot be translated is listed in [What cannot be translated on SQLite](../query-translation.md#what-cannot-be-translated-on-sqlite).
