# Monitoring

[English](../../../components/monitoring/README.md) | 日本語

AWS CloudWatch や Cloudflare のメトリクスを取得し、REST API で提供するコンポーネントです。管理画面のダッシュボードは [MonitoringPlugin](../../plugins/monitoring-plugin.md) が提供します。

```mermaid
flowchart LR
    providers["プロバイダ<br/>（監視対象の定義）"] --> collector["MonitoringCollector"]
    collector --> bridge["ブリッジ"]
    bridge --> cw["AWS CloudWatch"]
    bridge --> cf["Cloudflare"]
    collector --> rest["REST API"] --> dash["ダッシュボード"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 管理画面のダッシュボードでメトリクスを表示する | [MonitoringPlugin](../../plugins/monitoring-plugin.md) |
| コードから監視対象を追加する | このページの[監視対象を追加する](#監視対象を追加する) |
| AWS のサービスを監視する、IAM ポリシーを設定する | [CloudWatch](cloudwatch-monitoring.md) |
| Cloudflare の Zone と WAF を監視する、API トークンを設定する | [Cloudflare](cloudflare-monitoring.md) |
| プロバイダとメトリクスの項目、管理画面の構成を調べる | [仕様](requirements.md) |
| ほかのサービスに対応する、REST API を使用する、処理の流れを調べる | [設計](architecture.md) |

## インストール

```bash
composer require wppack/monitoring wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

使用しないブリッジは省略できます。

## DI コンテナに登録する

`MonitoringServiceProvider` は、インストールされているブリッジを自動で登録します。`CloudWatchServiceProvider` は、[AWS リソースの自動検出](cloudwatch-monitoring.md#自動検出)を登録します。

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

REST API のエンドポイントを登録するには、Rest コンポーネントの `RegisterRestControllersPass` も追加します。

## 監視対象を追加する

監視対象と、その接続設定を**プロバイダ**と呼びます。`MonitoringProviderInterface` を実装したクラスで、プロバイダとメトリクスを定義します。次の例は、Amazon SQS のキューに残っているメッセージ数を監視します。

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

クラスをサービスとして登録し、`monitoring.provider` タグを付けます。

```php
use WPPack\Component\Monitoring\DependencyInjection\RegisterMetricProvidersPass;

$builder->register('app.queue_monitoring', QueueMonitoringProvider::class)
    ->addTag(RegisterMetricProvidersPass::TAG);
```

`locked` を `true` にすると、管理画面と REST API で変更できなくなります。

## ローカル環境で確認する

`wp_get_environment_type()` が `local` の場合は、サンプルのプロバイダ（`MockCloudWatchMonitoringProvider`、`MockCloudflareMonitoringProvider`）と、サンプルデータを返す `MockMetricProvider` が登録されます。同じメトリクスと時刻には、常に同じ値を返します。ブリッジ名は `mock-aws` と `mock-cloudflare` です。
