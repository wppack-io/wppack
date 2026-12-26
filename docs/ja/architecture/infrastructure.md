# 対応インフラストラクチャ

[English](../../architecture/infrastructure.md) | 日本語

WPPack が対応するクラウドサービスと、サーバーレス環境での構成を説明します。

## 対応するサービス

| 機能 | コンポーネント | AWS | Google Cloud | Azure | その他 |
|---|---|---|---|---|---|
| メール送信 | Mailer | Amazon SES（API、SMTP） | — | Azure Communication Services（API） | SendGrid（API、SMTP） |
| キャッシュ | Cache | Amazon DynamoDB、Amazon ElastiCache（Redis/Valkey、Memcached。Redis/Valkey は IAM 認証も可能） | — | — | Redis/Valkey、Memcached、APCu |
| メッセージング | Messenger | Amazon SQS と AWS Lambda | — | — | — |
| スケジュール | Scheduler | Amazon EventBridge | — | — | WP-Cron、Action Scheduler |
| ストレージ | Storage | Amazon S3 | Google Cloud Storage | Azure Blob Storage | ローカルのファイルシステム |
| データベース | Database | Aurora MySQL / PostgreSQL（Data API）、Aurora DSQL | — | — | MySQL、PostgreSQL、SQLite |
| モニタリング | Monitoring | Amazon CloudWatch | — | — | Cloudflare |

## 設計方針

- コンポーネントのインターフェースは、特定のクラウドに依存しない
- クラウドごとの実装は、Bridge パッケージとして分離する
- AWS への対応を優先し、Google Cloud と Azure への対応を順に追加する
- Symfony の Transport と Adapter の構造に従う

### Bridge パッケージの名前

| 種類 | 形式 | 例 |
|---|---|---|
| クラウドサービス | `wppack/{provider}-{component}` | `wppack/amazon-mailer`、`wppack/s3-storage`、`wppack/sqs-messenger` |
| クラウドに依存しない製品 | `wppack/{product}-{component}` | `wppack/redis-cache`、`wppack/memcached-cache` |

## サーバーレス環境

WPPack は、AWS Lambda、Cloud Functions、Azure Functions などのサーバーレス環境を主な対象としています。現在、専用の機能があるのは AWS Lambda（SQS イベントのハンドラーと、Handler の環境検出）だけです。サーバーやローカルの環境でも、代わりの機能で動作します。

| 機能 | サーバーレス環境 | サーバー、ローカル環境 |
|---|---|---|
| 非同期のメッセージ | SQS → Lambda（Bref） | 同期実行 |
| スケジュール | EventBridge → SQS → Lambda | WP-Cron または Action Scheduler |
| ストレージ | S3（署名付き POST フォーム） | ローカルのファイルシステム |
| メール | SES | WordPress 標準の `wp_mail()` |

使用するサービスは、DSN（`DATABASE_DSN`、`CACHE_DSN`、`STORAGE_DSN`、`MAILER_DSN`）で切り替えます。DSN は、定数または環境変数で設定します。

処理の流れと実装方法は、[AWS サーバーレス構成](serverless.md)を参照してください。
