# Monitoring の CloudWatch ブリッジ

[English](../../../components/monitoring/cloudwatch-monitoring.md) | 日本語

AWS CloudWatch の `GetMetricData` API からメトリクスを取得します。サイトの設定から AWS リソースを自動検出することもできます。ブリッジ名は `cloudwatch` です。監視対象の追加方法は [Monitoring](README.md) を参照してください。

## インストール

```bash
composer require wppack/cloudwatch-monitoring
```

## IAM ポリシーを設定する

使用する認証情報に、次の権限が必要です。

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

`cloudwatch:GetMetricData` はリソース単位の制限に対応していないため、`Resource` には `"*"` を指定します。

## プロバイダの設定

`AwsProviderSettings` の項目です。

| 項目 | 必須 | 説明 |
|---|---|---|
| `region` | 管理画面では必須 | AWS リージョン。空の場合は `us-east-1`。`AWS_DEFAULT_REGION` は参照しない |
| `accessKeyId` | 任意 | IAM のアクセスキー |
| `secretAccessKey` | 任意 | IAM のシークレットキー |

アクセスキーとシークレットキーのどちらかが空の場合は、AsyncAws の標準の認証情報（環境変数、共有設定ファイル、IAM ロールなど）を使用します。

## 自動検出

`CloudWatchServiceProvider` は、サイトの設定から AWS リソースを検出し、`locked` のプロバイダを登録します。リソースが見つからない場合は、何も登録しません。

| クラス（`Discovery\`） | プロバイダ ID | 検出元 |
|---|---|---|
| `RdsDiscovery` | `rds` | `DATABASE_DSN` のホスト。DSN がない場合は定数 `DB_HOST`。ホストが `.rds.amazonaws.com` の場合に検出する。`.cluster-` を含む場合は Aurora |
| `DSQLDiscovery` | `dsql` | `DATABASE_DSN`（`dsql://`）または定数 `DB_HOST` が `{id}.dsql.{region}.on.aws` |
| `ElastiCacheDiscovery` | `redis` | `CACHE_DSN` のホストが `.cache.amazonaws.com` を含む |
| `DynamoDbDiscovery` | `dynamodb` | `CACHE_DSN` が `dynamodb://{region}/{table}`。テーブル名を省略した場合は `cache` |
| `SesDiscovery` | `ses` | `MAILER_DSN` のスキームが `ses` または `ses+*` |
| `S3Discovery` | `s3` | S3StoragePlugin の設定。ない場合は `S3_BUCKET` と `S3_REGION` |

`DB_HOST` 以外は、定数または環境変数から取得します。検出したプロバイダのメトリクスは次のとおりです。

| プロバイダ ID | メトリクス |
|---|---|
| `rds`、`redis`、`ses` | [メトリクスの内容](#メトリクスの内容) |
| `dsql` | `ReadDPU`, `WriteDPU`, `ComputeDPU`, `TotalDPU` |
| `dynamodb`、`s3` | 同名の[テンプレート](#テンプレート)と同じ |

## テンプレート

MonitoringPlugin の設定画面で、プロバイダの追加時に選択できます。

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

- CloudFront のメトリクスは `us-east-1` にだけ保存されます。プロバイダのリージョンに `us-east-1` を指定しないと、データは表示されません。ディメンションの `Region` は常に `Global` です。
- S3 の `BucketSizeBytes` は、`StorageType` に `StandardStorage` を使用します。値は、S3 標準ストレージクラスのオブジェクトのサイズです。`NumberOfObjects` は `AllStorageTypes` を使用します。自動検出でも同じ値を使用します。

## メトリクスの内容

### ElastiCache（Redis）

名前空間は `AWS/ElastiCache`、ディメンションは `CacheClusterId` です。

| メトリクス | 統計 | 単位 | 説明 |
|---|---|---|---|
| `CacheHits` | Sum | Count | 成功したキャッシュ参照の数 |
| `CacheMisses` | Sum | Count | 失敗したキャッシュ参照の数 |
| `CurrConnections` | Average | Count | クライアント接続数 |
| `EngineCPUUtilization` | Average | Percent | エンジンスレッドの CPU 使用率 |
| `DatabaseMemoryUsagePercentage` | Average | Percent | メモリ使用率 |

### SES

名前空間は `AWS/SES` です。アカウント単位のメトリクスのため、ディメンションはありません。自動検出だけに対応しており、テンプレートはありません。

| メトリクス | 統計 | 単位 | 説明 |
|---|---|---|---|
| `Send` | Sum | Count | 送信したメール |
| `Delivery` | Sum | Count | 配信に成功したメール |
| `Bounce` | Sum | Count | ハードバウンスとソフトバウンス |
| `Complaint` | Sum | Count | 迷惑メールの報告 |
| `Reject` | Sum | Count | 拒否された送信 |

### RDS と Aurora

名前空間は `AWS/RDS` です。ディメンションは、RDS では `DBInstanceIdentifier`、Aurora のクラスターでは `DBClusterIdentifier` です。

| メトリクス | 統計 | 単位 | 説明 |
|---|---|---|---|
| `CPUUtilization` | Average | Percent | CPU 使用率 |
| `DatabaseConnections` | Average | Count | アクティブな接続数 |
| `FreeableMemory` | Average | Bytes | 利用可能な RAM |
| `FreeStorageSpace` | Average | Bytes | 利用可能なストレージ |
| `ReadIOPS` | Average | Count/Second | 読み取り I/O |
| `WriteIOPS` | Average | Count/Second | 書き込み I/O |
| `ServerlessDatabaseCapacity` | Average | Count | Aurora Serverless の ACU（Aurora のみ） |
| `ACUUtilization` | Average | Percent | Aurora Serverless の ACU 使用率（Aurora のみ） |
| `AuroraReplicaLag` | Average | Milliseconds | レプリカ遅延（Aurora PostgreSQL の自動検出のみ） |
| `MaximumUsedTransactionIDs` | Maximum | Count | 使用済みトランザクション ID の最大値（Aurora PostgreSQL の自動検出のみ） |

## メトリクスの定義

コードからプロバイダを追加する場合は、`MetricDefinition` に次の値を指定します。

| 項目 | 説明 |
|---|---|
| `namespace` | CloudWatch の名前空間（例: `AWS/RDS`、`AWS/EC2`） |
| `metricName` | メトリクス名 |
| `dimensions` | ディメンションの名前と値 |
| `periodSeconds` | データポイントの間隔（デフォルト: 300） |
| `unit` | 単位（`Count`、`Percent`、`Bytes` など）。空でない場合は、その単位で記録されたデータだけを取得する |
| `stat` | 統計の種類（`Sum`、`Average`、`Maximum`、`Minimum` など） |

データポイントの間隔には、期間に応じた下限があります。`periodSeconds` が下限より小さい場合は、下限を使用します。

| 時間範囲 | 間隔の下限 |
|---------|--------|
| ≤6 時間 | 60 秒（1 分） |
| ≤1 日 | 300 秒（5 分） |
| ≤3 日 | 900 秒（15 分） |
| >3 日 | 3600 秒（1 時間） |
