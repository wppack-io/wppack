# Monitoring

English | [日本語](../../ja/components/monitoring/README.md)

A component that fetches metrics from AWS CloudWatch and Cloudflare and provides them through a REST API. [MonitoringPlugin](../../plugins/monitoring-plugin.md) provides the dashboard in the admin.

```mermaid
flowchart LR
    providers["Providers<br/>(what to monitor)"] --> collector["MonitoringCollector"]
    collector --> bridge["Bridges"]
    bridge --> cw["AWS CloudWatch"]
    bridge --> cf["Cloudflare"]
    collector --> rest["REST API"] --> dash["Dashboard"]
```

## Where to start

| Goal | Page |
|---|---|
| Show metrics on a dashboard in the admin | [MonitoringPlugin](../../plugins/monitoring-plugin.md) |
| Add a monitoring target from code | [Adding a target](#adding-a-target) on this page |
| Monitor AWS services, or set up the IAM policy | [CloudWatch](cloudwatch-monitoring.md) |
| Monitor a Cloudflare zone or WAF, or set up the API token | [Cloudflare](cloudflare-monitoring.md) |
| Look up the fields of providers and metrics, or the admin screens | [Specification](requirements.md) |
| Support another service, use the REST API, or look up how it works | [Design](architecture.md) |

## Installation

```bash
composer require wppack/monitoring wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

You can leave out the bridges you do not use.

## Registering in the DI container

`MonitoringServiceProvider` registers the installed bridges automatically. `CloudWatchServiceProvider` registers the [auto-discovery of AWS resources](cloudwatch-monitoring.md#auto-discovery).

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

To register the endpoints of the REST API, also add `RegisterRestControllersPass` of the Rest component.

## Adding a target

A monitored target together with its connection settings is called a **provider**. Define providers and their metrics in a class that implements `MonitoringProviderInterface`. The following example monitors the number of messages waiting in an Amazon SQS queue.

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

Register the class as a service and add the `monitoring.provider` tag.

```php
use WPPack\Component\Monitoring\DependencyInjection\RegisterMetricProvidersPass;

$builder->register('app.queue_monitoring', QueueMonitoringProvider::class)
    ->addTag(RegisterMetricProvidersPass::TAG);
```

With `locked` set to `true`, the provider cannot be changed in the admin or through the REST API.

## Local development

If `wp_get_environment_type()` is `local`, sample providers (`MockCloudWatchMonitoringProvider`, `MockCloudflareMonitoringProvider`) are registered together with `MockMetricProvider`, which returns sample data. The value is always the same for the same metric and time. The bridge names are `mock-aws` and `mock-cloudflare`.
