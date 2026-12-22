# Cloudflare Monitoring ブリッジ

[English](../../../components/monitoring/cloudflare-monitoring.md) | 日本語

Cloudflare GraphQL Analytics API を使用してメトリクスを取得する `MetricProviderInterface` 実装。

## パッケージ情報

| 項目 | 値 |
|------|-----|
| パッケージ | `wppack/cloudflare-monitoring` |
| ブリッジ名 | `cloudflare` |
| 依存 | `wppack/monitoring` |

```bash
composer require wppack/cloudflare-monitoring
```

外部 Cloudflare SDK 不要。WordPress の `wp_remote_post()` を使用して API を呼び出します。

## 概要

`CloudflareMetricProvider` は Cloudflare の GraphQL Analytics API を呼び出し、Zone アナリティクスと WAF イベントのメトリクスを取得します。設定されたメトリクスに応じて動的に GraphQL クエリを構築し、必要なフィールドのみをリクエストします。

## サポートメトリクス

### Zone Analytics（CDN メトリクス）

| メトリクス | 説明 |
|-----------|------|
| `requests` | HTTP リクエスト合計 |
| `cachedRequests` | キャッシュから配信されたリクエスト |
| `cacheRate` | キャッシュ率（cachedRequests / requests × 100、自動計算） |
| `bandwidth` | データ転送合計 |
| `cachedBandwidth` | キャッシュから配信されたデータ転送 |
| `threats` | ブロックされた脅威 |
| `pageViews` | ページビュー |
| `uniques` | ユニーク訪問者 |
| `status2xx` / `status3xx` / `status4xx` / `status5xx` | HTTP ステータスコード別レスポンス数 |

### WAF イベント

| メトリクス | 説明 |
|-----------|------|
| `wafTotal` | ファイアウォールイベント合計 |
| `wafBlocked` | ブロックされたリクエスト |
| `wafChallenged` | JS チャレンジが発行されたリクエスト |
| `wafManagedChallenge` | マネージドチャレンジが発行されたリクエスト |

表にない `metricName` は、Zone Analytics の `sum` のフィールド名としてそのまま問い合わせます。

## 適応的な時間解像度

時間範囲に応じてデータセットと粒度を選びます。

| 時間範囲 | Zone Analytics | WAF イベント |
|---------|----------------|-------------|
| ≤6 時間 | 1 分（`httpRequests1mGroups`） | 5 分 |
| ≤12 時間 | 15 分（`httpRequests1mGroups`） | 15 分 |
| ≤24 時間 | 1 時間（`httpRequests1hGroups`） | 15 分 |
| >24 時間 | 1 時間（`httpRequests1hGroups`） | 1 時間 |

WAF イベントは常に `firewallEventsAdaptiveGroups` から取得します。

長時間範囲（>3 日）は 3 日ごとのチャンクに分割して処理し、API タイムアウトを防ぎます。

## API トークン設定

Cloudflare API トークンに以下の権限が必要です:

- **Account** — Account Analytics — Read
- **Zone** — Analytics — Read

1つのトークンを複数のプロバイダ（Zone アナリティクス、WAF 等）で共有できます。

## プロバイダ設定

| フィールド | 型 | 説明 |
|-----------|-----|------|
| `apiToken` | string (sensitive) | Cloudflare API トークン。空なら取得しない |
| `hostname` | string | このホスト名のデータだけに絞る。カンマ区切りで複数指定可、ワイルドカード不可。空ならすべてのホスト名 |

## メトリクス定義

| フィールド | 説明 |
|-----------|------|
| `metricName` | メトリクス名（上記サポートメトリクスの ID） |
| `dimensions['ZoneId']` | Cloudflare Zone ID |
| `stat` | 統計タイプ。結果に付けるだけで、問い合わせの内容は変わらない |

`ZoneId` はプロバイダのメトリクスのうち最初に見つかったものを使います。1つのプロバイダで取得できるのは 1 つの Zone です。

## テンプレート

`getTemplates()` が返すテンプレートです。MonitoringPlugin の設定画面でプロバイダを追加するときに使います。

| ID | ラベル | ディメンション | メトリクス |
|----|--------|---------------|-----------|
| `cloudflare-zone` | Cloudflare Zone | `ZoneId` | 上記の Zone Analytics の 12 個 |
| `cloudflare-waf` | Cloudflare WAF | `ZoneId` | 上記の WAF イベントの 4 個 |

## エラー

API の呼び出しに失敗すると `query()` は `\RuntimeException` を投げます。`MonitoringCollector` がこれを受け、各メトリクスの `MetricResult::$error` にメッセージを入れます。
