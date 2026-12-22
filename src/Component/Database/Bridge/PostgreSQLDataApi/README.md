# WPPack Aurora PostgreSQL Data API Database Driver

Aurora PostgreSQL Data API driver for the WPPack Database component. Uses RDS Data API (HTTP) instead of native PostgreSQL connections.

## Installation

```bash
composer require wppack/postgresql-data-api-database
```

## DSN Format

```
pgsql+dataapi://arn:aws:rds:us-east-1:123456789012:cluster:my-cluster/dbname?secret_arn=arn:aws:secretsmanager:...&region=us-east-1
```

`secret_arn` is required. `region` is taken from the cluster ARN when omitted.

## Notes

- **Error classification** — AWS-side exceptions (Throttling / Timeout / ExpiredToken / InvalidSignature) are mapped to `DriverThrottledException` / `DriverTimeoutException` / `CredentialsExpiredException`. `DataApiErrorClassificationTest` pins the mapping.
- **1 MB response cap** — the Data API returns at most ~1 MB per call with no paging. Large SELECTs must be bounded by `LIMIT` / keyset pagination on the caller side.
- **No `search_path` support** — unlike `PostgreSQLDriver` / `AuroraDSQLDriver`, the Data API is HTTP-stateless, so a `SET search_path` does not persist across calls. If schema scoping is required, run `SET LOCAL search_path TO ...` directly on the driver (`$wpdb->getWriter()`) inside a transaction. The query translator drops `SET`, so `$wpdb->query()` and `DatabaseManager` do not pass it on.
- **`lastInsertId()`** — every call has a session of its own, so `lastval()` is of no use. `PostgreSQLQueryTranslator` has `INSERT` return the ID as `_wppack_insert_id`, which the driver reports. An `INSERT` that did not go through the translator reports 0.

## Documentation

See [docs/components/database/postgresql-data-api-database.md](../../../../../docs/components/database/postgresql-data-api-database.md) for full documentation.
