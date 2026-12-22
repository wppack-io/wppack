# Mailer component

English | [日本語](../../ja/components/mailer/README.md)

**Package:** `wppack/mailer`
**Namespace:** `WPPack\Component\Mailer\`
**Category:** Substrate (Async & Delivery)

A component that modernizes sending email in WordPress. It replaces the global `$phpmailer` of WordPress with `PhpMailer`, a subclass of PHPMailer, and provides DSN-based transport configuration and an object-oriented Email API.

## Installation

```bash
composer require wppack/mailer
```

## Basic concept

### Before (plain WordPress)

```php
// Use wp_mail() directly
$headers = ['Content-Type: text/html; charset=UTF-8'];
wp_mail('user@example.com', 'Welcome', '<h1>Hello</h1>', $headers);
```

### After (WPPack)

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Email;
use WPPack\Component\Mailer\Transport\Transport;

// Create a transport from a DSN (requires wppack/amazon-mailer) and register it in WordPress
$mailer = new Mailer('ses+api://KEY:SECRET@default?region=ap-northeast-1');
$mailer->boot();

// Or pass a TransportInterface directly
$transport = Transport::fromDsn('ses+api://KEY:SECRET@default?region=ap-northeast-1');
$mailer = new Mailer($transport);
$mailer->boot();

// Path 1: wp_mail() goes through SES as is
wp_mail('user@example.com', 'Welcome', '<h1>Hello</h1>');

// Path 2: type-safe Symfony-style API (recommended)
$email = (new Email())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Welcome!')
    ->html('<h1>Hello</h1>')
    ->text('Hello');

$mailer->send($email);
```

Before you create a `Mailer`, the PHPMailer bundled with WordPress must be loaded (see [Loading PHPMailer](#loading-phpmailer)).

`boot()` registers a `wp_mail` filter. Only the first `Mailer` on which `boot()` is called takes effect; later calls to `boot()` do nothing.

## The two sending paths

### Path 1: through wp_mail() (WordPress legacy compatibility)

```
wp_mail()
  ↓
Mailer::onWpMail()  ← replaces the global $phpmailer in the wp_mail filter
  ↓
WordPress configures PHPMailer (From, To, Body, Attachments...)
  ↓
WordPress applies filters such as wp_mail_from and wp_mail_content_type
  ↓
phpmailer_init action (fired by WordPress; other plugins can change the settings)
  ↓
PhpMailer::send() → preSend() → postSend()
  ↓
postSend() calls send() of the transport
  ↓
wp_mail_succeeded / wp_mail_failed
```

The transport is already registered in PhpMailer, so `postSend()` calls `send()` of the transport directly. The `wp_mail()` calls of third-party plugins and existing themes go through the configured transport (such as SES) without changes.

### Path 2: sending directly with $mailer->send() (recommended)

```
$mailer->send($email)
  ↓
Clear the message state of PhpMailer (clearAllRecipients and so on)
  ↓
Configure PHPMailer from the content of the Email (populatePhpMailer)
  ↓
Apply the wp_mail_from / wp_mail_from_name filters
  ↓
Fire the phpmailer_init action (plugin compatibility)
  ↓
PhpMailer::send() → preSend() → postSend()
  ↓
postSend() calls send() of the transport
  ↓
wp_mail_succeeded / wp_mail_failed
```

Works on PHPMailer directly without calling `wp_mail()`. The transport is registered in PhpMailer by the constructor, so `postSend()` calls it automatically. The WordPress hooks from `phpmailer_init` on (`wp_mail_succeeded`, `wp_mail_failed`) are fired, which keeps logging plugins and the like compatible. If sending fails, a `TransportException` is thrown. If there is no From address or no recipient at all, an `InvalidArgumentException` is thrown before sending.

### Which one to use

| Path | Purpose |
|------|------|
| Path 1 (`wp_mail()`) | Compatibility with existing WordPress code and third-party plugins |
| Path 2 (`$mailer->send()`) | Type-safe Symfony-style API. Structured email with Email objects |

## DSN configuration

Choose the transport with a DSN string. `wppack/mailer` itself does not read the `MAILER_DSN` constant, so pass it, as in `new Mailer(MAILER_DSN)`.

If the user name or password contains characters such as `+`, `/`, `@`, or `?`, URL-encode them. An unsupported scheme throws an `UnsupportedSchemeException`, and a DSN that cannot be parsed throws a `WPPack\Component\Dsn\Exception\InvalidDsnException`.

### Core transports

| DSN | getName() | Description |
|-----|----------|------|
| `native://default` | `mail` | PHP `mail()` function (WordPress default) |
| `smtp://user:pass@host:port?encryption=tls` | `smtp` | Generic SMTP (default: port 587, TLS). `encryption` is `tls` / `ssl` |
| `smtps://user:pass@host` | `smtp` | SMTP over SSL (default: port 465, SSL) |
| `null://default` | `null` | No-op for tests |

### Third-party transports

| Package | Provider | Details |
|-----------|----------|------|
| `wppack/amazon-mailer` | Amazon SES | [amazon-mailer.md](amazon-mailer.md) |
| `wppack/azure-mailer` | Azure Communication Services | [azure-mailer.md](azure-mailer.md) |
| `wppack/sendgrid-mailer` | SendGrid | [sendgrid-mailer.md](sendgrid-mailer.md) |

```php
// wp-config.php
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

## PhpMailer

A class that extends `WP_PHPMailer` of WordPress (a subclass of PHPMailer) and holds the transport object directly.

```php
class PhpMailer extends \WP_PHPMailer
{
    private ?TransportInterface $transport = null;

    public function setTransport(TransportInterface $transport): void
    {
        $this->transport = $transport;
        $this->Mailer = $transport->getName();
    }

    public function setLastMessageId(string $messageId): void
    {
        $this->lastMessageID = $messageId;
    }

    public function postSend(): bool
    {
        if ($this->transport !== null) {
            try {
                $this->transport->send($this);
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());
                $this->edebug($e->getMessage());

                throw $e;
            }

            return true;
        }
        return parent::postSend();
    }

    public function nativePostSend(): bool
    {
        return parent::postSend();
    }
}
```

Behavior of each transport:

| Transport | getName() | Behavior |
|--------------|-----------|------|
| NativeTransport | `mail` | `nativePostSend()` → `mailSend()` |
| SmtpTransport | `smtp` | SMTP settings + `nativePostSend()` → `smtpSend()` |
| NullTransport | `null` | No-op (nothing is sent) |
| SesHttpTransport | `ses+https` | Sends with the SES Raw API |
| SesApiTransport | `ses+api` | Sends with the SES Simple API |
| SesSmtpTransport | `ses+smtp` | SES SMTP settings + `nativePostSend()` → `smtpSend()` |
| AzureApiTransport | `azure+api` | Sends with the Azure REST API |
| SendGridApiTransport | `sendgrid+api` | Sends with the SendGrid v3 API |
| SendGridSmtpTransport | `sendgrid+smtp` | Sends with SendGrid SMTP |

## Transport architecture

### TransportInterface

```php
interface TransportInterface
{
    public function getName(): string;
    public function send(PhpMailer $phpMailer): void;
}
```

- `getName()`: Returns the transport name (used as the value of the `$Mailer` property of PhpMailer)
- `send()`: Sends the email (called from `postSend()` of PhpMailer)
- `Mailer` creates the PHPMailer instance (not a responsibility of the transport)

### AbstractTransport

The base class for transports that send through an API or a custom protocol. `send()` wraps exceptions in a `TransportException`. It is the base of all transports, including SmtpTransport / NativeTransport.

```php
abstract class AbstractTransport implements TransportInterface
{
    abstract public function getName(): string;
    abstract protected function doSend(PhpMailer $phpMailer): void;

    public function send(PhpMailer $phpMailer): void
    {
        try {
            $this->doSend($phpMailer);
        } catch (TransportException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new TransportException($e->getMessage(), 0, $e);
        }
    }
}
```

### AbstractApiTransport

The base class for API-based transports. It sets the message ID returned by `doSendApi()` on PhpMailer. It also provides `formatAddress()`, which turns a PHPMailer address array into the `"Name" <email>` format.

```php
abstract class AbstractApiTransport extends AbstractTransport
{
    abstract protected function doSendApi(PhpMailer $phpMailer): string;

    protected function doSend(PhpMailer $phpMailer): void
    {
        $messageId = $this->doSendApi($phpMailer);
        if (!str_starts_with($messageId, '<')) {
            $messageId = '<' . $messageId . '>';
        }
        $phpMailer->setLastMessageId($messageId);
    }
}
```

## Email Fluent API

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from(new Address('admin@example.com', 'Admin'))
    ->to('user1@example.com', 'user2@example.com')
    ->cc('cc@example.com')
    ->bcc('bcc@example.com')
    ->replyTo('reply@example.com')
    ->subject('Monthly Report')
    ->text('Plain text body')
    ->html('<h1>HTML body</h1>')
    ->attach('/path/to/report.pdf', 'report.pdf', 'application/pdf')
    ->embed('/path/to/logo.png', 'logo')
    ->priority(Email::PRIORITY_HIGH)
    ->addHeader('X-Campaign', 'spring-sale')
    ->returnPath('bounce@example.com');
```

### Set / add pattern (as in Symfony)

`to()`, `cc()`, `bcc()`, and `replyTo()` **replace**; `addTo()`, `addCc()`, `addBcc()`, and `addReplyTo()` **add**:

```php
$email = (new Email())
    ->to('user1@example.com')     // user1 only
    ->addTo('user2@example.com'); // user1 + user2

$email->to('user3@example.com'); // user3 only (user1 and user2 are gone)
```

### Address

```php
use WPPack\Component\Mailer\Address;

$address = new Address('user@example.com', 'John Doe');
$address = new Address('John Doe <john@example.com>');  // The "Name <email>" format is also parsed
$address = new Address('user@example.com');
echo $address->toString(); // user@example.com

$address = new Address('user@example.com', 'John Doe');
echo $address->toString(); // "John Doe" <user@example.com>
```

The methods that take addresses, such as `to()`, are variadic and accept strings or `Address` objects. To add a name, use an `Address` or a string in the `"Name <email>"` format (only `from()` takes a name as its second argument).

### Attachment

`Email::attach()` attaches a file, and `Email::embed()` embeds an inline image. Both create an `Attachment` value object internally.

```php
use WPPack\Component\Mailer\Attachment;

// Attach with the fluent API of Email
$email = (new Email())
    ->attach('/path/to/report.pdf', 'report.pdf', 'application/pdf')
    ->embed('/path/to/logo.png', 'logo', 'image/png');

// Attachment constructor (direct creation)
$attachment = new Attachment(
    path: '/path/to/file.pdf',
    name: 'document.pdf',        // Display name (the file name if omitted)
    contentType: 'application/pdf', // MIME type (optional)
    inline: false,               // true for an inline attachment (embedded with a CID)
);
```

Refer to inline attachments with `cid:` in the HTML:

```php
$email = (new Email())
    ->embed('/path/to/logo.png', 'logo')
    ->html('<img src="cid:logo" alt="Logo">');
```

### Priority constants

| Constant | Value |
|------|---|
| `Email::PRIORITY_HIGHEST` | 1 |
| `Email::PRIORITY_HIGH` | 2 |
| `Email::PRIORITY_NORMAL` | 3 (default) |
| `Email::PRIORITY_LOW` | 4 |
| `Email::PRIORITY_LOWEST` | 5 |

A value outside the range throws an `InvalidArgumentException`.

## Envelope

A value object that holds the sender and all recipients. `Mailer::send()` creates it automatically, but you can also pass one explicitly.

The Envelope is used for `SentMessage` and for the data (`to`) of `wp_mail_succeeded` / `wp_mail_failed`. It does not change the actual recipients or sender: To / Cc / Bcc and From of the `Email` are used. To make the SMTP MAIL FROM differ from the From header, use `Email::returnPath()`.

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Envelope;

// Create from an Email (collects From, To, Cc, and Bcc)
$envelope = Envelope::create($email);
echo $envelope->getSender()->address;       // From address
echo count($envelope->getRecipients());     // Total of To + Cc + Bcc

// Pass explicitly (given to the hooks and SentMessage)
$mailer->send($email, new Envelope(
    new Address('bounce@example.com'),
    [new Address('user@example.com')],
));
```

## TemplatedEmail

Creates email from templates. It extends `Email` and renders with a `TemplateRendererInterface`.

```php
use WPPack\Component\Mailer\TemplatedEmail;

$email = (new TemplatedEmail())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Welcome!')
    ->htmlTemplate('emails/welcome.html.php')
    ->textTemplate('emails/welcome.txt.php')
    ->context(['name' => $user->name, 'url' => $activationUrl]);

$mailer->send($email);
```

Setting the template renderer:

```php
$mailer = new Mailer($transport);
$mailer->setTemplateRenderer($renderer); // Implementation of TemplateRendererInterface
$mailer->boot();
```

`send()` detects a `TemplatedEmail` and renders the templates if `html()` / `text()` are not set. Content that you set with `html()` / `text()` takes precedence over the templates. Sending a `TemplatedEmail` without a renderer throws an `InvalidArgumentException`.

Reset a template with `htmlTemplate(null)` / `textTemplate(null)`.

### TemplateRendererInterface

```php
interface TemplateRendererInterface
{
    public function render(string $template, array $context = []): string;
}
```

Pass an object that implements `WPPack\Component\Mailer\TemplateRendererInterface`. The renderers of the [Templating component](../templating/README.md) implement a different interface, so they need an adapter like this one.

```php
use WPPack\Component\Mailer\TemplateRendererInterface;
use WPPack\Component\Templating\TemplateRendererInterface as TemplatingRendererInterface;

final class TemplatingMailRenderer implements TemplateRendererInterface
{
    public function __construct(
        private readonly TemplatingRendererInterface $renderer,
    ) {}

    public function render(string $template, array $context = []): string
    {
        return $this->renderer->render($template, $context);
    }
}
```

## SentMessage

When you send with `$mailer->send()`, get it from the `sent_message` key of the `wp_mail_succeeded` action data (the key does not exist when you send with `wp_mail()`). It is a value object that holds the message ID and the Envelope.

```php
add_action('wp_mail_succeeded', function (array $data): void {
    $sentMessage = $data['sent_message'] ?? null;
    if ($sentMessage === null) {
        return; // Sent with wp_mail()
    }

    $messageId = $sentMessage->getMessageId(); // Such as the SES message ID
    $originalEmail = $sentMessage->getEmail();
    $envelope = $sentMessage->getEnvelope();   // Sender + Recipients
});
```

## WordPress hook integration

The Mailer component works with the following WordPress hooks:

### Hooks fired on path 1 (through wp_mail)

| Hook | Type | Description |
|--------|-------|------|
| `wp_mail` | filter | Changes the mail parameters (PhpMailer is swapped in here) |
| `wp_mail_from` | filter | Changes the From address |
| `wp_mail_from_name` | filter | Changes the From name |
| `wp_mail_content_type` | filter | Changes the Content-Type |
| `wp_mail_charset` | filter | Changes the character encoding |
| `phpmailer_init` | action | Changes the PHPMailer settings (fired by WordPress) |
| `wp_mail_succeeded` | action | After a successful send |
| `wp_mail_failed` | action | When sending fails |

### Hooks fired on path 2 (through $mailer->send())

| Hook | Type | Description |
|--------|-------|------|
| `wp_mail_from` | filter | Changes the From address |
| `wp_mail_from_name` | filter | Changes the From name |
| `phpmailer_init` | action | Changes the PHPMailer settings (fired by Mailer) |
| `wp_mail_succeeded` | action | After a successful send |
| `wp_mail_failed` | action | When sending fails |

## Testing

### TestMailer

A mailer for tests that records email instead of sending it. It is not a subclass of `Mailer`; record email with `sendEmail()`.

```php
use WPPack\Component\Mailer\Email;
use WPPack\Component\Mailer\Test\TestMailer;

$testMailer = new TestMailer();
$email = (new Email())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Test');

$testMailer->sendEmail($email);

// Check the sent messages
$messages = $testMailer->getSentMessages();
$testMailer->reset();
```

### MailerAssertions trait

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Mailer\Test\MailerAssertions;
use WPPack\Component\Mailer\Test\TestMailer;

class EmailTest extends TestCase
{
    use MailerAssertions;

    private TestMailer $testMailer;

    protected function setUp(): void
    {
        $this->testMailer = new TestMailer();
    }

    protected function getTestMailer(): TestMailer { return $this->testMailer; }

    public function test_email_sent(): void
    {
        // ... send email ...
        $this->assertEmailSent(1);
        $this->assertEmailSentTo('user@example.com');
        $this->assertEmailSentFrom('admin@example.com');
        $this->assertEmailSubject('Welcome');
        $this->assertEmailBodyContains('Hello');  // Text body
        $this->assertEmailHtmlContains('<h1>');   // HTML body

        $last = $this->getLastSentEmail(); // Get the SentMessage
    }

    public function test_no_email_sent(): void
    {
        $this->assertNoEmailSent(); // Check that nothing was sent
    }
}
```

## Quick start

### Basic setup

```php
use WPPack\Component\Mailer\Mailer;

// Initialization of a plugin or theme (a DSN string can be passed directly)
$mailer = new Mailer(MAILER_DSN);
$mailer->boot(); // Register the wp_mail() hook

// From here on, every wp_mail() uses the configured transport
```

### Loading PHPMailer

The `PhpMailer` that `Mailer` uses extends `WP_PHPMailer` of WordPress. WordPress does not load this class until `wp_mail()` is called, so load it yourself first. If you call `new Mailer()` without loading it, you get the error `Class "WP_PHPMailer" not found`.

```php
require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
```

`SMTP.php` is required by the transports that send over SMTP (such as `smtp://`, `ses+smtp://`, and `sendgrid+smtp://`).

### Injecting a custom PhpMailer

Pass your own subclass of `PhpMailer` as the second argument of the `Mailer` constructor. The third argument accepts a `MimeTypesInterface` (`wppack/mime`), which guesses the MIME type of attachments.

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\PhpMailer;

// Extend PhpMailer to customize it
class MyPhpMailer extends PhpMailer
{
    // Custom logic
}

$phpMailer = new MyPhpMailer(true);
$mailer = new Mailer(MAILER_DSN, $phpMailer);
$mailer->boot();
```

### Using the SES transport

```php
// Detected automatically if wppack/amazon-mailer is installed
$mailer = new Mailer('ses+api://KEY:SECRET@default?region=ap-northeast-1');
$mailer->boot();
```

### Contact form

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from('noreply@example.com')
    ->to(get_option('admin_email'))
    ->replyTo(new Address($userEmail, $userName))
    ->subject('Contact form')
    ->html(sprintf('<h2>%s</h2><p>%s</p>', esc_html($userName), nl2br(esc_html($message))))
    ->text(sprintf("From: %s\n\n%s", $userName, $message));

$mailer->send($email);
```

### Email with an attachment

```php
$email = (new Email())
    ->from('noreply@example.com')
    ->to($customer->email)
    ->subject('Invoice #' . $order->id)
    ->html($invoiceHtml)
    ->attach('/path/to/invoice.pdf', 'invoice.pdf', 'application/pdf')
    ->priority(Email::PRIORITY_HIGH);

$mailer->send($email);
```

## Transport factories

### fromDsn() (standalone)

```php
use WPPack\Component\Mailer\Transport\Transport;

// Detects the installed bridge packages with class_exists()
$transport = Transport::fromDsn('ses+api://KEY:SECRET@default?region=ap-northeast-1');
```

`fromDsn()` follows the same pattern as Symfony Mailer. Install `wppack/amazon-mailer`, and SES DSNs become available automatically. You do not need to pass factories by hand.

### fromString() (through a DI container)

```php
// Use a Transport instance whose factories are injected by the DI container
$transport = new Transport($factories);  // iterable<TransportFactoryInterface>
$resolved = $transport->fromString('ses+api://KEY:SECRET@default?region=ap-northeast-1');
```

### DI container integration

The `Transport` constructor takes an `iterable<TransportFactoryInterface>`. Factories can be injected automatically as tagged services of the DI container.

```php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;
use WPPack\Component\Mailer\Transport\NativeTransportFactory;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory;

// config/services.php
return static function (ContainerConfigurator $services): void {
    $services->set(NativeTransportFactory::class)->tag('mailer.transport_factory');
    $services->set(SesTransportFactory::class)->tag('mailer.transport_factory');
};
```

`MailerServiceProvider` registers `NativeTransportFactory`, `Transport`, `TransportInterface`, and `Mailer`. `RegisterTransportFactoriesPass` collects the tagged factories and injects them into `Transport`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory;
use WPPack\Component\Mailer\DependencyInjection\MailerServiceProvider;
use WPPack\Component\Mailer\DependencyInjection\RegisterTransportFactoriesPass;
use WPPack\Component\Mailer\Mailer;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new MailerServiceProvider(MAILER_DSN)); // Default: 'native://default'

// Register the factories of bridge packages yourself
$builder->register(SesTransportFactory::class)->addTag('mailer.transport_factory');

$builder->addCompilerPass(new RegisterTransportFactoriesPass());
$container = $builder->compile();

$container->get(Mailer::class)->boot();
```

With DI, get the mailer with `$container->get(Mailer::class)`. The service provider does not load PHPMailer, so [load it](#loading-phpmailer) before you get the mailer.

## Creating your own transport

### API-based transport

To create a transport that sends through an external API, extend `AbstractApiTransport`.

```php
use WPPack\Component\Mailer\Transport\AbstractApiTransport;
use WPPack\Component\Mailer\PhpMailer;

final class MyApiTransport extends AbstractApiTransport
{
    public function __construct(
        private readonly MyApiClient $client,
    ) {}

    public function getName(): string
    {
        return 'myapi';
    }

    protected function doSendApi(PhpMailer $phpMailer): string
    {
        $result = $this->client->send([
            'from' => $phpMailer->From,
            'to' => array_column($phpMailer->getToAddresses(), 0),
            'subject' => $phpMailer->Subject,
            'body' => $phpMailer->Body,
        ]);

        return $result->getMessageId();
    }
}
```

### Raw MIME transport

To send the whole MIME message built by PHPMailer, extend `AbstractTransport`.

```php
use WPPack\Component\Mailer\Transport\AbstractTransport;
use WPPack\Component\Mailer\PhpMailer;

final class MyRawTransport extends AbstractTransport
{
    public function getName(): string
    {
        return 'myraw';
    }

    protected function doSend(PhpMailer $phpMailer): void
    {
        $mime = $phpMailer->getSentMIMEMessage();
        // Send $mime to an external service
        $messageId = $this->sendRaw($mime);
        $phpMailer->setLastMessageId('<' . $messageId . '>');
    }
}
```

### SMTP-based transport

A transport that connects to an SMTP endpoint extends `SmtpTransport`.

```php
use WPPack\Component\Mailer\Transport\SmtpTransport;

final class MySmtpTransport extends SmtpTransport
{
    public function __construct(string $username, string $password, string $region)
    {
        parent::__construct(
            host: sprintf('smtp.%s.example.com', $region),
            port: 587,
            username: $username,
            password: $password,
            encryption: 'tls',
        );
    }

    public function getName(): string
    {
        return 'mysmtp';
    }
}
```

### Creating a factory

Create a factory that builds transports from a DSN.

```php
use WPPack\Component\Dsn\Dsn;
use WPPack\Component\Mailer\Exception\UnsupportedSchemeException;
use WPPack\Component\Mailer\Transport\TransportDefinition;
use WPPack\Component\Mailer\Transport\TransportFactoryInterface;
use WPPack\Component\Mailer\Transport\TransportField;
use WPPack\Component\Mailer\Transport\TransportInterface;

final class MyTransportFactory implements TransportFactoryInterface
{
    public static function definitions(): array
    {
        return [
            new TransportDefinition(
                scheme: 'myapi',
                label: 'My API',
                fields: [
                    new TransportField('key', 'API Key', required: true, dsnPart: 'user'),
                    new TransportField('secret', 'API Secret', type: 'password', required: true, dsnPart: 'password'),
                ],
            ),
        ];
    }

    public function create(Dsn $dsn): TransportInterface
    {
        return match ($dsn->getScheme()) {
            'myapi' => new MyApiTransport(new MyApiClient($dsn->getUser(), $dsn->getPassword())),
            'mysmtp' => new MySmtpTransport($dsn->getUser(), $dsn->getPassword(), $dsn->getOption('region', 'us-east-1')),
            default => throw new UnsupportedSchemeException($dsn),
        };
    }

    public function supports(Dsn $dsn): bool
    {
        return in_array($dsn->getScheme(), ['myapi', 'mysmtp'], true);
    }
}
```

`definitions()` returns the information (scheme, label, fields) from which a settings screen, for example, can build its input fields. `TransportDefinition::buildDsn()` builds a DSN string from the input values.

`Transport::fromDsn()` detects only the bridge packages of WPPack. Pass your own factory, as in `new Transport([new MyTransportFactory()])`, and call `fromString()`. With DI and `RegisterTransportFactoriesPass`, a factory tagged with `->tag('mailer.transport_factory')` in `services.php` is registered.

## Class list

| Class | Description |
|-------|------|
| `Mailer` | Entry point of the two sending paths |
| `Email` | Fluent email builder |
| `TemplatedEmail` | Email builder with templates (extends Email) |
| `Address` | Email address value object |
| `Attachment` | Attachment value object |
| `Envelope` | Sender/recipients metadata |
| `SentMessage` | Result of sending (message ID) |
| `PhpMailer` | Extended PHPMailer (holds the transport) |
| `TemplateRendererInterface` | Interface for template integration |
| `Header\Headers` | Manages email headers |
| `Transport\TransportInterface` | Transport interface |
| `Transport\AbstractTransport` | Base class for transports |
| `Transport\AbstractApiTransport` | Base class for API transports |
| `Transport\NativeTransport` | PHP `mail()` transport |
| `Transport\SmtpTransport` | SMTP transport |
| `Transport\NullTransport` | No-op transport for tests |
| `Transport\TransportDefinition` | Definition of a transport (scheme, label, fields) |
| `Transport\TransportField` | Input field of a transport |
| `Transport\TransportFactoryInterface` | Factory interface |
| `Transport\NativeTransportFactory` | Factory for the core transports |
| `Transport\Transport` | DSN router |
| `DependencyInjection\MailerServiceProvider` | DI service provider |
| `DependencyInjection\RegisterTransportFactoriesPass` | Compiler pass that injects tagged factories into `Transport` |
| `Exception\TransportException` | Sending failed |
| `Exception\InvalidArgumentException` | Invalid argument |
| `Exception\UnsupportedSchemeException` | Unsupported DSN scheme |
| `Test\TestMailer` | Mailer for tests |
| `Test\MailerAssertions` | Test assertion trait |

## Dependencies

### Required
- **WordPress 7.2 or later** (uses the bundled PHPMailer)
- **wppack/dsn** -- DSN parser (`WPPack\Component\Dsn\Dsn`)
- **wppack/mime** -- Guesses the MIME type of attachments

### Recommended
- **wppack/dependency-injection** -- DI container integration
- **wppack/amazon-mailer** -- Amazon SES transport
- **wppack/azure-mailer** -- Azure Communication Services transport
- **wppack/sendgrid-mailer** -- SendGrid transport
- **wppack/templating** -- Template rendering (requires an adapter)
