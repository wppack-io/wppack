# WPPack Messenger

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=messenger)](https://codecov.io/github/wppack-io/wppack)

Transport-agnostic messaging bus for WordPress.

## Installation

```bash
composer require wppack/messenger
```

## Usage

### Define Messages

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

### Define Handlers

`RegisterMessageHandlersPass` registers them in the DI container:

```php
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SendEmailMessageHandler
{
    public function __invoke(SendEmailMessage $message): void
    {
        // Handle the message
    }
}
```

### Dispatch Messages

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;

$messageBus = new MessageBus([
    new HandleMessageMiddleware(new HandlerLocator([
        SendEmailMessage::class => [new SendEmailMessageHandler()],
    ])),
]);

$messageBus->dispatch(new SendEmailMessage(
    userId: 123,
    subject: 'Welcome!',
    body: 'Thanks for joining!',
));
```

### Envelope & Stamps

```php
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch(
    new SendEmailMessage(userId: 123, subject: 'Reminder', body: '...'),
    [new TransportStamp('sqs'), new DelayStamp(delayInMilliseconds: 300_000)],
);
```

## Architecture

Messages with a `TransportStamp` are sent to that transport; all others are handled immediately in the current process. With `wppack/sqs-messenger`, messages go to SQS and are consumed by Lambda (Bref) workers that bootstrap WordPress and run the handler.

## Testing

```php
use WPPack\Component\Messenger\Test\TestMessageBus;

$testBus = new TestMessageBus();
$testBus->dispatch(new SendEmailMessage(userId: 1, subject: 'Hi', body: '...'));
$testBus->getDispatchedMessages(); // [SendEmailMessage]
```

## Documentation

See [docs/components/messenger/](../../../docs/components/messenger/) for full documentation.

## License

MIT
