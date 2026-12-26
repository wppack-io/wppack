# Monitoring の仕様

[English](../../../components/monitoring/requirements.md) | 日本語

プロバイダとメトリクスの項目、登録方法、管理画面の構成を示します。使い方は [Monitoring](README.md) を参照してください。

## データモデル

```
Monitoring
  └── Provider (1:N)
        ├── Settings
        └── Metric (1:N)
```

### プロバイダ

監視対象のサービスと、その接続設定です（`MonitoringProvider` クラス）。リージョンや認証情報は、プロバイダごとに設定します。

| 項目 | 型 | 説明 |
|---|---|---|
| `id` | string | 一意な ID（例: `redis`, `ses`, `rds`）。使用できる文字は英数字と `.` `_` `-` |
| `label` | string | 表示名（例: "ElastiCache Redis"）。200 文字まで |
| `bridge` | string | データを取得するブリッジ（`cloudwatch`, `cloudflare`） |
| `settings` | `ProviderSettings` | ブリッジごとの接続設定 |
| `metrics` | list | メトリクスの定義 |
| `locked` | bool | コードから登録した場合は `true`、管理画面で作成した場合は `false` |
| `templateId` | string / null | 作成時に使用したテンプレートの ID。テンプレートの同期に使用する |

`settings` の項目は、[CloudWatch](cloudwatch-monitoring.md#プロバイダの設定)と [Cloudflare](cloudflare-monitoring.md#プロバイダの設定)で異なります。

### メトリクス

取得するデータの定義です（`MetricDefinition` クラス）。

| 項目 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `id` | string | （必須） | 一意な ID（例: `redis.cache_hits`） |
| `label` | string | （必須） | 表示名（例: "Cache Hits"） |
| `description` | string | `''` | 説明文 |
| `namespace` | string | `''` | 名前空間（例: `AWS/ElastiCache`） |
| `metricName` | string | `''` | メトリクス名（例: `CacheHits`） |
| `unit` | string | `Count` | 単位: Count, Percent, Bytes, Seconds など |
| `stat` | string | `Average` | 統計: Average, Sum, Maximum, Minimum, SampleCount |
| `dimensions` | map | `[]` | キーと値の組（例: `CacheClusterId: xxx`） |
| `periodSeconds` | int | `300` | データポイントの間隔 |
| `locked` | bool | `false` | コードから登録した場合は `true`、管理画面で作成した場合は `false` |

## プロバイダの登録

| 登録方法 | 変更 | 保存先 |
|---|---|---|
| コード（`MonitoringProviderInterface`）。CloudWatch の[自動検出](cloudwatch-monitoring.md#自動検出)を含む | `locked` が `true` の場合は不可 | 保存しない |
| 管理画面でテンプレートから作成 | 可 | ネットワークオプション `wppack_monitoring_providers`（シングルサイトでは `wp_options`）。メトリクスも含む |

- 自動検出したプロバイダの設定は、`DATABASE_DSN`、`DB_HOST`、`CACHE_DSN`、`MAILER_DSN`、ストレージの設定から決まります。Monitoring 専用の定数や環境変数はなく、管理画面で変更することもできません。別のリージョンや認証情報を使用する場合は、テンプレートからプロバイダを作成してください。
- 認証情報は暗号化せずに保存されます。REST API の応答では、マスクするか省略します。
- マルチサイトでは、`manage_network_options` 権限を持つユーザーだけが表示と変更を行えます。

例えば「RDS / Aurora」テンプレートを選択し、DB インスタンス ID、リージョン、認証情報を入力すると、`DatabaseConnections` や `CPUUtilization` などのメトリクスを持つプロバイダが作成されます。テンプレートの一覧は [CloudWatch](cloudwatch-monitoring.md#テンプレート)と [Cloudflare](cloudflare-monitoring.md#テンプレート)を参照してください。

テンプレートにないメトリクスは、REST API の `POST /providers/metrics` で追加できます。ただし、管理画面の「Sync Templates」を実行すると、テンプレートと内容が異なるメトリクスはテンプレートの内容に置き換えられます。

## 管理画面

MonitoringPlugin が、トップレベルメニュー「Monitoring」に表示します。マルチサイトではネットワーク管理画面に表示します。

### ダッシュボード

プロバイダごとのカードに、メトリクスを並べて表示します。

```
┌─────────────────────────────────────────────────────┐
│ ElastiCache Redis                          [Plugin] │
│ ap-northeast-1 · CacheClusterId: prod-redis-001     │
├─────────────────────────────────────────────────────┤
│ ┌──────────────────┐ ┌──────────────────┐           │
│ │ Cache Hits       │ │ Cache Misses     │           │
│ │ 1.2M             │ │ 3.4K             │           │
│ │ ~~~~~~~~ (spark) │ │ ~~~~~~~~ (spark) │           │
│ └──────────────────┘ └──────────────────┘           │
│ ┌──────────────────┐ ┌──────────────────┐           │
│ │ Engine CPU       │ │ Memory Usage     │           │
│ │ 12.3%            │ │ 45.6%            │           │
│ │ ~~~~~~~~ (spark) │ │ ~~~~~~~~ (spark) │           │
│ └──────────────────┘ └──────────────────┘           │
└─────────────────────────────────────────────────────┘
```

| 項目 | 内容 |
|---|---|
| 見出し | プロバイダ名、リージョン、最初のメトリクスのディメンション。コードから登録したプロバイダには「Plugin」と表示する |
| メトリクスの値 | 統計が `Sum` の場合は期間の合計、それ以外は最新の値 |
| グラフ | 選択した期間の推移 |
| 説明 | メトリクスの `description`。取得に失敗した場合はエラーメッセージ |

- 期間は 1、3、6、12 時間、1、3、7 日から選択します。
- 更新ボタンですべてのメトリクスを更新します。最終更新時刻も表示します。
- メトリクスを選択すると、期間の選択、最新・平均・最小・最大の値、グラフ、データポイントの表を表示します。
- プロバイダがない場合は、設定画面で追加するように案内します。

### 設定

プロバイダの一覧に、名前、ブリッジ、リージョン、メトリクスの数、登録元（Plugin または Custom）を表示します。

| 操作 | 内容 |
|---|---|
| Add Provider | テンプレート、名前、テンプレートのディメンション（例: DB Instance ID）、ブリッジの設定を入力する |
| Edit | 名前とブリッジの設定を変更する。ブリッジの種類とディメンションは変更できない |
| Delete | プロバイダを削除する |
| View Details | `locked` のプロバイダの内容を表示する。機密の設定は表示しない |
| Sync Templates | テンプレートの内容をプロバイダに反映する |

IAM ポリシーと API トークンの設定ガイドも表示できます。メトリクスは読み取り専用の表で表示します。一覧と表には `@wordpress/dataviews` の `DataViews`、編集フォームには `DataForm` を使用しています。

## 未実装の要件

- 設定画面での、メトリクスごとの追加、変更、削除（REST API は実装済み）
- Monitoring 専用の PHP 定数と環境変数（`WPPACK_MONITORING_*`）による設定
- リージョンが空の場合の `AWS_DEFAULT_REGION` の参照（SES と S3 の自動検出を除く）
- Datadog、Azure Monitor、GCP Cloud Monitoring のブリッジ
- SqsMessenger や EventBridge Scheduler など、ほかのプラグインの設定からの自動検出
- メトリクスごとのアラートのしきい値
- [収集して保存するブリッジ](architecture.md#メトリクスを保存していないサービスの場合)の定期実行
- WordPress のダッシュボードウィジェットでの概要の表示
