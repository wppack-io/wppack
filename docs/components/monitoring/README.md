# Monitoring component

English | [日本語](../../ja/components/monitoring/README.md)

A provider-agnostic foundation for infrastructure monitoring. It offers metric collection, caching and a REST API, and fetches metrics from external services through pluggable bridges.

## Packages

| Package | Description |
|-----------|------|
| `wppack/monitoring` | Core component (Registry, Collector, Store, REST API) |
| `wppack/cloudwatch-monitoring` | AWS CloudWatch bridge |
| `wppack/cloudflare-monitoring` | Cloudflare Analytics bridge |

## Installation

```bash
composer require wppack/monitoring wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

You can leave out the bridges you do not use. [MonitoringPlugin](../../plugins/monitoring-plugin.md) provides the admin dashboard.

## Documentation

- [Architecture](./architecture.md) — core interfaces, data flow, package structure
- [Requirements](./requirements.md) — data model, metric catalog, UI requirements and implementation status
- [CloudWatch bridge](./cloudwatch-monitoring.md) — AWS CloudWatch GetMetricData integration
- [Cloudflare bridge](./cloudflare-monitoring.md) — Cloudflare GraphQL Analytics integration

## Architecture overview

```mermaid
flowchart TB
    provider["MonitoringProviderInterface<br/>Discovers providers (auto-discovery, network option)"]
    registry["MonitoringRegistry<br/>Collects all providers"]
    collector["MonitoringCollector<br/>Fetches metrics through the bridges and caches them"]
    metric["MetricProviderInterface<br/>Bridge contract"]
    provider --> registry --> collector --> metric
    metric --> cw["CloudWatchMetricProvider<br/>(wppack/cloudwatch-monitoring)"]
    metric --> cf["CloudflareMetricProvider<br/>(wppack/cloudflare-monitoring)"]
    metric --> mock["MockMetricProvider<br/>(built in, when the environment type is local)"]
```

## Core interfaces

### MetricProviderInterface

The bridge contract for fetching metrics from an external service.

```php
interface MetricProviderInterface
{
    public function getName(): string;
    public function isAvailable(): bool;
    public function getLabel(): string;

    /** Fields of the settings form. The id starts with 'settings.', for example 'settings.region'.
     *  A field is required unless it has 'required' => false */
    public function getFormFields(): array;

    /** Templates for adding a provider */
    public function getTemplates(): array;

    /** @return array<string, string> dimension name => display name */
    public function getDimensionLabels(): array;

    /** @return array<string, string> */
    public function getDefaultSettings(): array;

    /** @return array{buttonLabel: string, title: string, content: list<array<string, mixed>>}|null */
    public function getSetupGuide(): ?array;

    /** @param array<string, mixed> $settings */
    public function validateSettings(array $settings): bool;

    /** @return list<MetricResult> */
    public function query(MonitoringProvider $provider, MetricTimeRange $range): array;

    /** @return class-string<ProviderSettings> */
    public function getSettingsClass(): string;
}
```

### CollectableMetricProviderInterface

The contract for bridges that collect and store metrics themselves.

```php
interface CollectableMetricProviderInterface extends MetricProviderInterface
{
    public function collect(MonitoringProvider $provider): void;
    public function getCollectInterval(): int;
}
```

`MonitoringCollector::runCollectors()` calls `collect()`. No bundled bridge implements this interface, and nothing runs `runCollectors()` periodically, so call it yourself, for example from WP-Cron, if you use it.

### MonitoringProviderInterface

The interface that discovers and supplies the configuration of monitoring providers.

```php
interface MonitoringProviderInterface
{
    /** @return list<MonitoringProvider> */
    public function getProviders(): array;
}
```

## Data model

| Class | Description |
|-------|------|
| `MonitoringProvider` | Provider definition (id, label, bridge, settings, metrics, locked, templateId) |
| `ProviderSettings` | Base class of the connection settings. The fields are in the subclass of each bridge (`AwsProviderSettings`, `CloudflareProviderSettings`) |
| `MetricDefinition` | Metric specification (id, label, description, namespace, metricName, unit, stat, dimensions, periodSeconds, locked) |
| `MetricTimeRange` | Query time range (start, end, periodSeconds) |
| `MetricResult` | Query result (sourceId, label, unit, group, datapoints, fetchedAt, error) |
| `MetricPoint` | Single data point (timestamp, value, stat) |
