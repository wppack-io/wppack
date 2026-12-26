# メールの作成と送信

[English](../../../components/mailer/email.md) | 日本語

`Email` でメールを作成し、`Mailer::send()` で送信します。`$mailer` の作成方法は [Mailer](README.md#送信方法を設定する) を参照してください。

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

## 宛先を指定する

`to()`、`cc()`、`bcc()`、`replyTo()` は宛先を置き換えます。`addTo()`、`addCc()`、`addBcc()`、`addReplyTo()` は宛先を追加します。いずれも複数の宛先を指定できます。

名前を付ける場合は、`Address` または `"名前 <アドレス>"` 形式の文字列を渡します。

```php
use WPPack\Component\Mailer\Address;

$email->to(new Address('john@example.com', 'John Doe'));
$email->addTo('Jane Doe <jane@example.com>');
```

アドレスの形式が正しくない場合、またはアドレス、名前、ヘッダーに改行が含まれる場合は、`InvalidArgumentException` がスローされます。フォームの入力値を渡しても、ヘッダーは追加されません。

### 例: お問い合わせフォーム

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Email;

$email = (new Email())
    ->from('noreply@example.com')
    ->to(get_option('admin_email'))
    ->replyTo(new Address($userEmail, $userName))
    ->subject('お問い合わせ')
    ->html(sprintf('<h2>%s</h2><p>%s</p>', esc_html($userName), nl2br(esc_html($message))))
    ->text(sprintf("From: %s\n\n%s", $userName, $message));

$mailer->send($email);
```

## ファイルを添付する

```php
// 添付ファイル。名前と MIME タイプは省略できる
$email->attach('/path/to/report.pdf', 'report.pdf', 'application/pdf');

// 本文に表示する画像。2 番目の引数を cid: で参照する
$email->embed('/path/to/logo.png', 'logo')
    ->html('<img src="cid:logo" alt="Logo">');
```

ファイルが存在しない場合、または読み取れない場合は、`InvalidArgumentException` がスローされます。

## 優先度を指定する

| 定数 | 値 |
|------|---|
| `Email::PRIORITY_HIGHEST` | 1 |
| `Email::PRIORITY_HIGH` | 2 |
| `Email::PRIORITY_NORMAL` | 3（デフォルト） |
| `Email::PRIORITY_LOW` | 4 |
| `Email::PRIORITY_LOWEST` | 5 |

優先度とカスタムヘッダーは、送信方法によっては送信されません。

| 送信方法 | 優先度、カスタムヘッダー |
|---|---|
| SMTP、PHP `mail()`、`ses+https://`、`ses+smtp://`、`sendgrid+smtp://` | 送信される |
| `ses://`、`ses+api://`、`azure://`、`sendgrid://` | 送信されない |

## テンプレートを使用する

`TemplatedEmail` は、送信時にテンプレートから本文を作成します。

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

送信する前に、テンプレートを処理する `TemplateRendererInterface` の実装を設定します。[Templating コンポーネント](../templating/README.md)を使用する例です。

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

`html()` または `text()` を設定した場合は、その内容がテンプレートより優先されます。

## 送信の失敗を処理する

| 状況 | 例外 |
|---|---|
| From または宛先がない | `InvalidArgumentException` |
| 送信に失敗した | `TransportException` |

```php
use WPPack\Component\Mailer\Exception\TransportException;

try {
    $mailer->send($email);
} catch (TransportException $e) {
    $logger->error('Mail transport failed', ['exception' => $e]);
}
```

メッセージには送信先の応答がそのまま含まれるため、ユーザーには表示せず、ログに記録してください。

`wp_mail()` で送信した場合は、WordPress の `wp_mail_failed` アクションで失敗を検知します。`send()` で送信した場合も、このアクションが実行されます。

## メッセージ ID を取得する

`send()` で送信すると、`wp_mail_succeeded` アクションの `sent_message` に `SentMessage` が渡されます。`wp_mail()` で送信した場合は含まれません。

```php
add_action('wp_mail_succeeded', function (array $data): void {
    $sentMessage = $data['sent_message'] ?? null;
    if ($sentMessage === null) {
        return; // wp_mail() で送信された
    }

    $messageId = $sentMessage->getMessageId(); // SES のメッセージ ID 等
    $originalEmail = $sentMessage->getEmail();
    $envelope = $sentMessage->getEnvelope();   // Sender + Recipients
});
```
