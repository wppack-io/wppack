# CloudWatch Monitoring bridge

English | [日本語](../../ja/components/monitoring/cloudwatch-monitoring.md)

An implementation of `MetricProviderInterface` that fetches metrics with the AWS CloudWatch GetMetricData API.

## Package information

| Item | Value |
|------|-----|
| Package | `wppack/cloudwatch-monitoring` |
| Bridge name | `cloudwatch` |
| Dependencies | `wppack/monitoring`, `wppack/dsn`, `async-aws/cloud-watch` |

```bash
composer require wppack/cloudwatch-monitoring
```

## Overview

`CloudWatchMetricProvider` calls the `GetMetricData` API of AWS CloudWatch and returns the metric data as `MetricResult` objects. It supports credentials per provider (access key / secret key). If either is empty, it uses the standard credentials of AsyncAws (environment variables, shared configuration files, IAM role and so on). Clients are cached per combination of region and access key.

## Adaptive period resolution

The time range sets a lower limit for the granularity of the data points. The actual period is the larger of this limit and `periodSeconds` of the metric definition (default: 300).

| Time range | Lower limit of the period |
|---------|--------|
| ≤6 hours | 60 seconds (1 minute) |
| ≤1 day | 300 seconds (5 minutes) |
| ≤3 days | 900 seconds (15 minutes) |
| >3 days | 3600 seconds (1 hour) |

## IAM policy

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

`cloudwatch:GetMetricData` does not support resource-level restrictions, so Resource has to be `"*"`.

## Provider settings

| Field | Type | Description |
|-----------|-----|------|
| `region` | string | AWS region (`us-east-1` if empty; `AWS_DEFAULT_REGION` is not read) |
| `accessKeyId` | string (sensitive) | AWS access key (standard credentials if omitted) |
| `secretAccessKey` | string (sensitive) | AWS secret key (standard credentials if omitted) |

## Metric definition

| Field | Description |
|-----------|------|
| `namespace` | CloudWatch namespace (for example `AWS/RDS`, `AWS/EC2`) |
| `metricName` | Metric name |
| `dimensions` | Key-value pairs of the dimensions |
| `periodSeconds` | Period of the data points (default: 300; the lower limit for the time range applies if it is larger) |
| `unit` | Unit (`Count`, `Percent`, `Bytes` and so on). If not empty, it is passed as `Unit` of GetMetricData, and only data recorded with that unit is returned |
| `stat` | Statistic (Sum, Average, Maximum, Minimum and so on) |

## Templates

The templates returned by `getTemplates()`. They are used to add a provider on the settings screen of MonitoringPlugin.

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

The `Region` dimension of CloudFront is always `Global`, and AWS keeps its metrics only in `us-east-1`: choose that region for the provider, or it shows no data. `BucketSizeBytes` of S3 uses the `StorageType` `StandardStorage`, so it is the size of the objects in the S3 Standard storage class. `NumberOfObjects` uses `AllStorageTypes`. Auto-discovery of S3 uses the same values.

## Auto-discovery

`CloudWatchServiceProvider` (`WPPack\Component\Monitoring\Bridge\CloudWatch\DependencyInjection`) registers the following classes, which find AWS resources in the configuration of the site and register providers for them. The providers they find have `locked: true`.

| Class (`Discovery\`) | Provider ID | Source |
|----------------------|--------------|--------|
| `RdsDiscovery` | `rds` | The `DB_HOST` constant is a `.rds.amazonaws.com` host. Aurora if it contains `.cluster-` |
| `DSQLDiscovery` | `dsql` | `DATABASE_DSN` (`dsql://`, constant or environment variable) or the `DB_HOST` constant is `{id}.dsql.{region}.on.aws` |
| `ElastiCacheDiscovery` | `redis` | The host of `CACHE_DSN` (constant or environment variable) contains `.cache.amazonaws.com` |
| `DynamoDbDiscovery` | `dynamodb` | `CACHE_DSN` is `dynamodb://{region}/{table}` (the table name defaults to `cache`) |
| `SesDiscovery` | `ses` | The scheme of `MAILER_DSN` (constant or `$_ENV`) is `ses` or `ses+*` |
| `S3Discovery` | `s3` | Configuration of S3StoragePlugin, otherwise `S3_BUCKET` / `WPPACK_S3_BUCKET` and `S3_REGION` / `WPPACK_S3_REGION` (constant or `$_ENV`) |

See [MonitoringPlugin](../../plugins/monitoring-plugin.md) for details.
