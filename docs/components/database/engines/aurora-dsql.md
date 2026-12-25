# Aurora DSQL

English | [日本語](../../../ja/components/database/engines/aurora-dsql.md)

Aurora DSQL is a serverless database of AWS that is compatible with PostgreSQL. It authenticates with IAM and uses optimistic concurrency control (OCC) instead of locks.

> [!IMPORTANT]
> DSQL limits, among other things, the rows changed in a transaction and the number of tables. Check the [limits](#limits) and the [differences from MySQL](#differences-from-mysql) before you use it.

## Setup

```bash
composer require wppack/aurora-dsql-database async-aws/core
```

The PHP extension `pgsql` is required. `async-aws/core` generates the IAM authentication tokens.

[Install the drop-in](README.md#setup) and specify the endpoint of the cluster.

```php
define('DATABASE_DSN', 'dsql://admin@abc123.dsql.us-east-1.on.aws/postgres');
```

- The database is always `postgres` and can be omitted.
- The user is required. Without it, a `ConnectionException` is thrown.
- The Region is taken from the endpoint. With a host name of your own, specify it with `?region=` or the environment variable `AWS_REGION`.

### Authentication

The authentication token is generated from the AWS credentials of the environment, such as environment variables or an IAM role. Allow these IAM actions.

| User | IAM action |
|---|---|
| `admin` | `dsql:DbConnectAdmin` |
| Others | `dsql:DbConnect` |

Users other than `admin` cannot create tables in the `public` schema. Create a schema for them, grant the permissions and specify it with `?schema=`.

### SSL certificates

The server certificate is always verified. libpq 16 and later use the root certificates of the operating system. For libpq 15 and earlier, place [Amazon Root CA 1](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/configure-root-certificates.html) in `~/.postgresql/root.crt` or specify the file with the environment variable `PGSSLROOTCERT`.

### Options

Specify these in the query string of the DSN.

| Option | Default | Description |
|---|---|---|
| `region` | From the endpoint | The AWS Region |
| `schema` / `search_path` | The setting of the server | The schema to use |
| `occMaxRetries` | `3` | The maximum number of retries after a conflict. `0` turns retries off |
| `identityCache` | `1` | How many automatic IDs are allocated at a time: `1`, or `65536` and above |
| `tokenDurationSecs` | `900` | The lifetime of the authentication token in seconds |

An `identityCache` of `65536` or more speeds up many concurrent inserts, but IDs then have gaps and are not in the order of insertion.

## Conflicts and retries

DSQL does not wait for locks. If two transactions change the same row at the same time, one of them fails at `COMMIT`.

| How it is run | On a conflict |
|---|---|
| A query outside a transaction | Retried automatically |
| `Connection::transactional()` | The whole callback runs again automatically |
| `beginTransaction()`, `$wpdb->query('START TRANSACTION')` | Not retried. The caller runs the whole transaction again |

The wait before a retry starts at 100 milliseconds and grows to at most 5 seconds.

If DSQL is temporarily unavailable (SQLSTATE `XX000`), only reads and failures before the `COMMIT` of `transactional()` are retried. If a `COMMIT` or a single write fails, an exception is thrown, because the change may have been saved.

> [!IMPORTANT]
> The callback of `transactional()` can run several times. Keep anything that is not a database operation, such as sending email, outside the callback.

## Limits

According to the [AWS documentation](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/CHAP_quotas.html) of 2026-12-18. AWS can raise the limits marked "Yes" on request.

### Transactions

| Item | Limit | Effect |
|---|---|---|
| Changed rows | 3,000 | Split large updates and deletions. Changes through `CASCADE` of a foreign key count too |
| Changed data | 10 MiB | Applies in addition to the number of rows |
| Duration | 5 minutes | Split long work |
| Memory | 128 MiB | Large sorts and aggregations can fail with `out of memory` |
| Schema changes | 1 statement | Cannot be in the same transaction as `INSERT` and the like |

`REPEATABLE READ` is the only isolation level.

### Sizes and counts

| Item | Limit | On request | Effect |
|---|---|---|---|
| Tables | 1,000 | | A multisite uses 10 tables per site, so plan for fewer than 100 sites |
| Columns of a table | 255 | | 1,600 in total, including dropped columns |
| Indexes of a table | 24 | | |
| Columns of a primary key or index | 8 | | More throw an `UnsupportedFeatureException` |
| Size of a primary key or index | 1 KiB | | The sum of its columns |
| A row | 2 MiB | | |
| A column | 1 MiB | | Applies to post content, meta values and option values too. The size after compression counts |
| `char` / `varchar` | 4,096 / 65,535 bytes | | Bytes, not characters |
| An SQL statement | 10 MiB | | |
| Sequences / views / schemas | 5,000 / 5,000 / 1,000 | | Each `AUTO_INCREMENT` column uses a sequence |
| Storage | 10 TiB | Yes | Up to 256 TiB |

### Connections

| Item | Limit | On request | Effect |
|---|---|---|---|
| Concurrent connections | 10,000 | Yes | |
| New connections | 100 per second | | Bursts of up to 1,000 are possible. Heavy traffic can cause `rate exceeded` |
| Duration of a connection | 60 minutes | | After 55 minutes, the driver reconnects outside a transaction |

With an authentication token in the DSN, the driver does not reconnect automatically.

## Differences from MySQL

In addition to those of [PostgreSQL](postgresql.md#differences-from-mysql):

| Item | Behavior |
|---|---|
| Sorting | By character code. Upper case comes before lower case |
| Temporary tables | Ordinary tables stand in for them, and are dropped when the connection is closed ([details](../translation/aurora-dsql.md#temporary-tables)) |
| Existing columns | A new type moves the values to a new column ([details](../translation/aurora-dsql.md#changing-the-type-of-a-column)). `NOT NULL` cannot be added, and the primary key cannot be changed |
| Adding a column with `DEFAULT` or `NOT NULL` | Supported. Existing rows are filled in batches of up to 3,000. The `NOT NULL` constraint is not added ([details](../translation/aurora-dsql.md#adding-a-column)) |
| `TRUNCATE` | Becomes `DELETE`. Fails with more than 3,000 rows |
| Creating indexes | Asynchronous. A unique index does not reject duplicates until it is complete |
| PL/pgSQL | `EXCEPTION` blocks and explicit cursors are not available |

For the steps to change the type of a column, see [Changing the type of a column](../translation/aurora-dsql.md#changing-the-type-of-a-column).

## Verified version

The driver is based on `MVR.2025.1` (PostgreSQL 16), which is generally available. The preview `MVR.2026.1` (PostgreSQL 18) has not been verified.

The automated tests use a proxy that responds like DSQL ([dsqlproxy](https://github.com/winebarrel/pistachio)). They do not cover IAM authentication or the limit on the duration of a connection.

## References

- [PostgreSQL compatibility](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility.html)
- [Supported SQL features](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html)
- [Differences from PostgreSQL](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-migration-guide.html#working-with-postgresql-compatibility-unsupported-limitations)
- [Concurrency control](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-concurrency-control.html)
