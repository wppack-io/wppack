# Messenger

English | [日本語](../../ja/components/messenger/README.md)

Sends work as a "message" and runs it in a "handler". The same code can run the work immediately, or send it to Amazon SQS to run later. Use it to move slow work, such as sending mail or converting images, out of the request.

```mermaid
flowchart LR
    code["dispatch(message)"] --> bus["MessageBus"]
    bus -->|"run immediately"| handler["Handler"]
    bus -->|"with a TransportStamp"| sqs[("Amazon SQS")] --> lambda["Lambda"] --> handler2["Handler"]
```

## Where to start

| Goal | Page |
|---|---|
| Learn the basics | [Send the first message](#send-the-first-message) on this page |
| Write messages and handlers, register them automatically | [Messages and handlers](handlers.md) |
| Run them with Amazon SQS and Lambda | [Amazon SQS](sqs.md) |
| Run them at a set time | [Scheduler](../scheduler/README.md) |
| Add middleware, look up classes | [Reference](reference.md) |

## Installation

```bash
composer require wppack/messenger
```

## Send the first message

### 1. Define the message and the handler

The message is a class with the data the work needs. The handler is a class that receives the message and does the work.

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

### 2. Create the MessageBus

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

With a DI container, [handlers can be registered automatically](handlers.md#registering-handlers-automatically).

### 3. Send the message

```php
$messageBus->dispatch(new SendEmailMessage(
    userId: 123,
    subject: 'Welcome!',
    body: 'Thanks for joining!',
));
```

The handler runs immediately. To run it outside the request, set up [Amazon SQS](sqs.md) and name the transport.

```php
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch($message, [new TransportStamp('sqs')]);
```

Without a `TransportStamp`, or when no transport of that name is registered, the handler runs immediately.

## Testing

`TestMessageBus` records messages without running them.

```php
use WPPack\Component\Messenger\Test\TestMessageBus;

$testBus = new TestMessageBus();
$testBus->dispatch(new SendEmailMessage(userId: 123, subject: 'Test', body: 'Test body'));

$messages = $testBus->getDispatchedMessages();
$this->assertCount(1, $messages);
$this->assertSame(123, $messages[0]->userId);
```

Use `getDispatched()` to check the stamps as well, and `reset()` to clear the records.
