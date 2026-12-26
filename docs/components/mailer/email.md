# Building and sending emails

English | [日本語](../../ja/components/mailer/email.md)

Build an email with `Email` and send it with `Mailer::send()`. For how to create `$mailer`, see [Mailer](README.md#set-the-transport).

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from(new Address('admin@example.com', 'Admin'))
    ->to('user1@example.com', 'user2@example.com')
    ->cc('cc@example.com')
    ->bcc('bcc@example.com')
    ->replyTo('reply@example.com')
    ->subject('Monthly Report')
    ->text('Plain text body')
    ->html('<h1>HTML body</h1>')
    ->attach('/path/to/report.pdf', 'report.pdf', 'application/pdf')
    ->embed('/path/to/logo.png', 'logo')
    ->priority(Email::PRIORITY_HIGH)
    ->addHeader('X-Campaign', 'spring-sale')
    ->returnPath('bounce@example.com');
```

## Setting recipients

`to()`, `cc()`, `bcc()` and `replyTo()` replace the addresses. `addTo()`, `addCc()`, `addBcc()` and `addReplyTo()` add to them. All of them take several addresses.

To give a name, pass an `Address` or a string in the form `"Name <address>"`.

```php
use WPPack\Component\Mailer\Address;

$email->to(new Address('john@example.com', 'John Doe'));
$email->addTo('Jane Doe <jane@example.com>');
```

An invalid address, or a line break in an address, a name or a header, throws an `InvalidArgumentException`. Values from a form cannot add headers.

### Example: contact form

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from('noreply@example.com')
    ->to(get_option('admin_email'))
    ->replyTo(new Address($userEmail, $userName))
    ->subject('Contact form')
    ->html(sprintf('<h2>%s</h2><p>%s</p>', esc_html($userName), nl2br(esc_html($message))))
    ->text(sprintf("From: %s\n\n%s", $userName, $message));

$mailer->send($email);
```

## Attaching files

```php
// An attachment. The name and the MIME type can be left out
$email->attach('/path/to/report.pdf', 'report.pdf', 'application/pdf');

// An image shown in the body. Refer to the second argument with cid:
$email->embed('/path/to/logo.png', 'logo')
    ->html('<img src="cid:logo" alt="Logo">');
```

If the file does not exist or cannot be read, an `InvalidArgumentException` is thrown.

## Setting the priority

| Constant | Value |
|------|---|
| `Email::PRIORITY_HIGHEST` | 1 |
| `Email::PRIORITY_HIGH` | 2 |
| `Email::PRIORITY_NORMAL` | 3 (default) |
| `Email::PRIORITY_LOW` | 4 |
| `Email::PRIORITY_LOWEST` | 5 |

Some transports do not send the priority and custom headers.

| Transport | Priority and custom headers |
|---|---|
| SMTP, PHP `mail()`, `ses+https://`, `ses+smtp://`, `sendgrid+smtp://` | Sent |
| `ses://`, `ses+api://`, `azure://`, `sendgrid://` | Not sent |

## Using templates

`TemplatedEmail` makes the body from templates when it is sent.

```php
use WPPack\Component\Mailer\TemplatedEmail;

$email = (new TemplatedEmail())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Welcome!')
    ->htmlTemplate('emails/welcome.html.php')
    ->textTemplate('emails/welcome.txt.php')
    ->context(['name' => $user->name, 'url' => $activationUrl]);

$mailer->send($email);
```

Before sending, set the implementation of `TemplateRendererInterface` that renders the templates. This one uses the [Templating component](../templating/README.md).

```php
use WPPack\Component\Mailer\TemplateRendererInterface;
use WPPack\Component\Templating\TemplateRendererInterface as TemplatingRendererInterface;

final class TemplatingMailRenderer implements TemplateRendererInterface
{
    public function __construct(
        private readonly TemplatingRendererInterface $renderer,
    ) {}

    public function render(string $template, array $context = []): string
    {
        return $this->renderer->render($template, $context);
    }
}
```

```php
$mailer->setTemplateRenderer(new TemplatingMailRenderer($renderer));
```

Content set with `html()` or `text()` takes precedence over the template.

## Handling failures

| Situation | Exception |
|---|---|
| No From or no recipient | `InvalidArgumentException` |
| Sending failed | `TransportException` |

```php
use WPPack\Component\Mailer\Exception\TransportException;

try {
    $mailer->send($email);
} catch (TransportException $e) {
    $logger->error('Mail transport failed', ['exception' => $e]);
}
```

The message contains the response of the mail service as it is, so log it instead of showing it to users.

For `wp_mail()`, use the `wp_mail_failed` action of WordPress. It also runs for `send()`.

## Getting the message ID

After `send()`, the `wp_mail_succeeded` action has a `SentMessage` in `sent_message`. For `wp_mail()` it is not there.

```php
add_action('wp_mail_succeeded', function (array $data): void {
    $sentMessage = $data['sent_message'] ?? null;
    if ($sentMessage === null) {
        return; // Sent with wp_mail()
    }

    $messageId = $sentMessage->getMessageId(); // Such as the SES message ID
    $originalEmail = $sentMessage->getEmail();
    $envelope = $sentMessage->getEnvelope();   // Sender + Recipients
});
```
