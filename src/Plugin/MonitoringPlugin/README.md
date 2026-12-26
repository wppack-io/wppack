# wppack/monitoring-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=monitoring_plugin)](https://codecov.io/github/wppack-io/wppack)

WordPress plugin for infrastructure monitoring dashboard. Provides metric cards with sparkline graphs for AWS CloudWatch and Cloudflare Analytics, with auto-discovery of configured AWS services.

## Architecture

MonitoringPlugin is a thin bootstrap layer on top of provider-agnostic monitoring components:

- **Metric collection and caching** is provided by `wppack/monitoring` (`MonitoringCollector`, `MonitoringRegistry`)
- **CloudWatch bridge** is provided by `wppack/cloudwatch-monitoring` (`CloudWatchMetricProvider`)
- **Cloudflare bridge** is provided by `wppack/cloudflare-monitoring` (`CloudflareMetricProvider`)
- **MonitoringPlugin** provides only: plugin bootstrap, admin dashboard page, template sync, Settings UI, and DI service registration. Auto-discovery and the metric templates come from the bridges

## Installation

```bash
composer require wppack/monitoring-plugin wppack/cloudwatch-monitoring
```

`wppack/cloudwatch-monitoring` provides the AWS metrics. Add `wppack/cloudflare-monitoring` for Cloudflare.

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- AWS account with CloudWatch (for AWS metrics)
- Cloudflare account (for Cloudflare analytics)

## Features

### Dashboard

Metric cards with sparkline graphs, grouped by provider. Results are cached for 5 minutes. Configurable time ranges (1h, 3h, 6h, 12h, 1d, 3d, 7d).

### Auto-Discovery

Automatically detects AWS services from existing WPPack plugin configurations:

- **RDS / Aurora** from `DATABASE_DSN` or `DB_HOST` (detects cluster vs instance endpoints)
- **Aurora DSQL** from `DATABASE_DSN` or `DB_HOST`
- **ElastiCache (Redis)** from `CACHE_DSN` (`.cache.amazonaws.com` hosts)
- **DynamoDB** from `CACHE_DSN` (`dynamodb://` scheme)
- **SES** from `MAILER_DSN` (`ses` and `ses+*` schemes)
- **S3** from `STORAGE_DSN` or the saved settings (via S3StoragePlugin)

### Metric Templates

Pre-configured templates for quick provider setup: EC2, ECS, Lambda, RDS, Aurora Cluster, ElastiCache, DynamoDB, ALB, CloudFront, NAT Gateway, S3, SQS, AWS WAF, Cloudflare Zone, Cloudflare WAF.

### Settings

DataViews-based provider management with DataForm editing. Supports template-based provider creation, IAM policy reference, and Cloudflare API token setup guide.

## Configuration

Auto-discovered providers require no additional configuration. For manual providers, configure via the Settings page in WordPress admin.

### IAM Policy

CloudWatch access requires the following IAM policy:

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

### Cloudflare API Token

Cloudflare analytics requires an API Token with the **Account — Account Analytics — Read** and **Zone — Analytics — Read** permissions.

## DI Services

The plugin registers the following services into the container:

| Service | Description |
|---------|-------------|
| `MonitoringDashboardPage` | Admin dashboard page (top-level menu, position 90) |
| `MetricTemplateRegistry` | Metric templates used for the sync |
| `SyncTemplatesController` | REST controller for syncing provider metrics with templates |
| `RdsDiscovery` | Auto-discovers RDS/Aurora from `DATABASE_DSN` or `DB_HOST` |
| `DSQLDiscovery` | Auto-discovers Aurora DSQL from `DATABASE_DSN` or `DB_HOST` |
| `ElastiCacheDiscovery` | Auto-discovers ElastiCache from `CACHE_DSN` |
| `DynamoDbDiscovery` | Auto-discovers DynamoDB from `CACHE_DSN` |
| `SesDiscovery` | Auto-discovers SES from `MAILER_DSN` |
| `S3Discovery` | Auto-discovers S3 from storage configuration |

## Documentation

See [full documentation](../../../docs/plugins/monitoring-plugin.md) for details.

## License

MIT
