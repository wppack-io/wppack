# CloudWatch Monitoring ブリッジ

[English](../../../components/monitoring/cloudwatch-monitoring.md) | 日本語

AWS CloudWatch GetMetricData API を使用してメトリクスを取得する `MetricProviderInterface` 実装。

## パッケージ情報

| 項目 | 値 |
|------|-----|
| パッケージ | `wppack/cloudwatch-monitoring` |
| ブリッジ名 | `cloudwatch` |
| 依存 | `wppack/monitoring`, `wppack/dsn`, `async-aws/cloud-watch` |

```bash
composer require wppack/cloudwatch-monitoring
```

## 概要

`CloudWatchMetricProvider` は AWS CloudWatch の `GetMetricData` API を呼び出し、メトリクスデータを `MetricResult` オブジェクトとして返します。プロバイダごとの認証情報（Access Key / Secret Key）に対応し、どちらかが空なら AsyncAws の標準の認証情報（環境変数、共有設定ファイル、IAM ロールなど）を使います。クライアントはリージョンとアクセスキーの組ごとにキャッシュします。

## 適応的な期間解像度

時間範囲に応じてデータポイントの粒度の下限が決まります。実際の Period は、この下限とメトリクス定義の `periodSeconds`（デフォルト: 300）の大きい方です。

| 時間範囲 | Period の下限 |
|---------|--------|
| ≤6 時間 | 60 秒（1 分） |
| ≤1 日 | 300 秒（5 分） |
| ≤3 日 | 900 秒（15 分） |
| >3 日 | 3600 秒（1 時間） |

## IAM ポリシー

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": "cloudwatch:GetMetricData",
      "Resource": "*"
    }
  ]
}
```

`cloudwatch:GetMetricData` はリソースレベルの制限をサポートしないため、Resource は `"*"` にする必要があります。

## プロバイダ設定

| フィールド | 型 | 説明 |
|-----------|-----|------|
| `region` | string | AWS リージョン（空なら `us-east-1`。`AWS_DEFAULT_REGION` は参照しない） |
| `accessKeyId` | string (sensitive) | AWS アクセスキー（省略時は標準の認証情報） |
| `secretAccessKey` | string (sensitive) | AWS シークレットキー（省略時は標準の認証情報） |

## メトリクス定義

| フィールド | 説明 |
|-----------|------|
| `namespace` | CloudWatch 名前空間（例: `AWS/RDS`, `AWS/EC2`） |
| `metricName` | メトリクス名 |
| `dimensions` | ディメンション Key-Value ペア |
| `periodSeconds` | データポイント期間（デフォルト: 300。時間範囲に応じた下限より小さければ下限を使う） |
| `unit` | 単位（`Count`, `Percent`, `Bytes` など）。空でなければ GetMetricData の `Unit` に渡し、その単位で記録されたデータだけを取得する |
| `stat` | 統計タイプ（Sum, Average, Maximum, Minimum など） |

## テンプレート

`getTemplates()` が返すテンプレートです。MonitoringPlugin の設定画面でプロバイダを追加するときに使います。

| ID | ラベル | 名前空間 | ディメンション | メトリクス |
|----|--------|---------|---------------|-----------|
| `ec2` | EC2 | `AWS/EC2` | `InstanceId` | `CPUUtilization`, `NetworkIn`, `NetworkOut`, `StatusCheckFailed` |
| `ecs` | ECS | `AWS/ECS` | `ClusterName` | `CPUUtilization`, `MemoryUtilization` |
| `lambda` | Lambda | `AWS/Lambda` | `FunctionName` | `Invocations`, `Duration`, `Errors`, `Throttles` |
| `rds` | RDS / Aurora | `AWS/RDS` | `DBInstanceIdentifier` | `CPUUtilization`, `DatabaseConnections`, `FreeableMemory`, `FreeStorageSpace`, `ReadIOPS`, `WriteIOPS` |
| `aurora-cluster` | Aurora Cluster | `AWS/RDS` | `DBClusterIdentifier` | `CPUUtilization`, `DatabaseConnections`, `FreeableMemory`, `ServerlessDatabaseCapacity`, `ACUUtilization`, `VolumeBytesUsed` |
| `elasticache` | ElastiCache (Redis) | `AWS/ElastiCache` | `CacheClusterId` | `CacheHits`, `CacheMisses`, `CurrConnections`, `EngineCPUUtilization`, `DatabaseMemoryUsagePercentage` |
| `dynamodb` | DynamoDB | `AWS/DynamoDB` | `TableName` | `ConsumedReadCapacityUnits`, `ConsumedWriteCapacityUnits`, `ReadThrottleEvents`, `WriteThrottleEvents`, `SuccessfulRequestLatency`, `UserErrors` |
| `alb` | ALB | `AWS/ApplicationELB` | `LoadBalancer` | `TargetResponseTime`, `RequestCount`, `HTTPCode_Target_2XX_Count`, `HTTPCode_Target_4XX_Count`, `HTTPCode_Target_5XX_Count`, `HealthyHostCount`, `UnHealthyHostCount` |
| `cloudfront` | CloudFront | `AWS/CloudFront` | `DistributionId`, `Region` | `Requests`, `BytesDownloaded`, `4xxErrorRate`, `5xxErrorRate` |
| `natgw` | NAT Gateway | `AWS/NATGateway` | `NatGatewayId` | `BytesOutToDestination`, `BytesInFromDestination`, `PacketsDropCount`, `ErrorPortAllocation`, `ActiveConnectionCount` |
| `s3` | S3 | `AWS/S3` | `BucketName`, `StorageType` | `BucketSizeBytes`, `NumberOfObjects` |
| `sqs` | SQS | `AWS/SQS` | `QueueName` | `NumberOfMessagesSent`, `ApproximateNumberOfMessagesVisible`, `ApproximateAgeOfOldestMessage` |
| `aws-waf` | AWS WAF | `AWS/WAFV2` | `WebACL`, `Rule` | `AllowedRequests`, `BlockedRequests`, `CountedRequests` |

CloudFront のディメンション `Region` は常に `Global` で、メトリクスは `us-east-1` にしかありません。プロバイダーのリージョンに `us-east-1` を選ばないと、データは表示されません。S3 の `BucketSizeBytes` は `StorageType` に `StandardStorage` を使うため、S3 標準ストレージクラスのオブジェクトのサイズです。`NumberOfObjects` は `AllStorageTypes` を使います。S3 の自動検出も同じ値を使います。

## 自動検出（Auto-Discovery）

`CloudWatchServiceProvider`（`WPPack\Component\Monitoring\Bridge\CloudWatch\DependencyInjection`）は、サイトの設定から AWS リソースを見つけてプロバイダを登録する次のクラスを登録します。見つけたプロバイダは `locked: true` です。

| クラス（`Discovery\`） | プロバイダ ID | 検出元 |
|----------------------|--------------|--------|
| `RdsDiscovery` | `rds` | 定数 `DB_HOST` が `.rds.amazonaws.com` のホスト。`.cluster-` を含めば Aurora |
| `DSQLDiscovery` | `dsql` | `DATABASE_DSN`（`dsql://`。定数または環境変数）または定数 `DB_HOST` が `{id}.dsql.{region}.on.aws` |
| `ElastiCacheDiscovery` | `redis` | `CACHE_DSN`（定数または環境変数）のホストが `.cache.amazonaws.com` を含む |
| `DynamoDbDiscovery` | `dynamodb` | `CACHE_DSN` が `dynamodb://{region}/{table}`（テーブル名の省略時は `cache`） |
| `SesDiscovery` | `ses` | `MAILER_DSN`（定数または `$_ENV`）のスキームが `ses` または `ses+*` |
| `S3Discovery` | `s3` | S3StoragePlugin の設定。なければ `S3_BUCKET` / `WPPACK_S3_BUCKET` と `S3_REGION` / `WPPACK_S3_REGION`（定数または `$_ENV`） |

詳しくは [MonitoringPlugin](../../plugins/monitoring-plugin.md) を参照してください。
