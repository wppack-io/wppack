# AmazonMailerPlugin

English | [日本語](../ja/plugins/amazon-mailer-plugin.md)

Sends the email of WordPress with Amazon SES. Existing code that uses `wp_mail()` stays as it is. The plugin can also process bounce and complaint notifications and record the addresses.

```mermaid
flowchart LR
    wp["wp_mail()"] --> plugin["AmazonMailerPlugin"] --> ses["Amazon SES"]
    ses -->|"bounces and complaints"| queue["Amazon SNS<br/>Amazon SQS"]
    queue --> consumer["Consumer<br/>(you create it)"] --> list["Suppression list"]
```

| Goal | How |
|---|---|
| Set the transport in the admin | [**Settings > Mail**](#in-the-admin) |
| Set it with a constant or environment variable | [`MAILER_DSN`](#with-a-constant-or-environment-variable) |
| Test sending | **Send Test Email** at **Settings > Mail** |
| Record bounces and complaints | [Handling bounce/complaint notifications](#handling-bouncecomplaint-notifications) |
| See or remove the recorded addresses | [**Suppression List**](#suppression-list) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required.

```bash
composer require wppack/amazon-mailer-plugin
```

Verify the domain or email address of the sender in SES, and set up an IAM policy that allows sending. For the policy, see [Sending with Amazon SES](../components/mailer/amazon-ses.md#2-set-the-permissions).

Activate the plugin and set the transport in one of these two ways. Until then, the plugin does not change `wp_mail()`.

### In the admin

At **Settings > Mail**, choose a **Provider**, fill in the fields and save.

| Provider | Fields |
|---|---|
| Amazon SES (API), Amazon SES (HTTP) | Access key, region, configuration set. To use an IAM role, leave the access key empty |
| Amazon SES (SMTP) | SMTP user name and password of SES, region |
| Azure Communication Services, SendGrid | Connection details. Shown if `wppack/azure-mailer` or `wppack/sendgrid-mailer` is installed |
| SMTP, `mail()` of PHP | Connection details of the SMTP server |
| Direct input of a DSN | DSN |

After saving, **Send Test Email** sends a test email to the administration email address of the site.

On a multisite, this page is in the network admin, and the whole network shares the settings. Changing them requires `manage_network_options` in addition to `manage_options`.

### With a constant or environment variable

```php
// wp-config.php
// With an IAM role
define('MAILER_DSN', 'ses+api://default?region=ap-northeast-1');

// With an access key
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

The constant takes precedence over the environment variable, and both over the settings in the admin. With `MAILER_DSN` set, the admin cannot change it.

The access key can also be set in environment variables.

```bash
AWS_ACCESS_KEY_ID=your-access-key
AWS_SECRET_ACCESS_KEY=your-secret-key
```

For the schemes and options of the DSN, and keys that contain symbols, see [Sending with Amazon SES](../components/mailer/amazon-ses.md#choosing-how-to-send).

## Handling bounce/complaint notifications

Receive the notifications of SES through SNS and SQS, convert them to messages of the plugin and dispatch these. The handlers then add the addresses to the [suppression list](#suppression-list). Receiving from SQS is not part of the plugin, so you create a consumer.

1. Create an SNS topic, for example `ses-notifications`.
2. In the feedback notifications of the SES identity, set the SNS topic for bounces and complaints. You can also publish the events of a configuration set to SNS.
3. Create an SQS queue, for example `ses-notifications-queue`, and subscribe it to the SNS topic.
4. In a Lambda function or similar that reads the queue, load WordPress and run the following code on `init` or later.

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Plugin\AmazonMailerPlugin\Message\SesNotificationNormalizer;

$container = Kernel::getInstance()->getContainer();
$normalizer = $container->get(SesNotificationNormalizer::class);
$bus = $container->get(MessageBusInterface::class);

// $sqsEvent is the SQS event the Lambda function received
foreach ($sqsEvent['Records'] as $record) {
    // Message in the JSON of SNS holds the SES notification as a JSON string
    $sns = json_decode($record['body'], true, flags: JSON_THROW_ON_ERROR);
    $notification = json_decode($sns['Message'], true, flags: JSON_THROW_ON_ERROR);

    foreach ($normalizer->normalize($notification) as $message) {
        $bus->dispatch($message);
    }
}
```

- With raw message delivery enabled for the subscription, `$record['body']` is the SES notification itself.
- `normalize()` converts notifications whose `notificationType` (identity notifications) or `eventType` (events of a configuration set) is `Bounce` or `Complaint`. For others it returns an empty array.
- `SqsEventHandler` of `wppack/sqs-messenger` only supports messages sent by `SqsTransport`, so it cannot be used for SES notifications.

### Adding your own handler

Create a handler and register it as a service in `register()` of your own plugin.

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

// register(ContainerBuilder $builder) of your own plugin
$builder->register(CustomBounceHandler::class)
    ->addArgument(new Reference(LoggerInterface::class));
```

| Message | Properties |
|---|---|
| `SesBounceMessage` | `messageId`, `bounceType` (`Permanent`, `Transient`, `Undetermined`), `bounceSubType`, `bouncedRecipients`, `timestamp` |
| `SesComplaintMessage` | `messageId`, `complaintFeedbackType`, `complainedRecipients`, `timestamp` |

## Suppression list

| Notification | Behavior |
|---|---|
| `Permanent` bounce | The addresses are added |
| `Transient` or `Undetermined` bounce | Not added |
| Complaint | The addresses are added, whatever the type |

Every notification is logged with [Logger](../components/logger/README.md) at the `info` level.

The list is shown at **Settings > Mail** if the provider is Amazon SES. **Remove** removes an address from it.

The list is a record. `wp_mail()` still sends to addresses on it. To stop sending to them, enable the account-level suppression list of SES.

The addresses are converted to lower case and stored as a JSON array in the network option `wppack_ses_suppression_list`.

## Internals

If there is a configuration, the plugin registers the following services in the DI container and calls `Mailer::boot()`, which changes how `wp_mail()` sends.

| Service | Content |
|---|---|
| `Mailer` | [Mailer](../components/mailer/README.md) that sends with the configured DSN |
| `AmazonMailerConfiguration` | The DSN from `MAILER_DSN` or the saved settings (network option `wppack_mailer`) |
| `MessageBusInterface` | A bus that handles messages synchronously. If one is registered already, that one is used |
| `SesNotificationNormalizer` | Converts SES notifications to messages |
| `SuppressionList`, `BounceHandler`, `ComplaintHandler` | The suppression list and the handlers of the notifications |

The settings page uses the following REST API.

| Method | Endpoint | Description |
|---|---|---|
| GET | `/wppack/v1/mailer/settings` | Get the settings |
| POST | `/wppack/v1/mailer/settings` | Save the settings |
| POST | `/wppack/v1/mailer/test` | Send a test email |
| DELETE | `/wppack/v1/mailer/suppression/{email}` | Remove an address from the suppression list |

The DSN and passwords are `********` in the responses. Saving `********` keeps the stored value.

## Related documentation

- [Sending with Amazon SES](../components/mailer/amazon-ses.md): choosing how to send, DSN options
- [Mailer component](../components/mailer/README.md)
