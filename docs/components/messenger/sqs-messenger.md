# SqsMessenger component

English | [日本語](../../ja/components/messenger/sqs-messenger.md)

**Package:** `wppack/sqs-messenger`
**Namespace:** `WPPack\Component\Messenger\Bridge\Sqs\`
**Category:** Substrate (Async & Delivery)

The Amazon SQS transport for the Messenger component. It sends messages to an SQS queue, and receives and processes SQS events in a Lambda environment.

## Installation

```bash
composer require wppack/sqs-messenger
```

## SqsTransport

The SQS implementation of `TransportInterface`. It encodes messages with `JsonSerializer` and sends them to an SQS queue.

```php
use AsyncAws\Sqs\SqsClient;
use WPPack\Component\Messenger\Bridge\Sqs\Transport\SqsTransport;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

$transport = new SqsTransport(
    sqsClient: new SqsClient([
        'region' => 'ap-northeast-1',
    ]),
    serializer: new JsonSerializer(),
    queueUrl: 'https://sqs.ap-northeast-1.amazonaws.com/123456789012/wppack',
    name: 'sqs', // Default: 'sqs'
);
```

### Constructor

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `sqsClient` | `SqsClient` | — | async-aws SQS client |
| `serializer` | `SerializerInterface` | — | Message serializer |
| `queueUrl` | `string` | — | SQS queue URL |
| `name` | `string` | `'sqs'` | Transport name |
| `logger` | `?LoggerInterface` | `null` | PSR-3 logger (logs a warning when a delay is clamped) |
| `jsonEncoder` | `JsonEncoder` | `new JsonEncoder()` | JSON encoder for the message body (`wppack/serializer`) |

### Send flow

1. Encode the Envelope with `SerializerInterface::encode()`
2. Convert the result to JSON and set it as `MessageBody`
3. If there is a `DelayStamp`, convert it to `DelaySeconds`
4. Send with `SqsClient::sendMessage()`
5. Return the Envelope with a `SentStamp`

If sending fails, a `TransportException` is thrown.

### DelayStamp support

The milliseconds of `DelayStamp` are converted to seconds (rounded up) and set as the SQS `DelaySeconds`. The SQS maximum is 900 seconds (15 minutes); longer delays are clamped.

```php
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\TransportStamp;

// Run in 5 minutes
$messageBus->dispatch(
    new SendEmailMessage(userId: 123, subject: 'Reminder', body: '...'),
    [new TransportStamp('sqs'), new DelayStamp(delayInMilliseconds: 300_000)],
);
```

| Milliseconds | Converted (seconds) | Note |
|--------|------------|------|
| 5000 | 5 | Converted as is |
| 1500 | 2 | Rounded up |
| 1_000_000 | 900 | Clamped to the maximum |

## Lambda handler (SqsEventHandler)

Receives SQS messages in a Lambda environment, bootstraps WordPress, and runs the handlers.

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// Lambda entry point; $handlers is the HandlerLocator of the HandleMessageMiddleware of the bus
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlers, // only messages with a handler are processed
    logger: $logger, // Optional
);
```

### Constructor

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `wordpressPath` | `string` | — | Path to the WordPress root directory |
| `messageBus` | `MessageBusInterface` | — | Message bus |
| `serializer` | `SerializerInterface` | — | Message serializer |
| `handlerLocator` | `HandlerLocatorInterface` | — | Only messages that it has a handler for are decoded |
| `logger` | `?LoggerInterface` | `null` | PSR-3 logger |
| `jsonEncoder` | `JsonEncoder` | `new JsonEncoder()` | Decodes the JSON of the message body (`wppack/serializer`) |

### Processing flow

1. **Bootstrap WordPress** by loading `wp-load.php` as the site in the `MultisiteStamp` of the first record
2. Process the `Records` of the SQS event in order
3. A message for another site than the one loaded fails, to be delivered again
4. A message whose class has no handler fails, before an object of the class is made
5. Decode the JSON `body` and restore the Envelope with `SerializerInterface::decode()`
6. Dispatch with `MessageBusInterface::dispatch()`, adding `ReceivedStamp('sqs')`

### batchItemFailures

The handler uses SQS partial batch failures. Turn on `ReportBatchItemFailures` in the Lambda event source mapping. Messages that succeed are deleted from the queue; only messages that fail are retried.

```php
// Format of the return value
[
    'batchItemFailures' => [
        ['itemIdentifier' => 'failed-message-id-1'],
        ['itemIdentifier' => 'failed-message-id-2'],
    ],
]
```

### Multisite support

`AddMultisiteStampMiddleware` adds a `MultisiteStamp` when a message is sent. `SqsEventHandler` reads this stamp when the message is received and loads WordPress as that site, with the plugins and the theme active there.

WordPress can only be loaded once in a process. Set the **batch size** of the Lambda event source mapping to **1**, and handle each invocation in a new process. Bref does so by default; do not set `BREF_LOOP_MAX`.

```mermaid
flowchart LR
    subgraph sender["Sender"]
        s1["dispatch()"] --> s2["AddMultisiteStampMiddleware"] --> s3["MultisiteStamp(blogId: 3)"]
    end
    subgraph receiver["Receiver"]
        r1["SqsEventHandler"] --> r2["Load WordPress<br/>as site 3"] --> r3["dispatch()"] --> r4["handler"]
    end
    sender -->|"SQS"| receiver
```

## Environment variables and configuration

This package does not read any environment variables itself. Pass `SQS_QUEUE_URL` to `SqsTransport` in your own code, as in the [quick start](#quick-start). async-aws reads the AWS credentials.

### SQS settings

```bash
SQS_QUEUE_URL=https://sqs.ap-northeast-1.amazonaws.com/123456789012/wppack
```

### AWS credentials

```bash
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
AWS_REGION=ap-northeast-1
```

## Authentication

### IAM role (recommended)

With a Lambda execution role or an EC2 instance profile, no environment variables are needed. async-aws detects the credentials automatically.

1. Environment variables (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`)
2. AWS credentials file (`~/.aws/credentials`)
3. ECS task role
4. EC2 instance profile / Lambda execution role

### Access key

```php
$sqsClient = new SqsClient([
    'accessKeyId' => 'YOUR_ACCESS_KEY',
    'accessKeySecret' => 'YOUR_SECRET_KEY',
    'region' => 'ap-northeast-1',
]);
```

### STS temporary credentials

```php
$sqsClient = new SqsClient([
    'accessKeyId' => 'YOUR_ACCESS_KEY',
    'accessKeySecret' => 'YOUR_SECRET_KEY',
    'sessionToken' => 'YOUR_SESSION_TOKEN',
    'region' => 'ap-northeast-1',
]);
```

## AWS IAM policies

Minimum permissions for SQS messaging:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "sqs:SendMessage"
            ],
            "Resource": "arn:aws:sqs:ap-northeast-1:123456789012:wppack"
        }
    ]
}
```

Lambda side (receive and delete):

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "sqs:ReceiveMessage",
                "sqs:DeleteMessage",
                "sqs:GetQueueAttributes"
            ],
            "Resource": "arn:aws:sqs:ap-northeast-1:123456789012:wppack"
        }
    ]
}
```

## Architecture

```mermaid
flowchart TB
    subgraph wp["WordPress"]
        dispatch["$messageBus->dispatch(new SendEmailMessage(...))"] -->|"SendMessageMiddleware"| send["SqsTransport::send()"]
    end
    subgraph sqs["Amazon SQS"]
        queue["Message queue"]
    end
    subgraph lambda["Lambda (Bref): SqsEventHandler"]
        boot["Load WordPress as the site of the message"] --> decode["Deserialize the message"] --> run["MessageBus::dispatch() → run handlers"] --> response["batchItemFailures response"]
    end
    send -->|"SQS SendMessage"| queue
    queue -->|"Lambda trigger"| boot
```

## Quick start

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
use WPPack\Component\Messenger\Stamp\TransportStamp;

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

// Dispatch a message (sent to SQS)
$messageBus->dispatch(
    new SendEmailMessage(userId: 123, subject: 'Welcome!', body: 'Hello!'),
    [new TransportStamp('sqs')],
);
```

## Class list

| Class | Description |
|-------|------|
| `Transport\SqsTransport` | SQS transport |
| `Handler\SqsEventHandler` | Lambda SQS event handler |

## Dependencies

### Required
- **wppack/messenger** -- Message bus foundation
- **wppack/serializer** -- JSON encoding
- **async-aws/sqs ^2.0** -- SQS API client
