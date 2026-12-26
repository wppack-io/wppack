# AWS Serverless Architecture

English | [日本語](../ja/architecture/serverless.md)

How uploads, email, schedules and asynchronous work flow when WordPress runs on AWS Lambda. [Bref](https://bref.sh/) runs PHP on Lambda.

WPPack provides sending to queues, handling of SQS events, messages and handlers, and registration of schedules with EventBridge. Your application provides the entry point of the Lambda function and the configuration of SQS, SNS and EventBridge. For WP-Cron and Action Scheduler, [EventBridgeSchedulerPlugin](../plugins/eventbridge-scheduler-plugin.md) provides the entry point.

## Where to start

| Goal | Page |
|---|---|
| Upload files directly to S3 | [Uploading to S3](#uploading-to-s3) on this page |
| Send email with SES and handle bounces | [Sending email with SES](#sending-email-with-ses) on this page |
| Run WP-Cron and Action Scheduler with EventBridge | [Schedules with EventBridge](#schedules-with-eventbridge) on this page |
| Handle SQS messages on Lambda | [Processing on Lambda](#processing-on-lambda) on this page |
| Develop without AWS | [Development environment](#development-environment) on this page |

## Uploading to S3

Browsers upload directly to S3, so files do not pass through the server.

```mermaid
sequenceDiagram
    participant B as Browser
    participant W as WordPress (Lambda)
    participant S as AWS S3
    participant Q as AWS SQS
    participant L as Lambda (Bref)

    B->>W: 1. Start the upload
    W->>B: 2. Presigned POST form
    B->>S: 3. Direct upload (POST)
    B->>W: 4. Register the attachment
    opt Files that reach S3 without a browser
        S->>Q: S3 event
        Q->>L: Deliver the message
        L->>L: Run S3ObjectCreatedHandler
    end
```

1. The browser calls `POST /wp-json/wppack/v1/s3/presigned-url`.
2. WordPress returns the data of a presigned POST form.
3. The browser uploads to S3. S3 checks the key, Content-Type and size.
4. The browser calls the REST API. WordPress registers the attachment and dispatches a message that generates the thumbnails (`GenerateThumbnailsMessage`).

To also register files that reach S3 without a browser, send S3 events to SQS and run `S3ObjectCreatedHandler` on Lambda. The same file is not registered twice.

The `MessageBus` that S3StoragePlugin registers has no transport, so thumbnails are generated in the same request by default. See [S3StoragePlugin](../plugins/s3-storage-plugin.md) for the configuration.

## Sending email with SES

Mail from `wp_mail()` goes out through SES, and bounce and complaint notifications are handled.

```mermaid
flowchart TB
    n1["WordPress"]
    n2["Mailer component"]
    n1 -->|"wp_mail()"| n2
    n3["AWS SES"]
    n2 -->|"Transport"| n3
    n4["AWS SNS"]
    n3 -->|"Bounce / complaint"| n4
    n5["AWS SQS"]
    n4 --> n5
    n6["Lambda (Bref)<br/>runs the handler"]
    n5 --> n6
```

The scheme of the DSN selects the transport.

| Scheme | Transport |
|---|---|
| `ses+api://` | `SesApiTransport` |
| `ses+https://` | `SesHttpTransport` |
| `ses+smtp://` | `SesSmtpTransport` |

The handler adds addresses with permanent bounces and complaints to the suppression list. See [AmazonMailerPlugin](../plugins/amazon-mailer-plugin.md) for the configuration.

## Schedules with EventBridge

The schedules of WP-Cron and Action Scheduler are registered with EventBridge Scheduler and run on Lambda at the given time.

```mermaid
flowchart TB
    cron["WP-Cron<br/>wp_schedule_event()"]
    as["Action Scheduler<br/>as_schedule_*()"]
    db[("WordPress database")]
    eb["EventBridge Scheduler"]
    sqs["AWS SQS"]
    lambda["Lambda (Bref)<br/>runs the original hook"]
    cron -->|"WpCronInterceptor"| db
    as -->|"ActionSchedulerInterceptor"| db
    db -->|"Synced on every change"| eb
    eb -->|"Sent at the given time"| sqs
    sqs --> lambda
```

1. Calling `register()` of `WpCronInterceptor` and `ActionSchedulerInterceptor` passes added and removed schedules on to EventBridge Scheduler. EventBridgeSchedulerPlugin calls both.
2. EventBridge Scheduler sends a message to SQS at the given time.
3. On Lambda, `WpCronMessageHandler` or `ActionSchedulerMessageHandler` runs the original hook.

Once the interceptors are registered, WP-Cron and Action Scheduler no longer run jobs locally.

The WordPress database stays the primary source of the schedules, for these reasons.

- The WordPress admin area and existing tools can show them
- Where EventBridge is not available, WP-Cron and Action Scheduler work alone if the interceptors are not registered
- If registration with EventBridge fails, `ScheduleSynchronizer` can register them again

You can also schedule your own messages directly, without WP-Cron. These schedules are stored only in EventBridge. Nothing collects providers with `#[AsSchedule]` automatically yet.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

// $scheduler is an EventBridgeScheduler
$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::cron('@daily', new CleanupMessage()),
);
```

See [EventBridge](../components/scheduler/eventbridge/README.md) for the configuration.

## Processing on Lambda

### Sending messages to SQS

Add `SendMessageMiddleware` to the `MessageBus`, and name the transport with a `TransportStamp` when you dispatch. Messages without the stamp run synchronously.

```php
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Stamp\TransportStamp;

// $sqsTransport is an SqsTransport, $handlerLocator a HandlerLocator
$messageBus = new MessageBus([
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);

$messageBus->dispatch(new CleanupMessage(), [new TransportStamp('sqs')]);
```

### Receiving WPPack messages

Use `SqsEventHandler` of `wppack/sqs-messenger` as the handler of the Lambda function. It loads WordPress as the site of the message and dispatches the message.

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// $messageBus is a MessageBusInterface, $handlerLocator the HandlerLocator with the handlers
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlerLocator, // Only messages that have a handler are processed
);
```

- Set the [batch size to 1](../components/messenger/sqs.md#multisite).
- With `ReportBatchItemFailures` on in the event source mapping, only failed messages are retried.

### Receiving AWS notifications

Notifications of S3, GuardDuty and SES arrive in AWS formats, which `SqsEventHandler` cannot process. Receive them with a queue and function of their own, and convert them to messages with `S3EventNormalizer` or `SesNotificationNormalizer`.

```php
// Runs after WordPress is loaded. $normalizer is an S3EventNormalizer
foreach ($event['Records'] as $record) {
    foreach ($normalizer->normalize(json_decode($record['body'], true)) as $message) {
        $messageBus->dispatch($message);
    }
}
```

For SES notifications that come through SNS, `body` holds the whole SNS message. Take out the value of `Message` and decode it as JSON again, or turn on raw message delivery for the SNS subscription.

## Development environment

No AWS credentials are needed for development. Services that are not configured are replaced by local features.

| Production | Development | How to switch |
|---|---|---|
| SQS → Lambda | Synchronous execution | Leave out `TransportStamp`, or use `SyncTransport` |
| EventBridge Scheduler | WP-Cron or Action Scheduler | Leave `SCHEDULER_QUEUE_ARN` of EventBridgeSchedulerPlugin unset, or do not register the interceptors |
| S3 | Local file system | Leave `STORAGE_DSN` of S3StoragePlugin unset |
| SES | `wp_mail()` of WordPress | Leave `MAILER_DSN` of AmazonMailerPlugin unset |

In production, set them as constants or environment variables. They take precedence over the settings in the admin area.

```bash
STORAGE_DSN='s3://my-bucket?region=ap-northeast-1'
MAILER_DSN='ses+api://default?region=ap-northeast-1'
```

## AWS SDK

WPPack uses [AsyncAWS](https://async-aws.com/) as its AWS SDK. It installs only the packages of the services that you need, has an asynchronous API and strict types, and fits well with Symfony.

Each package depends directly on the `async-aws/*` packages that it needs. There is no shared AWS package. For example, `wppack/sqs-messenger` requires `async-aws/sqs`, and `wppack/eventbridge-scheduler` requires `async-aws/scheduler`.
