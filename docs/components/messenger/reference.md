# Messenger reference

English | [日本語](../../ja/components/messenger/reference.md)

How the MessageBus works inside, and the classes. For how to use it, see [Messenger](README.md).

## Flow

`dispatch()` wraps the message in an `Envelope` and runs the middleware in the order they were given.

```mermaid
flowchart TB
    subgraph app["Application"]
        dispatch["$messageBus->dispatch(new SendEmailMessage(...))"]
    end
    subgraph bus["MessageBus"]
        wrap["Envelope::wrap($message, $stamps)"]
        subgraph stack["MiddlewareStack"]
            m1["AddBusNameStampMiddleware"] --> m2["AddMultisiteStampMiddleware"] --> m3["SendMessageMiddleware<br/>→ TransportInterface"] --> m4["HandleMessageMiddleware<br/>→ HandlerLocator"]
        end
        wrap --> m1
    end
    subgraph transport["Transport"]
        sync["SyncTransport<br/>(synchronous)"]
        sqs["SqsTransport<br/>(SQS bridge)"]
        more["... (extensible)"]
    end
    dispatch --> wrap
    m3 --> transport
```

## Envelope and stamps

An `Envelope` is a message with information such as the transport or a delay (stamps). The second argument of `dispatch()` adds stamps, so you normally do not create it yourself.

```php
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\Stamp\DelayStamp;

$envelope = Envelope::wrap($message, [new DelayStamp(5000)]);

$envelope->getMessage();                  // the message
$envelope->last(DelayStamp::class);       // the stamp added last, or null
$envelope->all(DelayStamp::class);        // the stamps of the class; all stamps without an argument

// Return a new Envelope with the change
$envelope = $envelope->with(new DelayStamp(10000));
$envelope = $envelope->withoutAll(DelayStamp::class);
```

### Built-in stamps

| Stamp | Constructor | Description |
|-------|-------------|------|
| `DelayStamp` | `delayInMilliseconds: int` | Delays delivery by the given number of milliseconds (supported by `SqsTransport`; ignored when handled synchronously) |
| `PriorityStamp` | `priority: int = 0` | Message priority (not used by the built-in middleware and transports) |
| `TransportStamp` | `transportName: string` | Names the transport to send to |
| `BusNameStamp` | `busName: string` | Name of the dispatching bus (added by `AddBusNameStampMiddleware`) |
| `MultisiteStamp` | `blogId: int` | Blog ID (added by `AddMultisiteStampMiddleware`) |
| `SentStamp` | `transportName: string` | Marks the message as sent (added by the transport's `send()`) |
| `ReceivedStamp` | `transportName: string` | Marks the message as received (added by the consumer) |
| `HandledStamp` | `result: mixed, handlerName: string` | Marks the message as handled (added by `HandleMessageMiddleware`) |

## Middleware

### Built-in middleware

| Middleware | Description |
|------------|------|
| `AddBusNameStampMiddleware` | Adds a `BusNameStamp`. The constructor takes `busName` (default `'default'`) |
| `AddMultisiteStampMiddleware` | Adds a `MultisiteStamp` with the current blog ID (on a single site too; an existing stamp is kept) |
| `SendMessageMiddleware` | Sends the message to the transport named by `TransportStamp`. Does not send if there is a `ReceivedStamp` or `SentStamp`. With an asynchronous transport, the message does not reach the handlers |
| `HandleMessageMiddleware` | Gets the handlers from `HandlerLocatorInterface` and runs them. Adds a `HandledStamp`. If a handler throws, the remaining handlers still run, and `HandlerFailedException` is thrown at the end. If there is no handler, throws `NoHandlerForMessageException` (suppressed with the constructor argument `allowNoHandlers: true`) |

### Adding middleware

Implement `MiddlewareInterface` and pass it to `MessageBus`. `$stack->next()` returns the next middleware.

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Middleware\MiddlewareInterface;
use WPPack\Component\Messenger\Middleware\StackInterface;
use WPPack\Component\Messenger\Envelope;

final class LoggingMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $this->logger->info('Dispatching {class}', [
            'class' => $envelope->getMessage()::class,
        ]);

        $envelope = $stack->next()->handle($envelope, $stack);

        $this->logger->info('Dispatched {class}', [
            'class' => $envelope->getMessage()::class,
        ]);

        return $envelope;
    }
}
```

```php
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\AddBusNameStampMiddleware;
use WPPack\Component\Messenger\Middleware\AddMultisiteStampMiddleware;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;

$messageBus = new MessageBus([
    new LoggingMiddleware($logger),
    new AddBusNameStampMiddleware('command'),
    new AddMultisiteStampMiddleware(),
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);
```

## Transports

| Class | Name | Behavior |
|---|---|---|
| `SyncTransport` | `sync` | Runs the handler immediately. It can stand in for SQS in development |
| `SqsTransport` | `sqs` | Sends to [Amazon SQS](sqs.md) |

To add another transport, implement `TransportInterface` and pass it to `SendMessageMiddleware`.

```php
namespace WPPack\Component\Messenger\Transport;

interface TransportInterface
{
    public function getName(): string;
    public function send(Envelope $envelope): Envelope;
}
```

To run without SQS in development, register `SyncTransport` under the name `sqs`.

```php
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Transport\SyncTransport;

new SendMessageMiddleware(['sqs' => new SyncTransport()]);
```

## HandlerLocatorInterface

Returns the handlers of a message.

```php
namespace WPPack\Component\Messenger\Handler;

interface HandlerLocatorInterface
{
    /**
     * @return iterable<HandlerDescriptor>
     */
    public function getHandlers(object $message): iterable;

    /**
     * Whether messages of the class are handled
     */
    public function handles(string $messageClass): bool;
}
```

## Serialization

`JsonSerializer` converts the public properties of messages and stamps to JSON. To change the format, implement `SerializerInterface`.

```php
namespace WPPack\Component\Messenger\Serializer;

interface SerializerInterface
{
    /**
     * @return array{headers: array<string, mixed>, body: string}
     */
    public function encode(Envelope $envelope): array;

    /**
     * @param array{headers: array<string, mixed>, body: string} $data
     */
    public function decode(array $data): Envelope;
}
```

| Key | Content |
|------|------|
| `headers.type` | FQCN of the message class |
| `headers.stamps` | Stamp class name → list of property arrays |
| `body` | The public properties of the message as a JSON string |

## Exceptions

| Exception | Description |
|------|------|
| `TransportException` | A transport failed to send |
| `HandlerFailedException` | A handler failed (holds the Envelope and the list of exceptions) |
| `NoHandlerForMessageException` | There is no handler for the message |
| `MessageEncodingFailedException` | Serialization failed |
| `MessageDecodingFailedException` | The encoded data is incomplete, or the message class was not found |
| `InvalidArgumentException` | Invalid argument (not thrown by the built-in classes) |

They all implement `WPPack\Component\Messenger\Exception\ExceptionInterface`.

## Classes

| Class | Description |
|-------|------|
| `Attribute\AsMessageHandler` | Attribute that marks a handler |
| `MessageBusInterface` | Interface for dispatching messages |
| `MessageBus` | MessageBus implementation based on a middleware chain |
| `Envelope` | Immutable wrapper for a message and its stamps |
| `Stamp\StampInterface` | Marker interface for stamps |
| `Stamp\DelayStamp` | Delayed delivery (in milliseconds) |
| `Stamp\PriorityStamp` | Priority |
| `Stamp\TransportStamp` | Names the transport |
| `Stamp\BusNameStamp` | Bus name marker |
| `Stamp\MultisiteStamp` | Multisite blog ID marker |
| `Stamp\SentStamp` | Sent marker |
| `Stamp\ReceivedStamp` | Received marker |
| `Stamp\HandledStamp` | Handled marker |
| `Transport\TransportInterface` | Transport interface |
| `Transport\SyncTransport` | Synchronous transport (pass-through) |
| `Middleware\MiddlewareInterface` | Middleware interface |
| `Middleware\StackInterface` | Middleware stack interface |
| `Middleware\MiddlewareStack` | Middleware stack implementation |
| `Middleware\AddBusNameStampMiddleware` | Adds BusNameStamp |
| `Middleware\AddMultisiteStampMiddleware` | Adds MultisiteStamp |
| `Middleware\SendMessageMiddleware` | Sends to a transport |
| `Middleware\HandleMessageMiddleware` | Runs the handlers |
| `Handler\HandlerLocatorInterface` | Handler locator interface |
| `Handler\HandlerLocator` | Default handler locator |
| `Handler\HandlerDescriptor` | Handler descriptor |
| `Serializer\SerializerInterface` | Serializer interface |
| `Serializer\JsonSerializer` | Reflection-based JSON serializer |
| `DependencyInjection\RegisterMessageHandlersPass` | Compiler pass that registers handlers in `HandlerLocator` |
| `Test\TestMessageBus` | MessageBus for tests |
