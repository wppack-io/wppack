# Aurora PostgreSQL Data API Database Bridge

English | [日本語](../../ja/components/database/postgresql-data-api-database.md)

**Package:** `wppack/postgresql-data-api-database`
**Namespace:** `WPPack\Component\Database\Bridge\PostgreSQLDataApi\`
**Category:** Data

A bridge that connects through the Aurora PostgreSQL Data API (HTTP). It uses the AWS RDS Data API instead of the native PostgreSQL protocol, so no network setup is needed to reach Aurora PostgreSQL inside a VPC from a serverless environment (Lambda / Fargate).

## Installation

```bash
composer require wppack/postgresql-data-api-database
```

The AWS client (`async-aws/rds-data-service`) and `wppack/postgresql-database` are installed along with it. The latter requires the PHP extension `ext-pgsql`.

## Configuring the DSN

```php
// wp-config.php

define('DATABASE_DSN',
    'pgsql+dataapi://arn:aws:rds:us-east-1:123456789012:cluster:my-cluster/mydb'
    . '?secret_arn=arn:aws:secretsmanager:us-east-1:123456789012:secret:db-creds-XXX'
    . '&region=us-east-1'
);
```

### DSN format

```
pgsql+dataapi://<cluster-arn>/<database>?secret_arn=<arn>[&region=<region>]
```

| Place | Value |
|------|-----|
| host | Cluster ARN |
| path | database name |
| `secret_arn` | Secrets Manager ARN (required) |
| `region` | AWS region (optional; extracted from the ARN when omitted, or `us-east-1` if the ARN has none) |

> [!IMPORTANT]
> Without `secret_arn` a `ConnectionException` is thrown.

## Limitations (differences from the native PostgreSQL bridge)

| Feature | `pgsql://` | `pgsql+dataapi://` |
|------|-----------|---------------------|
| `search_path` | ✅ connection-level | ⚠️ within a transaction only |
| `lastInsertId()` | ✅ | ✅ only for an `INSERT` that went through the translator |
| Limit of one response | None | About 1 MB |
| Persistent connection | ✅ `pg_pconnect` | ❌ stateless HTTP |

### Notes on search_path

The Data API is stateless HTTP, so `SET search_path` does not persist between calls. If you need a schema scope, run `SET LOCAL search_path TO ...` inside a transaction.

The translator removes `SET`, so running it with `$wpdb->query()` or `DatabaseManager` has no effect. Pass it straight to the driver.

```php
$driver = $wpdb->getWriter(); // With the db.php drop-in

$driver->beginTransaction();
$driver->executeStatement('SET LOCAL search_path TO "tenant_42"');
// ... queries here use the tenant_42 schema
$driver->commit();
```

SQL `BEGIN` / `START TRANSACTION`, `COMMIT` and `ROLLBACK`, run as statements of their own (with `$wpdb->query()`, for example), are replaced with the transaction API of the Data API. Every call runs in a session of its own, so a transaction begun in plain SQL would not last.

### lastInsertId

Every call has a session of its own, so `lastval()` cannot be used. Instead, `PostgreSQLQueryTranslator` adds `RETURNING … AS "_wppack_insert_id"` to the `INSERT`, and the driver returns that value. Every `INSERT` from `wpdb` takes this form.

For an `INSERT` run without the translator it returns 0. If you need the ID, add `RETURNING id AS "_wppack_insert_id"` yourself.

## Common features (same as the MySQL Data API)

- **1 MB response cap** (no pagination) — split large SELECTs with `LIMIT` / keyset pagination
- **Error classification**: Throttling / Timeout / ExpiredToken are mapped to exceptions of their own (see `DataApiErrorClassificationTest`)

## Related documentation

- [Database component](./README.md)
- [MySQL Data API Bridge](./mysql-data-api-database.md)
- [Aurora DSQL Bridge](./aurora-dsql-database.md)
- [src/Component/Database/Bridge/PostgreSQLDataApi/README.md](../../../src/Component/Database/Bridge/PostgreSQLDataApi/README.md)

## License

MIT
