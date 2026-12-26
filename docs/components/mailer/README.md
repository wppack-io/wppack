# Mailer

English | [日本語](../../ja/components/mailer/README.md)

Sends the mail of WordPress through SMTP, Amazon SES, Azure Communication Services or SendGrid. It changes how existing `wp_mail()` calls are delivered, and lets you build and send emails as objects.

```mermaid
flowchart LR
    wp["wp_mail()"] --> mailer["Mailer"]
    email["Email object"] --> mailer
    mailer --> transport["Transport<br/>(set by the DSN)"]
    transport --> smtp["SMTP"]
    transport --> ses["Amazon SES"]
    transport --> azure["Azure"]
    transport --> sendgrid["SendGrid"]
```

## Where to start

| Goal | Page |
|---|---|
| Change how `wp_mail()` is delivered | [Set the transport](#set-the-transport) on this page |
| Send emails with attachments, images or templates | [Building and sending emails](email.md) |
| Set up SMTP, look up the DSN format, register in a DI container | [Configuration](configuration.md) |
| Send with Amazon SES | [Amazon SES](amazon-ses.md) |
| Send with Azure Communication Services | [Azure](azure.md) |
| Send with SendGrid | [SendGrid](sendgrid.md) |
| Add your own transport, look up hooks and classes | [Reference](reference.md) |

To set up Amazon SES in the admin, you can use the [Amazon Mailer plugin](../../plugins/amazon-mailer-plugin.md).

## Installation

```bash
composer require wppack/mailer
```

For anything other than SMTP, add one of these packages as well.

| Transport | Package |
|---|---|
| Amazon SES | `wppack/amazon-mailer` |
| Azure Communication Services | `wppack/azure-mailer` |
| SendGrid | `wppack/sendgrid-mailer` |

## Set the transport

A string called a DSN sets the transport. Call `boot()` when your plugin or theme starts, and every `wp_mail()` after that is delivered that way.

```php
use WPPack\Component\Mailer\Mailer;

$mailer = new Mailer('smtp://user:password@smtp.example.com:587');
$mailer->boot();

wp_mail('user@example.com', 'Hello', 'World'); // sent through SMTP
```

Only the first `Mailer` whose `boot()` is called takes effect.

## Build and send an email

```php
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Welcome!')
    ->html('<h1>Hello</h1>')
    ->text('Hello');

$mailer->send($email);
```

`send()` works without `boot()`. If it fails, a `TransportException` is thrown.

## Testing

`TestMailer` records emails without sending them. It is not a subclass of `Mailer`; `sendEmail()` records the email.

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

In PHPUnit, `MailerAssertions` adds assertions.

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
