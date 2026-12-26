# MonitoringPlugin

[English](../../plugins/monitoring-plugin.md) | 日本語

AWS CloudWatch と Cloudflare のメトリクスを、WordPress の管理画面に表示するプラグインです。AWS のサービスは、サイトの設定から自動で検出します。

```mermaid
flowchart LR
    config["サイトの設定<br/>DATABASE_DSN、CACHE_DSN など"] -->|"自動検出"| providers["プロバイダー<br/>（監視対象の定義）"]
    admin["テンプレートから追加"] --> providers
    providers --> dash["ダッシュボード"]
    aws["AWS CloudWatch"] --> dash
    cf["Cloudflare"] --> dash
```

| 目的 | 方法 |
|---|---|
| メトリクスを表示する | [**モニタリング**](#メトリクスを表示する) |
| 監視対象を追加する | [**モニタリング > 設定**](#監視対象を追加する)でテンプレートを選択する |
| 自動検出の条件を調べる | [自動検出](#自動検出) |
| テンプレートのメトリクスを調べる | [CloudWatch](../components/monitoring/cloudwatch-monitoring.md#テンプレート)、[Cloudflare](../components/monitoring/cloudflare-monitoring.md#テンプレート) |
| コードから監視対象を追加する | [Monitoring コンポーネント](../components/monitoring/README.md#監視対象を追加する) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。

### 1. インストールする

使用するサービスのブリッジもインストールします。ブリッジは、プラグインの依存パッケージには含まれません。

```bash
composer require wppack/monitoring-plugin wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

| パッケージ | 機能 |
|---|---|
| `wppack/cloudwatch-monitoring` | AWS CloudWatch のメトリクスと、AWS のサービスの自動検出 |
| `wppack/cloudflare-monitoring` | Cloudflare のメトリクス |

プラグインを有効化すると、管理画面のメニューに**モニタリング**が追加されます。マルチサイトでは、ネットワーク管理画面に追加されます。

### 2. AWS の権限を設定する

使用する IAM ロールまたは IAM ユーザーに、`cloudwatch:GetMetricData` を許可します。ポリシーは [IAM ポリシーを設定する](../components/monitoring/cloudwatch-monitoring.md#iam-ポリシーを設定する)を参照してください。設定画面の **AWS IAM ポリシー**にも表示されます。

### 3. Cloudflare の API トークンを作成する

1. Cloudflare ダッシュボードで **My Profile > API Tokens** を開きます。
2. **Create Custom Token** を選択します。
3. [必要な権限](../components/monitoring/cloudflare-monitoring.md#api-トークンを作成する)を設定します。
4. **Account Resources** と **Zone Resources** を選択し、トークンを作成します。

1 つのトークンを、ゾーンと WAF などの複数のプロバイダーで使用できます。手順は、設定画面の **Cloudflare API トークン**にも表示されます。

## メトリクスを表示する

**モニタリング**を開くと、プロバイダーごとのカードに、メトリクスの値とグラフが表示されます。期間は 1、3、6、12 時間、1、3、7 日から選択します。

取得した結果は 5 分間キャッシュされます。すぐに取得する場合は、**更新**を選択します。

`wp_get_environment_type()` が `local` の場合は、サンプルのプロバイダーとデータも表示されます。

## 監視対象を追加する

**モニタリング > 設定**で **プロバイダーを追加**を選択し、テンプレートを選択して、リソースの ID と接続設定を入力します。テンプレートには、推奨のメトリクスが定義されています。

| 操作 | 内容 |
|---|---|
| **プロバイダーを追加** | テンプレートからプロバイダーを作成する |
| **編集** | 名前と接続設定を変更する |
| **削除** | プロバイダーを削除する |
| **詳細を表示** | 自動検出したプロバイダーの内容を表示する |
| **テンプレート同期** | 追加済みのプロバイダーのメトリクスを、現在のテンプレートに合わせる |

- AWS のアクセスキーを省略した場合は、IAM ロールなどの[標準の認証情報](../components/monitoring/cloudwatch-monitoring.md#プロバイダの設定)を使用します。
- CloudFront のメトリクスは `us-east-1` にだけ保存されます。リージョンに `us-east-1` を指定してください。
- Cloudflare の**ホスト名フィルター**を指定すると、そのホスト名のデータだけを取得します。複数の場合はカンマで区切ります。ワイルドカードは使用できません。

追加したプロバイダーは、ネットワークオプション `wppack_monitoring_providers` に保存されます。マルチサイトでは、ネットワーク全体で共有します。

## 自動検出

`wppack/cloudwatch-monitoring` をインストールすると、次の設定から AWS のサービスを検出し、プロバイダーとして登録します。検出したプロバイダーのソースは「プラグイン」と表示され、編集と削除はできません。

| サービス | 検出元 |
|---|---|
| RDS、Aurora | `DATABASE_DSN` のホスト。DSN がない場合は `DB_HOST` |
| Aurora DSQL | `DATABASE_DSN` または `DB_HOST` |
| ElastiCache、DynamoDB | `CACHE_DSN` |
| SES | `MAILER_DSN` |
| S3 | [S3StoragePlugin](s3-storage-plugin.md) の設定。ない場合は `S3_BUCKET` と `S3_REGION` |

検出の条件は、[CloudWatch ブリッジの自動検出](../components/monitoring/cloudwatch-monitoring.md#自動検出)を参照してください。

`DB_HOST` は定数、それ以外は定数または環境変数から取得します。キャッシュとメールの設定画面で保存した DSN は、検出に使用しません。

リージョンは、ホスト名または DSN から決まります。SES と S3 で決まらない場合は次の値を使用します。

| サービス | リージョン |
|---|---|
| SES | DSN の `region` オプション。ない場合は、ホスト `email.{region}.amazonaws.com` のリージョン、`AWS_DEFAULT_REGION`、`us-east-1` の順 |
| S3（`S3_BUCKET` の場合） | `S3_REGION`。ない場合は `AWS_DEFAULT_REGION`、`us-east-1` の順 |

メトリクスを取得できない場合は、正しいリージョンのプロバイダーをテンプレートから追加してください。

## 権限と REST API

ダッシュボードと REST API には `manage_options` 権限が必要です。マルチサイトでは `manage_network_options` 権限も必要で、サイトの管理者は表示も変更もできません。

エンドポイントは[設計](../components/monitoring/architecture.md#rest-api)を参照してください。

## 関連ドキュメント

- [Monitoring コンポーネント](../components/monitoring/README.md)
- [仕様](../components/monitoring/requirements.md): プロバイダとメトリクスの項目、管理画面の構成
- [設計](../components/monitoring/architecture.md): 処理の流れ、パッケージとディレクトリの構成
