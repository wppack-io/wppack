# Monitoring component — requirements

English | [日本語](../../ja/components/monitoring/requirements.md)

This page describes the monitoring requirements that are implemented. Requirements that are not implemented are marked "not implemented" and listed at the end under [Requirements not implemented](#requirements-not-implemented).

## Data model

```
Monitoring
  └── Provider (1:N)
        ├── Settings (settings of the bridge)
        └── Metric (1:N)
```

### Provider

A **Provider** represents a monitored service and its connection settings (the `MonitoringProvider` class).

Examples:
- `redis` — ElastiCache Redis via CloudWatch
- `ses` — SES via CloudWatch
- `rds` — RDS / Aurora via CloudWatch
- Providers added from a template, such as a Cloudflare Zone

Each provider has the following fields:

| Field | Type | Description |
|---|---|---|
| `id` | string | Unique ID (for example `redis`, `ses`, `rds`). Alphanumeric characters and `.` `_` `-` are allowed |
| `label` | string | Display name (for example "ElastiCache Redis"). Up to 200 characters |
| `bridge` | string | Bridge that fetches the data (`cloudwatch`, `cloudflare`) |
| `settings` | `ProviderSettings` | Connection settings of the bridge |
| `metrics` | list | Metric definitions |
| `locked` | bool | Registered from code = true, created by a user = false |
| `templateId` | string or null | ID of the template it was created from. Used to synchronize templates |

### Provider settings (per bridge)

The settings depend on the bridge. AWS CloudWatch (`AwsProviderSettings`):

| Field | Type | Required | Description |
|---|---|---|---|
| `region` | string | Required on the settings screen | AWS region (`us-east-1` if empty) |
| `accessKeyId` | string | Optional | IAM access key (standard credentials of AsyncAws if empty) |
| `secretAccessKey` | string | Optional | IAM secret key |

Cloudflare (`CloudflareProviderSettings`):

| Field | Type | Required | Description |
|---|---|---|---|
| `apiToken` | string | Required | Cloudflare API token |
| `hostname` | string | Optional (the settings screen requires a value) | Hostname filter (comma-separated) |

The settings are per provider, not global. Different providers can use different regions and credentials.

### Metric

A **Metric** belongs to a provider and defines what data to fetch (the `MetricDefinition` class).

| Field | Type | Default | Description |
|---|---|---|---|
| `id` | string | | Unique ID (for example `redis.cache_hits`) |
| `label` | string | | Display name (for example "Cache Hits") |
| `description` | string | `''` | Description |
| `namespace` | string | `''` | Namespace (for example `AWS/ElastiCache`) |
| `metricName` | string | `''` | Metric name (for example `CacheHits`) |
| `unit` | string | `Count` | Unit: Count, Percent, Bytes, Seconds and so on |
| `stat` | string | `Average` | Statistic: Average, Sum, Maximum, Minimum, SampleCount |
| `dimensions` | map | `[]` | Key-value pairs (for example `CacheClusterId: xxx`) |
| `periodSeconds` | int | `300` | Interval of the data points |
| `locked` | bool | `false` | Registered from code = true, created by a user = false |

## Registration sources

### 1. Registered from code (locked)

Services that implement `MonitoringProviderInterface` and have the `monitoring.provider` tag register providers and metrics. Providers with `locked: true` are read-only in the UI.

The bundled implementations are the Discovery classes of the CloudWatch bridge. They register a provider only when they find an AWS resource in the configuration of the site:

| Discovery | Provider | Metrics |
|---|---|---|
| `ElastiCacheDiscovery` | `redis` | CacheHits, CacheMisses, CurrConnections, EngineCPUUtilization, DatabaseMemoryUsagePercentage |
| `SesDiscovery` | `ses` | Send, Delivery, Bounce, Complaint, Reject |
| `RdsDiscovery` | `rds` | CPUUtilization, DatabaseConnections, FreeableMemory, FreeStorageSpace, ReadIOPS, WriteIOPS (more for Aurora) |
| `DSQLDiscovery` | `dsql` | ReadDPU, WriteDPU, ComputeDPU, TotalDPU |
| `DynamoDbDiscovery` | `dynamodb` | ConsumedReadCapacityUnits, ConsumedWriteCapacityUnits, ReadThrottleEvents, WriteThrottleEvents, SuccessfulRequestLatency, UserErrors |
| `S3Discovery` | `s3` | BucketSizeBytes, NumberOfObjects |

### 2. Created by users (unlocked)

Users create providers on the Monitoring settings screen by choosing a template. The metrics come from the template. The providers are stored in a network option (`get_site_option()`; `wp_options` on a single site) and can be edited and deleted. On a multisite, only users with the `manage_network_options` capability can see or change them.

Example: choose the "RDS / Aurora" template and enter the DB instance ID, region and credentials. This creates a provider with metrics such as `DatabaseConnections` and `CPUUtilization`.

## Metric catalog per service

These are the metrics used by auto-discovery and the templates. Other metrics can be added to user-created providers with `POST /providers/metrics` of the REST API. Note that "Sync Templates" on the settings screen replaces the metrics with those of the template.

For the templates of other services, see [CloudWatch bridge](./cloudwatch-monitoring.md) and [Cloudflare bridge](./cloudflare-monitoring.md).

### Redis (ElastiCache) — namespace: `AWS/ElastiCache`

| Metric | Stat | Unit | Description |
|---|---|---|---|
| `CacheHits` | Sum | Count | Number of successful cache lookups |
| `CacheMisses` | Sum | Count | Number of unsuccessful cache lookups |
| `CurrConnections` | Average | Count | Number of client connections |
| `EngineCPUUtilization` | Average | Percent | CPU utilization of the engine thread |
| `DatabaseMemoryUsagePercentage` | Average | Percent | Memory usage percentage |

Dimensions: `CacheClusterId`

### SES — namespace: `AWS/SES`

| Metric | Stat | Unit | Description |
|---|---|---|---|
| `Send` | Sum | Count | Emails sent |
| `Delivery` | Sum | Count | Emails delivered successfully |
| `Bounce` | Sum | Count | Hard and soft bounces |
| `Complaint` | Sum | Count | Spam complaints |
| `Reject` | Sum | Count | Rejected sends |

Dimensions: none (account-level metrics). SES is available through auto-discovery only; there is no template.

### RDS — namespace: `AWS/RDS`

| Metric | Stat | Unit | Description |
|---|---|---|---|
| `CPUUtilization` | Average | Percent | CPU usage |
| `DatabaseConnections` | Average | Count | Active connections |
| `FreeableMemory` | Average | Bytes | Available RAM |
| `FreeStorageSpace` | Average | Bytes | Available storage |
| `ReadIOPS` | Average | Count/Second (Count in the template) | Read I/O |
| `WriteIOPS` | Average | Count/Second (Count in the template) | Write I/O |
| `ServerlessDatabaseCapacity` | Average | Count | ACU of Aurora Serverless (Aurora only) |
| `ACUUtilization` | Average | Percent | ACU utilization of Aurora Serverless (Aurora only) |
| `AuroraReplicaLag` | Average | Milliseconds | Replica lag (auto-discovery of Aurora PostgreSQL only) |
| `MaximumUsedTransactionIDs` | Maximum | Count | Maximum used transaction IDs (auto-discovery of Aurora PostgreSQL only) |

Dimensions: `DBInstanceIdentifier` (RDS), `DBClusterIdentifier` (Aurora clusters)

## UI requirements

### Monitoring dashboard

A dense layout with the metrics in one card per provider. Each metric has a description.

**Provider card (example: Redis):**
```
┌─────────────────────────────────────────────────────┐
│ ElastiCache Redis                          [Plugin] │
│ ap-northeast-1 · CacheClusterId: prod-redis-001     │
├─────────────────────────────────────────────────────┤
│ ┌──────────────────┐ ┌──────────────────┐           │
│ │ Cache Hits       │ │ Cache Misses     │           │
│ │ 1.2M             │ │ 3.4K             │           │
│ │ ~~~~~~~~ (spark) │ │ ~~~~~~~~ (spark) │           │
│ └──────────────────┘ └──────────────────┘           │
│ ┌──────────────────┐ ┌──────────────────┐           │
│ │ Engine CPU       │ │ Memory Usage     │           │
│ │ 12.3%            │ │ 45.6%            │           │
│ │ ~~~~~~~~ (spark) │ │ ~~~~~~~~ (spark) │           │
│ └──────────────────┘ └──────────────────┘           │
└─────────────────────────────────────────────────────┘
```

**Contents of a metric card:**
- Metric name (label)
- Value: the total of the period if the statistic is Sum, otherwise the latest data point
- Sparkline (trend over the selected period)
- Description (`description`)
- On error: the error message instead of the description

Clicking a card opens a dialog with the details: a period selector, the latest, average, minimum and maximum values, a chart, and a table of the data points.

**Whole dashboard:**
- The provider cards are stacked vertically
- Header of each card: provider name, region, dimensions of the first metric. Providers registered from code have a "Plugin" badge
- Period selector (1h / 3h / 6h / 12h / 1d / 3d / 7d)
- Refresh button for everything, and the time of the last update
- Without providers: a message that directs the user to the settings screen

### Monitoring settings (another screen of the same admin page)

**Technology:**
- `@wordpress/dataviews` — `DataViews` (table layout) shows the lists of providers and metrics
- `@wordpress/dataviews` — `DataForm` edits a provider
- The navigation of the page switches between Dashboard / Settings

**Provider list (DataViews table):**
- Columns: Label, Provider (bridge), Region, Metrics (count), Source (Plugin / Custom)
- Providers registered from code: "View Details" shows read-only details
- Providers created by users: "Edit" and "Delete"
- Header: "Add Provider", "Sync Templates", and setup guides for the IAM policy and API token

**Editing a provider (DataForm in a modal):**
- When adding: Template, Label, the dimension of the template (for example DB Instance ID), and the settings of the bridge
- When editing: Label and the settings of the bridge. The kind of bridge and the dimensions are read-only
- The metrics are shown in a read-only table

**Restrictions for locked providers:**
- The edit and delete actions exclude them with `isEligible: ( { locked } ) => ! locked`
- All fields of the details form are read-only, and sensitive fields are not shown
- The REST API rejects changes with 403 as well

## Configuration precedence

The settings of auto-discovered providers come from the configuration of each service (`DB_HOST`, `DATABASE_DSN`, `CACHE_DSN`, `MAILER_DSN`, and the storage configuration). There are no constants or environment variables specific to monitoring, and the settings screen cannot override them. To use another region or other credentials, create a provider from a template.

Providers created by users use their stored settings as they are.

## Storage

- Provider settings: network option `wppack_monitoring_providers`
- User-created metrics: part of the provider data
- Providers and metrics registered from code: in memory only (via `MonitoringProviderInterface`)
- Credentials are stored without encryption. Responses of the REST API mask them or leave them out

## Requirements not implemented

- Adding, editing and deleting individual metrics on the settings screen (the REST API is implemented)
- Configuration with PHP constants / environment variables specific to monitoring (`WPPACK_MONITORING_*`)
- Fallback to `AWS_DEFAULT_REGION` when the region is empty (except in the auto-discovery of SES and S3)
- Bridges for Datadog, Azure Monitor and GCP Cloud Monitoring
- Auto-discovery from the configuration of other plugins, such as SqsMessenger and EventBridge Scheduler
- Alert thresholds per metric
