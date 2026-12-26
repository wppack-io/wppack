# Monitoring の Cloudflare ブリッジ

[English](../../../components/monitoring/cloudflare-monitoring.md) | 日本語

Cloudflare GraphQL Analytics API から、Zone のアクセス状況と WAF イベントのメトリクスを取得します。ブリッジ名は `cloudflare` です。監視対象の追加方法は [Monitoring](README.md) を参照してください。

## インストール

```bash
composer require wppack/cloudflare-monitoring
```

API は `wp_remote_post()` で呼び出すため、Cloudflare の SDK は不要です。

## API トークンを作成する

Cloudflare の API トークンには、次の権限が必要です。1 つのトークンを複数のプロバイダで使用できます。

| 対象 | 権限 |
|---|---|
| Account | Account Analytics — Read |
| Zone | Analytics — Read |

## プロバイダの設定

`CloudflareProviderSettings` の項目です。

| 項目 | 必須 | 説明 |
|---|---|---|
| `apiToken` | 必須 | API トークン。空の場合は取得しない |
| `hostname` | 任意 | 取得するホスト名。複数の場合はカンマで区切る。ワイルドカードは使用できない。空の場合は、すべてのホスト名を対象にする |

## メトリクス

`MetricDefinition` には、次の値を指定します。

| 項目 | 説明 |
|---|---|
| `metricName` | 次の表のメトリクス名。表にない名前は、Zone Analytics の `sum` のフィールド名として問い合わせる |
| `dimensions['ZoneId']` | Cloudflare の Zone ID。プロバイダの中で最初に見つかった値を使用するため、1 つのプロバイダで取得できるのは 1 つの Zone |
| `stat` | 結果に付ける統計の種類。問い合わせの内容には影響しない |

### Zone Analytics

| メトリクス | 説明 |
|-----------|------|
| `requests` | HTTP リクエスト合計 |
| `cachedRequests` | キャッシュから配信されたリクエスト |
| `cacheRate` | キャッシュ率（`cachedRequests` / `requests` × 100） |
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

## テンプレート

MonitoringPlugin の設定画面で、プロバイダの追加時に選択できます。

| ID | ラベル | ディメンション | メトリクス |
|----|--------|---------------|-----------|
| `cloudflare-zone` | Cloudflare Zone | `ZoneId` | 上記の Zone Analytics の 12 個 |
| `cloudflare-waf` | Cloudflare WAF | `ZoneId` | 上記の WAF イベントの 4 個 |

## データポイントの間隔

期間に応じて、使用するデータセットと間隔が変わります。

| 時間範囲 | Zone Analytics | WAF イベント |
|---------|----------------|-------------|
| ≤6 時間 | 1 分（`httpRequests1mGroups`） | 5 分 |
| ≤12 時間 | 15 分（`httpRequests1mGroups`） | 15 分 |
| ≤24 時間 | 1 時間（`httpRequests1hGroups`） | 15 分 |
| >24 時間 | 1 時間（`httpRequests1hGroups`） | 1 時間 |

WAF イベントは、常に `firewallEventsAdaptiveGroups` から取得します。3 日を超える期間は、API のタイムアウトを防ぐため、3 日ごとに分割して取得します。

## エラー

API の呼び出しに失敗すると、`query()` は `\RuntimeException` をスローします。`MonitoringCollector` は、各メトリクスの `MetricResult::$error` に次のメッセージを設定します。

| 原因 | メッセージ |
|---|---|
| Cloudflare の API がエラーを返した | `Cloudflare API error` で始まる、例外のメッセージ |
| サーバーに接続できない | `Connection failed. Check network.` |
| それ以外 | `Metric query failed. Check provider configuration.` |
