# Mailer named hook attributes

English | [日本語](../../ja/components/hook/mailer.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Mailer/Subscriber/`

### Mail sending settings hooks

#### #[WpMailFromFilter]

**WordPress Hook:** `wp_mail_from`

```php
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailFromFilter;

class MailFromCustomizer
{
    #[WpMailFromFilter]
    public function customizeFrom(string $from): string
    {
        return 'noreply@example.com';
    }
}
```

#### #[WpMailFromNameFilter]

**WordPress Hook:** `wp_mail_from_name`

```php
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailFromNameFilter;

class MailFromNameCustomizer
{
    #[WpMailFromNameFilter]
    public function customizeFromName(string $name): string
    {
        return get_bloginfo('name');
    }
}
```

#### #[WpMailContentTypeFilter]

**WordPress Hook:** `wp_mail_content_type`

```php
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailContentTypeFilter;

class MailContentTypeCustomizer
{
    #[WpMailContentTypeFilter]
    public function setHtmlContentType(string $contentType): string
    {
        return 'text/html';
    }
}
```

#### #[WpMailCharsetFilter]

**WordPress Hook:** `wp_mail_charset`

```php
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailCharsetFilter;

class MailCharsetCustomizer
{
    #[WpMailCharsetFilter]
    public function setCharset(string $charset): string
    {
        return 'UTF-8';
    }
}
```

### Mail content hooks

#### #[WpMailFilter]

**WordPress Hook:** `wp_mail`

```php
use WPPack\Component\Hook\Attribute\Mailer\Filter\WpMailFilter;

class MailModifier
{
    #[WpMailFilter]
    public function modifyMail(array $args): array
    {
        // headers is passed as a string or an array
        if (!is_array($args['headers'])) {
            $args['headers'] = array_filter(explode("\n", str_replace("\r\n", "\n", $args['headers'])));
        }

        // Add the administrator to BCC
        $args['headers'][] = 'Bcc: admin@example.com';

        return $args;
    }
}
```

#### #[PreWpMailFilter]

**WordPress Hook:** `pre_wp_mail`

```php
use WPPack\Component\Hook\Attribute\Mailer\Filter\PreWpMailFilter;

class MailGatekeeper
{
    #[PreWpMailFilter]
    public function gatekeepMail(null|bool $return, array $atts): null|bool
    {
        // Block mail to a specific domain
        foreach ((array) $atts['to'] as $to) {
            if (str_ends_with($to, '@blocked.example.com')) {
                return false;
            }
        }

        return $return;
    }
}
```

### Mail result hooks

#### #[WpMailSucceededAction]

**WordPress Hook:** `wp_mail_succeeded`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Mailer\Action\WpMailSucceededAction;

class MailSuccessHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[WpMailSucceededAction]
    public function onMailSucceeded(array $mailData): void
    {
        // Log the successful send
        $this->logger->info('Mail sent', ['to' => $mailData['to'], 'subject' => $mailData['subject']]);
    }
}
```

#### #[WpMailFailedAction]

**WordPress Hook:** `wp_mail_failed`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Mailer\Action\WpMailFailedAction;

class MailFailureHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[WpMailFailedAction]
    public function onMailFailed(\WP_Error $error): void
    {
        // Log the failed send
        $this->logger->error('Mail send failed', ['error' => $error->get_error_message()]);
    }
}
```

#### #[PhpMailerInitAction]

**WordPress Hook:** `phpmailer_init`

```php
use WPPack\Component\Hook\Attribute\Mailer\Action\PhpMailerInitAction;

class PhpMailerConfigurator
{
    #[PhpMailerInitAction]
    public function configureSMTP(\PHPMailer\PHPMailer\PHPMailer $phpmailer): void
    {
        $phpmailer->isSMTP();
        $phpmailer->Host = 'smtp.example.com';
        $phpmailer->SMTPAuth = true;
        $phpmailer->Port = 587;
        $phpmailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    }
}
```

## Quick reference

```php
// Sending settings
#[WpMailFromFilter(priority?: int = 10)]         // Sender email address
#[WpMailFromNameFilter(priority?: int = 10)]     // Sender name
#[WpMailContentTypeFilter(priority?: int = 10)]  // Content-Type
#[WpMailCharsetFilter(priority?: int = 10)]      // Character set

// Mail content
#[WpMailFilter(priority?: int = 10)]             // Change the mail arguments
#[PreWpMailFilter(priority?: int = 10)]          // Gatekeeper before sending

// Sending result
#[WpMailSucceededAction(priority?: int = 10)]    // Run when sending succeeds
#[WpMailFailedAction(priority?: int = 10)]       // Run when sending fails
#[PhpMailerInitAction(priority?: int = 10)]      // Configure PHPMailer on initialization
```
