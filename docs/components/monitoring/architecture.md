# Monitoring design

English | [日本語](../../ja/components/monitoring/architecture.md)

How metrics are fetched, how to create a bridge, and the REST API. See [Monitoring](README.md) for the setup.

## Structure

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    discovery["Discovery classes of the CloudWatch bridge<br/>(auto-discovery)"] --> registry["MonitoringRegistry"]
    store["MonitoringStore<br/>(providers added in the admin)"] --> registry
    own["Your own MonitoringProviderInterface"] --> registry
    registry --> collector["MonitoringCollector"]
    collector --> bridges["Bridges (MetricProviderInterface)"]
    collector --> rest["REST API"] --> dash["Dashboard"]
```

| Package | Responsibility | Dependencies |
|---|---|---|
| `wppack/monitoring` | Interfaces, managing providers, fetching metrics, REST API | `wppack/dsn`, `wppack/option`, `wppack/site`. Caching also requires `wppack/transient` |
| `wppack/cloudwatch-monitoring` | Fetching from CloudWatch, auto-discovery of AWS resources | `wppack/monitoring`, `wppack/dsn`, `wppack/env`, `async-aws/cloud-watch` |
| `wppack/cloudflare-monitoring` | Fetching from Cloudflare | `wppack/monitoring` |
| `wppack/monitoring-plugin` | Admin screens, template synchronization | — |

Plugins such as RedisCachePlugin do not register metrics. The CloudWatch bridge reads their configuration (`CACHE_DSN`, `MAILER_DSN` and so on).

## Fetching metrics

The metrics are stored in the external service, so they are fetched when they are displayed, and cached. WP-Cron is not needed.

```mermaid
flowchart TB
    rest["REST API"] --> query["MonitoringCollector::query()"] --> hit{"Cached?"}
    hit -->|"yes"| ret["Return the cache"]
    hit -->|"no"| bridge["query() of the bridge of each provider"] --> save["Save as a transient for 5 minutes"]
```

- A provider is skipped if there is no bridge with the name in `MonitoringProvider::$bridge`, or if `isAvailable()` of the bridge returns `false`.
- If an exception occurs for one provider, the other providers are still fetched. The metrics of the failed provider become `MetricResult` objects with `error` set.

### Cache

Set the lifetime with `cacheTtl` of `MonitoringServiceProvider` (default: 300 seconds). If there is an object cache drop-in, transients are stored in the object cache.

The results of all providers are stored together in one cache per time range. The values of a provider you added do not appear until the cache expires or you refresh with `POST /refresh`. Failed results are stored for the same time.

## Supporting another service

Register a class that implements `MetricProviderInterface` with the `monitoring.bridge` tag. The `name` attribute of the tag is the name to use in `MonitoringProvider::$bridge`.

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

The following value objects are used for fetching. See the [specification](requirements.md#data-model) for the fields of `MonitoringProvider` and `MetricDefinition`.

| Class | Fields |
|---|---|
| `MetricTimeRange` | `start`, `end`, `periodSeconds` (default: 300) |
| `MetricResult` | `sourceId` (ID of the metric), `label`, `unit`, `group` (ID of the provider), `datapoints`, `fetchedAt`, `error` |
| `MetricPoint` | `timestamp`, `value`, `stat` (default: `Average`) |
| `ProviderSettings` | Base class of the connection settings. The subclass of each bridge defines the fields |

### Services that do not store metrics

A bridge that collects and stores data periodically implements `CollectableMetricProviderInterface`. `collect()` collects and stores the data, and `query()` returns the stored data.

```php
interface CollectableMetricProviderInterface extends MetricProviderInterface
{
    public function collect(MonitoringProvider $provider): void;
    public function getCollectInterval(): int;
}
```

`MonitoringCollector::runCollectors()` calls `collect()`. Running `runCollectors()` periodically is not implemented, and the value of `getCollectInterval()` is not used. If you use this interface, call `runCollectors()` yourself, for example from WP-Cron. No bundled bridge implements it.

## REST API

The namespace is `wppack/v1/monitoring`. Every endpoint requires the `manage_options` capability. On a multisite, `manage_network_options` is required as well.

| Method | Path | Description |
|---|---|---|
| GET | `/metrics` | Gets the metrics. With `force_refresh=1`, the cache is not used |
| POST | `/refresh` | Gets the metrics without using the cache |
| GET / POST / PUT / DELETE | `/providers` | Gets, adds, changes or deletes providers |
| POST / PUT / DELETE | `/providers/metrics` | Adds, changes or deletes the metrics of a provider |
| POST | `/sync-templates` | Applies the templates to the providers (provided by MonitoringPlugin) |

- `/metrics` and `/refresh` accept the time range in hours as `period` (1–168, default: 3).
- Sensitive settings (`ProviderSettings::sensitiveFields()`) are not in the response of `/metrics`. In the response of `/providers`, they are `********`. Sending `********` back keeps the stored value.
- Requests that change or delete a `locked` provider get a 403 response.

## DI tags

| Tag | Constant | Target |
|---|---|---|
| `monitoring.provider` | `RegisterMetricProvidersPass::TAG` | Services that implement `MonitoringProviderInterface` |
| `monitoring.bridge` | `RegisterMetricBridgesPass::TAG` | Services that implement `MetricProviderInterface` |
| `rest.controller` | — | The REST controllers |

## Directory structure

### Monitoring component

```
src/Component/Monitoring/
├── src/
│   ├── MetricProviderInterface.php
│   ├── CollectableMetricProviderInterface.php
│   ├── MonitoringProviderInterface.php
│   ├── MonitoringProvider.php
│   ├── ProviderSettings.php
│   ├── MetricDefinition.php
│   ├── MetricTimeRange.php
│   ├── MetricResult.php
│   ├── MetricPoint.php
│   ├── MonitoringRegistry.php
│   ├── MonitoringCollector.php          ← runs both the query and collect flows
│   ├── MonitoringStore.php              ← stores the providers registered by the user
│   ├── MockMetricProvider.php           ← bridge for local development
│   ├── DependencyInjection/
│   │   ├── MonitoringServiceProvider.php
│   │   ├── RegisterMetricProvidersPass.php
│   │   └── RegisterMetricBridgesPass.php
│   └── Rest/
│       ├── MonitoringController.php
│       └── MonitoringSettingsController.php
├── tests/
├── composer.json  ← wppack/monitoring
└── README.md
```

### CloudWatch bridge

```
Bridge/CloudWatch/
├── src/
│   ├── CloudWatchMetricProvider.php
│   ├── AwsProviderSettings.php
│   ├── MockCloudWatchMonitoringProvider.php
│   ├── DependencyInjection/
│   │   └── CloudWatchServiceProvider.php
│   └── Discovery/
│       ├── RdsDiscovery.php
│       ├── DSQLDiscovery.php
│       ├── ElastiCacheDiscovery.php
│       ├── DynamoDbDiscovery.php
│       ├── SesDiscovery.php
│       └── S3Discovery.php
├── tests/
├── composer.json  ← wppack/cloudwatch-monitoring
└── README.md
```

### Cloudflare bridge

```
Bridge/Cloudflare/
├── src/
│   ├── CloudflareMetricProvider.php
│   ├── CloudflareProviderSettings.php
│   └── MockCloudflareMonitoringProvider.php
├── tests/
├── composer.json  ← wppack/cloudflare-monitoring
└── README.md
```

### MonitoringPlugin

```
src/Plugin/MonitoringPlugin/
├── src/
│   ├── MonitoringPlugin.php
│   ├── Admin/
│   │   └── MonitoringDashboardPage.php
│   ├── DependencyInjection/
│   │   └── MonitoringPluginServiceProvider.php
│   ├── Rest/
│   │   └── SyncTemplatesController.php
│   └── Template/
│       ├── MetricTemplateRegistry.php
│       └── MetricTemplate.php
├── routes/        ← entry per screen
├── ui/            ← React UI
├── composer.json
├── package.json
└── wppack-monitoring.php
```
