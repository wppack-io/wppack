# Database engines

English | [日本語](../../../ja/components/database/engines/README.md)

With the `db.php` drop-in, WordPress runs on databases other than MySQL. The MySQL statements of WordPress and plugins are translated when they run.

## Supported engines

| Engine | Package | Use |
|---|---|---|
| MySQL / MariaDB | None | The standard. Install the drop-in here too, to use read replicas or logging |
| [SQLite](sqlite.md) | `wppack/sqlite-database` | Local development, CI, small sites |
| [PostgreSQL](postgresql.md) | `wppack/postgresql-database` | Environments that run PostgreSQL |
| [Aurora DSQL](aurora-dsql.md) | `wppack/aurora-dsql-database` | Serverless environments on AWS |
| [Aurora (Data API)](data-api.md) | `wppack/mysql-data-api-database`, `wppack/postgresql-data-api-database` | Aurora without a connection to its VPC |

> [!NOTE]
> On engines other than MySQL, plugins that use SQL which cannot be translated do not work. Test your plugins before going to production. For what is translated, see [Query translation](../translation/README.md).

## Setup

### 1. Install the drop-in

Copy `drop-in/db.php` of `wppack/database` to `wp-content/db.php`, or create a symbolic link.

```bash
ln -s /path/to/vendor/wppack/database/drop-in/db.php wp-content/db.php
```

The Composer autoloader is searched as `vendor/autoload.php` in `ABSPATH`, its parent, and the parent of that.

### 2. Configure the connection

Set the environment variable `DATABASE_DSN`. `DB_HOST` and the other constants are not needed.

```bash
DATABASE_DSN=mysql://user:pass@host:3306/mydb
```

It can also be a constant in `wp-config.php`.

```php
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb');
```

| Engine | DSN |
|---|---|
| MySQL | `mysql://user:pass@host:3306/mydb` |
| MariaDB | `mariadb://user:pass@host:3306/mydb` |
| SQLite | `sqlite:///path/to/database.db` |
| PostgreSQL | `pgsql://user:pass@host:5432/mydb` |
| Aurora DSQL | `dsql://admin@cluster-endpoint/postgres` |
| Aurora MySQL (Data API) | `mysql+dataapi://cluster-arn/mydb?secret_arn=...` |
| Aurora PostgreSQL (Data API) | `pgsql+dataapi://cluster-arn/mydb?secret_arn=...` |

URL-encode special characters in the user name and password.

Without `DATABASE_DSN`, the drop-in connects to MySQL with `DB_HOST`, `DB_USER`, `DB_PASSWORD` and `DB_NAME`. An existing `wp-config.php` needs no changes.

### 3. Verify the setup

```bash
wp eval 'echo get_class($GLOBALS["wpdb"]), PHP_EOL;'
```

The setup is complete if this prints `WPPack\Component\Database\WPPackWpdb`.

If it prints `wpdb`, the drop-in has fallen back to the standard connection of WordPress, because the autoloader was not found or no driver could be created from the DSN. Check the PHP warnings (`E_USER_WARNING`).

If the database cannot be reached, WordPress shows its database error page. The cause is in the PHP error log.

## Character set and collation

The values for creating tables are taken from, in this order:

1. `?charset=` and `?collate=` of the DSN
2. `DB_CHARSET` and `DB_COLLATE`
3. The character set `utf8mb4`, and no collation

```php
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb?charset=utf8mb4&collate=utf8mb4_general_ci');
```

> [!TIP]
> For Japanese sites, `utf8mb4_general_ci` is recommended. `utf8mb4_unicode_ci` and `utf8mb4_unicode_520_ci` treat characters with and without voicing marks as equal.

The MySQL connection uses `?charset=` of the DSN (`utf8mb4` by default). With `DATABASE_DSN` defined, `DB_CHARSET` does not affect the connection. PostgreSQL connections always use `UTF8`.

## Disabling the drop-in

To use the standard connection of WordPress without removing `wp-content/db.php`, set `DATABASE_DSN` to `wpdb://default`.

```php
define('DATABASE_DSN', 'wpdb://default');
```
