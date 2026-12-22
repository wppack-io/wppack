# Amazon Mailer

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=amazon_mailer)](https://codecov.io/github/wppack-io/wppack)

Amazon SES transport implementation for WPPack Mailer.

## Installation

```bash
composer require wppack/amazon-mailer
```

## DSN Configuration

```php
// wp-config.php
define('MAILER_DSN', 'ses://ACCESS_KEY:SECRET_KEY@default?region=ap-northeast-1');
```

URL-encode the keys. Without keys (`ses://default?region=...`), the standard AWS credentials are used.

Pass the DSN to the mailer: `new Mailer(MAILER_DSN)`.

| DSN | Transport | Method |
|-----|-----------|--------|
| `ses://` | SesApiTransport | Structured API delivery (recommended) |
| `ses+api://` | SesApiTransport | Same as `ses://` |
| `ses+https://` | SesHttpTransport | Raw MIME delivery (keeps custom headers) |
| `ses+smtp://` | SesSmtpTransport | SMTP connection |
| `ses+smtps://` | SesSmtpTransport | SMTP SSL (port 465) |

## Dependencies

- `wppack/mailer` ^1.0
- `async-aws/ses` ^1.14

## Documentation

For details, see [docs/components/mailer/amazon-mailer.md](../../../../../docs/components/mailer/amazon-mailer.md).

## Resources

- [Issues](https://github.com/wppack-io/wppack/issues)
- [Pull Requests](https://github.com/wppack-io/wppack/pulls)

Developed in the main repository [wppack-io/wppack](https://github.com/wppack-io/wppack).
