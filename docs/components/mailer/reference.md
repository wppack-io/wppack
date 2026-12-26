# Mailer reference

English | [日本語](../../ja/components/mailer/reference.md)

The flow of sending, hooks, adding your own transport, and the classes. For how to use it, see [Mailer](README.md).

## How an email is sent

`Mailer` uses `PhpMailer`, which extends the PHPMailer of WordPress and hands the finished email to the transport.

### wp_mail()

The `wp_mail` filter that `boot()` adds replaces the `$phpmailer` of WordPress.

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["wp_mail()"]
    n2["Mailer::onWpMail()<br/>Replaces the global $phpmailer in the wp_mail filter"]
    n1 --> n2
    n3["WordPress configures PHPMailer<br/>(From, To, Body, Attachments...)"]
    n2 --> n3
    n4["WordPress applies filters such as<br/>wp_mail_from and wp_mail_content_type"]
    n3 --> n4
    n5["phpmailer_init action<br/>(fired by WordPress, other plugins can change the settings)"]
    n4 --> n5
    n6["PhpMailer::send() → preSend() → postSend()"]
    n5 --> n6
    n7["postSend() calls send() of the transport"]
    n6 --> n7
    n8["wp_mail_succeeded / wp_mail_failed"]
    n7 --> n8
```

### Mailer::send()

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["$mailer->send($email)"]
    n2["Clear the message state of PhpMailer<br/>(clearAllRecipients and so on)"]
    n1 --> n2
    n3["Configure PHPMailer from the content of the Email<br/>(populatePhpMailer)"]
    n2 --> n3
    n4["Apply the wp_mail_from / wp_mail_from_name filters"]
    n3 --> n4
    n5["Fire the phpmailer_init action<br/>(plugin compatibility)"]
    n4 --> n5
    n6["PhpMailer::send() → preSend() → postSend()"]
    n5 --> n6
    n7["postSend() calls send() of the transport"]
    n6 --> n7
    n8["wp_mail_succeeded / wp_mail_failed"]
    n7 --> n8
```

## Hooks

| Hook | `wp_mail()` | `send()` | Purpose |
|---|---|---|---|
| `wp_mail` | Yes | — | Changes the email |
| `wp_mail_content_type` | Yes | — | Changes the content type |
| `wp_mail_charset` | Yes | — | Changes the character set |
| `wp_mail_from` | Yes | Yes | Changes the address of From |
| `wp_mail_from_name` | Yes | Yes | Changes the name of From |
| `phpmailer_init` | Yes | Yes | Changes PHPMailer before sending |
| `wp_mail_succeeded` | Yes | Yes | The email was sent |
| `wp_mail_failed` | Yes | Yes | Sending failed |

## Constructor of Mailer

| Parameter | Type | Description |
|---|---|---|
| `transport` | `string\|TransportInterface` | DSN or transport |
| `phpMailer` | `?PhpMailer` | Your own subclass of `PhpMailer`. Create it with exceptions on, as in `new MyPhpMailer(true)` |
| `mimeTypes` | `?MimeTypesInterface` | Detects the MIME type of attachments (`wppack/mime`) |

## Envelope

The second argument of `send()` sets the sender and recipients given to `SentMessage` and the hooks. It does not change where the email goes. To set the address for bounces, use `Email::returnPath()`.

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

## Adding your own transport

Extend one of these classes.

| Class | Use |
|---|---|
| `AbstractApiTransport` | Pass the recipients and the body to an API |
| `AbstractTransport` | Pass the whole email in MIME format |
| `SmtpTransport` | Connect with SMTP |

### API

`doSendApi()` returns the message ID.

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

### MIME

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

### SMTP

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

### Supporting a DSN

A transport can be passed directly, as in `new Mailer(new MyApiTransport($client))`. To use a DSN, write a factory.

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

`definitions()` describes the fields for a settings page.

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Transport\Transport;

$transport = (new Transport([new MyTransportFactory()]))->fromString('myapi://key:secret@default');
$mailer = new Mailer($transport);
```

In a DI container, tag the factory with `mailer.transport_factory` ([Configuration](configuration.md#registering-in-a-di-container)).

## Classes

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
