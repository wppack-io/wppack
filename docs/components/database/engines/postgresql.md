# PostgreSQL

English | [日本語](../../../ja/components/database/engines/postgresql.md)

## Setup

```bash
composer require wppack/postgresql-database
```

The PHP extension `pgsql` is required.

[Install the drop-in](README.md#setup) and specify the connection. `postgres://` and `postgresql://` also work.

```php
define('DATABASE_DSN', 'pgsql://user:pass@host:5432/mydb');
```

Configure TLS with the environment variables of libpq, such as `PGSSLMODE=require`. The DSN has no option for it.

## Specifying the schema

You can specify the schema to use, for example when several sites share one database.

```php
define('DATABASE_DSN', 'pgsql://user:pass@host/mydb?schema=tenant_42');

// Search several schemas in order
define('DATABASE_DSN', 'pgsql://user:pass@host/mydb?search_path=tenant_42,public');
```

- Without it, the setting of the server applies, usually `"$user", public`.
- It is applied again after a reconnection.
- Names can contain upper case letters, reserved words and non-ASCII characters. A name with a line break or a NUL throws a `ConnectionException`.
- `SHOW TABLES` returns the tables of the first schema in `search_path`.

## Differences from MySQL

| Item | Behavior |
|---|---|
| Upper and lower case | **Distinguished** by `=`, sorting and unique keys, but not by `LIKE` |
| Zero dates (`0000-00-00`) | Stored as `0001-01-01` and restored when read |
| NUL bytes in strings | Stored as other characters and restored when read ([details](../translation/postgresql.md#how-values-are-stored)) |
| Full-text search (`MATCH ... AGAINST`) | Not supported. Throws an `UnsupportedFeatureException` |
| Spatial functions (`ST_*` and so on) | Points (`POINT`) are supported and stored as text. Others run without translation and need PostGIS |

For further differences and SQL that cannot be translated, see [Translation for PostgreSQL](../translation/postgresql.md#limits).
