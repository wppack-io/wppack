# Mailer Named Hook アトリビュート

[English](../../../components/hook/mailer.md) | 日本語

メール送信（`wp_mail()`）のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Mailer\Action` と `WPPack\Component\Hook\Attribute\Mailer\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpMailSucceededAction]` | `wp_mail_succeeded` | 送信の成功時に処理を実行する |
| `#[WpMailFailedAction]` | `wp_mail_failed` | 送信の失敗時に処理を実行する |
| `#[PhpMailerInitAction]` | `phpmailer_init` | 送信前に PHPMailer を設定する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpMailFromFilter]` | `wp_mail_from` | From のアドレスを変更する |
| `#[WpMailFromNameFilter]` | `wp_mail_from_name` | From の名前を変更する |
| `#[WpMailContentTypeFilter]` | `wp_mail_content_type` | Content-Type を変更する |
| `#[WpMailCharsetFilter]` | `wp_mail_charset` | 文字コードを変更する |
| `#[WpMailFilter]` | `wp_mail` | `wp_mail()` の引数を変更する |
| `#[PreWpMailFilter]` | `pre_wp_mail` | 送信前に処理を中断する |

## 例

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
        // headers は文字列または配列で渡される
        if (!is_array($args['headers'])) {
            $args['headers'] = array_filter(explode("\n", str_replace("\r\n", "\n", $args['headers'])));
        }

        $args['headers'][] = 'Bcc: admin@example.com';

        return $args;
    }

    // 特定のドメインへの送信を中止する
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
