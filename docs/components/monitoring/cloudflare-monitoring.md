# Monitoring: Cloudflare bridge

English | [日本語](../../ja/components/monitoring/cloudflare-monitoring.md)

Fetches the traffic of a zone and the metrics of WAF events from the Cloudflare GraphQL Analytics API. The bridge name is `cloudflare`. See [Monitoring](README.md) for how to add targets.

## Installation

```bash
composer require wppack/cloudflare-monitoring
```

The API is called with `wp_remote_post()`, so no Cloudflare SDK is needed.

## Creating an API token

The Cloudflare API token needs the following permissions. One token can be used by several providers.

| Target | Permission |
|---|---|
| Account | Account Analytics — Read |
| Zone | Analytics — Read |

## Provider settings

The fields of `CloudflareProviderSettings`.

| Field | Required | Description |
|---|---|---|
| `apiToken` | Yes | API token. Nothing is fetched if it is empty |
| `hostname` | No | Hostname to fetch. Separate several with commas. Wildcards are not supported. All hostnames if empty |

## Metrics

Set the following values in `MetricDefinition`.

| Field | Description |
|---|---|
| `metricName` | A metric name from the following tables. Any other name is requested as a field name of `sum` in Zone Analytics |
| `dimensions['ZoneId']` | Cloudflare Zone ID. The first value found in the provider is used, so one provider can fetch one zone |
| `stat` | Statistic attached to the result. It does not affect the query |

### Zone Analytics

| Metric | Description |
|-----------|------|
| `requests` | Total HTTP requests |
| `cachedRequests` | Requests served from cache |
| `cacheRate` | Cache rate (`cachedRequests` / `requests` × 100) |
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

## Templates

They can be chosen when you add a provider on the settings screen of MonitoringPlugin.

| ID | Label | Dimension | Metrics |
|----|--------|---------------|-----------|
| `cloudflare-zone` | Cloudflare Zone | `ZoneId` | The 12 Zone Analytics metrics above |
| `cloudflare-waf` | Cloudflare WAF | `ZoneId` | The 4 WAF event metrics above |

## Interval of the data points

The dataset and the interval depend on the time range.

| Time range | Zone Analytics | WAF events |
|---------|----------------|-------------|
| ≤6 hours | 1 minute (`httpRequests1mGroups`) | 5 minutes |
| ≤12 hours | 15 minutes (`httpRequests1mGroups`) | 15 minutes |
| ≤24 hours | 1 hour (`httpRequests1hGroups`) | 15 minutes |
| >24 hours | 1 hour (`httpRequests1hGroups`) | 1 hour |

WAF events always come from `firewallEventsAdaptiveGroups`. Time ranges of more than 3 days are fetched in chunks of 3 days to prevent API timeouts.

## Errors

If the API call fails, `query()` throws a `\RuntimeException`. `MonitoringCollector` sets the following message in `MetricResult::$error` of each metric.

| Cause | Message |
|---|---|
| The Cloudflare API returned an error | The message of the exception, which starts with `Cloudflare API error` |
| The server cannot be reached | `Connection failed. Check network.` |
| Anything else | `Metric query failed. Check provider configuration.` |
