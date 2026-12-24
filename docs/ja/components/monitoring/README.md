# Monitoring コンポーネント

[English](../../../components/monitoring/README.md) | 日本語

プロバイダ非依存のインフラモニタリング基盤。メトリクス収集・キャッシュ・REST API を提供し、プラガブルなブリッジを通じて外部サービスからメトリクスを取得します。

## パッケージ構成

| パッケージ | 説明 |
|-----------|------|
| `wppack/monitoring` | コアコンポーネント（Registry, Collector, Store, REST API） |
| `wppack/cloudwatch-monitoring` | AWS CloudWatch ブリッジ |
| `wppack/cloudflare-monitoring` | Cloudflare Analytics ブリッジ |

## インストール

```bash
composer require wppack/monitoring wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

使わないブリッジは省略できます。管理画面のダッシュボードは [MonitoringPlugin](../../plugins/monitoring-plugin.md) が提供します。

## ドキュメント

- [アーキテクチャ設計](./architecture.md) — コアインターフェース、データフロー、パッケージ構造
- [要件定義](./requirements.md) — データモデル、メトリクスカタログ、UI 要件と実装状況
- [CloudWatch ブリッジ](./cloudwatch-monitoring.md) — AWS CloudWatch GetMetricData 連携
- [Cloudflare ブリッジ](./cloudflare-monitoring.md) — Cloudflare GraphQL Analytics 連携

## アーキテクチャ概要

```mermaid
flowchart TB
    provider["MonitoringProviderInterface<br/>プロバイダ検出（Auto-Discovery, ネットワークオプション）"]
    registry["MonitoringRegistry<br/>全プロバイダ収集"]
    collector["MonitoringCollector<br/>ブリッジ経由でメトリクス取得・キャッシュ"]
    metric["MetricProviderInterface<br/>ブリッジ契約"]
    provider --> registry --> collector --> metric
    metric --> cw["CloudWatchMetricProvider<br/>(wppack/cloudwatch-monitoring)"]
    metric --> cf["CloudflareMetricProvider<br/>(wppack/cloudflare-monitoring)"]
    metric --> mock["MockMetricProvider<br/>（組み込み、環境タイプが local のとき）"]
```

## コアインターフェース

### MetricProviderInterface

外部サービスからメトリクスを取得するブリッジ契約。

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

### CollectableMetricProviderInterface

自分でメトリクスを収集・蓄積するブリッジの契約。

```php
interface CollectableMetricProviderInterface extends MetricProviderInterface
{
    public function collect(MonitoringProvider $provider): void;
    public function getCollectInterval(): int;
}
```

`MonitoringCollector::runCollectors()` が `collect()` を呼びます。このインターフェースを実装するブリッジは同梱されておらず、`runCollectors()` を定期実行する仕組みもないため、使う場合は WP-Cron などから自分で呼んでください。

### MonitoringProviderInterface

モニタリングプロバイダの設定を検出・提供するインターフェース。

```php
interface MonitoringProviderInterface
{
    /** @return list<MonitoringProvider> */
    public function getProviders(): array;
}
```

## データモデル

| クラス | 説明 |
|-------|------|
| `MonitoringProvider` | プロバイダ定義（id, label, bridge, settings, metrics, locked, templateId） |
| `ProviderSettings` | 接続設定の基底クラス。項目はブリッジごとのサブクラス（`AwsProviderSettings`, `CloudflareProviderSettings`）が持つ |
| `MetricDefinition` | メトリクス仕様（id, label, description, namespace, metricName, unit, stat, dimensions, periodSeconds, locked） |
| `MetricTimeRange` | クエリ時間範囲（start, end, periodSeconds） |
| `MetricResult` | クエリ結果（sourceId, label, unit, group, datapoints, fetchedAt, error） |
| `MetricPoint` | 単一データポイント（timestamp, value, stat） |
