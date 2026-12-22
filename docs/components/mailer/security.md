# Mailer security guide

English | [日本語](../../ja/components/mailer/security.md)

This page describes the security design of the Mailer component and the recommended settings.

## Preventing header injection

### The Address class

Rejects email addresses and names that contain `\r`, `\n`, or `\0`.

```php
use WPPack\Component\Mailer\Address;

// Safe: an InvalidArgumentException is thrown
new Address("user@example.com\r\nBcc: evil@example.com");
new Address('user@example.com', "Name\nEvil-Header: value");
```

### The Headers class

Prevents CRLF injection in header names and values.

```php
use WPPack\Component\Mailer\Header\Headers;

$headers = new Headers();
// Safe: an InvalidArgumentException is thrown
$headers->add("X-Bad\r\n", 'value');
$headers->add('X-Custom', "value\r\nEvil: header");
```

### Email address validation

Addresses are validated with `filter_var($address, FILTER_VALIDATE_EMAIL)`.

```php
// Safe: an InvalidArgumentException is thrown
new Address('not-an-email');
```

## Managing credentials

### DSN best practices

When a DSN cannot be parsed, the exception message does not contain the DSN string. However, printing a `Dsn` object with `var_dump()` or `print_r()` shows the password. The DSN string passed to `new Mailer()` or `Transport::fromDsn()` can also appear in stack traces, depending on the PHP configuration (`zend.exception_ignore_args=Off`). Do not write either of them to a log. Manage credentials in environment variables instead of embedding them in code.

### Using environment variables (recommended)

```php
// wp-config.php
define('MAILER_DSN', getenv('MAILER_DSN'));
```

`wppack/mailer` itself does not read `MAILER_DSN`. Pass it, as in `new Mailer(MAILER_DSN)`.

### Using an IAM role (safest)

Use an IAM role instead of putting credentials in the DSN.

```php
define('MAILER_DSN', 'ses://default?region=ap-northeast-1');
```

async-aws gets the credentials automatically from the instance profile or the ECS task role.

### TransportException messages

When sending fails, the original exception is wrapped in a `TransportException`. The message contains the response of the destination server or API as is. Credentials are not removed from it, so restrict access to the logs and do not show the message to users.

## SMTP security

### Default settings

| Transport | Protocol | Port | Encryption |
|--------------|----------|-------|--------|
| `smtp://` | STARTTLS | 587 | TLS |
| `smtps://` | SSL/TLS | 465 | SSL |
| `ses+smtp://` | STARTTLS | 587 | TLS |
| `ses+smtps://` | SSL/TLS | 465 | SSL |
| `sendgrid+smtp://` | STARTTLS | 587 | TLS |
| `sendgrid+smtps://` | SSL/TLS | 465 | SSL |

### Enforcing TLS

SmtpTransport uses TLS (port 587) by default. To turn off encryption with `smtp://`, you must explicitly set the `encryption` option to an empty value.

```php
// TLS (default, recommended)
define('MAILER_DSN', 'smtp://user:pass@smtp.example.com:587?encryption=tls');

// SSL
define('MAILER_DSN', 'smtp://user:pass@smtp.example.com:465?encryption=ssl');
```

## Input validation

### Attachments

Checks that the path exists and is readable (`is_readable()`).

```php
use WPPack\Component\Mailer\Attachment;

// Safe: an InvalidArgumentException is thrown
new Attachment('/nonexistent/file.pdf');
new Attachment('/etc/shadow'); // If there is no read permission
```

### DSN parsing

An invalid DSN is rejected with an `InvalidDsnException` (a subclass of `\InvalidArgumentException`).

```php
use WPPack\Component\Dsn\Dsn;

// Safe: an InvalidDsnException is thrown
Dsn::fromString('not-a-valid-dsn');
```

### Configuration set names

The SES configuration set name is not validated; the value in the DSN is passed to the SES API as is. Do not put untrusted input in a DSN.

## Security specific to AWS SES

### Least-privilege IAM policy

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
            "Resource": "arn:aws:ses:REGION:ACCOUNT_ID:identity/DOMAIN"
        }
    ]
}
```

### Configuration Set

Use an SES configuration set to manage event notifications (deliveries, bounces, complaints). `configuration_set` is ignored in SMTP DSNs (`ses+smtp://` / `ses+smtps://`).

```php
define('MAILER_DSN', 'ses://default?region=ap-northeast-1&configuration_set=my-config');
```

## Error handling and logging

### The wp_mail_failed action

An action that fires when sending fails. The message of the `WP_Error` contains the response of the destination, and its data contains the recipients, the subject, and the body. Choose which items to log, and restrict access to the logs.

```php
add_action('wp_mail_failed', function (\WP_Error $error) use ($logger) {
    $logger->error('Mail failed', ['error' => $error->get_error_message()]);
});
```

### TransportException

Chains the original exception. Its message contains the response of the destination, so do not show it to users; write it only to a log.

```php
use WPPack\Component\Mailer\Exception\TransportException;

try {
    $mailer->send($email);
} catch (TransportException $e) {
    $logger->error('Mail transport failed', ['exception' => $e]);
}
```

## PHPMailer security settings

`Mailer` initializes `PhpMailer` in exception mode (`true`). If you pass your own `PhpMailer`, always use exception mode too. `Mailer` does not check the return value of `send()`, so without exception mode it cannot detect failures that happen before sending.

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\PhpMailer;

$phpMailer = new PhpMailer(true); // Exception mode
$mailer = new Mailer(MAILER_DSN, $phpMailer);
```

## Recommended settings checklist

- [ ] Use an IAM role and keep credentials out of the DSN
- [ ] Use TLS/SSL for SMTP and avoid plain text
- [ ] Set `MAILER_DSN` through an environment variable
- [ ] Set up event notifications with an SES configuration set
- [ ] Restrict the sender domain in the IAM policy
- [ ] Log errors with the `wp_mail_failed` action
- [ ] Do not use `null://default` in production
- [ ] Rotate IAM access keys regularly (if you use them)
