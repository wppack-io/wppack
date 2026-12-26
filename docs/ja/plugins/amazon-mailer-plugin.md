# AmazonMailerPlugin

[English](../../plugins/amazon-mailer-plugin.md) | 日本語

WordPress のメールを Amazon SES で送信するプラグインです。`wp_mail()` を使用する既存のコードを変更する必要はありません。バウンスと苦情の通知を処理し、該当するアドレスを記録することもできます。

```mermaid
flowchart LR
    wp["wp_mail()"] --> plugin["AmazonMailerPlugin"] --> ses["Amazon SES"]
    ses -->|"バウンスと苦情"| queue["Amazon SNS<br/>Amazon SQS"]
    queue --> consumer["コンシューマー<br/>（利用側で作成）"] --> list["サプレッションリスト"]
```

| 目的 | 方法 |
|---|---|
| 管理画面で送信方法を設定する | [**設定 > メール**](#管理画面で設定する) |
| 定数または環境変数で設定する | [`MAILER_DSN`](#定数または環境変数で設定する) |
| 送信を確認する | **設定 > メール**の**テストメール送信** |
| バウンスと苦情を記録する | [バウンス/苦情通知の処理](#バウンス苦情通知の処理) |
| 記録されたアドレスを確認する、削除する | [**サプレッションリスト**](#サプレッションリスト) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。

```bash
composer require wppack/amazon-mailer-plugin
```

送信元のドメインまたはメールアドレスを SES で検証し、送信を許可する IAM ポリシーを設定します。ポリシーは [Amazon SES で送信する](../components/mailer/amazon-ses.md#2-権限を設定する)を参照してください。

プラグインを有効化し、次のどちらかの方法で送信方法を設定します。設定するまで、プラグインは `wp_mail()` を変更しません。

### 管理画面で設定する

**設定 > メール**で**プロバイダー**を選択し、項目を入力して保存します。

| プロバイダー | 項目 |
|---|---|
| Amazon SES (API)、Amazon SES (HTTP) | アクセスキー、リージョン、Configuration Set。IAM ロールを使用する場合は、アクセスキーを省略する |
| Amazon SES (SMTP) | SES の SMTP 用のユーザー名とパスワード、リージョン |
| Azure Communication Services、SendGrid | 接続情報。それぞれ `wppack/azure-mailer`、`wppack/sendgrid-mailer` をインストールした場合に表示される |
| SMTP、PHP の `mail()` | SMTP サーバーの接続情報 |
| DSN の直接入力 | DSN |

保存後に**テストメール送信**を選択すると、サイトの管理者メールアドレスにテストメールを送信します。

マルチサイトでは、ネットワーク管理画面で設定します。設定は、ネットワーク全体で共有します。変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。

### 定数または環境変数で設定する

```php
// wp-config.php
// IAM ロールを使用する
define('MAILER_DSN', 'ses+api://default?region=ap-northeast-1');

// アクセスキーを使用する
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

優先順位は、定数、環境変数、管理画面の設定の順です。`MAILER_DSN` を設定すると、管理画面では変更できません。

アクセスキーは、環境変数でも設定できます。

```bash
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
```

DSN のスキームとオプション、記号を含むキーの指定方法は、[Amazon SES で送信する](../components/mailer/amazon-ses.md#送信方式を選択する)を参照してください。

## バウンス/苦情通知の処理

SES の通知を SNS と SQS で受信し、プラグインのメッセージに変換して送信すると、ハンドラーが該当するアドレスを[サプレッションリスト](#サプレッションリスト)に追加します。SQS から受信する処理はプラグインに含まれないため、コンシューマーを作成します。

1. SNS トピック（例: `ses-notifications`）を作成します。
2. SES の ID の通知（Feedback notifications）で、バウンスと苦情の送信先に SNS トピックを指定します。Configuration Set のイベントを SNS に送信する方法も使用できます。
3. SQS キュー（例: `ses-notifications-queue`）を作成し、SNS トピックをサブスクライブします。
4. キューを読み取る Lambda 関数などで WordPress を読み込み、次のコードを `init` アクション以降に実行します。

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesNotificationNormalizer;

$container = Kernel::getInstance()->getContainer();
$normalizer = $container->get(SesNotificationNormalizer::class);
$bus = $container->get(MessageBusInterface::class);

// $sqsEvent は Lambda が受け取った SQS イベント
foreach ($sqsEvent['Records'] as $record) {
    // SES の通知は、SNS の JSON の Message に JSON 文字列で格納されている
    $sns = json_decode($record['body'], true, flags: JSON_THROW_ON_ERROR);
    $notification = json_decode($sns['Message'], true, flags: JSON_THROW_ON_ERROR);

    foreach ($normalizer->normalize($notification) as $message) {
        $bus->dispatch($message);
    }
}
```

- サブスクリプションの raw message delivery を有効にした場合は、`$record['body']` が SES の通知そのものになります。
- `normalize()` は、`notificationType`（ID の通知）または `eventType`（Configuration Set のイベント）が `Bounce` と `Complaint` の通知を変換します。それ以外の場合は、空の配列を返します。
- `wppack/sqs-messenger` の `SqsEventHandler` は、`SqsTransport` が送信したメッセージだけに対応しているため、SES の通知には使用できません。

### 独自のハンドラーを追加する

ハンドラーを作成し、独自のプラグインの `register()` でサービスとして登録します。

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

// 独自のプラグインの register(ContainerBuilder $builder)
$builder->register(CustomBounceHandler::class)
    ->addArgument(new Reference(LoggerInterface::class));
```

| メッセージ | プロパティ |
|---|---|
| `SesBounceMessage` | `messageId`、`bounceType`（`Permanent`、`Transient`、`Undetermined`）、`bounceSubType`、`bouncedRecipients`、`timestamp` |
| `SesComplaintMessage` | `messageId`、`complaintFeedbackType`、`complainedRecipients`、`timestamp` |

## サプレッションリスト

| 通知 | 処理 |
|---|---|
| `Permanent` のバウンス | アドレスを追加する |
| `Transient`、`Undetermined` のバウンス | 追加しない |
| 苦情 | 種類にかかわらず、アドレスを追加する |

すべての通知の内容は、[Logger](../components/logger/README.md) の `info` レベルでログに出力されます。

リストは、プロバイダーに Amazon SES を選択すると、**設定 > メール**に表示されます。**削除**を選択すると、アドレスをリストから削除します。

このリストは記録用です。リストにあるアドレスへの `wp_mail()` も送信されます。送信を停止する場合は、SES のアカウントレベルのサプレッションリストを有効にしてください。

アドレスは小文字に変換し、JSON 配列としてネットワークオプション `wppack_ses_suppression_list` に保存します。

## 内部構成

設定がある場合、プラグインは次のサービスを DI コンテナに登録し、`Mailer::boot()` を呼び出して `wp_mail()` の送信方法を変更します。

| サービス | 内容 |
|---|---|
| `Mailer` | 設定した DSN で送信する [Mailer](../components/mailer/README.md) |
| `AmazonMailerConfiguration` | `MAILER_DSN` または保存した設定（ネットワークオプション `wppack_mailer`）から取得した DSN |
| `MessageBusInterface` | メッセージを同期で処理するバス。登録済みの場合は、そのバスを使用する |
| `SesNotificationNormalizer` | SES の通知をメッセージに変換する |
| `SuppressionList`、`BounceHandler`、`ComplaintHandler` | サプレッションリストと、通知のハンドラー |

設定画面は、次の REST API を使用します。

| メソッド | エンドポイント | 説明 |
|---|---|---|
| GET | `/wppack/v1/mailer/settings` | 設定を取得する |
| POST | `/wppack/v1/mailer/settings` | 設定を保存する |
| POST | `/wppack/v1/mailer/test` | テストメールを送信する |
| DELETE | `/wppack/v1/mailer/suppression/{email}` | アドレスをサプレッションリストから削除する |

DSN とパスワードは、応答では `********` になります。`********` のまま保存すると、保存済みの値が維持されます。

## 関連ドキュメント

- [Amazon SES で送信する](../components/mailer/amazon-ses.md): 送信方式の選択、DSN のオプション
- [Mailer コンポーネント](../components/mailer/README.md)
