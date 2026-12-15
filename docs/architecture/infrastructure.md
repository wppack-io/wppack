# ターゲットインフラストラクチャ

## マルチクラウド対応（AWS / GCP / Azure）

### 設計方針

- コアインターフェース（Data / Substrate の基底抽象）はクラウド非依存
- プロバイダ固有の実装は Bridge パッケージとして分離
- AWS ファーストで開発し、GCP・Azure に順次拡大
- Symfony の Transport / Adapter パターンに従う

### Bridge パッケージ命名規約

- `wppack/{provider}-{component}`（例: amazon-mailer, azure-mailer）
- クラウド非依存のバックエンドは機能名のみ（例: redis-cache, memcached-cache）

### 対応状況

| 機能 | コアインターフェース | AWS | GCP | Azure | その他 |
|------|---------------------|-----|-----|-------|--------|
| メール送信 | Mailer | Amazon SES (API, SMTP) | — | Azure Communication Services (API) | SendGrid (API, SMTP) |
| キャッシュ | Cache | Amazon DynamoDB, Amazon ElastiCache (Redis/Valkey, Memcached) | — | — | Redis/Valkey, Memcached, APCu |
| メッセージング | Messenger | Amazon SQS + AWS Lambda | — | — | — |
| スケジューラー | Scheduler | Amazon EventBridge | — | — | — |
| ストレージ | Media/Filesystem | Amazon S3 | — | — | — |
| 秘密情報 | Secret | AWS Secrets Manager, AWS Systems Manager Parameter Store | — | — | `wp_options`（暗号化） |

### AWS SDK

AWS SDK として AsyncAWS を採用。詳細は [serverless.md](serverless.md) を参照。

## サーバーレス環境対応

### 設計方針

- Lambda・Cloud Functions・Azure Functions 等のサーバーレス環境をファーストクラスでサポート
- ローカル / サーバーフル環境でも動作する（グレースフルフォールバック）
- 環境変数でクラウドサービスの利用を切り替え

### 対応状況

| 機能 | サーバーレス（本番） | フォールバック（開発/サーバーフル） |
|------|---------------------|-----------------------------------|
| 非同期メッセージ | SQS → Lambda (Bref) | 同期実行 |
| スケジュール | EventBridge → SQS → Lambda | Action Scheduler + WP-Cron |
| ストレージ | S3 (Pre-signed URL) | ローカルファイルシステム |
| メール | SES | wp_mail() デフォルト |

### AWS サーバーレスの詳細

各サービスのフロー図・実装詳細は [serverless.md](serverless.md) を参照。
