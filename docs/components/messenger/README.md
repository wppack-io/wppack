# Messenger component

English | [日本語](../../ja/components/messenger/README.md)

**Package:** `wppack/messenger`
**Namespace:** `WPPack\Component\Messenger\`
**Category:** Substrate (Async & Delivery)

A transport-agnostic message bus. With an architecture similar to Symfony Messenger, it covers message definitions, dispatching, a middleware chain, handler resolution, and serialization. Transports (such as SQS or synchronous handling) are separated into bridge packages.

## Installation

```bash
composer require wppack/messenger
```

## Basic concept

### Before (plain WordPress)

```php
// Ad hoc deferred processing: global functions and hook names managed as strings
add_action('wp_ajax_nopriv_process_image', 'myplugin_process_image');
add_action('shutdown', function () {
    // A hack that makes the work look asynchronous by using the shutdown hook
    wp_remote_post(admin_url('admin-ajax.php'), [
        'body' => ['action' => 'process_image', 'id' => 42],
        'timeout' => 0.01,
        'blocking' => false,
    ]);
});

function myplugin_process_image() {
    $id = (int) ($_POST['id'] ?? 0);
    // Process the image...
    wp_die();
}
```

### After (WPPack Messenger)

```php
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

// Message class (plain POPO)
final readonly class ProcessImageMessage
{
    public function __construct(
        public int $attachmentId,
        public string $size = 'thumbnail',
    ) {}
}

// Handler
#[AsMessageHandler]
final class ProcessImageHandler
{
    public function __invoke(ProcessImageMessage $message): void
    {
        // Process the image...
    }
}

// Dispatch (synchronous or asynchronous, depending on the transport)
$messageBus->dispatch(new ProcessImageMessage(attachmentId: 42));
```

Handlers with `#[AsMessageHandler]` are registered when the DI container is compiled (see [Registering handlers automatically](#registering-handlers-automatically)).

## Architecture

```
┌─ Application ──────────────────────────────────────┐
│                                                    │
│  $messageBus->dispatch(new SendEmailMessage(...))  │
│                                                    │
└────────────────────┬───────────────────────────────┘
                     ↓
┌─ MessageBus ───────────────────────────────────────┐
│                                                    │
│  Envelope::wrap($message, $stamps)                 │
│                                                    │
│  MiddlewareStack                                   │
│  ├── AddBusNameStampMiddleware                     │
│  ├── AddMultisiteStampMiddleware                   │
│  ├── SendMessageMiddleware → TransportInterface    │
│  └── HandleMessageMiddleware → HandlerLocator      │
│                                                    │
└────────────────────┬───────────────────────────────┘
                     ↓
┌─ Transport ────────────────────────────────────────┐
│  SyncTransport (synchronous)                       │
│  SqsTransport (SQS bridge)                         │
│  ... (extensible)                                  │
└────────────────────────────────────────────────────┘
```

## Defining messages

A message class is a plain POPO (Plain Old PHP Object) / DTO. It needs no special attribute or interface. A `readonly class` with constructor promotion is recommended.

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

```php
final readonly class ProcessImageMessage
{
    public function __construct(
        public int $attachmentId,
        public string $size = 'thumbnail',
    ) {}
}
```

Serialization (`JsonSerializer`) reads the public properties and passes them to the constructor parameters of the same name when it restores the message, so property names must match the constructor parameter names.

## Message handlers

Define handlers with the `#[AsMessageHandler]` attribute.

### On a class (single message)

Put `#[AsMessageHandler]` on the class. The message type is inferred from the parameter type of the `__invoke()` method.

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

### On methods (several messages)

To handle several message types in one handler class, put `#[AsMessageHandler]` on the methods.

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

### `#[AsMessageHandler]` parameters

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `handles` | `?string` | `null` | Names the message class explicitly (instead of inferring it from the parameter type) |
| `method` | `?string` | `null` | Name of the method to call when the attribute is on a class (`__invoke` if omitted) |
| `priority` | `int` | `0` | Handler priority (higher values run first) |

The attribute is repeatable. Apply it several times with different `handles` values to handle several message types with one method.

### Registering handlers automatically

`RegisterMessageHandlersPass` reads `#[AsMessageHandler]`. Register `HandlerLocator` and your handlers as services in the DI container (`wppack/dependency-injection`), and add this compiler pass.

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

- It picks up services that have `#[AsMessageHandler]` on the class or on a public method. A service without the attribute is also registered with its `__invoke()` if it has the `messenger.message_handler` tag (`RegisterMessageHandlersPass::TAG`)
- The message type comes from `handles`, or else from the type of the method's first parameter. A method for which neither gives a type is not registered
- If `HandlerLocator` is not registered in the container, the pass does nothing
- Handlers are registered only once, even if the pass is added to the same container several times

Without a DI container, register handlers in [`HandlerLocator`](#handlerlocator) by hand. `priority` has no effect on manual registration; handlers run in the order in which they are registered.

## MessageBus

`MessageBusInterface` is the API for dispatching messages.

```php
namespace WPPack\Component\Messenger;

interface MessageBusInterface
{
    /**
     * @param array<StampInterface> $stamps
     */
    public function dispatch(object $message, array $stamps = []): Envelope;
}
```

`MessageBus` is the implementation that processes messages through a middleware chain.

```php
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\AddBusNameStampMiddleware;

$messageBus = new MessageBus([
    new AddBusNameStampMiddleware('default'),
    new SendMessageMiddleware($transports),
    new HandleMessageMiddleware($handlerLocator),
]);

// Dispatch a message
$messageBus->dispatch(new SendEmailMessage(
    userId: 123,
    subject: 'Welcome!',
    body: 'Thanks for joining!',
));
```

`dispatch()` accepts a message object or an `Envelope`. A message object is wrapped with `Envelope::wrap()` internally.

Only messages that name a transport with `TransportStamp` are sent to a transport. If there is no `TransportStamp`, or no transport is registered under that name, the handlers run immediately in the current process.

## Envelope and stamps

`Envelope` is an immutable object that bundles a message with stamps (metadata). Its constructor is private, so always create it with `Envelope::wrap()`.

### Envelope::wrap()

```php
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\PriorityStamp;

// Create an Envelope from a message
$envelope = Envelope::wrap(new SendEmailMessage(userId: 123, subject: 'Hi', body: '...'));

// Create it with stamps
$envelope = Envelope::wrap(
    new SendEmailMessage(userId: 123, subject: 'Hi', body: '...'),
    [new DelayStamp(delayInMilliseconds: 300_000)],
);

// If an Envelope is passed, the stamps are added to the existing ones
$envelope = Envelope::wrap($envelope, [new PriorityStamp(priority: 1)]);
```

### Immutable API

Every operation returns a clone. The original Envelope does not change.

```php
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\SentStamp;

// Add a stamp
$newEnvelope = $envelope->with(new SentStamp('sqs'));

// Remove all stamps of a given class
$newEnvelope = $envelope->withoutAll(DelayStamp::class);
```

### Reading stamps

```php
// Get the last stamp added (null if there is none)
$delayStamp = $envelope->last(DelayStamp::class);

// Get all stamps of a given class
$stamps = $envelope->all(DelayStamp::class);

// Get all stamps
$allStamps = $envelope->all();

// Get the message object
$message = $envelope->getMessage();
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

### Adding stamps when dispatching

Pass stamps as the second argument of `dispatch()`.

```php
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\TransportStamp;

// Run in 5 minutes (send to a transport that supports delays)
$messageBus->dispatch(
    new SendEmailMessage(userId: 123, subject: 'Reminder', body: '...'),
    [new TransportStamp(transportName: 'sqs'), new DelayStamp(delayInMilliseconds: 300_000)],
);

// Send to a specific transport
$messageBus->dispatch(
    new UrgentMessage(),
    [new TransportStamp(transportName: 'sqs')],
);
```

## Middleware

Implement `MiddlewareInterface` to customize the message processing pipeline.

```php
namespace WPPack\Component\Messenger\Middleware;

interface MiddlewareInterface
{
    public function handle(Envelope $envelope, StackInterface $stack): Envelope;
}
```

### Built-in middleware

| Middleware | Description |
|------------|------|
| `AddBusNameStampMiddleware` | Adds a `BusNameStamp`. The constructor takes `busName` (default `'default'`) |
| `AddMultisiteStampMiddleware` | Adds a `MultisiteStamp` with the current blog ID (on a single site too; an existing stamp is kept) |
| `SendMessageMiddleware` | Sends the message to the transport named by `TransportStamp`. Does not send if there is a `ReceivedStamp` or `SentStamp`. With an asynchronous transport, the message does not reach the handlers |
| `HandleMessageMiddleware` | Gets the handlers from `HandlerLocatorInterface` and runs them. Adds a `HandledStamp`. If a handler throws, the remaining handlers still run, and `HandlerFailedException` is thrown at the end. If there is no handler, throws `NoHandlerForMessageException` (suppressed with the constructor argument `allowNoHandlers: true`) |

### Creating custom middleware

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

### MiddlewareStack

`MiddlewareStack` is the execution stack for middleware. `next()` returns the next middleware; once all are used up, it returns a pass-through anonymous class.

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

`TransportInterface` abstracts the destination of messages.

```php
namespace WPPack\Component\Messenger\Transport;

interface TransportInterface
{
    public function getName(): string;
    public function send(Envelope $envelope): Envelope;
}
```

### SyncTransport

The synchronous transport. It returns the envelope with a `SentStamp`, and `HandleMessageMiddleware` handles the message immediately. Use it to turn off asynchronous processing in development or test environments.

```php
use WPPack\Component\Messenger\Transport\SyncTransport;

$syncTransport = new SyncTransport(); // getName() → 'sync'
```

### Bridge packages (transport implementations)

| Package | Transport | Details |
|-----------|-------------|------|
| `wppack/sqs-messenger` | Amazon SQS | [sqs-messenger.md](sqs-messenger.md) |

## Handler locator

### HandlerLocatorInterface

The interface that resolves the handlers for a message.

```php
namespace WPPack\Component\Messenger\Handler;

interface HandlerLocatorInterface
{
    /**
     * @return iterable<HandlerDescriptor>
     */
    public function getHandlers(object $message): iterable;
}
```

### HandlerLocator

The default handler locator. Pass `message class => list of callables` to the constructor, or register handlers one by one with `addHandler()`. Handlers registered for a parent class or an interface of the message are also called.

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

### HandlerDescriptor

Encapsulates a handler callable and its name.

```php
use WPPack\Component\Messenger\Handler\HandlerDescriptor;

$descriptor = new HandlerDescriptor(
    handler: [new MyHandler(), '__invoke'],
    name: 'MyHandler::__invoke',
);

$handler = $descriptor->getHandler(); // Closure
$name = $descriptor->getName();       // string
```

## Serialization

### SerializerInterface

The interface that encodes messages (when sending) and decodes them (when receiving).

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

### JsonSerializer

A reflection-based JSON serializer. It reads and writes the public properties of messages and stamps. It uses `wppack/serializer` and also supports backed enums, dates and times, and nested objects. You can pass another `WPPack\Component\Serializer\SerializerInterface` to the constructor.

```php
use WPPack\Component\Messenger\Serializer\JsonSerializer;

$serializer = new JsonSerializer();

// Encode
$data = $serializer->encode($envelope);
// [
//     'headers' => ['type' => 'App\SendEmailMessage', 'stamps' => [...]],
//     'body' => '{"userId":123,"subject":"Hi","body":"..."}',
// ]

// Decode
$envelope = $serializer->decode($data);
```

Structure of the encoded result:

| Key | Content |
|------|------|
| `headers.type` | FQCN of the message class |
| `headers.stamps` | Stamp class name → list of property arrays |
| `body` | The public properties of the message as a JSON string |

## Testing

`TestMessageBus` is a `MessageBusInterface` implementation for tests. It records dispatched messages without using real transports or middleware.

```php
use WPPack\Component\Messenger\Test\TestMessageBus;

$testBus = new TestMessageBus();

$testBus->dispatch(new SendEmailMessage(
    userId: 123,
    subject: 'Test',
    body: 'Test body',
));

// List of dispatched Envelopes
$envelopes = $testBus->getDispatched();
$this->assertCount(1, $envelopes);
$this->assertInstanceOf(SendEmailMessage::class, $envelopes[0]->getMessage());

// List of message objects (without the Envelope)
$messages = $testBus->getDispatchedMessages();
$this->assertInstanceOf(SendEmailMessage::class, $messages[0]);
$this->assertSame(123, $messages[0]->userId);

// Reset
$testBus->reset();
$this->assertCount(0, $testBus->getDispatched());
```

### TestMessageBus API

| Method | Return value | Description |
|---------|--------|------|
| `dispatch(object $message, array $stamps = [])` | `Envelope` | Records the message and returns the Envelope |
| `getDispatched()` | `list<Envelope>` | List of dispatched Envelopes |
| `getDispatchedMessages()` | `list<object>` | List of message objects |
| `reset()` | `void` | Clears the record |

## Exceptions

| Exception | Description |
|------|------|
| `TransportException` | A transport failed to send |
| `HandlerFailedException` | A handler failed (holds the Envelope and the list of exceptions) |
| `NoHandlerForMessageException` | There is no handler for the message |
| `MessageEncodingFailedException` | Serialization failed |
| `MessageDecodingFailedException` | The encoded data is incomplete, or the message class was not found |
| `InvalidArgumentException` | Invalid argument (not thrown by the built-in classes) |

All of them implement `WPPack\Component\Messenger\Exception\ExceptionInterface`.

## Main classes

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

## Dependencies

### Required
- **psr/log ^3.0** -- PSR-3 logger interface
- **wppack/serializer** -- Normalization and encoding in `JsonSerializer`
- **wppack/site** -- Reads the blog ID (`AddMultisiteStampMiddleware`)

### Recommended
- **wppack/dependency-injection** -- Automatic handler registration (`RegisterMessageHandlersPass`)
- **wppack/sqs-messenger** -- SQS transport (asynchronous messaging)
