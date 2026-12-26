# Monitoring: CloudWatch bridge

English | [日本語](../../ja/components/monitoring/cloudwatch-monitoring.md)

Fetches metrics from the `GetMetricData` API of AWS CloudWatch. It can also discover AWS resources from the configuration of the site. The bridge name is `cloudwatch`. See [Monitoring](README.md) for how to add targets.

## Installation

```bash
composer require wppack/cloudwatch-monitoring
```

## Setting up the IAM policy

The credentials need the following permission.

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

`cloudwatch:GetMetricData` does not support resource-level restrictions, so `Resource` has to be `"*"`.

## Provider settings

The fields of `AwsProviderSettings`.

| Field | Required | Description |
|---|---|---|
| `region` | Yes in the admin | AWS region. `us-east-1` if empty. `AWS_DEFAULT_REGION` is not read |
| `accessKeyId` | No | IAM access key |
| `secretAccessKey` | No | IAM secret key |

If either the access key or the secret key is empty, the standard credentials of AsyncAws are used (environment variables, shared configuration files, IAM role and so on).

## Auto-discovery

`CloudWatchServiceProvider` finds AWS resources in the configuration of the site and registers `locked` providers for them. If no resource is found, nothing is registered.

| Class (`Discovery\`) | Provider ID | Source |
|---|---|---|
| `RdsDiscovery` | `rds` | The host of `DATABASE_DSN`, or the `DB_HOST` constant if there is no DSN. Detected if the host is `.rds.amazonaws.com`. Aurora if it contains `.cluster-` |
| `DSQLDiscovery` | `dsql` | `DATABASE_DSN` (`dsql://`) or the `DB_HOST` constant is `{id}.dsql.{region}.on.aws` |
| `ElastiCacheDiscovery` | `redis` | The host of `CACHE_DSN` contains `.cache.amazonaws.com` |
| `DynamoDbDiscovery` | `dynamodb` | `CACHE_DSN` is `dynamodb://{region}/{table}`. The table name defaults to `cache` |
| `SesDiscovery` | `ses` | The scheme of `MAILER_DSN` is `ses` or `ses+*` |
| `S3Discovery` | `s3` | The configuration of S3StoragePlugin, otherwise `S3_BUCKET` and `S3_REGION` |

Everything except `DB_HOST` is read from a constant or an environment variable. The discovered providers have the following metrics.

| Provider ID | Metrics |
|---|---|
| `rds`, `redis`, `ses` | [Details of the metrics](#details-of-the-metrics) |
| `dsql` | `ReadDPU`, `WriteDPU`, `ComputeDPU`, `TotalDPU` |
| `dynamodb`, `s3` | Same as the [template](#templates) with that name |

## Templates

They can be chosen when you add a provider on the settings screen of MonitoringPlugin.

| ID | Label | Namespace | Dimensions | Metrics |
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

- CloudFront metrics are kept only in `us-east-1`. If the region of the provider is not `us-east-1`, no data is shown. The `Region` dimension is always `Global`.
- `BucketSizeBytes` of S3 uses `StandardStorage` as `StorageType`. The value is the size of the objects in the S3 Standard storage class. `NumberOfObjects` uses `AllStorageTypes`. Auto-discovery uses the same values.

## Details of the metrics

### ElastiCache (Redis)

The namespace is `AWS/ElastiCache`, and the dimension is `CacheClusterId`.

| Metric | Stat | Unit | Description |
|---|---|---|---|
| `CacheHits` | Sum | Count | Number of successful cache lookups |
| `CacheMisses` | Sum | Count | Number of unsuccessful cache lookups |
| `CurrConnections` | Average | Count | Number of client connections |
| `EngineCPUUtilization` | Average | Percent | CPU utilization of the engine thread |
| `DatabaseMemoryUsagePercentage` | Average | Percent | Memory usage percentage |

### SES

The namespace is `AWS/SES`. The metrics are per account, so there is no dimension. SES is available through auto-discovery only; there is no template.

| Metric | Stat | Unit | Description |
|---|---|---|---|
| `Send` | Sum | Count | Emails sent |
| `Delivery` | Sum | Count | Emails delivered successfully |
| `Bounce` | Sum | Count | Hard and soft bounces |
| `Complaint` | Sum | Count | Spam complaints |
| `Reject` | Sum | Count | Rejected sends |

### RDS and Aurora

The namespace is `AWS/RDS`. The dimension is `DBInstanceIdentifier` for RDS and `DBClusterIdentifier` for Aurora clusters.

| Metric | Stat | Unit | Description |
|---|---|---|---|
| `CPUUtilization` | Average | Percent | CPU usage |
| `DatabaseConnections` | Average | Count | Active connections |
| `FreeableMemory` | Average | Bytes | Available RAM |
| `FreeStorageSpace` | Average | Bytes | Available storage |
| `ReadIOPS` | Average | Count/Second | Read I/O |
| `WriteIOPS` | Average | Count/Second | Write I/O |
| `ServerlessDatabaseCapacity` | Average | Count | ACU of Aurora Serverless (Aurora only) |
| `ACUUtilization` | Average | Percent | ACU utilization of Aurora Serverless (Aurora only) |
| `AuroraReplicaLag` | Average | Milliseconds | Replica lag (auto-discovery of Aurora PostgreSQL only) |
| `MaximumUsedTransactionIDs` | Maximum | Count | Maximum used transaction IDs (auto-discovery of Aurora PostgreSQL only) |

## Metric definition

To add a provider from code, set the following values in `MetricDefinition`.

| Field | Description |
|---|---|
| `namespace` | CloudWatch namespace (for example `AWS/RDS`, `AWS/EC2`) |
| `metricName` | Metric name |
| `dimensions` | Names and values of the dimensions |
| `periodSeconds` | Interval of the data points (default: 300) |
| `unit` | Unit (`Count`, `Percent`, `Bytes` and so on). If not empty, only data recorded with that unit is fetched |
| `stat` | Statistic (`Sum`, `Average`, `Maximum`, `Minimum` and so on) |

The interval of the data points has a lower limit that depends on the time range. If `periodSeconds` is below the limit, the limit is used.

| Time range | Lower limit of the interval |
|---------|--------|
| ≤6 hours | 60 seconds (1 minute) |
| ≤1 day | 300 seconds (5 minutes) |
| ≤3 days | 900 seconds (15 minutes) |
| >3 days | 3600 seconds (1 hour) |
