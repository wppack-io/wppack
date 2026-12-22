# AmazonMailer component

English | [日本語](../../ja/components/mailer/amazon-mailer.md)

**Package:** `wppack/amazon-mailer`
**Namespace:** `WPPack\Component\Mailer\Bridge\Amazon\`
**Category:** Substrate (Async & Delivery)

The Amazon SES transport for the Mailer component. It sends email through SES, with the same DSN pattern as `symfony/amazon-mailer` of Symfony.

## Installation

```bash
composer require wppack/amazon-mailer
```

## DSN configuration

```php
// wp-config.php

// SES structured API (default, recommended)
define('MAILER_DSN', 'ses://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');

// SES structured API (explicit)
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');

// SES raw MIME (sends the MIME message built by PHPMailer)
define('MAILER_DSN', 'ses+https://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');

// SES SMTP (does not use the async-aws SDK)
define('MAILER_DSN', 'ses+smtp://SMTP_USER:SMTP_PASS@default?region=ap-northeast-1');

// With a configuration set
define('MAILER_DSN', 'ses://KEY:SECRET@default?region=ap-northeast-1&configuration_set=my-config');
```

`wppack/mailer` itself does not read `MAILER_DSN`. Pass it yourself, as in the [quick start](#quick-start), or use [AmazonMailerPlugin](../../plugins/amazon-mailer-plugin.md).

If the secret key or another value contains `+` or `/`, URL-encode it. A `+` that is not encoded is treated as a space.

### DSN list

| DSN | Transport | Method |
|-----|-------------|---------|
| `ses://` | SesApiTransport | **Structured API**: default (alias of `ses+api://`) |
| `ses+api://` | SesApiTransport | **Structured API**: passes From/To/Subject/Body/Attachments to SES as separate fields |
| `ses+https://` | SesHttpTransport | **Raw MIME**: passes the whole MIME message built by PHPMailer to SES as is |
| `ses+smtp://` | SesSmtpTransport | **SMTP connection**: connects to the SES SMTP endpoint |
| `ses+smtps://` | SesSmtpTransport | SSL version of `ses+smtp://` (port 465) |

### Structured API vs. raw MIME

| | Structured API (`ses://`, `ses+api://`) | Raw MIME (`ses+https://`) |
|---|---|---|
| MIME construction | On the SES side | PHPMailer (client side) |
| Attachments | Supported (Simple Message Attachments) | Supported |
| Inline images | Supported (by ContentId) | Supported |
| Custom headers (including priority) | Not sent | All supported |
| Purpose | General email (recommended) | When you need custom headers and the like |

### DSN options

| Option | Default | Description |
|-----------|-----------|------|
| `region` | `us-east-1` | AWS region |
| `session_token` | -- | STS session token (not for SMTP) |
| `configuration_set` | -- | SES configuration set name (not for SMTP) |

Except for SMTP, a host other than `default` makes `https://{host}[:port]` the endpoint. For SMTP, `region` determines the host, and only the port can be changed in the DSN.

## Authentication

### IAM role (recommended)

If the DSN has no `user:password`, async-aws detects the credentials automatically in this order:

1. Environment variables (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`)
2. AWS credentials file (`~/.aws/credentials`)
3. ECS task role
4. EC2 Instance Profile

A DSN with an access key but no secret key throws an `InvalidArgumentException`. An SMTP DSN always needs an SMTP user name and password.

```php
// With an IAM role (no credentials in the DSN)
define('MAILER_DSN', 'ses://default?region=ap-northeast-1');
```

### Access key

```php
define('MAILER_DSN', 'ses://ACCESS_KEY_ID:SECRET_ACCESS_KEY@default?region=ap-northeast-1');
```

### STS temporary credentials

```php
define('MAILER_DSN', 'ses://KEY:SECRET@default?region=ap-northeast-1&session_token=TOKEN');
```

## Transport classes

### SesApiTransport

Extends `AbstractApiTransport`. Builds a structured request from the properties of PHPMailer and sends it with the SES `Content.Simple` API. Attachments use the `Attachments` field of the simple message.

```php
final class SesApiTransport extends AbstractApiTransport
{
    public function __construct(
        private readonly SesClient $sesClient,
        private readonly ?string $configurationSet = null,
    ) {}

    public function getName(): string { return 'ses+api'; }

    protected function doSendApi(PhpMailer $phpMailer): string
    {
        // Send with the SES Content.Simple API + Attachments
    }
}
```

### SesHttpTransport

Extends `AbstractTransport`. Sends the whole MIME message built by PHPMailer with the SES `Content.Raw` API.

```php
final class SesHttpTransport extends AbstractTransport
{
    public function __construct(
        private readonly SesClient $sesClient,
        private readonly ?string $configurationSet = null,
    ) {}

    public function getName(): string { return 'ses+https'; }

    protected function doSend(PhpMailer $phpMailer): void
    {
        $mime = $phpMailer->getSentMIMEMessage();
        // Send with the SES Content.Raw API
    }
}
```

### SesSmtpTransport

Extends `SmtpTransport`. Connects to the SES SMTP endpoint (`email-smtp.{region}.amazonaws.com`) with the SMTP support of PHPMailer. It does not use the async-aws SDK.

```php
final class SesSmtpTransport extends SmtpTransport
{
    public function __construct(
        string $username,
        string $password,
        string $region = 'us-east-1',
        string $encryption = 'tls',
        int $port = 587,
    ) {
        parent::__construct(
            host: sprintf('email-smtp.%s.amazonaws.com', $region),
            // ...
        );
    }
}
```

### SesTransportFactory

The factory that creates the right SES transport from a DSN.

```php
// Detected by fromDsn() if wppack/amazon-mailer is installed
$transport = Transport::fromDsn('ses+api://KEY:SECRET@default?region=ap-northeast-1');
```

## AWS IAM policies

Minimum permissions for sending email with SES:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "ses:SendEmail",
                "ses:SendRawEmail"
            ],
            "Resource": "*"
        }
    ]
}
```

To restrict sending to a specific identity:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "ses:SendEmail",
                "ses:SendRawEmail"
            ],
            "Resource": "arn:aws:ses:ap-northeast-1:123456789012:identity/example.com"
        }
    ]
}
```

## Quick start

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Email;
use WPPack\Component\Mailer\Transport\Transport;

// Load PHPMailer first (see "Loading PHPMailer" in the README)

// Initialize the SES transport (detected automatically once wppack/amazon-mailer is installed)
$transport = Transport::fromDsn(MAILER_DSN);
$mailer = new Mailer($transport);
$mailer->boot();

// wp_mail() is sent through SES
wp_mail('user@example.com', 'Hello', 'World');

// Or send in the Symfony style
$email = (new Email())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Welcome')
    ->html('<h1>Welcome!</h1>');

$mailer->send($email);
```

See also [Loading PHPMailer](README.md#loading-phpmailer).

Parsing bounce and complaint notifications (SES → SNS) is not part of this package; it is in [AmazonMailerPlugin](../../plugins/amazon-mailer-plugin.md).

## Class list

| Class | Description |
|-------|------|
| `Transport\SesApiTransport` | Structured API transport (`ses://`, `ses+api://`) |
| `Transport\SesHttpTransport` | Raw MIME transport (`ses+https://`) |
| `Transport\SesSmtpTransport` | SMTP transport (`ses+smtp://`, `ses+smtps://`) |
| `Transport\SesTransportFactory` | DSN factory |

## Dependencies

### Required
- **wppack/mailer** -- Transport foundation (`TransportInterface`, `AbstractTransport`, `AbstractApiTransport`, `SmtpTransport`)
- **wppack/dsn** -- DSN parser
- **async-aws/ses ^1.14** -- SES API client (not used by `ses+smtp` / `ses+smtps`)
