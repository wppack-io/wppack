# WPPack Mailer

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=mailer)](https://codecov.io/github/wppack-io/wppack)

Email abstraction with TransportInterface for WordPress.

## Installation

```bash
composer require wppack/mailer
```

## Usage

WordPress loads its PHPMailer classes only when `wp_mail()` is called. [Load them first](../../../docs/components/mailer/README.md#loading-phpmailer), then create the `Mailer`:

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Email;

// DSN string — transport is resolved automatically
$mailer = new Mailer('smtp://user:pass@smtp.example.com:587?encryption=tls');
$mailer->boot(); // Register WordPress hooks

$email = (new Email())
    ->from('admin@example.com')
    ->to('user@example.com')
    ->subject('Welcome!')
    ->html('<h1>Thanks for joining!</h1>');

$mailer->send($email);
```

## TransportInterface

All transports implement `TransportInterface`, which provides the transport name and
sends email through the `PhpMailer` instance:

```php
interface TransportInterface
{
    public function getName(): string;
    public function send(PhpMailer $phpMailer): void;
}
```

Built-in transports:

- `NativeTransport` — PHP `mail()` function (`native://default`)
- `SmtpTransport` — SMTP delivery (`smtp://user:pass@host:port` or `smtps://user:pass@host`)
- `NullTransport` — No-op for testing (`null://default`)

For other providers, install `wppack/amazon-mailer` (Amazon SES), `wppack/azure-mailer` or `wppack/sendgrid-mailer`.

## wp_mail() Integration

Call `boot()` to redirect all `wp_mail()` calls through the configured transport:

```php
$mailer = new Mailer(MAILER_DSN); // Define the constant yourself; the package does not read it
$mailer->boot();
```

## Documentation

See [docs/components/mailer/](../../../docs/components/mailer/) for full documentation.

## License

MIT
