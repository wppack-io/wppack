# Aurora PostgreSQL Data API Database Bridge

[English](../../../components/database/postgresql-data-api-database.md) | 日本語

**パッケージ:** `wppack/postgresql-data-api-database`
**名前空間:** `WPPack\Component\Database\Bridge\PostgreSQLDataApi\`
**Category:** Data

Aurora PostgreSQL Data API (HTTP) 経由の接続 Bridge。ネイティブ PostgreSQL プロトコルではなく AWS RDS Data API を使うため、サーバーレス (Lambda / Fargate) から VPC 内の Aurora PostgreSQL にアクセスする際のネットワーク設定が不要になります。

## インストール

```bash
composer require wppack/postgresql-data-api-database
```

AWS のクライアント（`async-aws/rds-data-service`）と `wppack/postgresql-database` も一緒にインストールされます。後者のために、PHP の `ext-pgsql` 拡張が必要です。

## DSN 設定

```php
// wp-config.php

define('DATABASE_DSN',
    'pgsql+dataapi://arn:aws:rds:us-east-1:123456789012:cluster:my-cluster/mydb'
    . '?secret_arn=arn:aws:secretsmanager:us-east-1:123456789012:secret:db-creds-XXX'
    . '&region=us-east-1'
);
```

### DSN 書式

```
pgsql+dataapi://<cluster-arn>/<database>?secret_arn=<arn>[&region=<region>]
```

| 場所 | 値 |
|------|-----|
| host | Cluster ARN |
| path | database name |
| `secret_arn` | Secrets Manager ARN (必須) |
| `region` | AWS region (省略可。省略すると ARN から抽出し、ARN にもなければ `us-east-1`) |

> [!IMPORTANT]
> `secret_arn` 省略時は `ConnectionException`。

## 制限事項 (ネイティブ PostgreSQL bridge との違い)

| 機能 | `pgsql://` | `pgsql+dataapi://` |
|------|-----------|---------------------|
| `search_path` | ✅ connection-level | ⚠️ transaction-scope のみ |
| `lastInsertId()` | ✅ | ✅ トランスレータを通した `INSERT` のみ |
| 1 レスポンスの上限 | なし | 約 1 MB |
| Persistent connection | ✅ `pg_pconnect` | ❌ stateless HTTP |

### search_path の注意

Data API は HTTP-stateless のため `SET search_path` はコール間で持続しません。schema スコープが必要な場合は、トランザクション内で `SET LOCAL search_path TO ...` を実行してください。

トランスレータは `SET` を取り除くため、`$wpdb->query()` や `DatabaseManager` から実行しても効果がありません。ドライバに直接渡します。

```php
$driver = $wpdb->getWriter(); // db.php ドロップインの場合

$driver->beginTransaction();
$driver->executeStatement('SET LOCAL search_path TO "tenant_42"');
// ... ここでのクエリは tenant_42 スキーマを使う
$driver->commit();
```

単独の文として実行した SQL の `BEGIN` / `START TRANSACTION`・`COMMIT`・`ROLLBACK`（`$wpdb->query()` など）は、Data API のトランザクション API に置き換えます。呼び出しごとに別のセッションで動くため、SQL のままではトランザクションが残らないためです。

### lastInsertId

コールごとに別のセッションになるため `lastval()` は使えません。代わりに `PostgreSQLQueryTranslator` が `INSERT` に `RETURNING … AS "_wppack_insert_id"` を付け、ドライバがその値を返します。`wpdb` からの `INSERT` はすべてこの形になります。

トランスレータを通さずに実行した `INSERT` では 0 を返します。ID が必要なら、自分で `RETURNING id AS "_wppack_insert_id"` を付けてください。

## 共通特徴 (MySQL Data API と同じ)

- **1 MB response cap** (pagination なし) — 大 SELECT は `LIMIT` / keyset pagination で分割
- **Error classification**: Throttling / Timeout / ExpiredToken が専用例外にマップ (`DataApiErrorClassificationTest` 参照)

## 関連ドキュメント

- [Database component](./README.md)
- [MySQL Data API Bridge](./mysql-data-api-database.md)
- [Aurora DSQL Bridge](./aurora-dsql-database.md)
- [src/Component/Database/Bridge/PostgreSQLDataApi/README.md](../../../../src/Component/Database/Bridge/PostgreSQLDataApi/README.md)

## License

MIT
