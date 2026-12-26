# SendGrid で送信する

[English](../../../components/mailer/sendgrid.md) | 日本語

## 導入する

### 1. インストールする

```bash
composer require wppack/sendgrid-mailer
```

### 2. 送信方法を設定する

SendGrid の管理画面の Settings > API Keys で API キーを作成し、DSN に指定します。

```php
use WPPack\Component\Mailer\Mailer;

$mailer = new Mailer('sendgrid://' . getenv('SENDGRID_API_KEY') . '@default');
$mailer->boot();
```

以降の `wp_mail()` は SendGrid で送信されます。

## 送信方式を選択する

| DSN | 送信方式 | 添付ファイル、画像 | カスタムヘッダー、優先度 |
|---|---|---|---|
| `sendgrid://API_KEY@default` | API（`sendgrid+api://` も同じ） | ○ | — |
| `sendgrid+smtp://apikey:API_KEY@default` | SMTP（ポート 587） | ○ | ○ |
| `sendgrid+smtps://apikey:API_KEY@default` | SMTP（ポート 465） | ○ | ○ |

SMTP のユーザー名は、SendGrid の仕様により `apikey` です。

## クラス

| クラス | 説明 |
|-------|------|
| `Transport\SendGridApiTransport` | v3 API トランスポート（`sendgrid://`, `sendgrid+api://`） |
| `Transport\SendGridSmtpTransport` | SMTP トランスポート（`sendgrid+smtp://`, `sendgrid+smtps://`） |
| `Transport\SendGridTransportFactory` | DSN ファクトリ |
