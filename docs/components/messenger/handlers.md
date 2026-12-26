# Messages and handlers

English | [日本語](../../ja/components/messenger/handlers.md)

## Defining a message

No interface or attribute is needed. A message sent to Amazon SQS is converted to JSON, so follow these rules:

- Define all data as public properties in the constructor.
- Values can be strings, numbers, booleans, arrays, backed enums, dates, and objects with such values.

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

## Defining a handler

`__invoke()` of a class with `#[AsMessageHandler]` handles messages of the type of its argument.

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

To handle several messages in one class, put it on the methods.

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

### Parameters of the attribute

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `handles` | `?string` | `null` | Names the message class explicitly (instead of inferring it from the parameter type) |
| `method` | `?string` | `null` | Name of the method to call when the attribute is on a class (`__invoke` if omitted) |
| `priority` | `int` | `0` | Handler priority (higher values run first) |

When a message has several handlers, all of them run.

## Registering handlers automatically

Handlers with `#[AsMessageHandler]` are added to the `HandlerLocator` when they are services of the DI container and `RegisterMessageHandlersPass` is added.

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

// Register the handler as a service
$builder->register(ProcessImageHandler::class);

$builder->addCompilerPass(new RegisterMessageHandlersPass());
$container = $builder->compile();

$container->get(MessageBusInterface::class)->dispatch(new ProcessImageMessage(attachmentId: 42));
```

Without the attribute, tag the service with `messenger.message_handler` (`RegisterMessageHandlersPass::TAG`).

## Registering handlers by hand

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

// Register one handler
$handlerLocator->addHandler(
    SendEmailMessage::class,
    [new SendEmailMessageHandler($mailer), '__invoke'],
    'SendEmailMessageHandler',
);
```

They run in the order they were added. A handler can also be registered for a parent class or an interface of the message.

## When a handler fails

| Situation | Behavior |
|---|---|
| A handler threw an exception | Runs the other handlers, then throws a `HandlerFailedException` |
| No handler is registered | Throws a `NoHandlerForMessageException` |

When the handler runs immediately, the caller of `dispatch()` gets the exception. In Lambda, SQS delivers the message again ([Amazon SQS](sqs.md#retrying-failed-messages)).
