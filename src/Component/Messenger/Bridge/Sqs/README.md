# SQS Messenger

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=sqs_messenger)](https://codecov.io/github/wppack-io/wppack)

Amazon SQS transport for WPPack Messenger.

## Installation

```bash
composer require wppack/sqs-messenger
```

## Usage

### Sending messages to SQS

```php
use AsyncAws\Sqs\SqsClient;
use WPPack\Component\Messenger\Bridge\Sqs\Transport\SqsTransport;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Messenger\Stamp\TransportStamp;

$transport = new SqsTransport(
    sqsClient: new SqsClient(['region' => 'ap-northeast-1']),
    serializer: new JsonSerializer(),
    queueUrl: 'https://sqs.ap-northeast-1.amazonaws.com/123456789/my-queue',
);

$messageBus = new MessageBus([new SendMessageMiddleware(['sqs' => $transport])]);

// Only messages with a TransportStamp are sent to the transport
$messageBus->dispatch($message, [new TransportStamp('sqs')]);
```

### Processing SQS events in Lambda

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// Lambda entry point; $handlers is the HandlerLocator of the HandleMessageMiddleware of the bus
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlers, // only messages with a handler are processed
);
```

The handler supports SQS partial batch failure reporting, returning failed message IDs so that only failed messages are retried. Turn on `ReportBatchItemFailures` in the event source mapping, and set its batch size to 1: WordPress is loaded as the site of the message, once in a process.

## Dependencies

- `wppack/messenger` ^1.0
- `async-aws/sqs` ^2.0

## Documentation

For details, see [docs/components/messenger/sqs-messenger.md](../../../../../docs/components/messenger/sqs-messenger.md).

## Resources

- [Issues](https://github.com/wppack-io/wppack/issues)
- [Pull Requests](https://github.com/wppack-io/wppack/pulls)

Developed in the main repository [wppack-io/wppack](https://github.com/wppack-io/wppack).
