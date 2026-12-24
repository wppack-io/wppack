# Aurora (Data API)

English | [日本語](../../../ja/components/database/engines/data-api.md)

Connects to Aurora MySQL or Aurora PostgreSQL over HTTPS with the RDS Data API of AWS. Lambda, for example, can use Aurora without a connection to its VPC.

## Setup

```bash
composer require wppack/mysql-data-api-database        # Aurora MySQL
composer require wppack/postgresql-data-api-database   # Aurora PostgreSQL
```

Aurora PostgreSQL requires the PHP extension `pgsql`.

First, enable the Data API on the Aurora cluster and store the credentials of the database in Secrets Manager.

[Install the drop-in](README.md#setup) and specify the ARNs of the cluster and the secret.

```php
define('DATABASE_DSN',
    'mysql+dataapi://arn:aws:rds:us-east-1:123456789012:cluster:my-cluster/mydb'
    . '?secret_arn=arn:aws:secretsmanager:us-east-1:123456789012:secret:db-creds-XXX'
);
```

For Aurora PostgreSQL, the scheme is `pgsql+dataapi://`.

| Item | Required | Description |
|---|---|---|
| Host | Yes | The ARN of the cluster |
| Path | Yes | The database name |
| `secret_arn` | Yes | The ARN of the secret in Secrets Manager. Without it, a `ConnectionException` is thrown |
| `region` | | The AWS Region. By default, the Region in the ARN |

## Limits

- **Response size**: a response holds about 1 MB. Split large results with `LIMIT`.
- **Connection state**: each call uses a different session. Settings made with `SET` do not apply to the next query.
- **Transactions**: `beginTransaction()` and `START TRANSACTION`, `COMMIT` and `ROLLBACK`, each run as a single statement, are converted to transactions of the Data API.

Failures caused by API limits and timeouts have exceptions of their own ([Handling errors](../queries.md#handling-errors)).

## Notes on Aurora PostgreSQL

The translation and the differences from MySQL are the same as for [PostgreSQL](postgresql.md#differences-from-mysql), with these exceptions.

### Zero dates

`0000-00-00 00:00:00` is stored as `0001-01-01 00:00:00` and is not restored when it is read. Code that checks for zero dates must consider both values.

### Specifying the schema

`schema` and `search_path` in the DSN are not supported. To specify a schema, set it inside a transaction, directly on the driver. `SET` with `$wpdb->query()` has no effect.

```php
$driver = $wpdb->getWriter();

$driver->beginTransaction();
$driver->executeStatement('SET LOCAL search_path TO "tenant_42"');
// Queries here use the schema tenant_42
$driver->commit();
```

### The ID of an inserted row

The ID is available after an `INSERT` with `$wpdb` or `DatabaseManager`. After an `INSERT` directly on the driver it is `0`. If you need it, add `RETURNING id AS "_wppack_insert_id"` to the SQL.
