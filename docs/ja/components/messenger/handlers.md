# メッセージとハンドラー

[English](../../../components/messenger/handlers.md) | 日本語

## メッセージを定義する

インターフェースやアトリビュートは不要です。Amazon SQS に送信するメッセージは JSON に変換されるため、次の規則に従ってください。

- すべてのデータを、コンストラクターの public プロパティとして定義します。
- 値には、文字列、数値、真偽値、配列、バックド enum、日時、これらを持つオブジェクトを使用します。

```php
final readonly class SendEmailMessage
{
    public function __construct(
        public int $userId,
        public string $subject,
        public string $body,
    ) {}
}
```

## ハンドラーを定義する

`#[AsMessageHandler]` を付けたクラスの `__invoke()` が、引数の型のメッセージを処理します。

```php
use WPPack\Component\Mailer\Email;
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SendEmailMessageHandler
{
    public function __construct(
        private readonly Mailer $mailer,
    ) {}

    public function __invoke(SendEmailMessage $message): void
    {
        $user = get_userdata($message->userId);
        if ($user === false) {
            return;
        }

        $email = (new Email())
            ->from('noreply@example.com')
            ->to($user->user_email)
            ->subject($message->subject)
            ->html($message->body);

        $this->mailer->send($email);
    }
}
```

1 つのクラスで複数のメッセージを処理する場合は、メソッドに付けます。

```php
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

final class NotificationHandler
{
    #[AsMessageHandler]
    public function handleEmail(SendEmailMessage $message): void { /* ... */ }

    #[AsMessageHandler]
    public function handleSms(SendSmsMessage $message): void { /* ... */ }
}
```

### アトリビュートのパラメータ

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `handles` | `?string` | `null` | メッセージクラス名を明示（引数型推論の代替） |
| `method` | `?string` | `null` | クラスに付けたときに呼び出すメソッド名（省略時は `__invoke`） |
| `priority` | `int` | `0` | ハンドラー優先度（高い値が先に実行） |

同じメッセージに複数のハンドラーがある場合は、すべて実行されます。

## ハンドラーを自動で登録する

`#[AsMessageHandler]` を付けたハンドラーは、DI コンテナに登録し、`RegisterMessageHandlersPass` を追加すると `HandlerLocator` に登録されます。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Messenger\DependencyInjection\RegisterMessageHandlersPass;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;

$builder = new ContainerBuilder();

$builder->register(HandlerLocator::class);
$builder->register(HandleMessageMiddleware::class)
    ->addArgument(new Reference(HandlerLocator::class));
$builder->register(MessageBus::class)
    ->addArgument([new Reference(HandleMessageMiddleware::class)]);
$builder->setAlias(MessageBusInterface::class, MessageBus::class);

// ハンドラーをサービスとして登録
$builder->register(ProcessImageHandler::class);

$builder->addCompilerPass(new RegisterMessageHandlersPass());
$container = $builder->compile();

$container->get(MessageBusInterface::class)->dispatch(new ProcessImageMessage(attachmentId: 42));
```

アトリビュートを使用しない場合は、サービスに `messenger.message_handler` タグ（`RegisterMessageHandlersPass::TAG`）を付けます。

## ハンドラーを手動で登録する

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;

$handlerLocator = new HandlerLocator([
    SendEmailMessage::class => [
        [new SendEmailMessageHandler($mailer), '__invoke'],
    ],
    ProcessImageMessage::class => [
        [new ProcessImageHandler(), '__invoke'],
    ],
]);

// 個別登録
$handlerLocator->addHandler(
    SendEmailMessage::class,
    [new SendEmailMessageHandler($mailer), '__invoke'],
    'SendEmailMessageHandler',
);
```

登録した順に実行されます。メッセージの親クラスやインターフェースに登録することもできます。

## 失敗した場合

| 状況 | 動作 |
|---|---|
| ハンドラーが例外をスローした | 残りのハンドラーを実行した後、`HandlerFailedException` をスローする |
| ハンドラーが登録されていない | `NoHandlerForMessageException` をスローする |

その場で実行した場合、例外は `dispatch()` の呼び出し元に届きます。Lambda で実行した場合は、SQS がメッセージを再配信します（[Amazon SQS](sqs.md#失敗したメッセージの再実行)）。
