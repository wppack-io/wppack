# Aurora（Data API）

[English](../../../../components/database/engines/data-api.md) | 日本語

AWS の RDS Data API を使用して、Aurora MySQL または Aurora PostgreSQL に HTTPS で接続します。Lambda などから VPC に接続せずに Aurora を使用できます。

## 導入

```bash
composer require wppack/mysql-data-api-database        # Aurora MySQL
composer require wppack/postgresql-data-api-database   # Aurora PostgreSQL
```

Aurora PostgreSQL では、PHP の `pgsql` 拡張が必要です。

事前に、Aurora クラスターで Data API を有効にし、データベースの認証情報を Secrets Manager に保存してください。

[ドロップインを配置](README.md#導入)し、クラスターとシークレットの ARN を指定します。

```php
define('DATABASE_DSN',
    'mysql+dataapi://arn:aws:rds:us-east-1:123456789012:cluster:my-cluster/mydb'
    . '?secret_arn=arn:aws:secretsmanager:us-east-1:123456789012:secret:db-creds-XXX'
);
```

Aurora PostgreSQL では、スキームを `pgsql+dataapi://` にします。

| 項目 | 必須 | 内容 |
|---|---|---|
| ホスト | ○ | クラスターの ARN |
| パス | ○ | データベース名 |
| `secret_arn` | ○ | Secrets Manager のシークレットの ARN。省略すると `ConnectionException` がスローされる |
| `region` | | AWS リージョン。省略した場合は ARN のリージョンを使用する |

## 制限事項

- **応答のサイズ**: 1 回の応答は約 1 MB までです。大量の行を取得する場合は、`LIMIT` で分割してください。
- **接続の状態**: 呼び出しごとに別のセッションになります。`SET` による設定は、次のクエリに引き継がれません。
- **トランザクション**: `beginTransaction()` と、単独の文として実行した `START TRANSACTION`、`COMMIT`、`ROLLBACK` は、Data API のトランザクションに変換されます。

API の制限やタイムアウトによる失敗は、専用の例外で判定できます（[エラーを処理する](../queries.md#エラーを処理する)）。

## Aurora PostgreSQL の注意事項

SQL の変換と MySQL との違いは、[PostgreSQL](postgresql.md#mysql-と異なる動作) と同じです。次の点が異なります。

### ゼロ日付

`0000-00-00 00:00:00` は `0001-01-01 00:00:00` として保存され、取得時に元の値に戻されません。ゼロ日付かどうかを判定するコードでは、両方の値を考慮してください。

### スキーマの指定

DSN の `schema` と `search_path` には対応していません。スキーマを指定する場合は、トランザクションの中で、ドライバを直接使用して設定します。`$wpdb->query()` で `SET` を実行しても、設定は反映されません。

```php
$driver = $wpdb->getWriter();

$driver->beginTransaction();
$driver->executeStatement('SET LOCAL search_path TO "tenant_42"');
// この間のクエリは tenant_42 スキーマを使用する
$driver->commit();
```

### 追加した行の ID

`$wpdb` と `DatabaseManager` による `INSERT` では、追加した行の ID を取得できます。ドライバを直接使用した `INSERT` では `0` が返されます。ID が必要な場合は、SQL に `RETURNING id AS "_wppack_insert_id"` を追加してください。
