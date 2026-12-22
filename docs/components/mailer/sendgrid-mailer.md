# SendGridMailer component

English | [日本語](../../ja/components/mailer/sendgrid-mailer.md)

**Package:** `wppack/sendgrid-mailer`
**Namespace:** `WPPack\Component\Mailer\Bridge\SendGrid\`
**Category:** Substrate (Async & Delivery)

The SendGrid transport for the Mailer component. It sends email with the SendGrid v3 Mail Send API or over SMTP. No external SDK is needed; the API is called through `wppack/http-client`.

## Installation

```bash
composer require wppack/sendgrid-mailer
```

## DSN configuration

```php
// wp-config.php

// SendGrid v3 API (recommended)
define('MAILER_DSN', 'sendgrid://API_KEY@default');

// SendGrid v3 API (explicit)
define('MAILER_DSN', 'sendgrid+api://API_KEY@default');

// SendGrid SMTP
define('MAILER_DSN', 'sendgrid+smtp://apikey:API_KEY@default');

// SendGrid SMTP SSL (port 465)
define('MAILER_DSN', 'sendgrid+smtps://apikey:API_KEY@default');
```

`wppack/mailer` itself does not read `MAILER_DSN`. Pass it yourself, as in the [quick start](#quick-start).

### DSN list

| DSN | Transport | Method |
|-----|-------------|---------|
| `sendgrid://` | SendGridApiTransport | **v3 Mail Send API**: default (alias of `sendgrid+api://`) |
| `sendgrid+api://` | SendGridApiTransport | **v3 Mail Send API** |
| `sendgrid+smtp://` | SendGridSmtpTransport | **SMTP TLS connection** (port 587) |
| `sendgrid+smtps://` | SendGridSmtpTransport | **SMTP SSL connection** (port 465) |

### DSN format

```
# API (recommended)
sendgrid://API_KEY@default
sendgrid+api://API_KEY@default

# SMTP
sendgrid+smtp://apikey:API_KEY@default
sendgrid+smtps://apikey:API_KEY@default
```

- API: `user` = API key
- SMTP: `user` = `apikey` (fixed), `password` = API key (as specified by SendGrid). The transport connects as `apikey` even if the DSN has another user name

A DSN without an API key throws an `InvalidArgumentException`.

## Authentication

### API key

Get it from Settings > API Keys in the SendGrid dashboard:

```php
// Through the API
define('MAILER_DSN', 'sendgrid://SG.xxxxxxxxxxxxx@default');

// Through SMTP
define('MAILER_DSN', 'sendgrid+smtp://apikey:SG.xxxxxxxxxxxxx@default');
```

## Transport classes

### SendGridApiTransport

Extends `AbstractApiTransport`. Sends with the SendGrid v3 Mail Send API (`POST https://api.sendgrid.com/v3/mail/send`) through `HttpClient`. It supports attachments and several reply-to addresses (with the `reply_to_list` field). Custom headers and priority are not sent.

```php
final class SendGridApiTransport extends AbstractApiTransport
{
    public function __construct(
        private readonly string $apiKey,
        private readonly ?HttpClient $httpClient = null,
        private readonly JsonEncoder $jsonEncoder = new JsonEncoder(),
    ) {}

    public function getName(): string { return 'sendgrid+api'; }

    protected function doSendApi(PhpMailer $phpMailer): string
    {
        // Send with the SendGrid v3 API
    }
}
```

### SendGridSmtpTransport

Extends `SmtpTransport`. Connects to the SendGrid SMTP endpoint (`smtp.sendgrid.net`) with the SMTP support of PHPMailer.

```php
final class SendGridSmtpTransport extends SmtpTransport
{
    public function __construct(
        string $apiKey,
        string $encryption = 'tls',
        int $port = 587,
    ) {
        parent::__construct(
            host: 'smtp.sendgrid.net',
            port: $port,
            username: 'apikey',
            password: $apiKey,
            // ...
        );
    }
}
```

### SendGridTransportFactory

The factory that creates the right SendGrid transport from a DSN.

```php
// Detected by fromDsn() if wppack/sendgrid-mailer is installed
$transport = Transport::fromDsn('sendgrid://SG.xxxxx@default');
```

## Quick start

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Transport\Transport;

// Load PHPMailer first (see "Loading PHPMailer" in the README)

// Initialize the SendGrid transport (detected automatically once wppack/sendgrid-mailer is installed)
$transport = Transport::fromDsn(MAILER_DSN);
$mailer = new Mailer($transport);
$mailer->boot();

// wp_mail() is sent through SendGrid
wp_mail('user@example.com', 'Hello', 'World');
```

See also [Loading PHPMailer](README.md#loading-phpmailer).

## Class list

| Class | Description |
|-------|------|
| `Transport\SendGridApiTransport` | v3 API transport (`sendgrid://`, `sendgrid+api://`) |
| `Transport\SendGridSmtpTransport` | SMTP transport (`sendgrid+smtp://`, `sendgrid+smtps://`) |
| `Transport\SendGridTransportFactory` | DSN factory |

## Dependencies

### Required
- **wppack/mailer** -- Transport foundation (`TransportInterface`, `AbstractApiTransport`, `SmtpTransport`)
- **wppack/http-client** -- HTTP client
- **wppack/dsn** -- DSN parser
- **wppack/serializer** -- JSON encoding
