# AmazonMailerPlugin

[English](../../plugins/amazon-mailer-plugin.md) | 日本語

WordPress のメール送信を Amazon SES に置き換えるプラグイン。`wppack/amazon-mailer` が提供する SES トランスポートを利用し、`wp_mail()` の自動置き換えとバウンス/苦情の記録を行う。

## 概要

AmazonMailerPlugin は `wppack/amazon-mailer` の SES トランスポートを WordPress で実際に使えるようにするプラグインです:

- **wp_mail() 自動置き換え**: DSN を設定してプラグインを有効化すると、`wp_mail()` が SES 経由に変更
- **DSN 設定**: 定数・環境変数の `MAILER_DSN`、または設定画面で SES トランスポートを有効化
- **バウンス/苦情処理**: SES の通知をメッセージに変えて処理するハンドラー（通知を受け取って渡す処理は利用側で用意する）
- **送信抑制リスト**: Permanent バウンスと苦情のアドレスを記録（送信は止めない）

## アーキテクチャ

### パッケージ構成

```
wppack/mailer              ← トランスポート基盤（Mailer, TransportInterface, DSN, Factory）
    ↑
wppack/amazon-mailer       ← SES トランスポート実装（SesApiTransport, SesTransportFactory）
    ↑
wppack/amazon-mailer-plugin   ← WordPress 統合（wp_mail 置き換え, バウンス処理, 設定画面, DI）
```

### レイヤー構成

```
src/Plugin/AmazonMailerPlugin/
├── wppack-amazon-mailer.php                     ← Bootstrap（Kernel::registerPlugin）
├── src/
│   ├── AmazonMailerPlugin.php                   ← PluginInterface 実装
│   ├── Admin/
│   │   ├── AmazonMailerSettingsPage.php         ← 設定ページ UI（WordPress Components）
│   │   └── AmazonMailerSettingsController.php   ← 設定 REST API
│   ├── Configuration/
│   │   └── AmazonMailerConfiguration.php        ← 設定 VO（MAILER_DSN または保存した設定）
│   ├── DependencyInjection/
│   │   └── AmazonMailerPluginServiceProvider.php ← サービス登録
│   ├── Message/
│   │   ├── SesBounceMessage.php                 ← バウンス DTO
│   │   ├── SesComplaintMessage.php              ← 苦情 DTO
│   │   └── SesNotificationNormalizer.php        ← SES 通知 JSON パーサー
│   ├── Handler/
│   │   ├── BounceHandler.php                    ← バウンス処理
│   │   └── ComplaintHandler.php                 ← 苦情処理
│   └── SuppressionList.php                      ← 送信抑制リスト管理
└── tests/
```

### 送信フロー

```
┌─ メール送信 ────────────────────────────────┐
│                                              │
│  wp_mail() / $mailer->send()                 │
│    → WPPack\Component\Mailer\Mailer          │
│    → Transport::fromDsn(DSN)                 │
│      → SesTransportFactory::create()         │
│        → SesApiTransport / SesHttpTransport  │
│          → AsyncAWS SES API                  │
│        → SesSmtpTransport                    │
│          → SES の SMTP エンドポイント        │
│                                              │
└──────────────────────────────────────────────┘
```

`Mailer::boot()` が `wp_mail` フィルタを登録し、WordPress のグローバル `$phpmailer` を WPPack の `PhpMailer`（SES トランスポート付き）に差し替えます。以降の `wp_mail()` 呼び出しはすべて SES 経由で送信されます。

### バウンス/苦情通知フロー

```
┌─ SES 通知 ──────────────────────────────────┐
│                                              │
│  SES → SNS → SQS                            │
│                                              │
└──────────────────────────────────────────────┘
            ↓ 利用側のコンシューマー（Lambda など）
┌─ 通知処理 ──────────────────────────────────┐
│                                              │
│ SesNotificationNormalizer                    │
│   → SES 通知 → SesBounceMessage / ...        │
│ MessageBus::dispatch()                       │
│                                              │
│ BounceHandler                                │
│   → Permanent バウンスを送信抑制リストに追加  │
│                                              │
│ ComplaintHandler                             │
│   → 送信抑制リストに追加                      │
│                                              │
└──────────────────────────────────────────────┘
```

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/amazon-mailer | SES トランスポート（SesApiTransport, SesTransportFactory） |
| wppack/mailer | メール送信基盤（Mailer, TransportInterface） |
| wppack/dependency-injection | DI コンテナ |
| wppack/kernel | プラグインブートストラップ（PluginInterface） |
| wppack/hook | WordPress フック統合 |
| wppack/option | WordPress options ラッパー（`SiteOptionManager`、送信抑制リスト保存） |
| wppack/messenger | メッセージバス（バウンス/苦情ハンドラ） |
| wppack/admin, wppack/rest, wppack/role, wppack/site, wppack/http-foundation | 設定画面と設定 REST API |
| wppack/dsn | DSN の解析 |

設定画面で Azure Communication Services / SendGrid を選ぶには、それぞれ `wppack/azure-mailer` / `wppack/sendgrid-mailer` が必要です。

## 名前空間

```
WPPack\Plugin\AmazonMailerPlugin\
```

## 設定

`MAILER_DSN` を定数または環境変数で定義するか、[設定ページ](#設定ページ)で保存して SES を有効にします。優先順位は、定数、環境変数、設定ページの順です。どれもなければ、プラグインは `wp_mail()` に手を加えません。

```php
// wp-config.php
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

AWS の認証情報は DSN に含めるか、環境変数で設定します。

```bash
# 環境変数で認証情報を設定する場合（DSN に含めない場合）
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
```

IAM ロール認証を使う場合は、DSN にキーを含めず `default` ホストのみ指定します:

```php
define('MAILER_DSN', 'ses+api://default?region=ap-northeast-1');
```

アクセスキーやシークレットキーに `/` や `+` などの記号が含まれる場合は、URL エンコードしてください。

### DSN オプション

| オプション | 説明 |
|-----------|------|
| `region` | AWS リージョン（デフォルト: `us-east-1`） |
| `configuration_set` | SES の Configuration Set 名（`ses` / `ses+api` / `ses+https`） |
| `session_token` | 一時認証情報のセッショントークン（`ses` / `ses+api` / `ses+https`） |

`ses` / `ses+api` / `ses+https` では、ホストを `default` 以外にすると、その値をエンドポイントのホストとして使います。

### 対応 DSN スキーム

| スキーム | トランスポート | 説明 |
|---------|--------------|------|
| `ses`, `ses+api` | SesApiTransport | SES v2 API の `SendEmail`（構造化した内容を送る） |
| `ses+https` | SesHttpTransport | SES v2 API の `SendEmail`（MIME メッセージをそのまま送る） |
| `ses+smtp` | SesSmtpTransport | SES SMTP（STARTTLS、ポート 587） |
| `ses+smtps` | SesSmtpTransport | SES SMTP（TLS、ポート 465） |

`ses+smtp` / `ses+smtps` の DSN には、SES の SMTP ユーザー名とパスワードが必要です。

> [!WARNING]
> プラグインは PHPMailer の `SMTP` クラスを読み込みません。利用側のコードで `wp-includes/PHPMailer/SMTP.php` を読み込まない限り、SMTP の DSN（`ses+smtp`, `ses+smtps`, `smtp`, `smtps`）での送信は `Class "PHPMailer\PHPMailer\SMTP" not found` で失敗します。API のトランスポートには影響しません。

## 主要クラス

### AmazonMailerPlugin

`PluginInterface` 実装。`Kernel::registerPlugin()` で登録される。

```php
namespace WPPack\Plugin\AmazonMailerPlugin;

final class AmazonMailerPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;  // RegisterMessageHandlersPass, RegisterHookSubscribersPass, RegisterTransportFactoriesPass
    public function boot(Container $container): void;  // 設定ページの登録と Mailer::boot() の呼び出し
}
```

`boot()` は設定ページと設定 REST API を登録します。DSN が設定されていれば、`Container` から `Mailer` を取得して `boot()` を呼び、`wp_mail` フィルタを登録します。

### Configuration\AmazonMailerConfiguration

設定 VO。`MAILER_DSN` を PHP 定数または環境変数から読み込み、どちらもなければ設定ページで保存した DSN（オプション `wppack_mailer`）を使います。

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Configuration;

final readonly class AmazonMailerConfiguration
{
    public const OPTION_NAME = 'wppack_mailer';

    public function __construct(public string $dsn);

    public static function fromEnvironment(): self;  // MAILER_DSN 定数 or 環境変数
    public static function fromEnvironmentOrOptions(): self;  // 定数 → 環境変数 → 保存した設定
    public static function hasConfiguration(): bool;
    public static function saved(): array;
}
```

### DependencyInjection\AmazonMailerPluginServiceProvider

DI サービスプロバイダ。`registerAdmin()` は設定ページと設定 REST API のサービスを常に登録します。`register()` は DSN が設定されているときだけ呼ばれ、以下のサービスを登録します:

- `MessageBusInterface` — 同期実行のメッセージバス（未登録の場合）
- `AmazonMailerConfiguration` — 設定 VO（fromEnvironmentOrOptions ファクトリ）
- `SesTransportFactory` — SES トランスポートファクトリ（`mailer.transport_factory` タグ）
- `NativeTransportFactory` — ネイティブ・SMTP トランスポートファクトリ
- `Transport` — トランスポートルーター（RegisterTransportFactoriesPass でファクトリ注入）
- `Mailer` — メーラー（`createMailer()` が DSN からトランスポートを作る）
- `SesNotificationNormalizer` — SES 通知 JSON パーサー
- `SuppressionList` — 送信抑制リスト（`SiteOptionManager` を使う）
- `BounceHandler` / `ComplaintHandler` — メッセージハンドラ（`SuppressionList` を注入、`messenger.message_handler` タグ）

### Message\SesBounceMessage / SesComplaintMessage

SES のバウンスおよび苦情通知のメッセージ DTO。

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Message;

final readonly class SesBounceMessage
{
    public function __construct(
        public string $messageId,
        public string $bounceType,        // 'Permanent' | 'Transient' | 'Undetermined'
        public string $bounceSubType,
        /** @var list<string> */
        public array $bouncedRecipients,
        public \DateTimeImmutable $timestamp,
    ) {}
}

final readonly class SesComplaintMessage
{
    public function __construct(
        public string $messageId,
        public string $complaintFeedbackType,
        /** @var list<string> */
        public array $complainedRecipients,
        public \DateTimeImmutable $timestamp,
    ) {}
}
```

### Message\SesNotificationNormalizer

SES の通知 JSON をメッセージオブジェクトに変換します。渡すのは SES の通知そのもので、SNS の外側の JSON（`Message` を持つもの）ではありません。種類は `notificationType`（Identity の通知）か `eventType`（Configuration Set のイベント）から読み、`Bounce` / `Complaint` 以外は空の配列になります。

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Message;

final readonly class SesNotificationNormalizer
{
    /** @return list<SesBounceMessage|SesComplaintMessage> */
    public function normalize(array $notification): array;
}
```

入力フォーマット:

```json
{
  "notificationType": "Bounce",
  "mail": { "messageId": "..." },
  "bounce": {
    "bounceType": "Permanent",
    "bounceSubType": "General",
    "bouncedRecipients": [{ "emailAddress": "..." }],
    "timestamp": "2024-01-15T10:30:00.000Z"
  }
}
```

### Handler\BounceHandler

バウンス通知を処理します。Permanent バウンスの場合は、バウンスしたアドレスを送信抑制リスト（ネットワークオプション `wppack_ses_suppression_list`）に追加します。

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Handler;

#[AsMessageHandler]
final readonly class BounceHandler
{
    public function __construct(
        private SuppressionList $suppressionList,
        private ?LoggerInterface $logger = null,
    );
    public function __invoke(SesBounceMessage $message): void;
}
```

### Handler\ComplaintHandler

苦情通知を処理し、苦情を申し立てたメールアドレスを送信抑制リストに追加します。

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Handler;

#[AsMessageHandler]
final readonly class ComplaintHandler
{
    public function __construct(
        private SuppressionList $suppressionList,
        private ?LoggerInterface $logger = null,
    );
    public function __invoke(SesComplaintMessage $message): void;
}
```

## 使用例

### プラグイン有効化で wp_mail() を自動置き換え

DSN を設定してプラグインを有効化するだけで完了します。

```php
// wp-config.php
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

```php
// 既存のコードを変更する必要はない
wp_mail('user@example.com', 'Subject', 'Message body');
```

### バウンス/苦情通知の処理

SES の通知を SNS → SQS で受け取り、`MessageBus` にディスパッチすると、対応するハンドラが実行されます。SQS からの受信はプラグインに含まれません。`wppack/sqs-messenger` の `SqsEventHandler` が扱えるのは `SqsTransport` が送った形式のメッセージだけなので、通知をメッセージに変えるコンシューマーを用意してください。

#### SES SNS 通知の設定手順

1. **SNS トピック作成**: AWS コンソールで SNS トピック（例: `ses-notifications`）を作成
2. **SES 通知設定**: SES の Identity の通知（Feedback notifications）で、バウンスと苦情を SNS トピックに送信するよう設定。Configuration Set のイベントを SNS へ送る方法でもよい
3. **SQS キュー作成**: SQS キュー（例: `ses-notifications-queue`）を作成し、SNS トピックをサブスクライブ
4. **コンシューマー作成**: キューを読む Lambda などで WordPress を読み込み、通知をディスパッチ

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesNotificationNormalizer;

// WordPress の読み込み後（init 以降）に実行する。$sqsEvent は Lambda が受け取った SQS イベント
$container = Kernel::getInstance()->getContainer();
$normalizer = $container->get(SesNotificationNormalizer::class);
$bus = $container->get(MessageBusInterface::class);

foreach ($sqsEvent['Records'] as $record) {
    // SNS の外側の JSON の Message に、SES の通知が JSON 文字列で入っている
    // （サブスクリプションの raw message delivery を有効にした場合は、本文がそのまま通知になる）
    $sns = json_decode($record['body'], true, flags: JSON_THROW_ON_ERROR);
    $notification = json_decode($sns['Message'], true, flags: JSON_THROW_ON_ERROR);

    foreach ($normalizer->normalize($notification) as $message) {
        $bus->dispatch($message);
    }
}
```

#### カスタムハンドラ

同じメッセージに自分のハンドラを追加できます。サービスとしてコンテナに登録すれば、`#[AsMessageHandler]` によりハンドラになります。

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesBounceMessage;

#[AsMessageHandler]
final readonly class CustomBounceHandler
{
    public function __construct(private LoggerInterface $logger) {}

    public function __invoke(SesBounceMessage $message): void
    {
        foreach ($message->bouncedRecipients as $recipient) {
            $this->logger->warning('Bounce: {recipient} ({type})', [
                'recipient' => $recipient,
                'type' => $message->bounceType,
            ]);
        }
    }
}

// 自分のプラグインの register(ContainerBuilder $builder) で登録する
// （LoggerInterface は wppack/logger の LoggerServiceProvider が登録する）
$builder->register(CustomBounceHandler::class)
    ->addArgument(new Reference(LoggerInterface::class));
```

## 送信抑制リスト

バウンス/苦情ハンドラは `wppack_ses_suppression_list` オプションに JSON 配列でメールアドレスを保存します。マルチサイトではネットワークオプションです（すべてのサイトが同じアカウントで送信するため）。

- **Permanent バウンス**: アドレスを小文字に正規化して追加
- **苦情**: すべての苦情タイプでアドレスを追加
- **Transient / Undetermined バウンス**: 抑制リストには追加しない

ハンドラーは PSR-3 ロガーを受け取れますが、プラグインのサービス登録ではロガーを渡していないため、通知の内容はログに残りません。

このリストは記録用で、プラグインは送信前にこのリストを確認しません。載っているアドレスにも `wp_mail()` は送信を試みます。送信を止めたい場合は、SES のアカウント単位の抑制リスト（アカウントレベルのサプレッションリスト）を有効にしてください。SES はそこに載っているアドレスへの配信を落とします。

## 設定ページ

管理画面の **設定 > Mail** に設定ページを提供します。マルチサイトでは、設定はネットワーク全体で 1 つ（ネットワークオプション）で、設定ページはネットワーク管理画面に置かれます。以前の版でサイトごとに保存した設定は読まれないため、ネットワーク管理画面で保存し直してください。WordPress Components（`@wordpress/components`）で構築され、カスタム REST API エンドポイント（`/wppack/v1/mailer/settings`）を使用します。

### 機能

- **トランスポート選択**: SES（API / HTTP / SMTP）、Azure Communication Services、SendGrid、SMTP、PHP の `mail()`、または直接 DSN 入力から選択（Azure と SendGrid は対応パッケージがある場合だけ表示）
- **プロバイダ固有のフィールド**: 各トランスポートの `TransportDefinition` から動的にフィールドを生成
- **テストメール送信**: 管理者メールアドレスにテストメールを送信（`/wppack/v1/mailer/test`）
- **送信抑制リスト表示**: バウンス/苦情で追加されたアドレスを確認（SES のトランスポートを選んだときに表示）。「削除」でリストからアドレスを消せる

### セキュリティ

- `#[IsGranted('manage_options')]` による権限チェック
- マルチサイトでは `manage_network_options` も必要（`#[Permission(callback: 'mayChangeNetworkSettings')]`）。サイトの管理者は変更できません
- `MAILER_DSN` が定数/環境変数で設定されている場合は readonly 表示
- DSN 全体とパスワード欄は API レスポンスでマスク（`AmazonMailerConfiguration::MASKED_VALUE`）
- マスク値がそのまま送信された場合は既存値を保持

### REST API エンドポイント

| メソッド | エンドポイント | 説明 |
|---------|--------------|------|
| GET | `/wppack/v1/mailer/settings` | 現在の設定を取得 |
| POST | `/wppack/v1/mailer/settings` | 設定を保存 |
| POST | `/wppack/v1/mailer/test` | テストメールを送信 |

## 関連ドキュメント

- [Mailer コンポーネント](../components/mailer/README.md)
- [AmazonMailer コンポーネント](../components/mailer/amazon-mailer.md)
