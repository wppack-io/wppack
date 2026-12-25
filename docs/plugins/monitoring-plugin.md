# MonitoringPlugin

English | [日本語](../ja/plugins/monitoring-plugin.md)

A WordPress plugin that provides an infrastructure monitoring dashboard. It fetches and displays metrics from AWS CloudWatch and Cloudflare Analytics.

## Overview

- A dashboard of AWS CloudWatch / Cloudflare Analytics metrics (results are cached for 5 minutes and can be refreshed manually)
- Automatic detection of AWS services from the settings of the WPPack plugins (auto-discovery)
- Settings UI based on DataViews / DataForm
- Easy addition of providers with a template system
- Metric cards per provider (with sparkline charts)
- Configurable time range (1h, 3h, 6h, 12h, 1d, 3d, 7d)

## Architecture

### Packages

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    subgraph plugin["MonitoringPlugin (wppack/monitoring-plugin)"]
        direction TB
        ui["Dashboard UI<br/>(React + WordPress Components)"]
        sync["Metric Templates (sync)"]
        di["DI Service Registration"]
    end
    subgraph monitoring["Monitoring (wppack/monitoring)"]
        direction TB
        registry["MonitoringRegistry<br/>(provider collection)"]
        collector["MonitoringCollector<br/>(query + cache)"]
        store["MonitoringStore<br/>(network option persistence)"]
        rest["REST API Controllers"]
    end
    subgraph bridges["Bridges"]
        direction TB
        cw["<b>CloudWatchMetricProvider</b><br/>(wppack/cloudwatch-monitoring)<br/>async-aws/cloud-watch<br/>Metric Templates (RDS, Lambda, etc.)<br/>Auto-Discovery (RDS, DSQL, ElastiCache, DynamoDB, SES, S3)"]
        cf["<b>CloudflareMetricProvider</b><br/>(wppack/cloudflare-monitoring)<br/>Cloudflare GraphQL API<br/>Metric Templates (Zone, WAF)"]
    end
    plugin --> monitoring --> bridges
```

### Layers

```
src/Plugin/MonitoringPlugin/
├── wppack-monitoring.php          # Plugin entry point
├── src/
│   ├── MonitoringPlugin.php       # DI container setup
│   ├── Admin/
│   │   └── MonitoringDashboardPage.php  # Admin page registration
│   ├── DependencyInjection/
│   │   └── MonitoringPluginServiceProvider.php  # Service registration
│   ├── Rest/
│   │   └── SyncTemplatesController.php  # Template sync
│   └── Template/
│       ├── MetricTemplateRegistry.php  # Template definitions used for the sync
│       └── MetricTemplate.php     # Template data class
├── routes/                        # Entry of each screen (dashboard, settings)
└── ui/                            # React frontend
    ├── MonitoringPage.jsx         # Shared layout
    ├── dashboard/                 # Metric display
    └── settings/                  # Provider management
```

## Dependencies

| Package | Purpose |
|-----------|------|
| `wppack/monitoring` | Metric collection, cache, REST API |
| `wppack/cloudwatch-monitoring` | AWS CloudWatch metrics and auto-discovery (install it separately) |
| `wppack/cloudflare-monitoring` | Cloudflare analytics (install it separately if you use Cloudflare) |
| `wppack/kernel` | Plugin bootstrap |
| `wppack/dependency-injection` | DI container |
| `wppack/hook` | WordPress hook management |
| `wppack/admin`, `wppack/rest`, `wppack/role`, `wppack/site`, `wppack/http-foundation` | Admin page and REST API |

The bridges are not in `require` of `composer.json`, so install them together with the plugin:

```bash
composer require wppack/monitoring-plugin wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

Without `wppack/cloudwatch-monitoring`, there are no CloudWatch metrics and no auto-discovery.

## Auto-Discovery

The classes of `wppack/cloudwatch-monitoring` (`WPPack\Component\Monitoring\Bridge\CloudWatch\Discovery\`) detect AWS services from your existing configuration. A detected provider is registered as locked, with "Plugin" as its source, and cannot be edited or deleted.

| Discovery | Detected from | Logic |
|-----------|--------|-------------|
| `RdsDiscovery` | `DB_HOST` | Detects hosts of `.rds.amazonaws.com`; `.cluster-` tells Aurora from RDS. PostgreSQL is assumed when the scheme of `DATABASE_DSN` is `pgsql` |
| `DSQLDiscovery` | `DATABASE_DSN` / `DB_HOST` | Detects Aurora DSQL endpoints (`{id}.dsql.{region}.on.aws`) |
| `ElastiCacheDiscovery` | `CACHE_DSN` | Assumes ElastiCache when the host contains `.cache.amazonaws.com` |
| `DynamoDbDiscovery` | `CACHE_DSN` | Detects the table name and region from `dynamodb://{region}/{table}` |
| `SesDiscovery` | `MAILER_DSN` | Detects SES from the `ses` / `ses+*` schemes |
| `S3Discovery` | Storage settings | Detects the bucket name and region from the settings of S3StoragePlugin; without them, from `S3_BUCKET` / `WPPACK_S3_BUCKET` and `S3_REGION` / `WPPACK_S3_REGION` as constants or environment variables |

`DB_HOST` is read from the constant, and `DATABASE_DSN`, `CACHE_DSN` and `MAILER_DSN` from constants or environment variables. A DSN saved on the settings page of the cache or mail plugin is not used for detection.

The region is determined as follows. If you get no metrics, add a provider with the correct region from a template:

- SES: The `region` option of the DSN, or the host when it is `email.{region}.amazonaws.com`; otherwise `$_ENV['AWS_DEFAULT_REGION']`, or `us-east-1` without it
- ElastiCache: The part of the host name just before `.cache.amazonaws.com` (`apne1` is `ap-northeast-1`)

## Metric templates

Templates make it easy to add providers. Each template has recommended metrics predefined. The templates are provided by `getTemplates()` of each bridge.

### AWS CloudWatch

| Template | Dimension | Metrics |
|-------------|---------------|-------------|
| EC2 | InstanceId | 4 |
| ECS | ClusterName | 2 |
| Lambda | FunctionName | 4 |
| RDS / Aurora | DBInstanceIdentifier | 6 |
| Aurora Cluster | DBClusterIdentifier | 6 |
| ElastiCache (Redis) | CacheClusterId | 5 |
| DynamoDB | TableName | 6 |
| ALB | LoadBalancer | 7 |
| CloudFront | DistributionId | 4 |
| NAT Gateway | NatGatewayId | 5 |
| S3 | BucketName | 2 |
| SQS | QueueName | 3 |
| AWS WAF | WebACL | 3 |

The metrics of CloudFront are only in `us-east-1`. Choose that region for the provider.

### Cloudflare

| Template | Dimension | Metrics |
|-------------|---------------|-------------|
| Cloudflare Zone | ZoneId | 12 |
| Cloudflare WAF | ZoneId | 4 |

## REST API

All endpoints are in the `wppack/v1/monitoring` namespace and require the `manage_options` capability. On multisite, `manage_network_options` is also required. The metrics are those of infrastructure shared by the network, so administrators of a single site can neither see nor change them.

On multisite, there is one set of providers for the whole network (network option `wppack_monitoring_providers`), and the dashboard is in the network admin. Providers saved per site by an earlier version are not read; create them again.

| Method | Path | Description |
|---------|------|------|
| GET | `/metrics` | Gets the metric data (period parameter: 1–168 hours) |
| POST | `/refresh` | Forces a refresh of the metrics (same period parameter as `/metrics`) |
| GET | `/providers` | Lists the providers |
| POST | `/providers` | Adds a provider |
| PUT | `/providers` | Updates a provider (not locked ones) |
| DELETE | `/providers` | Deletes a provider (not locked ones) |
| POST | `/providers/metrics` | Adds a metric to a provider (not locked ones) |
| PUT | `/providers/metrics` | Updates a metric (not locked ones) |
| DELETE | `/providers/metrics` | Deletes a metric (not locked ones) |
| POST | `/sync-templates` | Syncs the metric definitions from the templates (locked providers are excluded) |

`period` defaults to 3 hours.

## Configuration

### IAM policy (AWS CloudWatch)

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "WPPackMonitoring",
      "Effect": "Allow",
      "Action": "cloudwatch:GetMetricData",
      "Resource": "*"
    }
  ]
}
```

`cloudwatch:GetMetricData` does not support resource-level restrictions, so Resource must be `"*"`.

### Cloudflare API token

1. In the Cloudflare dashboard, go to **My Profile → API Tokens**
2. Select **Create Custom Token**
3. Set the permissions:
   - Account — Account Analytics — Read
   - Zone — Analytics — Read
4. Select the Account Resources / Zone Resources and create the token

One API token can be shared by several providers (Zone analytics, WAF, etc.). Set the Hostname of a provider to limit it to the data of that host name (separate several with commas; wildcards are not supported).

## Admin page

The page is under the top-level "Monitoring" menu (position 90) of the WordPress admin.

- **Dashboard** tab: Shows the metric cards
- **Settings** tab: Provider management with a DataViews table
  - Add a provider from a template (grouped by AWS CloudWatch / Cloudflare)
  - Edit with DataForm (credentials, dimensions, metrics)
  - "Sync Templates" brings the metric definitions of the providers you added in line with the current templates
  - Automatically detected providers are shown read-only

When `wp_get_environment_type()` is `local`, sample providers with mock data are shown as well.

## Related documentation

- [Monitoring component](../components/monitoring/README.md)
- [CloudWatch Monitoring bridge](../components/monitoring/cloudwatch-monitoring.md)
- [Cloudflare Monitoring bridge](../components/monitoring/cloudflare-monitoring.md)
