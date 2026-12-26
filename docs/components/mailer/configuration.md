# Mailer configuration

English | [日本語](../../ja/components/mailer/configuration.md)

## DSN

One string sets the transport, the server and the credentials.

```text
smtp://user:password@smtp.example.com:587?encryption=tls
```

If the user name or the password contains characters such as `+`, `/`, `@` or `?`, use the value converted with `rawurlencode()`.

| DSN | Transport |
|---|---|
| `smtp://user:password@host` | SMTP on port 587 with STARTTLS |
| `smtps://user:password@host` | SMTP on port 465 with SSL/TLS |
| `native://default` | PHP `mail()` (the default of WordPress) |
| `null://default` | Sends nothing (for tests) |
| `ses://…` | [Amazon SES](amazon-ses.md) |
| `azure://…` | [Azure Communication Services](azure.md) |
| `sendgrid://…` | [SendGrid](sendgrid.md) |

With `smtp://`, `encryption` is `tls` (the default) or `ssl`.

A DSN that cannot be parsed throws an `InvalidDsnException`; one that no installed package supports throws an `UnsupportedSchemeException`.

## Setting it from an environment variable

Pass the value of an environment variable, so that the credentials are not in the code.

```php
// wp-config.php
define('MAILER_DSN', getenv('MAILER_DSN'));
```

```php
// Plugin or theme
use WPPack\Component\Mailer\Mailer;

$mailer = new Mailer(MAILER_DSN);
$mailer->boot();
```

`wppack/mailer` does not read `MAILER_DSN` by itself.

Printing a `Dsn` object, for example with `var_dump()`, shows the password. With `zend.exception_ignore_args=Off` in PHP, stack traces can contain the DSN.

## Registering in a DI container

`MailerServiceProvider` registers `Mailer`. For transports other than SMTP, register their factory as well.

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
