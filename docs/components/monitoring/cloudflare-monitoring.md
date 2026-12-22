# Cloudflare Monitoring bridge

English | [日本語](../../ja/components/monitoring/cloudflare-monitoring.md)

An implementation of `MetricProviderInterface` that fetches metrics with the Cloudflare GraphQL Analytics API.

## Package information

| Item | Value |
|------|-----|
| Package | `wppack/cloudflare-monitoring` |
| Bridge name | `cloudflare` |
| Dependencies | `wppack/monitoring` |

```bash
composer require wppack/cloudflare-monitoring
```

No external Cloudflare SDK is needed. The API is called with `wp_remote_post()` of WordPress.

## Overview

`CloudflareMetricProvider` calls the GraphQL Analytics API of Cloudflare to get the metrics of zone analytics and WAF events. It builds the GraphQL query dynamically from the configured metrics and requests only the fields it needs.

## Supported metrics

### Zone Analytics (CDN metrics)

| Metric | Description |
|-----------|------|
| `requests` | Total HTTP requests |
| `cachedRequests` | Requests served from cache |
| `cacheRate` | Cache rate (cachedRequests / requests × 100, computed automatically) |
| `bandwidth` | Total data transfer |
| `cachedBandwidth` | Data transfer served from cache |
| `threats` | Blocked threats |
| `pageViews` | Page views |
| `uniques` | Unique visitors |
| `status2xx` / `status3xx` / `status4xx` / `status5xx` | Number of responses by HTTP status code |

### WAF events

| Metric | Description |
|-----------|------|
| `wafTotal` | Total firewall events |
| `wafBlocked` | Blocked requests |
| `wafChallenged` | Requests that were given a JS challenge |
| `wafManagedChallenge` | Requests that were given a managed challenge |

A `metricName` that is not in the tables is requested as it is, as a field name of `sum` in Zone Analytics.

## Adaptive time resolution

The dataset and granularity depend on the time range.

| Time range | Zone Analytics | WAF events |
|---------|----------------|-------------|
| ≤6 hours | 1 minute (`httpRequests1mGroups`) | 5 minutes |
| ≤12 hours | 15 minutes (`httpRequests1mGroups`) | 15 minutes |
| ≤24 hours | 1 hour (`httpRequests1hGroups`) | 15 minutes |
| >24 hours | 1 hour (`httpRequests1hGroups`) | 1 hour |

WAF events always come from `firewallEventsAdaptiveGroups`.

Long ranges (>3 days) are split into chunks of 3 days to prevent API timeouts.

## API token setup

The Cloudflare API token needs the following permissions:

- **Account** — Account Analytics — Read
- **Zone** — Analytics — Read

One token can be shared by several providers (zone analytics, WAF and so on).

## Provider settings

| Field | Type | Description |
|-----------|-----|------|
| `apiToken` | string (sensitive) | Cloudflare API token. Nothing is fetched if it is empty |
| `hostname` | string | Limits the data to this hostname. Separate several with commas; wildcards are not supported. All hostnames if empty |

## Metric definition

| Field | Description |
|-----------|------|
| `metricName` | Metric name (an ID from the supported metrics above) |
| `dimensions['ZoneId']` | Cloudflare Zone ID |
| `stat` | Statistic. It is only attached to the result and does not change the query |

The first `ZoneId` found in the metrics of the provider is used. One provider can fetch the data of one zone.

## Templates

The templates returned by `getTemplates()`. They are used to add a provider on the settings screen of MonitoringPlugin.

| ID | Label | Dimension | Metrics |
|----|--------|---------------|-----------|
| `cloudflare-zone` | Cloudflare Zone | `ZoneId` | The 12 Zone Analytics metrics above |
| `cloudflare-waf` | Cloudflare WAF | `ZoneId` | The 4 WAF event metrics above |

## Errors

`query()` throws `\RuntimeException` if the API call fails. `MonitoringCollector` catches it and puts the message into `MetricResult::$error` of each metric.
