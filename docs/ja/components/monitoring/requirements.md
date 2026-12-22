# Monitoring コンポーネント — 要件定義

[English](../../../components/monitoring/requirements.md) | 日本語

このページは、Monitoring の要件のうち実装されているものを説明します。実装されていない要件は「未実装」と記し、最後の [未実装の要件](#未実装の要件) にまとめています。

## データモデル

```
Monitoring
  └── Provider (1:N)
        ├── Settings（ブリッジごとの設定）
        └── Metric (1:N)
```

### Provider

**Provider** は、監視対象のサービスとその接続設定を表します（`MonitoringProvider` クラス）。

例:
- `redis` — CloudWatch 経由の ElastiCache Redis
- `ses` — CloudWatch 経由の SES
- `rds` — CloudWatch 経由の RDS / Aurora
- テンプレートから追加した Cloudflare Zone など

各プロバイダは次の項目を持ちます:

| 項目 | 型 | 説明 |
|---|---|---|
| `id` | string | 一意な ID（例: `redis`, `ses`, `rds`）。使える文字は英数字と `.` `_` `-` |
| `label` | string | 表示名（例: "ElastiCache Redis"）。200 文字まで |
| `bridge` | string | データを取得するブリッジ（`cloudwatch`, `cloudflare`） |
| `settings` | `ProviderSettings` | ブリッジごとの接続設定 |
| `metrics` | list | メトリクスの定義 |
| `locked` | bool | コードから登録したもの = true、ユーザーが作成したもの = false |
| `templateId` | string または null | 作成に使ったテンプレートの ID。テンプレートの同期に使う |

### プロバイダの設定（ブリッジごと）

設定項目はブリッジによって異なります。AWS CloudWatch（`AwsProviderSettings`）:

| 項目 | 型 | 必須 | 説明 |
|---|---|---|---|
| `region` | string | 設定画面では必須 | AWS リージョン（空なら `us-east-1`） |
| `accessKeyId` | string | 任意 | IAM アクセスキー（空なら AsyncAws の標準の認証情報） |
| `secretAccessKey` | string | 任意 | IAM シークレットキー |

Cloudflare（`CloudflareProviderSettings`）:

| 項目 | 型 | 必須 | 説明 |
|---|---|---|---|
| `apiToken` | string | 必須 | Cloudflare API トークン |
| `hostname` | string | 任意（設定画面では入力必須） | ホスト名での絞り込み（カンマ区切り） |

設定はグローバルではなくプロバイダごとです。プロバイダごとに別のリージョンや認証情報を使えます。

### Metric

**Metric** はプロバイダに属し、取得するデータを定義します（`MetricDefinition` クラス）。

| 項目 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `id` | string | | 一意な ID（例: `redis.cache_hits`） |
| `label` | string | | 表示名（例: "Cache Hits"） |
| `description` | string | `''` | 説明文 |
| `namespace` | string | `''` | 名前空間（例: `AWS/ElastiCache`） |
| `metricName` | string | `''` | メトリクス名（例: `CacheHits`） |
| `unit` | string | `Count` | 単位: Count, Percent, Bytes, Seconds など |
| `stat` | string | `Average` | 統計: Average, Sum, Maximum, Minimum, SampleCount |
| `dimensions` | map | `[]` | キーと値の組（例: `CacheClusterId: xxx`） |
| `periodSeconds` | int | `300` | データポイントの間隔 |
| `locked` | bool | `false` | コードから登録したもの = true、ユーザーが作成したもの = false |

## 登録元

### 1. コードから登録（locked）

`MonitoringProviderInterface` を実装し、`monitoring.provider` タグを付けたサービスがプロバイダとメトリクスを登録します。`locked: true` のプロバイダは UI で読み取り専用です。

同梱の実装は CloudWatch ブリッジの Discovery クラスです。サイトの設定から AWS リソースを見つけたときだけ登録します:

| Discovery | プロバイダ | メトリクス |
|---|---|---|
| `ElastiCacheDiscovery` | `redis` | CacheHits, CacheMisses, CurrConnections, EngineCPUUtilization, DatabaseMemoryUsagePercentage |
| `SesDiscovery` | `ses` | Send, Delivery, Bounce, Complaint, Reject |
| `RdsDiscovery` | `rds` | CPUUtilization, DatabaseConnections, FreeableMemory, FreeStorageSpace, ReadIOPS, WriteIOPS（Aurora では追加あり） |
| `DSQLDiscovery` | `dsql` | ReadDPU, WriteDPU, ComputeDPU, TotalDPU |
| `DynamoDbDiscovery` | `dynamodb` | ConsumedReadCapacityUnits, ConsumedWriteCapacityUnits, ReadThrottleEvents, WriteThrottleEvents, SuccessfulRequestLatency, UserErrors |
| `S3Discovery` | `s3` | BucketSizeBytes, NumberOfObjects |

### 2. ユーザーが作成（unlocked）

ユーザーは Monitoring の設定画面で、テンプレートを選んでプロバイダを作成します。メトリクスはテンプレートから作られます。作成したプロバイダはネットワークオプション（`get_site_option()`。シングルサイトでは `wp_options`）に保存され、編集・削除できます。マルチサイトでは、`manage_network_options` 権限を持つユーザーだけが表示・変更できます。

例: 「RDS / Aurora」テンプレートを選び、DB インスタンス ID・リージョン・認証情報を入力すると、`DatabaseConnections` や `CPUUtilization` などのメトリクスを持つプロバイダができます。

## サービスごとのメトリクスカタログ

自動検出とテンプレートが使うメトリクスです。そのほかのメトリクスは、REST API の `POST /providers/metrics` でユーザー作成のプロバイダに追加できます。ただし、設定画面の「Sync Templates」を実行すると、メトリクスはテンプレートの内容に置き換わります。

ほかのサービスのテンプレートは [CloudWatch ブリッジ](./cloudwatch-monitoring.md) と [Cloudflare ブリッジ](./cloudflare-monitoring.md) を参照してください。

### Redis (ElastiCache) — 名前空間: `AWS/ElastiCache`

| メトリクス | 統計 | 単位 | 説明 |
|---|---|---|---|
| `CacheHits` | Sum | Count | 成功したキャッシュ参照の数 |
| `CacheMisses` | Sum | Count | 失敗したキャッシュ参照の数 |
| `CurrConnections` | Average | Count | クライアント接続数 |
| `EngineCPUUtilization` | Average | Percent | エンジンスレッドの CPU 使用率 |
| `DatabaseMemoryUsagePercentage` | Average | Percent | メモリ使用率 |

ディメンション: `CacheClusterId`

### SES — 名前空間: `AWS/SES`

| メトリクス | 統計 | 単位 | 説明 |
|---|---|---|---|
| `Send` | Sum | Count | 送信したメール |
| `Delivery` | Sum | Count | 配信に成功したメール |
| `Bounce` | Sum | Count | ハードバウンスとソフトバウンス |
| `Complaint` | Sum | Count | 迷惑メールの報告 |
| `Reject` | Sum | Count | 拒否された送信 |

ディメンション: なし（アカウント単位のメトリクス）。SES は自動検出だけで、テンプレートはありません。

### RDS — 名前空間: `AWS/RDS`

| メトリクス | 統計 | 単位 | 説明 |
|---|---|---|---|
| `CPUUtilization` | Average | Percent | CPU 使用率 |
| `DatabaseConnections` | Average | Count | アクティブな接続数 |
| `FreeableMemory` | Average | Bytes | 利用可能な RAM |
| `FreeStorageSpace` | Average | Bytes | 利用可能なストレージ |
| `ReadIOPS` | Average | Count/Second（テンプレートでは Count） | 読み取り I/O |
| `WriteIOPS` | Average | Count/Second（テンプレートでは Count） | 書き込み I/O |
| `ServerlessDatabaseCapacity` | Average | Count | Aurora Serverless の ACU（Aurora のみ） |
| `ACUUtilization` | Average | Percent | Aurora Serverless の ACU 使用率（Aurora のみ） |
| `AuroraReplicaLag` | Average | Milliseconds | レプリカ遅延（Aurora PostgreSQL の自動検出のみ） |
| `MaximumUsedTransactionIDs` | Maximum | Count | 使用済みトランザクション ID の最大値（Aurora PostgreSQL の自動検出のみ） |

ディメンション: `DBInstanceIdentifier`（RDS）、`DBClusterIdentifier`（Aurora クラスター）

## UI 要件

### モニタリングダッシュボード

プロバイダ単位のカードにメトリクスを並べる、情報集約型のレイアウトです。各メトリクスに説明文を付けます。

**プロバイダのカード（例: Redis）:**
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

**メトリクスカード構成:**
- メトリクス名（ラベル）
- 値。統計が Sum なら期間の合計、それ以外は最新のデータポイント
- スパークライン（選択した期間のトレンド）
- 説明文（`description`）
- エラー時: 説明文の代わりにエラーメッセージ表示

カードをクリックすると詳細のダイアログが開き、期間の選択、最新・平均・最小・最大の値、グラフ、データポイントの表を表示します。

**ダッシュボード全体:**
- プロバイダのカードが縦に並ぶ
- 各カードのヘッダー: プロバイダ名、リージョン、最初のメトリクスのディメンション。コードから登録したものには「Plugin」バッジ
- 期間セレクター（1h / 3h / 6h / 12h / 1d / 3d / 7d）
- 全体リフレッシュボタンと最終更新時刻
- プロバイダが0件の場合: 設定画面で追加するよう案内

### Monitoring 設定（同じ管理ページ内の別画面）

**技術スタック:**
- `@wordpress/dataviews` — `DataViews`（Table レイアウト）でプロバイダ一覧とメトリクス一覧を表示
- `@wordpress/dataviews` — `DataForm` でプロバイダを編集
- ページのナビゲーションで Dashboard / Settings を切替

**プロバイダ一覧（DataViews Table）:**
- 列: Label, Provider（ブリッジ）, Region, Metrics（件数）, Source（Plugin / Custom）
- コードから登録したプロバイダ: 「View Details」で読み取り専用の詳細を表示
- ユーザーが作成したプロバイダ: 「Edit」と「Delete」
- ヘッダー: 「Add Provider」「Sync Templates」と、IAM ポリシー・API トークンの設定ガイド

**プロバイダの編集（DataForm、モーダルで表示）:**
- 追加時: Template、Label、テンプレートのディメンション（例: DB Instance ID）、ブリッジの設定
- 編集時: Label とブリッジの設定。ブリッジの種類とディメンションは読み取り専用
- メトリクスは読み取り専用の表で表示

**locked のプロバイダの制約:**
- 編集・削除のアクションは `isEligible: ( { locked } ) => ! locked` で除外
- 詳細のフォームは全項目が読み取り専用で、機密の項目は表示しない
- REST API も変更を 403 で拒否

## 設定の優先順位

自動検出のプロバイダの設定は、それぞれのサービスの設定（`DB_HOST`、`DATABASE_DSN`、`CACHE_DSN`、`MAILER_DSN`、Storage の設定）から決まります。モニタリング専用の定数や環境変数はなく、設定画面で上書きすることもできません。別のリージョンや認証情報を使う場合は、テンプレートからプロバイダを作成してください。

ユーザーが作成したプロバイダは、保存された設定をそのまま使います。

## ストレージ

- プロバイダの設定: ネットワークオプション `wppack_monitoring_providers`
- ユーザーが作成したメトリクス: プロバイダのデータに含める
- コードから登録したプロバイダとメトリクス: メモリ上のみ（`MonitoringProviderInterface` 経由）
- 認証情報は暗号化せずに保存する。REST API のレスポンスではマスクするか、省く

## 未実装の要件

- 設定画面でのメトリクスの個別の追加・編集・削除（REST API は実装済み）
- モニタリング専用の PHP 定数・環境変数（`WPPACK_MONITORING_*`）による設定
- 空のリージョンでの `AWS_DEFAULT_REGION` へのフォールバック（SES と S3 の自動検出を除く）
- Datadog、Azure Monitor、GCP Cloud Monitoring のブリッジ
- SqsMessenger や EventBridge Scheduler など、ほかのプラグインの設定からの自動検出
- メトリクスごとのアラートのしきい値
