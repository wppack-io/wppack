# Mailer named hook attributes

English | [日本語](../../ja/components/hook/mailer.md)

Attributes for the hooks of sending mail (`wp_mail()`). The namespaces are `WPPack\Component\Hook\Attribute\Mailer\Action` and `WPPack\Component\Hook\Attribute\Mailer\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpMailSucceededAction]` | `wp_mail_succeeded` | Run when sending succeeds |
| `#[WpMailFailedAction]` | `wp_mail_failed` | Run when sending fails |
| `#[PhpMailerInitAction]` | `phpmailer_init` | Configure PHPMailer before sending |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpMailFromFilter]` | `wp_mail_from` | Change the From address |
| `#[WpMailFromNameFilter]` | `wp_mail_from_name` | Change the From name |
| `#[WpMailContentTypeFilter]` | `wp_mail_content_type` | Change the Content-Type |
| `#[WpMailCharsetFilter]` | `wp_mail_charset` | Change the character set |
| `#[WpMailFilter]` | `wp_mail` | Change the arguments of `wp_mail()` |
| `#[PreWpMailFilter]` | `pre_wp_mail` | Stop the process before sending |

## Example

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Mailer\Action\PhpMailerInitAction;
use WPPack\Component\Hook\Attribute\Mailer\Action\WpMailFailedAction;
use WPPack\Component\Hook\Attribute\Mailer\Action\WpMailSucceededAction;
use WPPack\Component\Hook\Attribute\Mailer\Filter\PreWpMailFilter;
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailCharsetFilter;
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailContentTypeFilter;
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailFilter;
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailFromFilter;
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailFromNameFilter;

final class MailSubscriber
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[WpMailFromFilter]
    public function setFrom(string $from): string
    {
        return 'noreply@example.com';
    }

    #[WpMailFromNameFilter]
    public function setFromName(string $name): string
    {
        return get_bloginfo('name');
    }

    #[WpMailContentTypeFilter]
    public function setContentType(string $contentType): string
    {
        return 'text/html';
    }

    #[WpMailCharsetFilter]
    public function setCharset(string $charset): string
    {
        return 'UTF-8';
    }

    #[WpMailFilter]
    public function addBcc(array $args): array
    {
        // headers is passed as a string or an array
        if (!is_array($args['headers'])) {
            $args['headers'] = array_filter(explode("\n", str_replace("\r\n", "\n", $args['headers'])));
        }

        $args['headers'][] = 'Bcc: admin@example.com';

        return $args;
    }

    // Block mail to a specific domain
    #[PreWpMailFilter]
    public function blockDomain(null|bool $return, array $atts): null|bool
    {
        foreach ((array) $atts['to'] as $to) {
            if (str_ends_with($to, '@blocked.example.com')) {
                return false;
            }
        }

        return $return;
    }

    #[PhpMailerInitAction]
    public function configureSmtp(\PHPMailer\PHPMailer\PHPMailer $phpmailer): void
    {
        $phpmailer->isSMTP();
        $phpmailer->Host = 'smtp.example.com';
        $phpmailer->SMTPAuth = true;
        $phpmailer->Port = 587;
        $phpmailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    }

    #[WpMailSucceededAction]
    public function onSucceeded(array $mailData): void
    {
        $this->logger->info('Mail sent', ['to' => $mailData['to'], 'subject' => $mailData['subject']]);
    }

    #[WpMailFailedAction]
    public function onFailed(\WP_Error $error): void
    {
        $this->logger->error('Mail send failed', ['error' => $error->get_error_message()]);
    }
}
```
