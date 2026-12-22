# Monitoring コンポーネント + ブリッジ + Plugin 設計

[English](../../../components/monitoring/architecture.md) | 日本語

## Context

WPPack のインフラモニタリング機能は、CloudWatch や Cloudflare からメトリクスを取得し、統一ダッシュボードに表示します。メトリクスの取得は Component とブリッジが担当し、何を表示するかはプロバイダの定義（自動検出またはユーザーの登録）で決まります。

## アーキテクチャ概要

```
Discovery クラス（CloudWatch ブリッジ）──┐
MonitoringStore（ユーザーが登録）────────┤── MonitoringProvider ──→ MonitoringRegistry
独自の MonitoringProviderInterface ─────┘                              │
                                                                       ▼
                                                              MonitoringCollector
                                                                │           │
                                                          CloudWatch    Cloudflare
                                                          ブリッジ       ブリッジ
                                                                │
                                                        TransientManager（キャッシュ）
                                                                │
                                                        REST API → React Dashboard
```

### 責務分離

| レイヤー | 責務 |
|---|---|
| **Monitoring コンポーネント** | インターフェース定義、Registry、Collector、Store、REST API |
| **CloudWatch ブリッジ** | `MetricProviderInterface` の AWS CloudWatch 実装、AWS リソースの自動検出 |
| **Cloudflare ブリッジ** | `MetricProviderInterface` の Cloudflare GraphQL Analytics 実装 |
| **MonitoringPlugin** | ダッシュボードと設定の管理画面、テンプレートの同期 |

RedisCachePlugin などの各 Plugin は、メトリクスを自分では登録しません。それらの設定（`CACHE_DSN`、`MAILER_DSN` など）を CloudWatch ブリッジの Discovery クラスが読み取ります。

## コアインターフェース

### `MetricProviderInterface`（ブリッジが実装）

2種類のブリッジを区別します:

- **Query 型**（CloudWatch、Cloudflare）: 外部にメトリクスが蓄積済み。表示時にオンデマンドで問い合わせる
- **Collect 型**（自前収集が必要な場合）: 定期的にデータを収集・蓄積する。`CollectableMetricProviderInterface` を実装する

メソッドの一覧は [Monitoring コンポーネント](./README.md) を参照してください。取得の中心は次のメソッドです:

```php
/** @return list<MetricResult> */
public function query(MonitoringProvider $provider, MetricTimeRange $range): array;
```

同梱のブリッジは Query 型だけです。

### `MonitoringProviderInterface`（表示対象の定義元が実装）

```php
interface MonitoringProviderInterface
{
    /** @return list<MonitoringProvider> */
    public function getProviders(): array;
}
```

### 値オブジェクト

```php
// 問い合わせ期間
final readonly class MetricTimeRange
{
    public \DateTimeImmutable $start;
    public \DateTimeImmutable $end;
    public int $periodSeconds;          // デフォルト: 300
}

// 監視対象と、その接続設定
final readonly class MonitoringProvider
{
    public string $id;                  // 'redis'
    public string $label;               // 'ElastiCache Redis'
    public string $bridge;              // 'cloudwatch'
    public ProviderSettings $settings;  // AwsProviderSettings など
    /** @var list<MetricDefinition> */
    public array $metrics;
    public bool $locked;                // true なら設定画面で編集・削除できない
    public ?string $templateId;         // 作成に使ったテンプレート
}

// 何を取得するかの宣言
final readonly class MetricDefinition
{
    public string $id;                  // 'redis.cache_hits'
    public string $label;               // 'Cache Hits'
    public string $description;
    public string $namespace;           // 'AWS/ElastiCache'
    public string $metricName;          // 'CacheHits'
    public string $unit;                // デフォルト: 'Count'
    public string $stat;                // デフォルト: 'Average'
    /** @var array<string, string> */
    public array $dimensions;           // ['CacheClusterId' => '...']
    public int $periodSeconds;          // デフォルト: 300
    public bool $locked;
}

// 取得結果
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
    public string $stat;                // デフォルト: 'Average'
}
```

## データフロー

### Query 型（CloudWatch、Cloudflare — 外部にデータ蓄積済み）

```
Dashboard → REST API → MonitoringCollector::query()
  → Transient キャッシュヒット? → そのまま返す
  → キャッシュ切れ → 各プロバイダのブリッジの query() → Transient に保存（5分 TTL）
```

WP-Cron は不要です。外部サービスがメトリクスを蓄積しているため、表示時にオンデマンドで取得し、キャッシュします。

ブリッジが見つからないプロバイダと、`isAvailable()` が `false` のブリッジはスキップします。1 つのプロバイダの取得が例外で失敗しても、ほかのプロバイダの取得は続けます。失敗したプロバイダのメトリクスは `error` 付きの `MetricResult` になります。

### Collect 型（自前収集が必要なブリッジ）

```
MonitoringCollector::runCollectors()
  → CollectableMetricProviderInterface::collect() → ブリッジがデータを蓄積

Dashboard → REST API → MonitoringCollector::query()
  → 蓄積済みデータから返す
```

> [!NOTE]
> WP-Cron への登録は実装されていません。`runCollectors()` を呼ぶコードはなく、`getCollectInterval()` の値も使われません。Collect 型のブリッジを作る場合は、自分で定期実行してください。

## パッケージ構造

### Monitoring コンポーネント: `src/Component/Monitoring/`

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
│   ├── MonitoringCollector.php          ← query + collect 両フロー統括
│   ├── MonitoringStore.php              ← ユーザーが登録したプロバイダの保存
│   ├── MockMetricProvider.php           ← ローカル開発用のブリッジ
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

### CloudWatch ブリッジ: `src/Component/Monitoring/Bridge/CloudWatch/`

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

依存: `wppack/monitoring` + `wppack/dsn` + `async-aws/cloud-watch`

### Cloudflare ブリッジ: `src/Component/Monitoring/Bridge/Cloudflare/`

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

依存: `wppack/monitoring`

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
├── routes/        ← 画面ごとのエントリ
├── ui/            ← React UI
├── composer.json
├── package.json
└── wppack-monitoring.php
```

## DI 統合

`MonitoringServiceProvider` は、インストールされているブリッジを自動で登録します。Discovery クラスは `CloudWatchServiceProvider` で別に登録します:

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

| タグ | 定数 | 対象 |
|---|---|---|
| `monitoring.provider` | `RegisterMetricProvidersPass::TAG` | `MonitoringProviderInterface` を実装するサービス。`MonitoringRegistry` に登録される |
| `monitoring.bridge` | `RegisterMetricBridgesPass::TAG` | `MetricProviderInterface` を実装するサービス。タグの `name` 属性が `MonitoringProvider::$bridge` に対応する |

REST コントローラーには `rest.controller` タグが付きます。エンドポイントを登録するには、Rest コンポーネントの `RegisterRestControllersPass` も追加してください。

### プロバイダを自分のプラグインから登録する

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

サービスとして登録し、タグを付けます:

```php
use WPPack\Component\Monitoring\DependencyInjection\RegisterMetricProvidersPass;

$builder->register('app.queue_monitoring', QueueMonitoringProvider::class)
    ->addTag(RegisterMetricProvidersPass::TAG);
```

## REST API

名前空間は `wppack/v1/monitoring` です。すべて `manage_options` 権限が必要で、マルチサイトでは `manage_network_options` も必要です。

| メソッド | パス | コントローラー |
|---|---|---|
| GET | `/metrics` | `MonitoringController` |
| POST | `/refresh` | `MonitoringController` |
| GET / POST / PUT / DELETE | `/providers` | `MonitoringSettingsController` |
| POST / PUT / DELETE | `/providers/metrics` | `MonitoringSettingsController` |
| POST | `/sync-templates` | `SyncTemplatesController`（MonitoringPlugin） |

`/metrics` と `/refresh` は `period`（時間数。1–168、デフォルト: 3）を受け取ります。`/metrics` に `force_refresh=1` を付けるとキャッシュを使いません。

`/metrics` のレスポンスには機密の設定項目（`sensitiveFields()`）が含まれません。`/providers` では `********` にマスクされ、マスクされた値をそのまま送り返すと保存済みの値を保ちます。

## 複数サービスへの対応

`MonitoringProvider::$bridge` の文字列でブリッジを指定します。その名前のブリッジがなければ、プロバイダの取得はスキップされます。

新しいサービスへの対応は、`MetricProviderInterface` を実装するクラスを作り、`monitoring.bridge` タグを付けて登録するだけです。コアの変更は不要です。同梱のブリッジは CloudWatch と Cloudflare で、Datadog などのブリッジは実装されていません。

## キャッシュ戦略

`TransientManager` で 5 分間（`MonitoringServiceProvider` の `cacheTtl`）キャッシュします。キャッシュのキーは期間だけで決まり、すべてのプロバイダの結果を 1 つにまとめて保存します。そのため、追加したプロバイダの値は、手動で更新するかキャッシュが切れるまで表示されません。失敗した結果も同じ時間キャッシュされます。REST `POST /refresh` で手動リフレッシュできます。

オブジェクトキャッシュのドロップイン（Redis など）があれば、Transient は自動的にそこに保存されます。

## ローカル開発

`wp_get_environment_type()` が `local` のときは、サンプルのプロバイダ（`MockCloudWatchMonitoringProvider`、`MockCloudflareMonitoringProvider`）と、メトリクスと時刻が同じなら同じ値になるサンプルデータを返す `MockMetricProvider` が登録されます。ブリッジ名は `mock-aws` と `mock-cloudflare` です。

## ダッシュボード

- 管理画面のトップレベルメニュー「Monitoring」に React で描画。マルチサイトではネットワーク管理画面に表示
- プロバイダごとのカードにメトリクスカードを並べる
- スパークラインチャート + 現在値表示。クリックすると詳細（グラフと表）を表示
- 期間の選択と手動リフレッシュボタン

## 実装状況

| 項目 | 状況 |
|---|---|
| コアコントラクト（値オブジェクト、インターフェース、Registry、Collector、REST API） | 実装済み |
| CloudWatch ブリッジ（`async-aws/cloud-watch` + `GetMetricData` バッチ） | 実装済み |
| Cloudflare ブリッジ | 実装済み |
| AWS リソースの自動検出 | 実装済み（各 Plugin ではなく CloudWatch ブリッジの Discovery クラス） |
| React Dashboard UI（メトリクスカード、スパークライン） | 実装済み |
| Collect 型の定期実行（WP-Cron） | 未実装（インターフェースと `runCollectors()` のみ） |
| WP Dashboard Widget で概要タイル表示 | 未実装 |
| Datadog などほかのサービスのブリッジ | 未実装 |
