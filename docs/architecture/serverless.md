# Serverless Architecture

English | [日本語](../ja/architecture/serverless.md)

## Overview

WPPack uses AWS serverless services to provide asynchronous processing, scheduling, email delivery, and media management for WordPress. PHP runs on Lambda with Bref.

> [!NOTE]
> WPPack provides the building blocks: sending to the queue, processing SQS events, messages and handlers, and registering schedules in EventBridge. The entry point of the Lambda function, the SQS / SNS / EventBridge setup, and the wiring of these parts are up to your application.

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

```
┌──────────┐  1. Signed POST form        ┌──────────┐
│ Browser  │ ←───────────────────────── │ WordPress│
│          │  3. Register attachment     │ (Lambda) │
│          │ ─────────────────────────→ │          │
└──────────┘                            └──────────┘
     │
     │  2. Direct upload (POST)
     ▼
┌──────────┐    S3 Event (optional)      ┌──────────┐
│  AWS S3  │ ─────────────────────────→ │ AWS SQS  │
└──────────┘                            └──────────┘
                                             │
                                             ▼
                                        ┌──────────┐
                                        │  Lambda  │
                                        │  (Bref)  │
                                        └──────────┘
                                             │
                                             ▼
                                        WPPack Messenger
                                        → runs the handler
                                        (attachment registration, etc.)
```

1. WordPress generates a signed POST form and returns it to the browser (`POST /wp-json/wppack/v1/s3/presigned-url`)
2. The browser uploads directly to S3, bypassing the server. S3 checks the key, Content-Type, and size
3. The browser calls the REST API; WordPress registers the attachment and dispatches a message to generate thumbnails (`GenerateThumbnailsMessage`)

To also register objects that reach S3 without going through the browser, send S3 Events to SQS and run `S3ObjectCreatedHandler` on Lambda. The same file is never registered twice.

The `MessageBus` that S3StoragePlugin registers by itself has no transport configured, so by default thumbnail generation also runs synchronously within the same request.

See [S3StoragePlugin](../plugins/s3-storage-plugin.md) for details.

## SES Email Flow

WPPack hooks into `wp_mail()`, sends through SES, and processes bounce and complaint notifications.

```
┌──────────┐    wp_mail()          ┌──────────┐
│WordPress │ ────────────────────→ │  Mailer  │
│          │                       │Component │
└──────────┘                       └──────────┘
                                        │
                                        │ SesApiTransport, etc.
                                        ▼
                                   ┌──────────┐
                                   │ AWS SES  │
                                   └──────────┘
                                        │
                                        │ Bounce / Complaint
                                        ▼
                                   ┌──────────┐
                                   │ AWS SNS  │
                                   └──────────┘
                                        │
                                        ▼
                                   ┌──────────┐
                                   │ AWS SQS  │
                                   └──────────┘
                                        │
                                        ▼
                                   ┌──────────┐
                                   │  Lambda  │
                                   │  (Bref)  │
                                   └──────────┘
                                        │
                                        ▼
                                   WPPack Messenger
                                   → runs the handler
                                   (bounce handling, etc.)
```

1. The Mailer component takes over sending through the `wp_mail` filter
2. The transport selected by the DSN sends the email through SES: `SesApiTransport` for `ses+api://`, `SesHttpTransport` for `ses+https://`, `SesSmtpTransport` for `ses+smtp://`
3. Bounces and complaints are reported through SNS → SQS → Lambda
4. WPPack Messenger runs the handler, which adds addresses with permanent bounces or complaints to the suppression list

See [AmazonMailerPlugin](../plugins/amazon-mailer-plugin.md) for details.

## EventBridge Scheduler Integration

`wppack/eventbridge-scheduler` registers WP-Cron and Action Scheduler schedules in EventBridge Scheduler.

```
┌──────────────────────┐   ┌──────────────────────┐
│ WP-Cron              │   │ Action Scheduler     │
│ wp_schedule_event()  │   │ as_schedule_*()      │
└──────────────────────┘   └──────────────────────┘
            │                          │
            │ WpCronInterceptor        │ ActionSchedulerInterceptor
            ▼                          ▼
┌─────────────────────────────────────────────────┐
│ WordPress DB                                    │  ← primary data source
│ (cron in wp_options / Action Scheduler tables)  │
└─────────────────────────────────────────────────┘
            │
            │ synced on every change
            ▼
┌──────────────────────┐
│ EventBridge          │  ← keeps the time
│ Scheduler            │
└──────────────────────┘
            │
            │ triggers at the scheduled time
            ▼
┌──────────────────────┐
│ AWS SQS              │
└──────────────────────┘
            │
            ▼
┌──────────────────────┐
│ Lambda (Bref)        │
│ → Messenger          │
│ → runs the handler   │
└──────────────────────┘
```

1. Calling `WpCronInterceptor::register()` and `ActionSchedulerInterceptor::register()` makes them capture schedules added to or removed from WP-Cron and Action Scheduler. They are not registered automatically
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
> Nothing collects schedule providers marked with `#[AsSchedule]` automatically yet. `wppack/eventbridge-scheduler-plugin`, which is meant to do so, is currently only a package definition.

For configuration and API details, see the [EventBridgeScheduler component](../ja/components/scheduler/eventbridge-scheduler.md) (Japanese).

### Why the WordPress DB Is the Primary Data Source

- Schedules can be inspected in the WordPress admin and with existing tools
- Where EventBridge is unavailable, WP-Cron and Action Scheduler work on their own as long as the interceptors are not registered
- If registration in EventBridge fails, the data stays in the DB, and the interceptors' `synchronize()` can register it again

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

// $messageBus is a MessageBusInterface with your handlers registered
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
);
```

`SqsEventHandler` loads `wp-load.php` on the first invocation, turns each record back into a message, and dispatches it to `$messageBus`. It returns `batchItemFailures`, so if you enable `ReportBatchItemFailures` on the event source mapping, only failed messages are retried.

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
| EventBridge Scheduler | WP-Cron or Action Scheduler | Do not register the interceptors |
| S3 | Local filesystem (WordPress default) | Leave S3StoragePlugin unconfigured (`STORAGE_DSN`) |
| SES | WordPress default `wp_mail()` | Leave AmazonMailerPlugin unconfigured (`MAILER_DSN`) |

Set `STORAGE_DSN` and `MAILER_DSN` as constants or environment variables. Both take precedence over the settings in the admin.

```bash
# Production
STORAGE_DSN='s3://my-bucket?region=ap-northeast-1'
MAILER_DSN='ses+api://default?region=ap-northeast-1'
```

AWS credentials are not needed in development.
