# AmazonMailerPlugin

English | [日本語](../ja/plugins/amazon-mailer-plugin.md)

A plugin that sends WordPress mail through Amazon SES. Using the SES transports provided by `wppack/amazon-mailer`, it takes over `wp_mail()` automatically and records bounces and complaints.

## Overview

AmazonMailerPlugin makes the SES transports of `wppack/amazon-mailer` ready to use in WordPress:

- **Automatic `wp_mail()` replacement**: Set a DSN and activate the plugin, and `wp_mail()` goes through SES
- **DSN configuration**: Enable an SES transport with `MAILER_DSN` as a constant or environment variable, or on the settings page
- **Bounce/complaint handling**: Handlers that turn SES notifications into messages and process them (receiving the notifications and passing them on is up to you)
- **Suppression list**: Records the addresses of permanent bounces and complaints (it does not stop sending)

## Architecture

### Packages

```
wppack/mailer              ← Transport foundation (Mailer, TransportInterface, DSN, Factory)
    ↑
wppack/amazon-mailer       ← SES transport implementation (SesApiTransport, SesTransportFactory)
    ↑
wppack/amazon-mailer-plugin   ← WordPress integration (wp_mail replacement, bounce handling, settings page, DI)
```

### Layers

```
src/Plugin/AmazonMailerPlugin/
├── wppack-amazon-mailer.php                     ← Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── AmazonMailerPlugin.php                   ← PluginInterface implementation
│   ├── Admin/
│   │   ├── AmazonMailerSettingsPage.php         ← Settings page UI (WordPress Components)
│   │   └── AmazonMailerSettingsController.php   ← Settings REST API
│   ├── Configuration/
│   │   └── AmazonMailerConfiguration.php        ← Settings VO (MAILER_DSN or the saved settings)
│   ├── DependencyInjection/
│   │   └── AmazonMailerPluginServiceProvider.php ← Service registration
│   ├── Message/
│   │   ├── SesBounceMessage.php                 ← Bounce DTO
│   │   ├── SesComplaintMessage.php              ← Complaint DTO
│   │   └── SesNotificationNormalizer.php        ← SES notification JSON parser
│   ├── Handler/
│   │   ├── BounceHandler.php                    ← Bounce handling
│   │   └── ComplaintHandler.php                 ← Complaint handling
│   └── SuppressionList.php                      ← Suppression list
└── tests/
```

### Sending flow

```
┌─ Sending mail ──────────────────────────────┐
│                                              │
│  wp_mail() / $mailer->send()                 │
│    → WPPack\Component\Mailer\Mailer          │
│    → Transport::fromDsn(DSN)                 │
│      → SesTransportFactory::create()         │
│        → SesApiTransport / SesHttpTransport  │
│          → AsyncAWS SES API                  │
│        → SesSmtpTransport                    │
│          → SMTP endpoint of SES              │
│                                              │
└──────────────────────────────────────────────┘
```

`Mailer::boot()` registers a `wp_mail` filter and replaces the WordPress global `$phpmailer` with the WPPack `PhpMailer` (which has the SES transport). From then on, every `wp_mail()` call is sent through SES.

### Bounce/complaint notification flow

```
┌─ SES notification ──────────────────────────┐
│                                              │
│  SES → SNS → SQS                             │
│                                              │
└──────────────────────────────────────────────┘
            ↓ Your consumer (Lambda, etc.)
┌─ Notification handling ─────────────────────┐
│                                              │
│ SesNotificationNormalizer                    │
│   → SES notification → SesBounceMessage / ...│
│ MessageBus::dispatch()                       │
│                                              │
│ BounceHandler                                │
│   → Adds permanent bounces to the            │
│     suppression list                         │
│                                              │
│ ComplaintHandler                             │
│   → Adds to the suppression list             │
│                                              │
└──────────────────────────────────────────────┘
```

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/amazon-mailer | SES transports (SesApiTransport, SesTransportFactory) |
| wppack/mailer | Mail sending foundation (Mailer, TransportInterface) |
| wppack/dependency-injection | DI container |
| wppack/kernel | Plugin bootstrap (PluginInterface) |
| wppack/hook | WordPress hook integration |
| wppack/option | WordPress options wrapper (`SiteOptionManager`, stores the suppression list) |
| wppack/messenger | Message bus (bounce/complaint handlers) |
| wppack/admin, wppack/rest, wppack/role, wppack/site, wppack/http-foundation | Settings page and settings REST API |
| wppack/dsn | DSN parsing |

To choose Azure Communication Services or SendGrid on the settings page, you need `wppack/azure-mailer` or `wppack/sendgrid-mailer` respectively.

## Namespace

```
WPPack\Plugin\AmazonMailerPlugin\
```

## Configuration

Enable SES by defining `MAILER_DSN` as a constant or environment variable, or by saving it on the [settings page](#settings-page). The order of precedence is constant, environment variable, settings page. If none of them is set, the plugin leaves `wp_mail()` alone.

```php
// wp-config.php
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

Put the AWS credentials in the DSN or set them in environment variables.

```bash
# To set the credentials in environment variables (instead of the DSN)
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
```

To authenticate with an IAM role, leave the keys out of the DSN and give only the `default` host:

```php
define('MAILER_DSN', 'ses+api://default?region=ap-northeast-1');
```

URL-encode the access key and the secret key if they contain characters such as `/` or `+`.

### DSN options

| Option | Description |
|-----------|------|
| `region` | AWS region (default: `us-east-1`) |
| `configuration_set` | Name of the SES configuration set (`ses` / `ses+api` / `ses+https`) |
| `session_token` | Session token of temporary credentials (`ses` / `ses+api` / `ses+https`) |

With `ses` / `ses+api` / `ses+https`, a host other than `default` is used as the host of the endpoint.

### Supported DSN schemes

| Scheme | Transport | Description |
|---------|--------------|------|
| `ses`, `ses+api` | SesApiTransport | `SendEmail` of the SES v2 API (sends structured content) |
| `ses+https` | SesHttpTransport | `SendEmail` of the SES v2 API (sends the MIME message as it is) |
| `ses+smtp` | SesSmtpTransport | SES SMTP (STARTTLS, port 587) |
| `ses+smtps` | SesSmtpTransport | SES SMTP (TLS, port 465) |

A `ses+smtp` / `ses+smtps` DSN needs the SMTP user name and password of SES.

> [!WARNING]
> The plugin does not load the `SMTP` class of PHPMailer. Sending with an SMTP DSN (`ses+smtp`, `ses+smtps`, `smtp`, `smtps`) fails with `Class "PHPMailer\PHPMailer\SMTP" not found` unless your code loads `wp-includes/PHPMailer/SMTP.php`. The API transports are not affected.

## Main classes

### AmazonMailerPlugin

Implementation of `PluginInterface`. It is registered with `Kernel::registerPlugin()`.

```php
namespace WPPack\Plugin\AmazonMailerPlugin;

final class AmazonMailerPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;  // RegisterMessageHandlersPass, RegisterHookSubscribersPass, RegisterTransportFactoriesPass
    public function boot(Container $container): void;  // Registers the settings page and calls Mailer::boot()
}
```

`boot()` registers the settings page and the settings REST API. When a DSN is configured, it gets the `Mailer` from the `Container` and calls its `boot()`, which registers the `wp_mail` filter.

### Configuration\AmazonMailerConfiguration

Settings VO. It reads `MAILER_DSN` from the PHP constant or the environment variable; if neither is set, it uses the DSN saved on the settings page (option `wppack_mailer`).

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Configuration;

final readonly class AmazonMailerConfiguration
{
    public const OPTION_NAME = 'wppack_mailer';

    public function __construct(public string $dsn);

    public static function fromEnvironment(): self;  // MAILER_DSN constant or environment variable
    public static function fromEnvironmentOrOptions(): self;  // constant → environment variable → saved settings
    public static function hasConfiguration(): bool;
    public static function saved(): array;
}
```

### DependencyInjection\AmazonMailerPluginServiceProvider

DI service provider. `registerAdmin()` always registers the services of the settings page and the settings REST API. `register()` is called only when a DSN is configured, and registers these services:

- `MessageBusInterface` — synchronous message bus (if not registered yet)
- `AmazonMailerConfiguration` — settings VO (fromEnvironmentOrOptions factory)
- `SesTransportFactory` — SES transport factory (`mailer.transport_factory` tag)
- `NativeTransportFactory` — native and SMTP transport factory
- `Transport` — transport router (the factories are injected by RegisterTransportFactoriesPass)
- `Mailer` — mailer (`createMailer()` creates the transport from the DSN)
- `SesNotificationNormalizer` — SES notification JSON parser
- `SuppressionList` — suppression list (uses `SiteOptionManager`)
- `BounceHandler` / `ComplaintHandler` — message handlers (`SuppressionList` injected, `messenger.message_handler` tag)

### Message\SesBounceMessage / SesComplaintMessage

Message DTOs of SES bounce and complaint notifications.

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Message;

final readonly class SesBounceMessage
{
    public function __construct(
        public string $messageId,
        public string $bounceType,        // 'Permanent' | 'Transient' | 'Undetermined'
        public string $bounceSubType,
        /** @var list<string> */
        public array $bouncedRecipients,
        public \DateTimeImmutable $timestamp,
    ) {}
}

final readonly class SesComplaintMessage
{
    public function __construct(
        public string $messageId,
        public string $complaintFeedbackType,
        /** @var list<string> */
        public array $complainedRecipients,
        public \DateTimeImmutable $timestamp,
    ) {}
}
```

### Message\SesNotificationNormalizer

Converts SES notification JSON into message objects. Pass it the SES notification itself, not the outer JSON of SNS (the one that has `Message`). The type is read from `notificationType` (notifications of an identity) or `eventType` (events of a configuration set); anything but `Bounce` and `Complaint` gives an empty array.

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Message;

final readonly class SesNotificationNormalizer
{
    /** @return list<SesBounceMessage|SesComplaintMessage> */
    public function normalize(array $notification): array;
}
```

Input format:

```json
{
  "notificationType": "Bounce",
  "mail": { "messageId": "..." },
  "bounce": {
    "bounceType": "Permanent",
    "bounceSubType": "General",
    "bouncedRecipients": [{ "emailAddress": "..." }],
    "timestamp": "2024-01-15T10:30:00.000Z"
  }
}
```

### Handler\BounceHandler

Handles bounce notifications. For a permanent bounce, it adds the bounced addresses to the suppression list (network option `wppack_ses_suppression_list`).

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Handler;

#[AsMessageHandler]
final readonly class BounceHandler
{
    public function __construct(
        private SuppressionList $suppressionList,
        private ?LoggerInterface $logger = null,
    );
    public function __invoke(SesBounceMessage $message): void;
}
```

### Handler\ComplaintHandler

Handles complaint notifications and adds the addresses that complained to the suppression list.

```php
namespace WPPack\Plugin\AmazonMailerPlugin\Handler;

#[AsMessageHandler]
final readonly class ComplaintHandler
{
    public function __construct(
        private SuppressionList $suppressionList,
        private ?LoggerInterface $logger = null,
    );
    public function __invoke(SesComplaintMessage $message): void;
}
```

## Usage examples

### Replacing wp_mail() by activating the plugin

All you need to do is set a DSN and activate the plugin.

```php
// wp-config.php
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

```php
// No need to change existing code
wp_mail('user@example.com', 'Subject', 'Message body');
```

### Handling bounce/complaint notifications

Receive the SES notifications through SNS → SQS and dispatch them to the `MessageBus`, and the matching handler runs. Receiving from SQS is not part of the plugin. `SqsEventHandler` of `wppack/sqs-messenger` handles only messages in the format sent by `SqsTransport`, so provide a consumer that turns the notifications into messages.

#### Setting up the SES SNS notifications

1. **Create an SNS topic**: Create an SNS topic (for example `ses-notifications`) in the AWS console
2. **Configure the SES notifications**: In the notifications (feedback notifications) of the SES identity, send bounces and complaints to the SNS topic. Event publishing of a configuration set to SNS works too
3. **Create an SQS queue**: Create an SQS queue (for example `ses-notifications-queue`) and subscribe it to the SNS topic
4. **Create a consumer**: In a Lambda function or similar that reads the queue, load WordPress and dispatch the notifications

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesNotificationNormalizer;

// Run this after WordPress is loaded (after init). $sqsEvent is the SQS event Lambda received
$container = Kernel::getInstance()->getContainer();
$normalizer = $container->get(SesNotificationNormalizer::class);
$bus = $container->get(MessageBusInterface::class);

foreach ($sqsEvent['Records'] as $record) {
    // Message in the outer JSON of SNS holds the SES notification as a JSON string
    // (if raw message delivery is enabled on the subscription, the body itself is the notification)
    $sns = json_decode($record['body'], true, flags: JSON_THROW_ON_ERROR);
    $notification = json_decode($sns['Message'], true, flags: JSON_THROW_ON_ERROR);

    foreach ($normalizer->normalize($notification) as $message) {
        $bus->dispatch($message);
    }
}
```

#### Custom handlers

You can add your own handler for the same messages. Register it in the container as a service; `#[AsMessageHandler]` makes it a handler.

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesBounceMessage;

#[AsMessageHandler]
final readonly class CustomBounceHandler
{
    public function __construct(private LoggerInterface $logger) {}

    public function __invoke(SesBounceMessage $message): void
    {
        foreach ($message->bouncedRecipients as $recipient) {
            $this->logger->warning('Bounce: {recipient} ({type})', [
                'recipient' => $recipient,
                'type' => $message->bounceType,
            ]);
        }
    }
}

// Register it in register(ContainerBuilder $builder) of your own plugin
// (LoggerInterface is registered by LoggerServiceProvider of wppack/logger)
$builder->register(CustomBounceHandler::class)
    ->addArgument(new Reference(LoggerInterface::class));
```

## Suppression list

The bounce and complaint handlers save mail addresses to the `wppack_ses_suppression_list` option as a JSON array. On multisite it is a network option (because every site sends through the same account).

- **Permanent bounces**: The address is normalized to lower case and added
- **Complaints**: The address is added for every complaint type
- **Transient / Undetermined bounces**: Not added to the suppression list

The handlers can take a PSR-3 logger, but the service registration of the plugin does not pass one, so the content of the notifications is not logged.

This list is a record only: the plugin does not check it before sending. `wp_mail()` still tries to send to the addresses on it. To stop sending, enable the account-level suppression list of SES. SES drops delivery to the addresses on that list.

## Settings page

The settings page is at **Settings > Mail** in the admin. On multisite, there is one set of settings for the whole network (a network option), and the settings page is in the network admin. Settings saved per site by an earlier version are not read; save them again in the network admin. The page is built with WordPress Components (`@wordpress/components`) and uses a custom REST API endpoint (`/wppack/v1/mailer/settings`).

### Features

- **Transport selection**: Choose from SES (API / HTTP / SMTP), Azure Communication Services, SendGrid, SMTP, PHP `mail()`, or direct DSN input (Azure and SendGrid are shown only when their package is installed)
- **Provider-specific fields**: The fields are generated dynamically from the `TransportDefinition` of each transport
- **Test mail**: Sends a test mail to the administrator's address (`/wppack/v1/mailer/test`)
- **Suppression list**: Shows the addresses added by bounces and complaints (when an SES transport is selected). "Remove" takes an address off the list

### Security

- Capability check with `#[IsGranted('manage_options')]`
- On multisite, `manage_network_options` is also required (`#[Permission(callback: 'mayChangeNetworkSettings')]`). Administrators of a single site cannot change the settings
- Shown read-only when `MAILER_DSN` is set by a constant or environment variable
- The whole DSN and the password fields are masked in the API response (`AmazonMailerConfiguration::MASKED_VALUE`)
- When the masked value is sent back unchanged, the existing value is kept

### REST API endpoints

| Method | Endpoint | Description |
|---------|--------------|------|
| GET | `/wppack/v1/mailer/settings` | Gets the current settings |
| POST | `/wppack/v1/mailer/settings` | Saves the settings |
| POST | `/wppack/v1/mailer/test` | Sends a test mail |

## Related documentation

- [Mailer component](../components/mailer/README.md)
- [AmazonMailer component](../components/mailer/amazon-mailer.md)
