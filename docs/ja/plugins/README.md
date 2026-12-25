# Plugin パッケージ

[English](../../plugins/README.md) | 日本語

WordPress プラグインとしてコンポーネントを統合するパッケージ群。各プラグインは対応するコンポーネントパッケージに依存し、WordPress の管理画面・REST API・フック統合を提供します。

## パッケージ一覧

| パッケージ | 説明 | 主な依存 |
|-----------|------|---------|
| [wppack/eventbridge-scheduler-plugin](./eventbridge-scheduler-plugin.md) | WP-Cron と Action Scheduler を EventBridge と Lambda で実行 | wppack/eventbridge-scheduler, wppack/sqs-messenger |
| [wppack/s3-storage-plugin](./s3-storage-plugin.md) | S3 ベースのメディアストレージ | wppack/s3-storage, wppack/messenger, wppack/media |
| [wppack/amazon-mailer-plugin](./amazon-mailer-plugin.md) | Amazon SES メール配信 | wppack/amazon-mailer, wppack/hook |
| [wppack/debug-plugin](./debug-plugin.md) | デバッグツールバー | wppack/debug, wppack/hook |
| [wppack/redis-cache-plugin](./redis-cache-plugin.md) | Redis Object Cache | wppack/cache, wppack/redis-cache |
| [wppack/saml-login-plugin](./saml-login-plugin.md) | SAML 2.0 SSO ログイン | wppack/saml-security, wppack/security |
| [wppack/scim-plugin](./scim-plugin.md) | SCIM 2.0 プロビジョニング | wppack/scim, wppack/security |
| [wppack/oauth-login-plugin](./oauth-login-plugin.md) | OAuth 2.0 / OpenID Connect SSO ログイン | wppack/oauth-security, wppack/security |
| [wppack/passkey-login-plugin](./passkey-login-plugin.md) | WebAuthn/Passkey パスワードレスログイン | wppack/passkey-security, wppack/security |
| [wppack/monitoring-plugin](./monitoring-plugin.md) | インフラモニタリングダッシュボード | wppack/monitoring（CloudWatch には wppack/cloudwatch-monitoring） |
| [wppack/role-provisioning-plugin](./role-provisioning-plugin.md) | ルールベースのロール割当・ブログ所属管理 | wppack/admin, wppack/rest, wppack/role, wppack/site |

## 共通パターン

### 名前空間

すべてのプラグインパッケージは `WPPack\Plugin\{Name}\` 名前空間を使用します:

```
WPPack\Plugin\SamlLoginPlugin\
WPPack\Plugin\S3StoragePlugin\
WPPack\Plugin\AmazonMailerPlugin\
```

### プラグインの構造

各プラグインは共通の構造を持ちます。必要のないディレクトリは置きません:

```
src/Plugin/{Name}/
├── wppack-{slug}.php      # ブートストラップ（Kernel::registerPlugin()）
├── composer.json          # パッケージ定義
├── README.md              # パッケージ README（英語）
├── src/
│   ├── {Name}.php             # プラグインクラス（AbstractPlugin）
│   ├── Admin/                 # 設定ページと設定用 REST API
│   ├── Configuration/         # 設定の値オブジェクト
│   ├── DependencyInjection/   # サービス登録
│   ├── Handler/               # メッセージハンドラ
│   └── Message/               # メッセージ定義
├── routes/                # 設定画面の JavaScript
├── build/                 # ビルド済みの JavaScript / CSS
├── languages/             # 翻訳
└── tests/
```

### AWS 依存

一部のプラグインは AWS サービスを利用します。`async-aws/*` パッケージには、プラグインまたは対応するコンポーネントが依存します:

- `async-aws/sqs` - Amazon SQS（`wppack/sqs-messenger` の依存）
- `async-aws/s3` - Amazon S3（`wppack/s3-storage-plugin` と `wppack/s3-storage` の依存）
- `async-aws/ses` - Amazon SES（`wppack/amazon-mailer` の依存）
- `async-aws/cloud-watch` - Amazon CloudWatch（`wppack/cloudwatch-monitoring` の依存）

### 環境変数（共通）

```bash
# AWS 認証情報（AWS を使うプラグイン共通。IAM ロールを使う環境ではキーは不要）
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
AWS_REGION=ap-northeast-1
```
