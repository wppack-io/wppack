# Mailer

[English](../../../components/mailer/README.md) | 日本語

WordPress のメールを、SMTP、Amazon SES、Azure Communication Services、SendGrid で送信するコンポーネントです。既存の `wp_mail()` の送信方法を変更できるほか、メールをオブジェクトとして作成し、送信できます。

```mermaid
flowchart LR
    wp["wp_mail()"] --> mailer["Mailer"]
    email["Email オブジェクト"] --> mailer
    mailer --> transport["トランスポート<br/>（DSN で指定）"]
    transport --> smtp["SMTP"]
    transport --> ses["Amazon SES"]
    transport --> azure["Azure"]
    transport --> sendgrid["SendGrid"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| `wp_mail()` の送信方法を変更する | このページの[送信方法を設定する](#送信方法を設定する) |
| 添付ファイル、画像、テンプレートを使用したメールを送信する | [メールの作成と送信](email.md) |
| SMTP を設定する、DSN の書き方を調べる、DI コンテナに登録する | [設定](configuration.md) |
| Amazon SES で送信する | [Amazon SES](amazon-ses.md) |
| Azure Communication Services で送信する | [Azure](azure.md) |
| SendGrid で送信する | [SendGrid](sendgrid.md) |
| 独自の送信方法を追加する、フックやクラスを調べる | [リファレンス](reference.md) |

Amazon SES を管理画面で設定する場合は、[Amazon Mailer プラグイン](../../plugins/amazon-mailer-plugin.md)を使用できます。

## インストール

```bash
composer require wppack/mailer
```

SMTP 以外で送信する場合は、次のパッケージも追加します。

| 送信方法 | パッケージ |
|---|---|
| Amazon SES | `wppack/amazon-mailer` |
| Azure Communication Services | `wppack/azure-mailer` |
| SendGrid | `wppack/sendgrid-mailer` |

## 送信方法を設定する

送信方法は DSN という文字列で指定します。プラグインまたはテーマの初期化時に `boot()` を呼び出すと、以降の `wp_mail()` が指定した方法で送信されます。

```php
use WPPack\Component\Mailer\Mailer;

$mailer = new Mailer('smtp://user:password@smtp.example.com:587');
$mailer->boot();

wp_mail('user@example.com', 'Hello', 'World'); // SMTP で送信される
```

有効になるのは、最初に `boot()` を呼び出した `Mailer` だけです。

## メールを作成して送信する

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

`send()` は `boot()` を呼び出さなくても使用できます。失敗すると `TransportException` がスローされます。

## テストする

`TestMailer` は、メールを送信せずに記録します。`Mailer` の派生クラスではなく、`sendEmail()` で記録します。

```php
use WPPack\Component\Mailer\Email;
use WPPack\Component\Mailer\Test\TestMailer;

$testMailer = new TestMailer();
$email = (new Email())
    ->from('noreply@example.com')
    ->to('user@example.com')
    ->subject('Test');

$testMailer->sendEmail($email);

// 送信されたメッセージを検証
$messages = $testMailer->getSentMessages();
$testMailer->reset();
```

PHPUnit では、`MailerAssertions` のアサーションを使用できます。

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
        $this->assertEmailBodyContains('Hello');  // テキスト本文
        $this->assertEmailHtmlContains('<h1>');   // HTML 本文

        $last = $this->getLastSentEmail(); // SentMessage を取得
    }

    public function test_no_email_sent(): void
    {
        $this->assertNoEmailSent(); // 送信なしを検証
    }
}
```
