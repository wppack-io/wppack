# Running with Amazon SQS

English | [日本語](../../ja/components/messenger/sqs.md)

`wppack/sqs-messenger` sends messages to Amazon SQS and runs them in Lambda, where [Bref](https://bref.sh/) runs PHP.

```mermaid
flowchart LR
    wp["WordPress<br/>dispatch()"] --> transport["SqsTransport"] -->|"SendMessage"| queue[("SQS queue")]
    queue -->|"starts"| handler["Lambda<br/>SqsEventHandler"] --> run["Loads WordPress and<br/>runs the handler"]
```

To run scheduled work with EventBridge, you can use the [EventBridge Scheduler plugin](../../plugins/eventbridge-scheduler-plugin.md), which includes receiving from the queue.

## Set it up

### 1. Install

```bash
composer require wppack/sqs-messenger
```

### 2. Set the permissions

Create an SQS queue and allow these actions on it.

| For | Actions |
|---|---|
| WordPress, which sends messages | `sqs:SendMessage` |
| Lambda, which runs messages | `sqs:ReceiveMessage`, `sqs:DeleteMessage`, `sqs:GetQueueAttributes` |

The credentials come from the standard sources of AWS, such as the IAM role or environment variables.

### 3. Create the MessageBus

WordPress and Lambda both use this code.

```php
use AsyncAws\Sqs\SqsClient;
use WPPack\Component\Messenger\Bridge\Sqs\Transport\SqsTransport;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\AddBusNameStampMiddleware;
use WPPack\Component\Messenger\Middleware\AddMultisiteStampMiddleware;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// Register handlers (for messages handled synchronously, and for receiving in Lambda)
$handlerLocator = new HandlerLocator([
    SendEmailMessage::class => [new SendEmailMessageHandler($mailer)],
]);

// Configure the transport
$sqsTransport = new SqsTransport(
    sqsClient: new SqsClient(['region' => 'ap-northeast-1']),
    serializer: new JsonSerializer(),
    queueUrl: $_ENV['SQS_QUEUE_URL'],
);

// Build the MessageBus
$messageBus = new MessageBus([
    new AddBusNameStampMiddleware(),
    new AddMultisiteStampMiddleware(),
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);
```

### 4. Send

```php
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch(
    new SendEmailMessage(userId: 123, subject: 'Welcome!', body: 'Hello!'),
    [new TransportStamp('sqs')],
);
```

If sending fails, a `TransportException` is thrown.

### 5. Receive in Lambda

Return a `SqsEventHandler` from the file that is the handler of the Lambda function.

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// Uses $messageBus and $handlerLocator of step 3
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress', // the directory of wp-load.php
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlerLocator,
    logger: $logger, // PSR-3 logger (optional)
);
```

The SQS trigger (event source mapping) needs these settings.

| Setting | Value | Reason |
|---|---|---|
| Batch size | `1` | WordPress is loaded as the site of each message |
| `ReportBatchItemFailures` | On | Failed messages are run again |

Do not set `BREF_LOOP_MAX` of Bref. When one process handles several messages, those for a site other than that of the first message fail.

## Running later

`DelayStamp` takes the time to wait, in milliseconds.

```php
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch($message, [
    new TransportStamp('sqs'),
    new DelayStamp(delayInMilliseconds: 300_000), // in 5 minutes
]);
```

Fractions of a second are rounded up. The limit of SQS is 15 minutes; longer values are cut to 15 minutes, with a warning in the logger. To run something later than that, use the [Scheduler](../scheduler/README.md).

## Retrying failed messages

When a handler throws an exception, the message stays in the queue and SQS delivers it again after the visibility timeout. The dead-letter queue of SQS sets how often this happens and where the message goes after that.

These messages fail as well:

- Messages without a registered handler (refused before an object is created)
- Messages for a site other than the one WordPress is loaded as

## Multisite

`AddMultisiteStampMiddleware` records the ID of the site that sends the message. Lambda loads WordPress as that site, with the plugins and the theme of the site.

## Classes

### SqsTransport

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `sqsClient` | `SqsClient` | — | async-aws SQS client |
| `serializer` | `SerializerInterface` | — | Message serializer |
| `queueUrl` | `string` | — | SQS queue URL |
| `name` | `string` | `'sqs'` | Transport name |
| `logger` | `?LoggerInterface` | `null` | PSR-3 logger (logs a warning when a delay is clamped) |
| `jsonEncoder` | `JsonEncoder` | `new JsonEncoder()` | JSON encoder for the message body (`wppack/serializer`) |

### SqsEventHandler

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `wordpressPath` | `string` | — | Path to the WordPress root directory |
| `messageBus` | `MessageBusInterface` | — | Message bus |
| `serializer` | `SerializerInterface` | — | Message serializer |
| `handlerLocator` | `HandlerLocatorInterface` | — | Only messages that it has a handler for are decoded |
| `logger` | `?LoggerInterface` | `null` | PSR-3 logger |
| `jsonEncoder` | `JsonEncoder` | `new JsonEncoder()` | Decodes the JSON of the message body (`wppack/serializer`) |
