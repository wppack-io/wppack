# プラグイン

[English](../../plugins/README.md) | 日本語

WPPack のコンポーネントを、WordPress の管理画面から設定して使用するためのプラグインです。必要なものだけをインストールできます。

## 目的別の案内

| 目的 | プラグイン |
|---|---|
| Google、Microsoft Entra ID、GitHub などのアカウントでログインする | [OAuthLoginPlugin](oauth-login-plugin.md) |
| SAML 2.0 の IdP でログインする | [SamlLoginPlugin](saml-login-plugin.md) |
| パスキーでログインする | [PasskeyLoginPlugin](passkey-login-plugin.md) |
| IdP からユーザーとグループを管理する（SCIM） | [ScimPlugin](scim-plugin.md) |
| ルールに従ってロールを割り当てる | [RoleProvisioningPlugin](role-provisioning-plugin.md) |
| メディアを Amazon S3 に保存する | [S3StoragePlugin](s3-storage-plugin.md) |
| Amazon SES でメールを送信する | [AmazonMailerPlugin](amazon-mailer-plugin.md) |
| WP-Cron と Action Scheduler を Amazon EventBridge で実行する | [EventBridgeSchedulerPlugin](eventbridge-scheduler-plugin.md) |
| オブジェクトキャッシュに Redis を使用する | [RedisCachePlugin](redis-cache-plugin.md) |
| インフラストラクチャのメトリクスを管理画面に表示する | [MonitoringPlugin](monitoring-plugin.md) |
| デバッグツールバーを表示する | [DebugPlugin](debug-plugin.md) |

MU プラグイン（must-use plugin）は、管理画面での有効化も設定も不要です。インストール方法は、[MU プラグイン](mu-plugins.md)を参照してください。

| 目的 | MU プラグイン |
|---|---|
| AWS Lambda で WordPress を実行する | [Lambda](mu-plugins.md#lambda) |
| `/wp` に配置した WordPress のマルチサイトで URL を修正する | [MultisiteUrlFixer](mu-plugins.md#multisiteurlfixer) |
| WordPress に同梱されたテーマを使用する | [ThemeDirectory](mu-plugins.md#themedirectory) |

## インストール

Composer でインストールし、管理画面でプラグインを有効化します。パッケージ名は、`wppack/` に各ページのファイル名を続けたものです。

```bash
composer require wppack/s3-storage-plugin
```

設定は、各プラグインの設定画面、定数、または環境変数で行います。対応する方法は、各ページを参照してください。

## AWS の認証情報

AWS を使用するプラグインは、共通の認証情報を使用できます。IAM ロールを使用する環境では、キーは不要です。

```bash
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
AWS_REGION=ap-northeast-1
```

AWS の API へのアクセスには、次のパッケージを使用します。プラグインまたは対応するコンポーネントとともにインストールされます。

| パッケージ | サービス | 使用するパッケージ |
|---|---|---|
| `async-aws/s3` | Amazon S3 | `wppack/s3-storage-plugin`、`wppack/s3-storage` |
| `async-aws/ses` | Amazon SES | `wppack/amazon-mailer` |
| `async-aws/scheduler` | Amazon EventBridge Scheduler | `wppack/eventbridge-scheduler-plugin`、`wppack/eventbridge-scheduler` |
| `async-aws/sqs` | Amazon SQS | `wppack/sqs-messenger` |
| `async-aws/cloud-watch` | Amazon CloudWatch | `wppack/cloudwatch-monitoring` |

## プラグインの構成

名前空間は `WPPack\Plugin\{Name}\`、ソースは `src/Plugin/{Name}/` です。各プラグインは共通の構成で、不要なディレクトリは含みません。

| パス | 内容 |
|---|---|
| `wppack-{slug}.php` | プラグインのメインファイル。`Kernel::registerPlugin()` で登録する |
| `src/{Name}.php` | プラグインのクラス（`AbstractPlugin`） |
| `src/Admin/` | 設定画面と、設定用の REST API |
| `src/Configuration/` | 設定の値オブジェクト |
| `src/DependencyInjection/` | サービスの登録 |
| `src/Message/`、`src/Handler/` | メッセージとハンドラー |
| `routes/` | 設定画面の JavaScript |
| `build/` | ビルド済みの JavaScript と CSS |
| `languages/` | 翻訳 |
| `tests/` | テスト |

プラグインの作成方法は、[Kernel コンポーネント](../components/kernel/README.md)を参照してください。
