# ターゲットインフラストラクチャ

[English](../../architecture/infrastructure.md) | 日本語

## マルチクラウド対応（AWS / GCP / Azure）

### 設計方針

- コアインターフェース（Data / Substrate の基底抽象）はクラウド非依存
- プロバイダ固有の実装は Bridge パッケージとして分離
- AWS ファーストで開発し、GCP・Azure に順次拡大
- Symfony の Transport / Adapter パターンに従う

### Bridge パッケージ命名規約

- `wppack/{provider}-{component}`（例: amazon-mailer, azure-mailer, s3-storage, sqs-messenger）
- クラウド非依存のバックエンドは製品名を使う（例: redis-cache, memcached-cache）

### 対応状況

| 機能 | コアインターフェース | AWS | GCP | Azure | その他 |
|------|---------------------|-----|-----|-------|--------|
| メール送信 | Mailer | Amazon SES (API, SMTP) | — | Azure Communication Services (API) | SendGrid (API, SMTP) |
| キャッシュ | Cache | Amazon DynamoDB, Amazon ElastiCache (Redis/Valkey, Memcached。Redis/Valkey は IAM 認証も可) | — | — | Redis/Valkey, Memcached, APCu |
| メッセージング | Messenger | Amazon SQS + AWS Lambda | — | — | — |
| スケジューラー | Scheduler | Amazon EventBridge | — | — | — |
| ストレージ | Storage | Amazon S3 | Google Cloud Storage | Azure Blob Storage | ローカルファイルシステム |
| データベース | Database | Aurora MySQL / PostgreSQL (Data API), Aurora DSQL | — | — | MySQL, PostgreSQL, SQLite |
| モニタリング | Monitoring | Amazon CloudWatch | — | — | Cloudflare |

### AWS SDK

AWS SDK として AsyncAWS を採用。詳細は [serverless.md](serverless.md) を参照。

## サーバーレス環境対応

### 設計方針

- Lambda・Cloud Functions・Azure Functions 等のサーバーレス環境を主な対象とする。現在、専用の対応があるのは AWS Lambda（SQS イベントハンドラー、Handler の環境検出）
- ローカル / サーバーフル環境でも動作する（グレースフルフォールバック）
- 使うサービスは DSN（`DATABASE_DSN`、`CACHE_DSN`、`STORAGE_DSN`、`MAILER_DSN`）で切り替える。`DATABASE_DSN` は定数だけ、ほかは定数でも環境変数でも設定できる

### 対応状況

| 機能 | サーバーレス（本番） | フォールバック（開発/サーバーフル） |
|------|---------------------|-----------------------------------|
| 非同期メッセージ | SQS → Lambda (Bref) | 同期実行 |
| スケジュール | EventBridge → SQS → Lambda | WP-Cron または Action Scheduler |
| ストレージ | S3（署名付き POST フォーム） | ローカルファイルシステム |
| メール | SES | wp_mail() デフォルト |

### AWS サーバーレスの詳細

各サービスのフロー図・実装詳細は [serverless.md](serverless.md) を参照。
