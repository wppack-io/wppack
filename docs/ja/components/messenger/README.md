# Messenger

[English](../../../components/messenger/README.md) | 日本語

処理の内容を「メッセージ」として送信し、「ハンドラー」で実行するコンポーネントです。同じコードのまま、処理をその場で実行するか、Amazon SQS に送信して後で実行するかを選択できます。メールの送信や画像の変換など、時間のかかる処理をリクエストの外で実行する場合に使用します。

```mermaid
flowchart LR
    code["dispatch(メッセージ)"] --> bus["MessageBus"]
    bus -->|"そのまま実行"| handler["ハンドラー"]
    bus -->|"TransportStamp を指定"| sqs[("Amazon SQS")] --> lambda["Lambda"] --> handler2["ハンドラー"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のメッセージを送信する](#最初のメッセージを送信する) |
| メッセージとハンドラーの書き方を調べる、自動で登録する | [メッセージとハンドラー](handlers.md) |
| Amazon SQS と Lambda で実行する | [Amazon SQS](sqs.md) |
| 決まった時刻に実行する | [Scheduler](../scheduler/README.md) |
| ミドルウェアを追加する、クラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/messenger
```

## 最初のメッセージを送信する

### 1. メッセージとハンドラーを定義する

メッセージは、処理に必要なデータを持つクラスです。ハンドラーは、メッセージを受け取って処理を実行するクラスです。

```php
final readonly class SendEmailMessage
{
    public function __construct(
        public int $userId,
        public string $subject,
        public string $body,
    ) {}
}

final class SendEmailMessageHandler
{
    public function __invoke(SendEmailMessage $message): void
    {
        $user = get_userdata($message->userId);

        if ($user !== false) {
            wp_mail($user->user_email, $message->subject, $message->body);
        }
    }
}
```

### 2. MessageBus を作成する

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;

$messageBus = new MessageBus([
    new HandleMessageMiddleware(new HandlerLocator([
        SendEmailMessage::class => [new SendEmailMessageHandler()],
    ])),
]);
```

DI コンテナを使用する場合は、[ハンドラーを自動で登録](handlers.md#ハンドラーを自動で登録する)できます。

### 3. メッセージを送信する

```php
$messageBus->dispatch(new SendEmailMessage(
    userId: 123,
    subject: 'Welcome!',
    body: 'Thanks for joining!',
));
```

ハンドラーがその場で実行されます。リクエストの外で実行するには、[Amazon SQS](sqs.md) を設定し、送信先を指定します。

```php
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch($message, [new TransportStamp('sqs')]);
```

`TransportStamp` がない場合、または指定した名前の送信先が登録されていない場合は、その場で実行されます。

## テストする

`TestMessageBus` は、メッセージを実行せずに記録します。

```php
use WPPack\Component\Messenger\Test\TestMessageBus;

$testBus = new TestMessageBus();
$testBus->dispatch(new SendEmailMessage(userId: 123, subject: 'Test', body: 'Test body'));

$messages = $testBus->getDispatchedMessages();
$this->assertCount(1, $messages);
$this->assertSame(123, $messages[0]->userId);
```

Stamp も確認する場合は `getDispatched()` を、記録を削除する場合は `reset()` を使用します。
