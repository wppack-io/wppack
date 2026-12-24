# MonitoringPlugin

[English](../../plugins/monitoring-plugin.md) | 日本語

インフラストラクチャモニタリングダッシュボードを提供する WordPress プラグイン。AWS CloudWatch および Cloudflare Analytics のメトリクスを取得して表示します。

## 概要

- AWS CloudWatch / Cloudflare Analytics のメトリクスを表示するダッシュボード（取得結果は 5 分間キャッシュ。手動で更新可能）
- WPPack プラグインの設定から AWS サービスを自動検出（Auto-Discovery）
- DataViews / DataForm ベースの設定 UI
- テンプレートシステムによるプロバイダの簡単追加
- プロバイダごとのメトリクスカード（スパークライングラフ付き）
- 設定可能な時間範囲（1h, 3h, 6h, 12h, 1d, 3d, 7d）

## アーキテクチャ

### パッケージ構成

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    subgraph plugin["MonitoringPlugin (wppack/monitoring-plugin)"]
        direction TB
        ui["Dashboard UI<br/>(React + WordPress Components)"]
        sync["Metric Templates (sync)"]
        di["DI Service Registration"]
    end
    subgraph monitoring["Monitoring (wppack/monitoring)"]
        direction TB
        registry["MonitoringRegistry<br/>(provider collection)"]
        collector["MonitoringCollector<br/>(query + cache)"]
        store["MonitoringStore<br/>(network option persistence)"]
        rest["REST API Controllers"]
    end
    subgraph bridges["Bridges"]
        direction TB
        cw["<b>CloudWatchMetricProvider</b><br/>(wppack/cloudwatch-monitoring)<br/>async-aws/cloud-watch<br/>Metric Templates (RDS, Lambda, etc.)<br/>Auto-Discovery (RDS, DSQL, ElastiCache, DynamoDB, SES, S3)"]
        cf["<b>CloudflareMetricProvider</b><br/>(wppack/cloudflare-monitoring)<br/>Cloudflare GraphQL API<br/>Metric Templates (Zone, WAF)"]
    end
    plugin --> monitoring --> bridges
```

### レイヤー構成

```
src/Plugin/MonitoringPlugin/
├── wppack-monitoring.php          # プラグインエントリポイント
├── src/
│   ├── MonitoringPlugin.php       # DI コンテナ設定
│   ├── Admin/
│   │   └── MonitoringDashboardPage.php  # 管理ページ登録
│   ├── DependencyInjection/
│   │   └── MonitoringPluginServiceProvider.php  # サービス登録
│   ├── Rest/
│   │   └── SyncTemplatesController.php  # テンプレート同期
│   └── Template/
│       ├── MetricTemplateRegistry.php  # 同期に使うテンプレート定義
│       └── MetricTemplate.php     # テンプレートデータクラス
├── routes/                        # 画面ごとのエントリ（dashboard, settings）
└── ui/                            # React フロントエンド
    ├── MonitoringPage.jsx         # 共通レイアウト
    ├── dashboard/                 # メトリクス表示
    └── settings/                  # プロバイダ管理
```

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| `wppack/monitoring` | メトリクス収集・キャッシュ・REST API |
| `wppack/cloudwatch-monitoring` | AWS CloudWatch メトリクス取得と自動検出（別に入れる） |
| `wppack/cloudflare-monitoring` | Cloudflare アナリティクス取得（Cloudflare を使う場合に別に入れる） |
| `wppack/kernel` | プラグインブートストラップ |
| `wppack/dependency-injection` | DI コンテナ |
| `wppack/hook` | WordPress フック管理 |
| `wppack/admin`, `wppack/rest`, `wppack/role`, `wppack/site`, `wppack/http-foundation` | 管理画面と REST API |

`composer.json` の `require` にはブリッジが含まれないため、あわせてインストールしてください:

```bash
composer require wppack/monitoring-plugin wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

`wppack/cloudwatch-monitoring` がないと、CloudWatch のメトリクスと自動検出は使えません。

## Auto-Discovery

`wppack/cloudwatch-monitoring` のクラス（`WPPack\Component\Monitoring\Bridge\CloudWatch\Discovery\`）が、既存の設定から AWS サービスを自動検出します。検出されたプロバイダは「プラグイン」ソースとして locked 状態で登録され、編集・削除できません。

| Discovery | 検出元 | 検出ロジック |
|-----------|--------|-------------|
| `RdsDiscovery` | `DB_HOST` | `.rds.amazonaws.com` のホストを検出し、`.cluster-` の有無で Aurora と RDS を判別。`DATABASE_DSN` のスキームが `pgsql` なら PostgreSQL とみなす |
| `DSQLDiscovery` | `DATABASE_DSN` / `DB_HOST` | Aurora DSQL のエンドポイント（`{id}.dsql.{region}.on.aws`）を検出 |
| `ElastiCacheDiscovery` | `CACHE_DSN` | ホストが `.cache.amazonaws.com` を含めば ElastiCache とみなす |
| `DynamoDbDiscovery` | `CACHE_DSN` | `dynamodb://{region}/{table}` からテーブル名・リージョンを検出 |
| `SesDiscovery` | `MAILER_DSN` | `ses` / `ses+*` スキームから SES を検出 |
| `S3Discovery` | Storage 設定 | S3StoragePlugin の設定からバケット名・リージョンを検出。なければ定数・環境変数の `S3_BUCKET` / `WPPACK_S3_BUCKET` と `S3_REGION` / `WPPACK_S3_REGION` |

`DB_HOST` と `DATABASE_DSN` は定数、`CACHE_DSN` と `MAILER_DSN` は定数または `$_ENV` から読みます。キャッシュとメールの設定画面で保存した DSN は検出に使いません。

リージョンは次のように決まります。メトリクスが取れないときは、テンプレートから正しいリージョンのプロバイダを追加してください:

- SES: DSN の `region` オプション、またはホストが `email.{region}.amazonaws.com` のときはそのリージョン。どちらもなければ `$_ENV['AWS_DEFAULT_REGION']`、それもなければ `us-east-1`
- ElastiCache: ホスト名の `.cache.amazonaws.com` の直前の部分（`apne1` は `ap-northeast-1`）

## メトリクステンプレート

テンプレートを使ってプロバイダを簡単に追加できます。各テンプレートには推奨メトリクスが事前定義されています。テンプレートは各ブリッジの `getTemplates()` が提供します。

### AWS CloudWatch

| テンプレート | ディメンション | メトリクス数 |
|-------------|---------------|-------------|
| EC2 | InstanceId | 4 |
| ECS | ClusterName | 2 |
| Lambda | FunctionName | 4 |
| RDS / Aurora | DBInstanceIdentifier | 6 |
| Aurora Cluster | DBClusterIdentifier | 6 |
| ElastiCache (Redis) | CacheClusterId | 5 |
| DynamoDB | TableName | 6 |
| ALB | LoadBalancer | 7 |
| CloudFront | DistributionId | 4 |
| NAT Gateway | NatGatewayId | 5 |
| S3 | BucketName | 2 |
| SQS | QueueName | 3 |
| AWS WAF | WebACL | 3 |

CloudFront のメトリクスは `us-east-1` にしかありません。プロバイダーのリージョンに `us-east-1` を選んでください。

### Cloudflare

| テンプレート | ディメンション | メトリクス数 |
|-------------|---------------|-------------|
| Cloudflare Zone | ZoneId | 12 |
| Cloudflare WAF | ZoneId | 4 |

## REST API

すべてのエンドポイントは `wppack/v1/monitoring` 名前空間で、`manage_options` 権限が必要です。マルチサイトでは `manage_network_options` も必要です。メトリクスはネットワークで共有するインフラのものなので、サイトの管理者は見ることも変更することもできません。

マルチサイトでは、プロバイダの設定はネットワーク全体で 1 つ（ネットワークオプション `wppack_monitoring_providers`）で、ダッシュボードはネットワーク管理画面に置かれます。以前の版でサイトごとに保存したプロバイダは読まれないため、作り直してください。

| メソッド | パス | 説明 |
|---------|------|------|
| GET | `/metrics` | メトリクスデータ取得（period パラメータ: 1–168 時間） |
| POST | `/refresh` | メトリクスの強制更新（period パラメータは `/metrics` と同じ） |
| GET | `/providers` | プロバイダ一覧取得 |
| POST | `/providers` | プロバイダ追加 |
| PUT | `/providers` | プロバイダ更新（locked 不可） |
| DELETE | `/providers` | プロバイダ削除（locked 不可） |
| POST | `/providers/metrics` | プロバイダへのメトリクス追加（locked 不可） |
| PUT | `/providers/metrics` | メトリクス更新（locked 不可） |
| DELETE | `/providers/metrics` | メトリクス削除（locked 不可） |
| POST | `/sync-templates` | テンプレートからメトリクス定義を同期（locked のプロバイダは対象外） |

`period` を省略すると 3 時間です。

## 設定

### IAM ポリシー（AWS CloudWatch）

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "WPPackMonitoring",
      "Effect": "Allow",
      "Action": "cloudwatch:GetMetricData",
      "Resource": "*"
    }
  ]
}
```

`cloudwatch:GetMetricData` はリソースレベルの制限をサポートしないため、Resource は `"*"` にする必要があります。

### Cloudflare API トークン

1. Cloudflare ダッシュボードで **My Profile → API Tokens** に移動
2. **Create Custom Token** を選択
3. 権限を設定:
   - Account — Account Analytics — Read
   - Zone — Analytics — Read
4. Account Resources / Zone Resources を選択してトークンを作成

1つの API トークンを複数のプロバイダ（Zone アナリティクス、WAF 等）で共有できます。プロバイダの Hostname を指定すると、そのホスト名のデータだけに絞れます（カンマ区切りで複数指定可、ワイルドカード不可）。

## 管理画面

WordPress 管理画面のトップレベルメニュー「Monitoring」（position 90）からアクセスできます。

- **Dashboard** タブ: メトリクスカードの表示
- **Settings** タブ: DataViews テーブルによるプロバイダ管理
  - テンプレートからプロバイダを追加（AWS CloudWatch / Cloudflare でグループ化）
  - DataForm による編集（認証情報、ディメンション、メトリクス）
  - 「Sync Templates」で、追加済みプロバイダのメトリクス定義を今のテンプレートに合わせる
  - 自動検出されたプロバイダは読み取り専用表示

`wp_get_environment_type()` が `local` のときは、サンプルのプロバイダとモックデータも表示されます。

## 関連ドキュメント

- [Monitoring コンポーネント](../components/monitoring/README.md)
- [CloudWatch Monitoring ブリッジ](../components/monitoring/cloudwatch-monitoring.md)
- [Cloudflare Monitoring ブリッジ](../components/monitoring/cloudflare-monitoring.md)
