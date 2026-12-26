# Sending with SendGrid

English | [日本語](../../ja/components/mailer/sendgrid.md)

## Set it up

### 1. Install

```bash
composer require wppack/sendgrid-mailer
```

### 2. Set the transport

Create an API key at Settings > API Keys in SendGrid and put it in the DSN.

```php
use WPPack\Component\Mailer\Mailer;

$mailer = new Mailer('sendgrid://' . getenv('SENDGRID_API_KEY') . '@default');
$mailer->boot();
```

Every `wp_mail()` after that is sent through SendGrid.

## Choosing how to send

| DSN | How it sends | Attachments and images | Custom headers and priority |
|---|---|---|---|
| `sendgrid://API_KEY@default` | API (`sendgrid+api://` is the same) | Yes | — |
| `sendgrid+smtp://apikey:API_KEY@default` | SMTP (port 587) | Yes | Yes |
| `sendgrid+smtps://apikey:API_KEY@default` | SMTP (port 465) | Yes | Yes |

The SMTP user name is `apikey`, as SendGrid requires.

## Classes

| Class | Description |
|-------|------|
| `Transport\SendGridApiTransport` | v3 API transport (`sendgrid://`, `sendgrid+api://`) |
| `Transport\SendGridSmtpTransport` | SMTP transport (`sendgrid+smtp://`, `sendgrid+smtps://`) |
| `Transport\SendGridTransportFactory` | DSN factory |
