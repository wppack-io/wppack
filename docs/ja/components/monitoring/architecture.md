# Monitoring の設計

[English](../../../components/monitoring/architecture.md) | 日本語

メトリクスの取得の流れ、ブリッジの作成方法、REST API を説明します。導入方法は [Monitoring](README.md) を参照してください。

## 構成

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    discovery["CloudWatch ブリッジの Discovery クラス<br/>（自動検出）"] --> registry["MonitoringRegistry"]
    store["MonitoringStore<br/>（管理画面で追加したプロバイダ）"] --> registry
    own["独自の MonitoringProviderInterface"] --> registry
    registry --> collector["MonitoringCollector"]
    collector --> bridges["ブリッジ（MetricProviderInterface）"]
    collector --> rest["REST API"] --> dash["ダッシュボード"]
```

| パッケージ | 役割 | 依存パッケージ |
|---|---|---|
| `wppack/monitoring` | インターフェース、プロバイダの管理、メトリクスの取得、REST API | `wppack/dsn`、`wppack/option`、`wppack/site`。キャッシュには `wppack/transient` も必要 |
| `wppack/cloudwatch-monitoring` | CloudWatch からの取得、AWS リソースの自動検出 | `wppack/monitoring`、`wppack/dsn`、`wppack/env`、`async-aws/cloud-watch` |
| `wppack/cloudflare-monitoring` | Cloudflare からの取得 | `wppack/monitoring` |
| `wppack/monitoring-plugin` | 管理画面、テンプレートの同期 | — |

RedisCachePlugin などのプラグインは、メトリクスを登録しません。CloudWatch ブリッジが、これらのプラグインの設定（`CACHE_DSN`、`MAILER_DSN` など）を参照します。

## メトリクスの取得

メトリクスは外部サービスに保存されているため、表示時に取得してキャッシュします。WP-Cron は不要です。

```mermaid
flowchart TB
    rest["REST API"] --> query["MonitoringCollector::query()"] --> hit{"キャッシュがあるか"}
    hit -->|"ある"| ret["キャッシュを返す"]
    hit -->|"ない"| bridge["各プロバイダのブリッジの query()"] --> save["トランジェントに 5 分間保存する"]
```

- `MonitoringProvider::$bridge` に指定した名前のブリッジが存在しない場合と、ブリッジの `isAvailable()` が `false` の場合は、そのプロバイダの取得を行いません。
- 1 つのプロバイダで例外が発生しても、ほかのプロバイダの取得は続行します。失敗したプロバイダのメトリクスは、`error` を設定した `MetricResult` になります。

### キャッシュ

保存時間は `MonitoringServiceProvider` の `cacheTtl`（デフォルト: 300 秒）で指定します。オブジェクトキャッシュのドロップインがある場合、トランジェントはオブジェクトキャッシュに保存されます。

すべてのプロバイダの結果は、期間ごとに 1 つのキャッシュとして保存されます。追加したプロバイダの値は、キャッシュの期限が切れるか、`POST /refresh` で更新するまで表示されません。失敗した結果も同じ時間だけ保存されます。

## ほかのサービスに対応する

`MetricProviderInterface` を実装したクラスを、`monitoring.bridge` タグを付けて登録します。タグの `name` 属性が、`MonitoringProvider::$bridge` に指定する名前になります。

```php
interface MetricProviderInterface
{
    public function getName(): string;
    public function isAvailable(): bool;
    public function getLabel(): string;

    /** 設定フォームの項目。id は 'settings.region' のように 'settings.' で始める。
     *  'required' => false を指定しない項目は必須になる */
    public function getFormFields(): array;

    /** プロバイダを追加するときのテンプレート */
    public function getTemplates(): array;

    /** @return array<string, string> ディメンション名 => 表示名 */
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

取得に使用する値オブジェクトは次のとおりです。`MonitoringProvider` と `MetricDefinition` の項目は[仕様](requirements.md#データモデル)を参照してください。

| クラス | 項目 |
|---|---|
| `MetricTimeRange` | `start`、`end`、`periodSeconds`（デフォルト: 300） |
| `MetricResult` | `sourceId`（メトリクスの ID）、`label`、`unit`、`group`（プロバイダの ID）、`datapoints`、`fetchedAt`、`error` |
| `MetricPoint` | `timestamp`、`value`、`stat`（デフォルト: `Average`） |
| `ProviderSettings` | 接続設定の基底クラス。項目は、ブリッジごとの派生クラスで定義する |

### メトリクスを保存していないサービスの場合

定期的にデータを収集して保存するブリッジは、`CollectableMetricProviderInterface` を実装します。`collect()` で収集して保存し、`query()` で保存済みのデータを返します。

```php
interface CollectableMetricProviderInterface extends MetricProviderInterface
{
    public function collect(MonitoringProvider $provider): void;
    public function getCollectInterval(): int;
}
```

`MonitoringCollector::runCollectors()` が `collect()` を呼び出します。`runCollectors()` を定期的に実行する処理は実装されておらず、`getCollectInterval()` の値も使用されません。使用する場合は、WP-Cron などから `runCollectors()` を呼び出してください。同梱のブリッジには、このインターフェースを実装したものはありません。

## REST API

名前空間は `wppack/v1/monitoring` です。すべてのエンドポイントで `manage_options` 権限が必要です。マルチサイトでは `manage_network_options` 権限も必要です。

| メソッド | パス | 説明 |
|---|---|---|
| GET | `/metrics` | メトリクスを取得する。`force_refresh=1` を指定すると、キャッシュを使用しない |
| POST | `/refresh` | キャッシュを使用せずにメトリクスを取得する |
| GET / POST / PUT / DELETE | `/providers` | プロバイダを取得、追加、変更、削除する |
| POST / PUT / DELETE | `/providers/metrics` | プロバイダのメトリクスを追加、変更、削除する |
| POST | `/sync-templates` | テンプレートの内容をプロバイダに反映する（MonitoringPlugin が提供） |

- `/metrics` と `/refresh` には、期間を時間数で `period` に指定できます（1〜168、デフォルト: 3）。
- 機密の設定（`ProviderSettings::sensitiveFields()`）は、`/metrics` の応答には含まれません。`/providers` の応答では `********` になります。`********` のまま送信すると、保存済みの値が維持されます。
- `locked` のプロバイダを変更または削除するリクエストには 403 を返します。

## DI タグ

| タグ | 定数 | 対象 |
|---|---|---|
| `monitoring.provider` | `RegisterMetricProvidersPass::TAG` | `MonitoringProviderInterface` を実装したサービス |
| `monitoring.bridge` | `RegisterMetricBridgesPass::TAG` | `MetricProviderInterface` を実装したサービス |
| `rest.controller` | — | REST コントローラー |

## ディレクトリ構成

### Monitoring コンポーネント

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
│   ├── MonitoringCollector.php          ← メトリクスの取得と収集
│   ├── MonitoringStore.php              ← 管理画面で追加したプロバイダの保存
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

### CloudWatch ブリッジ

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

### Cloudflare ブリッジ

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
├── routes/        ← 画面ごとのエントリ
├── ui/            ← React UI
├── composer.json
├── package.json
└── wppack-monitoring.php
```
