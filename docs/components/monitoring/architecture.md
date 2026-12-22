# Monitoring component + bridges + plugin design

English | [日本語](../../ja/components/monitoring/architecture.md)

## Context

The infrastructure monitoring of WPPack fetches metrics from CloudWatch and Cloudflare and shows them in a single dashboard. The component and the bridges fetch the metrics. The provider definitions (auto-discovered or registered by the user) decide what is shown.

## Architecture overview

```
Discovery classes (CloudWatch bridge) ─┐
MonitoringStore (registered by user) ──┤── MonitoringProvider ──→ MonitoringRegistry
Your own MonitoringProviderInterface ──┘                              │
                                                                       ▼
                                                              MonitoringCollector
                                                                │           │
                                                          CloudWatch    Cloudflare
                                                          bridge        bridge
                                                                │
                                                        TransientManager (cache)
                                                                │
                                                        REST API → React Dashboard
```

### Separation of responsibilities

| Layer | Responsibility |
|---|---|
| **Monitoring component** | Interface definitions, Registry, Collector, Store, REST API |
| **CloudWatch bridge** | AWS CloudWatch implementation of `MetricProviderInterface`, auto-discovery of AWS resources |
| **Cloudflare bridge** | Cloudflare GraphQL Analytics implementation of `MetricProviderInterface` |
| **MonitoringPlugin** | Admin screens for the dashboard and settings, template synchronization |

Plugins such as RedisCachePlugin do not register metrics themselves. The Discovery classes of the CloudWatch bridge read their configuration (`CACHE_DSN`, `MAILER_DSN` and so on).

## Core interfaces

### `MetricProviderInterface` (implemented by bridges)

There are two kinds of bridges:

- **Query type** (CloudWatch, Cloudflare): the metrics are already stored externally and are queried on demand when they are displayed
- **Collect type** (when you have to collect the data yourself): collects and stores data periodically. Implements `CollectableMetricProviderInterface`

See [Monitoring component](./README.md) for the list of methods. The central method for fetching is:

```php
/** @return list<MetricResult> */
public function query(MonitoringProvider $provider, MetricTimeRange $range): array;
```

All bundled bridges are of the query type.

### `MonitoringProviderInterface` (implemented by whatever defines the targets)

```php
interface MonitoringProviderInterface
{
    /** @return list<MonitoringProvider> */
    public function getProviders(): array;
}
```

### Value objects

```php
// Time range of a query
final readonly class MetricTimeRange
{
    public \DateTimeImmutable $start;
    public \DateTimeImmutable $end;
    public int $periodSeconds;          // Default: 300
}

// A monitored target and its connection settings
final readonly class MonitoringProvider
{
    public string $id;                  // 'redis'
    public string $label;               // 'ElastiCache Redis'
    public string $bridge;              // 'cloudwatch'
    public ProviderSettings $settings;  // AwsProviderSettings and so on
    /** @var list<MetricDefinition> */
    public array $metrics;
    public bool $locked;                // If true, it cannot be edited or deleted on the settings screen
    public ?string $templateId;         // Template it was created from
}

// Declares what to fetch
final readonly class MetricDefinition
{
    public string $id;                  // 'redis.cache_hits'
    public string $label;               // 'Cache Hits'
    public string $description;
    public string $namespace;           // 'AWS/ElastiCache'
    public string $metricName;          // 'CacheHits'
    public string $unit;                // Default: 'Count'
    public string $stat;                // Default: 'Average'
    /** @var array<string, string> */
    public array $dimensions;           // ['CacheClusterId' => '...']
    public int $periodSeconds;          // Default: 300
    public bool $locked;
}

// Result of a query
final readonly class MetricResult
{
    public string $sourceId;            // MetricDefinition::$id
    public string $label;
    public string $unit;
    public string $group;               // MonitoringProvider::$id
    /** @var list<MetricPoint> */
    public array $datapoints;
    public ?\DateTimeImmutable $fetchedAt;
    public ?string $error;
}

final readonly class MetricPoint
{
    public \DateTimeImmutable $timestamp;
    public float $value;
    public string $stat;                // Default: 'Average'
}
```

## Data flow

### Query type (CloudWatch, Cloudflare — data is stored externally)

```
Dashboard → REST API → MonitoringCollector::query()
  → transient cache hit? → return it
  → cache expired → query() of the bridge of each provider → save as transient (5 min TTL)
```

WP-Cron is not needed. The external service stores the metrics, so they are fetched on demand when displayed, and cached.

Providers whose bridge is not found, and bridges whose `isAvailable()` returns `false`, are skipped. If fetching one provider fails with an exception, the other providers are still fetched. The metrics of the failed provider become `MetricResult` objects with an `error`.

### Collect type (bridges that collect the data themselves)

```
MonitoringCollector::runCollectors()
  → CollectableMetricProviderInterface::collect() → the bridge stores the data

Dashboard → REST API → MonitoringCollector::query()
  → return the stored data
```

> [!NOTE]
> Registration with WP-Cron is not implemented. No code calls `runCollectors()`, and the value of `getCollectInterval()` is not used. If you create a collect-type bridge, run it periodically yourself.

## Package structure

### Monitoring component: `src/Component/Monitoring/`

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

### CloudWatch bridge: `src/Component/Monitoring/Bridge/CloudWatch/`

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

Dependencies: `wppack/monitoring` + `wppack/dsn` + `async-aws/cloud-watch`

### Cloudflare bridge: `src/Component/Monitoring/Bridge/Cloudflare/`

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

Dependencies: `wppack/monitoring`

### MonitoringPlugin: `src/Plugin/MonitoringPlugin/`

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

## DI integration

`MonitoringServiceProvider` registers the installed bridges automatically. The Discovery classes are registered separately with `CloudWatchServiceProvider`:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Monitoring\Bridge\CloudWatch\DependencyInjection\CloudWatchServiceProvider;
use WPPack\Component\Monitoring\DependencyInjection\MonitoringServiceProvider;
use WPPack\Component\Monitoring\DependencyInjection\RegisterMetricBridgesPass;
use WPPack\Component\Monitoring\DependencyInjection\RegisterMetricProvidersPass;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new MonitoringServiceProvider(cacheTtl: 300));
$builder->addServiceProvider(new CloudWatchServiceProvider());
$builder->addCompilerPass(new RegisterMetricProvidersPass());
$builder->addCompilerPass(new RegisterMetricBridgesPass());
```

| Tag | Constant | Target |
|---|---|---|
| `monitoring.provider` | `RegisterMetricProvidersPass::TAG` | Services that implement `MonitoringProviderInterface`. They are added to `MonitoringRegistry` |
| `monitoring.bridge` | `RegisterMetricBridgesPass::TAG` | Services that implement `MetricProviderInterface`. The `name` attribute of the tag corresponds to `MonitoringProvider::$bridge` |

The REST controllers have the `rest.controller` tag. Also add `RegisterRestControllersPass` of the Rest component to register the endpoints.

### Registering a provider from your own plugin

```php
use WPPack\Component\Monitoring\Bridge\CloudWatch\AwsProviderSettings;
use WPPack\Component\Monitoring\MetricDefinition;
use WPPack\Component\Monitoring\MonitoringProvider;
use WPPack\Component\Monitoring\MonitoringProviderInterface;

final class QueueMonitoringProvider implements MonitoringProviderInterface
{
    public function getProviders(): array
    {
        return [
            new MonitoringProvider(
                id: 'order-queue',
                label: 'Order Queue',
                bridge: 'cloudwatch',
                settings: new AwsProviderSettings(region: 'ap-northeast-1'),
                metrics: [
                    new MetricDefinition(
                        id: 'order-queue.depth',
                        label: 'Queue Depth',
                        namespace: 'AWS/SQS',
                        metricName: 'ApproximateNumberOfMessagesVisible',
                        dimensions: ['QueueName' => 'orders'],
                        locked: true,
                    ),
                ],
                locked: true,
            ),
        ];
    }
}
```

Register it as a service and add the tag:

```php
use WPPack\Component\Monitoring\DependencyInjection\RegisterMetricProvidersPass;

$builder->register('app.queue_monitoring', QueueMonitoringProvider::class)
    ->addTag(RegisterMetricProvidersPass::TAG);
```

## REST API

The namespace is `wppack/v1/monitoring`. Every endpoint requires the `manage_options` capability, and on a multisite `manage_network_options` as well.

| Method | Path | Controller |
|---|---|---|
| GET | `/metrics` | `MonitoringController` |
| POST | `/refresh` | `MonitoringController` |
| GET / POST / PUT / DELETE | `/providers` | `MonitoringSettingsController` |
| POST / PUT / DELETE | `/providers/metrics` | `MonitoringSettingsController` |
| POST | `/sync-templates` | `SyncTemplatesController` (MonitoringPlugin) |

`/metrics` and `/refresh` accept `period` (number of hours, 1–168, default: 3). With `force_refresh=1`, `/metrics` does not use the cache.

The response of `/metrics` does not contain sensitive settings (`sensitiveFields()`). `/providers` masks them as `********`, and sending a masked value back keeps the stored value.

## Supporting several services

The string `MonitoringProvider::$bridge` selects the bridge. If there is no bridge with that name, the provider is skipped.

To support a new service, create a class that implements `MetricProviderInterface` and register it with the `monitoring.bridge` tag. The core does not have to change. The bundled bridges are CloudWatch and Cloudflare; bridges for Datadog and other services are not implemented.

## Caching strategy

`TransientManager` caches the results for 5 minutes (`cacheTtl` of `MonitoringServiceProvider`). The cache key depends only on the time range, and the results of all providers are stored together. The values of a provider you just added therefore do not appear until you refresh manually or the cache expires. Failed results are cached for the same time. `POST /refresh` of the REST API refreshes manually.

If there is an object cache drop-in (Redis and so on), transients are stored there automatically.

## Local development

When `wp_get_environment_type()` is `local`, sample providers (`MockCloudWatchMonitoringProvider`, `MockCloudflareMonitoringProvider`) are registered, together with `MockMetricProvider`, which returns sample data that is always the same for the same metric and time. The bridge names are `mock-aws` and `mock-cloudflare`.

## Dashboard

- Rendered with React in the top-level admin menu "Monitoring". On a multisite, it appears in the network admin
- One card per provider that contains the metric cards
- Sparkline chart + current value. Click it to see the details (chart and table)
- Period selector and manual refresh button

## Implementation status

| Item | Status |
|---|---|
| Core contracts (value objects, interfaces, Registry, Collector, REST API) | Implemented |
| CloudWatch bridge (`async-aws/cloud-watch` + `GetMetricData` batch) | Implemented |
| Cloudflare bridge | Implemented |
| Auto-discovery of AWS resources | Implemented (in the Discovery classes of the CloudWatch bridge, not in each plugin) |
| React dashboard UI (metric cards, sparklines) | Implemented |
| Periodic execution of the collect type (WP-Cron) | Not implemented (only the interface and `runCollectors()`) |
| Overview tiles in a WP dashboard widget | Not implemented |
| Bridges for other services such as Datadog | Not implemented |
