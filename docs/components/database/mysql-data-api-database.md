# Aurora MySQL Data API Database Bridge

English | [日本語](../../ja/components/database/mysql-data-api-database.md)

**Package:** `wppack/mysql-data-api-database`
**Namespace:** `WPPack\Component\Database\Bridge\MySQLDataApi\`
**Category:** Data

A bridge that connects to the database through the Aurora MySQL Data API (HTTP-based). It uses the AWS RDS Data API instead of the native MySQL protocol, which avoids the cost of PrivateLink / NAT Gateway when connecting from a serverless environment (Lambda / Fargate) to Aurora inside a VPC.

## Installation

```bash
composer require wppack/mysql-data-api-database
```

The AWS client (`async-aws/rds-data-service`) is installed along with it.

## Configuring the DSN

```php
// wp-config.php

define('DATABASE_DSN',
    'mysql+dataapi://arn:aws:rds:us-east-1:123456789012:cluster:my-cluster/mydb'
    . '?secret_arn=arn:aws:secretsmanager:us-east-1:123456789012:secret:db-creds-XXX'
    . '&region=us-east-1'
);
```

### DSN format

```
mysql+dataapi://<cluster-arn>/<database>?secret_arn=<arn>[&region=<region>]
```

Parameters (all required except `region`):

| Place | Value | Description |
|------|-----|------|
| host | Cluster ARN | `arn:aws:rds:{region}:{account}:cluster:{name}` |
| path | database name | Name of the Aurora MySQL database |
| `secret_arn` | Secrets Manager ARN | The Secrets Manager secret that holds the database credentials |
| `region` | AWS region | Optional. Extracted from the ARN when omitted, or `us-east-1` if the ARN has none |

> [!IMPORTANT]
> Without `secret_arn` the driver fails at once with a `ConnectionException` (a silent fallback could leak credentials).

## Features

- **HTTP-based**: no TCP/3306 or PrivateLink needed, only HTTPS with IAM authentication
- **Stateless**: no connection pool to manage, and well suited to Lambda cold starts
- **No query translation**: Aurora MySQL is MySQL-compatible, so `NullQueryTranslator` passes the SQL through

## Limits and notes

- **1 MB response cap**: the Data API returns at most about 1 MB per response (no pagination). Split large SELECTs with `LIMIT` / keyset pagination
- **Error classification**: AWS exceptions are mapped to `DriverThrottledException` / `DriverTimeoutException` / `CredentialsExpiredException`. Through a `Connection`, get them with `QueryException::getPrevious()` (see `DataApiErrorClassificationTest`)
- **Transactions**: supported transparently through the transaction API of the Data API. Not only `beginTransaction()` but also SQL `START TRANSACTION` / `BEGIN`, `COMMIT` and `ROLLBACK` (from `$wpdb->query()`, for example) are replaced with the transaction API when they are statements of their own. `SAVEPOINT` runs as SQL inside the transaction

## Related documentation

- [Database component](./README.md)
- [src/Component/Database/Bridge/MySQLDataApi/README.md](../../../src/Component/Database/Bridge/MySQLDataApi/README.md) — implementation details
- [PostgreSQL Data API Bridge](./postgresql-data-api-database.md)

## License

MIT
