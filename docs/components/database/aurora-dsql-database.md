# Aurora DSQL Database Bridge

English | [日本語](../../ja/components/database/aurora-dsql-database.md)

**Package:** `wppack/aurora-dsql-database`
**Namespace:** `WPPack\Component\Database\Bridge\AuroraDSQL\`
**Category:** Data

A bridge that connects to Aurora DSQL (Distributed SQL). It uses the PostgreSQL wire protocol, with a dedicated driver that handles IAM authentication (SigV4 presigned tokens) and the DDL restrictions of DSQL.

## Installation

```bash
composer require wppack/aurora-dsql-database
composer require async-aws/core   # To generate IAM tokens automatically
```

The PHP extension `ext-pgsql` is required.

## Configuring the DSN

```php
// wp-config.php

// IAM token generated automatically (recommended, uses the ambient AWS credentials)
define('DATABASE_DSN', 'dsql://admin@abc123.dsql.us-east-1.on.aws/postgres');

// With a token generated beforehand
define('DATABASE_DSN', 'dsql://admin:eyJhbGci...@abc123.dsql.us-east-1.on.aws/postgres');

// Custom token lifetime, OCC retry and CACHE of identity columns
define('DATABASE_DSN', 'dsql://admin@host/postgres?tokenDurationSecs=600&occMaxRetries=5&identityCache=65536');
```

The database is `postgres`. It is the only database a DSQL cluster has, and the DSN may leave it out.

The region is extracted from the endpoint (`abc123.dsql.us-east-1.on.aws`). The same goes for AWS PrivateLink endpoints (`abc123.dsql-fnh4.us-east-1.on.aws`).

For other host names, `?region=` and the environment variables `AWS_REGION` and `AWS_DEFAULT_REGION` are used, in this order. Without any of them a `ConnectionException` is thrown, unless the DSN has a token. `?region=` takes precedence over the region of the endpoint.

### Supported options

| Option | Default | Description |
|-----------|-----------|------|
| `region` | Extracted from the endpoint | AWS region used for signing |
| `tokenDurationSecs` | `900` | Lifetime of the IAM token (in seconds) |
| `occMaxRetries` | `3` | Maximum number of retries after a conflict. `0` for no retry |
| `identityCache` | `1` | `CACHE` of `AUTO_INCREMENT` columns |
| `search_path` / `schema` | Server setting | Schemas to use |

To change how AWS credentials are obtained, or the logger, pass `credentialProvider` (a `CredentialProvider` of `async-aws/core`), `logger` (PSR-3) and `region` in the second argument of `Driver::fromDsn()`.

## Main features

### IAM token authentication
- Generates the SigV4 presigned URL automatically with `async-aws/core`
- The user `admin` gets the `DbConnectAdmin` action, all others `DbConnect`
- The DSN needs a user. Without one, the driver does not connect as `admin` but throws a `ConnectionException`
- The token lasts 900 seconds (15 minutes) by default. It is only checked on connecting, so its expiry has no effect afterwards
- DSQL ends sessions after 60 minutes, so after 55 minutes the driver reconnects with a new token, outside transactions. With a token given in the DSN it does not reconnect (that token has usually expired)

### OCC (optimistic concurrency control) retry
- On SQLSTATE `40001` / `OC000` / `OC001`, exponential backoff + decorrelated jitter (100 ms → 2× → 5 s cap)
- `transaction()` as a whole runs again, up to `occMaxRetries` (default 3) times. `Connection::transactional()` uses it too. The callback may run several times, so keep work outside the database, such as sending mail, out of it
- Inside an open transaction, the callback runs once, as part of that transaction. It is not run again, because the earlier changes would be lost, and no `COMMIT` / `ROLLBACK` is sent (the caller commits or rolls back)
- A transaction begun with `$wpdb->query('START TRANSACTION')` is not run again. The caller handles a failed `COMMIT`
- Single statements outside a transaction are retried too. Inside a transaction (including one opened by running `BEGIN` directly) they are not. The conflict is reported at `COMMIT`, and repeating only the `COMMIT` would succeed with the changes lost
- `server unavailable` (SQLSTATE `XX000`) is retried only for reads and for failures before the `COMMIT` of `transaction()`. During `COMMIT` or for a single write, the changes may have been saved, so the exception is thrown

### SSL
- `sslmode=verify-full` is enforced (no opt-out). It checks with the server certificate that the other end really is DSQL, separately from IAM authentication. No client certificate is needed
- On libpq 16+, `sslrootcert=system` is added to verify with the root certificates of the OS
- To use another certificate, set the environment variable `PGSSLROOTCERT` to the path of the file. libpq 15 and earlier need either that or `~/.postgresql/root.crt`, with [Amazon Root CA 1](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/configure-root-certificates.html)
- On libpq 17+, `sslnegotiation=direct` is added automatically

### search_path / schema
- Inherited from `PostgreSQLDriver` (`?search_path=...` / `?schema=...`)
- Applied again on every reconnection, so the schema is kept

### CACHE of identity columns
- `AUTO_INCREMENT` becomes `BIGINT GENERATED BY DEFAULT AS IDENTITY (CACHE 1)`
- `identityCache=65536` or more speeds up concurrent INSERTs, but leaves gaps in the IDs, which no longer follow the order of insertion. DSQL accepts only 1 and values of 65536 or more

## Query translation specific to DSQL

`AuroraDSQLQueryTranslator` converts schema statements itself and passes everything else to `PostgreSQLQueryTranslator`. For the list of conversions, the syntax that is refused and notes on the conversions, see the Aurora DSQL section of [Query translation](./query-translation.md).

## Limitations

Checked against the [AWS documentation](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/CHAP_quotas.html) as of 2026-12-18. Limits without a mark in the "Adjustable" column cannot be raised by a request to AWS.

### Transactions

| Item | Limit | Effect |
|------|------|------|
| Rows changed | 3,000 rows | The number of indexes does not matter. Rows changed by a foreign key's `CASCADE` and the like count too. Rows undone with `ROLLBACK TO SAVEPOINT` do not |
| Data changed | 10 MiB | Counted separately from the number of rows |
| Duration | 5 minutes | Split long batches |
| Memory | 128 MiB | Large sorts and aggregations may fail with `out of memory` |
| DDL | 1 statement | DDL and DML such as `INSERT` cannot be in the same transaction |

- The only isolation level is `REPEATABLE READ`. The snapshot is taken at `BEGIN`, not at the first `SELECT`
- Nothing waits for a lock, and a conflict becomes an error (`40001`) at `COMMIT`. Going back to a `SAVEPOINT` does not recover from it, so the whole transaction has to be done again

### Sizes and counts

| Item | Limit | Adjustable | Effect |
|------|------|------|------|
| Tables | 1,000 | | Multisite uses 10 tables per site, so it stays below 100 sites even without plugin tables |
| Columns per table | 255 | | 1,600 over the lifetime of the table, dropped columns included |
| Indexes per table | 24 | | |
| Columns in a primary key or index | 8 | | More throw an `UnsupportedFeatureException` during translation |
| Size of a primary key or index | 1 KiB | | The columns added up. Not compressed |
| One row | 2 MiB | | |
| One column | 1 MiB | | `LONGTEXT` (`post_content`, `meta_value`, `option_value` and so on) becomes `text` and is under this limit too. `text`, `varchar` and `jsonb` count at their compressed size |
| `char` / `varchar` | 4,096 / 65,535 bytes | | Bytes, not characters |
| One message (SQL statement) | 10 MiB | | |
| Sequences / views / schemas | 5,000 / 5,000 / 1,000 | | Each `AUTO_INCREMENT` column uses one sequence |
| Storage of a cluster | 10 TiB | ✅ | Up to 256 TiB on request |

### Connections

| Item | Limit | Adjustable | Effect |
|------|------|------|------|
| Concurrent connections | 10,000 | ✅ | |
| New connections | 100 per second | | Bursts of up to 1,000 are possible. Each request makes a connection, so a surge in traffic may cause `rate exceeded` |
| Length of a connection | 60 minutes | | The driver reconnects after 55 minutes |

### Behavior that differs from MySQL

| Item | Behavior of DSQL |
|------|------------|
| Collation | `C` only. `ORDER BY` follows the character codes, with upper case before lower case |
| Time zone | The system time zone is UTC |
| Temporary tables, `GET_LOCK()` | Not available |
| Existing columns | Changing the type, adding `NOT NULL`, changing the primary key and dropping a primary key column are not possible |
| Writes to existing rows | `ALTER TABLE ... ADD COLUMN` with `DEFAULT` or `NOT NULL` writes a value to the existing rows (with `NOT NULL` and no `DEFAULT`, 0, an empty string or the zero date, as in MySQL). On a table of more than 3,000 rows this would exceed the number of rows one transaction can change, so translation throws an `UnsupportedFeatureException` and the table does not change. `TRUNCATE` becomes `DELETE`, and DSQL returns an error above 3,000 rows |
| PL/pgSQL | `EXCEPTION` blocks and explicit cursors are not available |
| The `public` schema | Only `admin` can create objects in it. To connect as another user, create a schema, grant privileges on it and name it in the DSN with `?schema=` |

### DSQL versions

The generally available version is `MVR.2025.1`, based on PostgreSQL 16. `MVR.2026.1`, based on PostgreSQL 18, is in preview and has not been tested with this driver. See the [document history](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/doc-history.html) for changes to the service.

## Tests

`bin/test-services up` starts [dsqlproxy](https://github.com/winebarrel/pistachio), a proxy in front of PostgreSQL that answers as Aurora DSQL does. Set `WPPACK_TEST_DSQL_DSN` with `eval "$(bin/test-services env)"` to run the integration tests. IAM authentication and the 60-minute connection limit cannot be tested this way.

## References

- [PostgreSQL compatibility overview](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility.html)
- [Supported SQL features](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html)
- [Differences from PostgreSQL](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-migration-guide.html#working-with-postgresql-compatibility-unsupported-limitations)
- [Concurrency control (OCC)](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-concurrency-control.html)

## Related documentation

- [Database component](./README.md)
- [PostgreSQL Bridge](./postgresql-database.md)
- [PostgreSQL Data API Bridge](./postgresql-data-api-database.md)
- [src/Component/Database/Bridge/AuroraDSQL/README.md](../../../src/Component/Database/Bridge/AuroraDSQL/README.md)

## License

MIT
