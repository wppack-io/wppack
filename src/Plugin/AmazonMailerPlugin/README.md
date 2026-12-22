# wppack/amazon-mailer-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=amazon_mailer_plugin)](https://codecov.io/github/wppack-io/wppack)

WordPress plugin for SES-based email delivery. Replaces WordPress email sending with Amazon SES, and records bounces and complaints.

## Installation

```bash
composer require wppack/amazon-mailer-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- AWS account with SES

## Architecture

AmazonMailerPlugin implements `PluginInterface` and bootstraps via `Kernel::registerPlugin()`:

1. **Bootstrap** (`wppack-amazon-mailer.php`) registers the plugin with the Kernel
2. **ServiceProvider** registers Mailer, Transport, and Handler services in the DI container
3. **`Mailer::boot()`** registers the `wp_mail` filter, replacing the global `$phpmailer` with an SES-backed transport
4. **Handlers** process the bounce/complaint messages dispatched to the message bus
5. **Settings page** provides a WordPress admin UI (`Settings > Mail`) built with WordPress Components for transport configuration and test email sending

## Configuration

Set `MAILER_DSN` in `wp-config.php` or as an environment variable, or save the settings at **Settings > Mail**:

```php
// wp-config.php
define('MAILER_DSN', 'ses+api://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

For IAM role authentication (recommended on AWS infrastructure):

```php
define('MAILER_DSN', 'ses+api://default?region=ap-northeast-1');
```

### Supported DSN Schemes

| Scheme | Transport | Description |
|--------|-----------|-------------|
| `ses`, `ses+api` | SesApiTransport | SES v2 API `SendEmail`, structured content |
| `ses+https` | SesHttpTransport | SES v2 API `SendEmail`, raw MIME message |
| `ses+smtp`, `ses+smtps` | SesSmtpTransport | SES SMTP |

## Usage

### Automatic wp_mail() Integration

Once activated, all `wp_mail()` calls are automatically routed through SES:

```php
// No code changes needed - existing wp_mail() calls use SES
wp_mail('user@example.com', 'Subject', 'Message body');
```

### Direct Mailer API

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Welcome!')
    ->html('<h1>Welcome to our site</h1>');

// $mailer is the Mailer service of the container
$mailer->send($email);
```

### Bounce/Complaint Handling

The plugin does not read from SQS itself. A consumer you provide (Lambda, etc.) parses the SES notifications with `SesNotificationNormalizer` and dispatches the messages; see [Handling bounce/complaint notifications](../../../docs/plugins/amazon-mailer-plugin.md#handling-bouncecomplaint-notifications):

- **Permanent bounces** and **complaints** are added to the suppression list (option `wppack_ses_suppression_list`)
- **Transient bounces** are not added

The suppression list is a record only: the plugin does not check it before sending.

## Settings Page

The plugin provides a settings page at **Settings > Mail** in the WordPress admin. Built with WordPress Components (`@wordpress/components`), it allows:

- Selecting mail transport provider (SES, SMTP, PHP `mail()`, direct DSN input, and with their packages Azure and SendGrid)
- Configuring transport-specific fields (region, credentials, etc.)
- Sending test emails
- Viewing the suppression list

Settings sourced from `MAILER_DSN` constant or environment variable are displayed as readonly. Sensitive fields (passwords, secret keys) are masked in API responses.

## Documentation

See [full documentation](../../../docs/plugins/amazon-mailer-plugin.md) for details.

## License

MIT
