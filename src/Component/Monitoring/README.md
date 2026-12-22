# wppack/monitoring

Infrastructure monitoring abstraction for WordPress. Provides a provider-agnostic metric collection and caching layer with pluggable bridges.

## Installation

```bash
composer require wppack/monitoring
```

## Requirements

- PHP 8.2+

## Architecture

```
MonitoringProviderInterface    ← Discovers providers (auto-discovery, network option)
    ↓
MonitoringRegistry             ← Collects all providers
    ↓
MonitoringCollector            ← Queries bridges, caches results
    ↓
MetricProviderInterface        ← Bridge contract (query metrics)
    ├── CloudWatchMetricProvider (wppack/cloudwatch-monitoring)
    ├── CloudflareMetricProvider (wppack/cloudflare-monitoring)
    └── MockMetricProvider (built-in, local dev)
```

## Core Interfaces

### MetricProviderInterface

Bridge contract for querying metrics from external services. Besides `query()`, it describes the bridge (label, form fields, templates, settings class) for the settings screen:

```php
interface MetricProviderInterface
{
    public function getName(): string;
    public function isAvailable(): bool;
    /** @return list<MetricResult> */
    public function query(MonitoringProvider $provider, MetricTimeRange $range): array;
    // getLabel(), getFormFields(), getTemplates(), getDimensionLabels(), getDefaultSettings(),
    // getSetupGuide(), validateSettings(), getSettingsClass()
}
```

### CollectableMetricProviderInterface

Extended bridge contract for providers that actively collect and store metrics (e.g., custom application metrics, APM). `MonitoringCollector::runCollectors()` calls `collect()`; schedule it yourself, for example with WP-Cron.

```php
interface CollectableMetricProviderInterface extends MetricProviderInterface
{
    public function collect(MonitoringProvider $provider): void;
    public function getCollectInterval(): int;
}
```

### MonitoringProviderInterface

Discovers and provides monitoring provider configurations (auto-discovery, database storage).

```php
interface MonitoringProviderInterface
{
    /** @return list<MonitoringProvider> */
    public function getProviders(): array;
}
```

## Data Models

| Class | Description |
|-------|-------------|
| `MonitoringProvider` | Provider definition (id, label, bridge, settings, metrics, ...) |
| `ProviderSettings` | Base class of the connection settings of each bridge |
| `MetricDefinition` | Metric specification (namespace, metricName, stat, dimensions, periodSeconds, ...) |
| `MetricTimeRange` | Query time range (start, end, periodSeconds) |
| `MetricResult` | Query result (datapoints, fetchedAt, error, ...) |
| `MetricPoint` | Single data point (timestamp, value, stat) |

## Bridges

| Bridge | Package | Type | Description |
|--------|---------|------|-------------|
| CloudWatch | `wppack/cloudwatch-monitoring` | Query | AWS CloudWatch GetMetricData |
| Cloudflare | `wppack/cloudflare-monitoring` | Query | Cloudflare GraphQL Analytics API |
| Mock | Built-in | Query | Deterministic random data for local development |

## Further Reading

See [docs/components/monitoring/](../../../docs/components/monitoring/) for the full provider catalogue and integration guide.

## License

MIT
