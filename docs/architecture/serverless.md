# Serverless Architecture

English | [日本語](../ja/architecture/serverless.md)

## Overview

WPPack uses AWS serverless services to provide asynchronous processing, scheduling, email delivery, and media management for WordPress. PHP runs on Lambda with Bref.

> [!NOTE]
> WPPack provides the building blocks: sending to the queue, processing SQS events, messages and handlers, and registering schedules in EventBridge. The entry point of the Lambda function, the SQS / SNS / EventBridge setup, and the wiring of these parts are up to your application. For WP-Cron and Action Scheduler, the [EventBridgeSchedulerPlugin](../plugins/eventbridge-scheduler-plugin.md) provides the entry point and the wiring.

## Why AsyncAWS

WPPack uses [AsyncAWS](https://async-aws.com/) as its AWS SDK.

- **Lightweight**: you install only the packages for the services you need, not the entire AWS SDK
- **Asynchronous**: a promise-based asynchronous API
- **Symfony community**: a good fit with the Symfony ecosystem
- **Type-safe**: strict typing that uses the PHP 8.x type system

### Package Structure

Each plugin or component directly `require`s the `async-aws/*` packages it needs. There is no shared package for AWS.

```json
// composer.json of wppack/sqs-messenger (excerpt)
{
    "require": {
        "async-aws/sqs": "^2.0"
    }
}

// composer.json of wppack/eventbridge-scheduler (excerpt)
{
    "require": {
        "async-aws/scheduler": "^1.0"
    }
}
```

## S3 Storage Flow

The browser uploads directly to S3, which keeps the load off the server.

```mermaid
sequenceDiagram
    participant B as Browser
    participant W as WordPress (Lambda)
    participant S as AWS S3
    participant Q as AWS SQS
    participant L as Lambda (Bref)

    W->>B: 1. Signed POST form
    B->>S: 2. Direct upload (POST)
    B->>W: 3. Register attachment
    opt S3 Event (optional)
        S->>Q: S3 Event
        Q->>L: Deliver the message
        L->>L: WPPack Messenger runs the handler<br/>(attachment registration, etc.)
    end
```

1. WordPress generates a signed POST form and returns it to the browser (`POST /wp-json/wppack/v1/s3/presigned-url`)
2. The browser uploads directly to S3, bypassing the server. S3 checks the key, Content-Type, and size
3. The browser calls the REST API; WordPress registers the attachment and dispatches a message to generate thumbnails (`GenerateThumbnailsMessage`)

To also register objects that reach S3 without going through the browser, send S3 Events to SQS and run `S3ObjectCreatedHandler` on Lambda. The same file is never registered twice.

The `MessageBus` that S3StoragePlugin registers by itself has no transport configured, so by default thumbnail generation also runs synchronously within the same request.

See [S3StoragePlugin](../plugins/s3-storage-plugin.md) for details.

## SES Email Flow

WPPack hooks into `wp_mail()`, sends through SES, and processes bounce and complaint notifications.

```mermaid
flowchart TB
    n1["WordPress"]
    n2["Mailer Component"]
    n1 -->|"wp_mail()"| n2
    n3["AWS SES"]
    n2 -->|"SesApiTransport etc."| n3
    n4["AWS SNS"]
    n3 -->|"Bounce / Complaint"| n4
    n5["AWS SQS"]
    n4 --> n5
    n6["Lambda (Bref)"]
    n5 --> n6
    n7["WPPack Messenger runs the handler<br/>(bounce handling, etc.)"]
    n6 --> n7
```

1. The Mailer component takes over sending through the `wp_mail` filter
2. The transport selected by the DSN sends the email through SES: `SesApiTransport` for `ses+api://`, `SesHttpTransport` for `ses+https://`, `SesSmtpTransport` for `ses+smtp://`
3. Bounces and complaints are reported through SNS → SQS → Lambda
4. WPPack Messenger runs the handler, which adds addresses with permanent bounces or complaints to the suppression list

See [AmazonMailerPlugin](../plugins/amazon-mailer-plugin.md) for details.

## EventBridge Scheduler Integration

`wppack/eventbridge-scheduler` registers WP-Cron and Action Scheduler schedules in EventBridge Scheduler.

```mermaid
flowchart TB
    cron["WP-Cron<br/>wp_schedule_event()"]
    as["Action Scheduler<br/>as_schedule_*()"]
    db[("WordPress DB: primary data source<br/>(cron in wp_options / Action Scheduler tables)")]
    eb["EventBridge Scheduler<br/>keeps the time"]
    sqs["AWS SQS"]
    lambda["Lambda (Bref)<br/>Messenger runs the handler"]
    cron -->|"WpCronInterceptor"| db
    as -->|"ActionSchedulerInterceptor"| db
    db -->|"synced on every change"| eb
    eb -->|"triggers at the scheduled time"| sqs
    sqs --> lambda
```

1. Calling `WpCronInterceptor::register()` and `ActionSchedulerInterceptor::register()` makes them capture schedules added to or removed from WP-Cron and Action Scheduler. The [EventBridgeSchedulerPlugin](../plugins/eventbridge-scheduler-plugin.md) calls both
2. Schedules are saved in the WordPress DB and also created in EventBridge Scheduler
3. EventBridge sends a message to SQS at the scheduled time
4. Lambda consumes SQS, and `WpCronMessageHandler` / `ActionSchedulerMessageHandler` runs the original hook

Once the interceptors are registered, local execution of WP-Cron and Action Scheduler stops and EventBridge becomes the only executor.

You can also schedule your own messages directly, without going through WP-Cron or Action Scheduler. In that case the schedule is stored only in EventBridge.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

// $scheduler is an EventBridgeScheduler
$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::cron('@daily', new CleanupMessage()),
);
```

> [!NOTE]
> Nothing collects schedule providers marked with `#[AsSchedule]` automatically yet.

For configuration and API details, see the [EventBridgeScheduler component](../components/scheduler/eventbridge/README.md).

### Why the WordPress DB Is the Primary Data Source

- Schedules can be inspected in the WordPress admin and with existing tools
- Where EventBridge is unavailable, WP-Cron and Action Scheduler work on their own as long as the interceptors are not registered
- If registration in EventBridge fails, the data stays in the DB, and `ScheduleSynchronizer` registers it again

## Bref (PHP on Lambda) Integration

[Bref](https://bref.sh/) runs PHP on AWS Lambda.

### What Lambda Does

- **SQS consumer**: receives SQS messages and runs handlers with WPPack Messenger
- **WordPress environment**: bootstraps WordPress on Lambda so that plugin and theme features are available

### Lambda Handler

`SqsEventHandler` in `wppack/sqs-messenger` processes SQS events.

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// $messageBus is a MessageBusInterface with your handlers registered, $handlers its HandlerLocator
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlers, // only messages with a handler are processed
);
```

`SqsEventHandler` loads WordPress as the site of the message, turns each record back into a message, and dispatches it to `$messageBus`. It returns `batchItemFailures`, so if you enable `ReportBatchItemFailures` on the event source mapping, only failed messages are retried. Set the [batch size to 1](../components/messenger/sqs-messenger.md#multisite-support).

`SqsEventHandler` can process only messages in the WPPack format, as created by `SqsTransport` and the EventBridge bridge. S3, GuardDuty, and SES notifications arrive in AWS formats, so receive them with a dedicated queue and function, convert them into messages with `S3EventNormalizer` or `SesNotificationNormalizer`, and then dispatch them.

```php
// After loading WordPress. $normalizer is an S3EventNormalizer
foreach ($event['Records'] as $record) {
    foreach ($normalizer->normalize(json_decode($record['body'], true)) as $message) {
        $messageBus->dispatch($message);
    }
}
```

When SES notifications arrive through SNS, `body` is the SNS envelope. Either take `Message` out of it and JSON-decode that again, or enable raw message delivery on the SNS subscription.

### Sending Messages to SQS

Add `SendMessageMiddleware` to the `MessageBus`, and specify the transport with a `TransportStamp` when dispatching. Messages without the stamp run synchronously.

```php
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Stamp\TransportStamp;

// $sqsTransport is an SqsTransport, $handlerLocator is a HandlerLocator
$messageBus = new MessageBus([
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);

$messageBus->dispatch(new CleanupMessage(), [new TransportStamp('sqs')]);
```

## Running Locally in Development

Production uses AWS services, while the development environment works locally.

| Production | Development | How to switch |
|---|---|---|
| SQS → Lambda | Synchronous execution (handlers are called directly) | Omit `TransportStamp`, or use `SyncTransport` |
| EventBridge Scheduler | WP-Cron or Action Scheduler | Leave EventBridgeSchedulerPlugin unconfigured (`SCHEDULER_QUEUE_ARN`), or do not register the interceptors |
| S3 | Local filesystem (WordPress default) | Leave S3StoragePlugin unconfigured (`STORAGE_DSN`) |
| SES | WordPress default `wp_mail()` | Leave AmazonMailerPlugin unconfigured (`MAILER_DSN`) |

Set `STORAGE_DSN` and `MAILER_DSN` as constants or environment variables. Both take precedence over the settings in the admin.

```bash
# Production
STORAGE_DSN='s3://my-bucket?region=ap-northeast-1'
MAILER_DSN='ses+api://default?region=ap-northeast-1'
```

AWS credentials are not needed in development.
