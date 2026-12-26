# Monitoring specification

English | [日本語](../../ja/components/monitoring/requirements.md)

The fields of providers and metrics, how they are registered, and the admin screens. See [Monitoring](README.md) for how to use it.

## Data model

```
Monitoring
  └── Provider (1:N)
        ├── Settings
        └── Metric (1:N)
```

### Provider

A monitored service and its connection settings (the `MonitoringProvider` class). The region and credentials are set per provider.

| Field | Type | Description |
|---|---|---|
| `id` | string | Unique ID (for example `redis`, `ses`, `rds`). Alphanumeric characters and `.` `_` `-` are allowed |
| `label` | string | Display name (for example "ElastiCache Redis"). Up to 200 characters |
| `bridge` | string | Bridge that fetches the data (`cloudwatch`, `cloudflare`) |
| `settings` | `ProviderSettings` | Connection settings of the bridge |
| `metrics` | list | Metric definitions |
| `locked` | bool | `true` if registered from code, `false` if created in the admin |
| `templateId` | string / null | ID of the template it was created from. Used to synchronize templates |

The fields of `settings` differ between [CloudWatch](cloudwatch-monitoring.md#provider-settings) and [Cloudflare](cloudflare-monitoring.md#provider-settings).

### Metric

The definition of the data to fetch (the `MetricDefinition` class).

| Field | Type | Default | Description |
|---|---|---|---|
| `id` | string | (required) | Unique ID (for example `redis.cache_hits`) |
| `label` | string | (required) | Display name (for example "Cache Hits") |
| `description` | string | `''` | Description |
| `namespace` | string | `''` | Namespace (for example `AWS/ElastiCache`) |
| `metricName` | string | `''` | Metric name (for example `CacheHits`) |
| `unit` | string | `Count` | Unit: Count, Percent, Bytes, Seconds and so on |
| `stat` | string | `Average` | Statistic: Average, Sum, Maximum, Minimum, SampleCount |
| `dimensions` | map | `[]` | Key-value pairs (for example `CacheClusterId: xxx`) |
| `periodSeconds` | int | `300` | Interval of the data points |
| `locked` | bool | `false` | `true` if registered from code, `false` if created in the admin |

## Registering providers

| How | Can be changed | Storage |
|---|---|---|
| From code (`MonitoringProviderInterface`), including the [auto-discovery](cloudwatch-monitoring.md#auto-discovery) of CloudWatch | Not if `locked` is `true` | Not stored |
| Created from a template in the admin | Yes | Network option `wppack_monitoring_providers` (`wp_options` on a single site), including the metrics |

- The settings of auto-discovered providers come from `DATABASE_DSN`, `DB_HOST`, `CACHE_DSN`, `MAILER_DSN` and the storage configuration. There are no constants or environment variables specific to Monitoring, and the settings cannot be changed in the admin. To use another region or other credentials, create a provider from a template.
- Credentials are stored without encryption. The responses of the REST API mask them or leave them out.
- On a multisite, only users with the `manage_network_options` capability can see or change providers.

For example, choose the "RDS / Aurora" template and enter the DB instance ID, region and credentials to create a provider with metrics such as `DatabaseConnections` and `CPUUtilization`. See [CloudWatch](cloudwatch-monitoring.md#templates) and [Cloudflare](cloudflare-monitoring.md#templates) for the templates.

Metrics that are not in a template can be added with `POST /providers/metrics` of the REST API. Note that "Sync Templates" in the admin replaces metrics that differ from the template with those of the template.

## Admin screens

MonitoringPlugin shows them in the top-level menu "Monitoring". On a multisite, they are in the network admin.

### Dashboard

The metrics are shown in one card per provider.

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

| Item | Content |
|---|---|
| Heading | Provider name, region, dimensions of the first metric. Providers registered from code are marked "Plugin" |
| Value of a metric | The total of the period if the statistic is `Sum`, otherwise the latest value |
| Chart | The trend over the selected period |
| Description | `description` of the metric, or the error message if fetching failed |

- The period can be 1, 3, 6 or 12 hours, or 1, 3 or 7 days.
- The refresh button updates all metrics. The time of the last update is shown.
- Selecting a metric shows a period selector, the latest, average, minimum and maximum values, a chart, and a table of the data points.
- Without providers, a message directs the user to the settings screen.

### Settings

The list of providers shows the label, bridge, region, number of metrics and source (Plugin or Custom).

| Action | Content |
|---|---|
| Add Provider | Enter the template, label, dimension of the template (for example DB Instance ID) and settings of the bridge |
| Edit | Change the label and the settings of the bridge. The kind of bridge and the dimensions cannot be changed |
| Delete | Delete the provider |
| View Details | Show a `locked` provider. Sensitive settings are not shown |
| Sync Templates | Apply the templates to the providers |

Setup guides for the IAM policy and the API token are available too. The metrics are shown in a read-only table. The lists and tables use `DataViews` of `@wordpress/dataviews`, and the forms use `DataForm`.

## Requirements not implemented

- Adding, changing and deleting individual metrics on the settings screen (the REST API is implemented)
- Configuration with PHP constants and environment variables specific to Monitoring (`WPPACK_MONITORING_*`)
- Reading `AWS_DEFAULT_REGION` when the region is empty (except in the auto-discovery of SES and S3)
- Bridges for Datadog, Azure Monitor and GCP Cloud Monitoring
- Auto-discovery from the configuration of other plugins, such as SqsMessenger and EventBridge Scheduler
- Alert thresholds per metric
- Periodic execution of [bridges that collect and store data](architecture.md#services-that-do-not-store-metrics)
- An overview in a WordPress dashboard widget
