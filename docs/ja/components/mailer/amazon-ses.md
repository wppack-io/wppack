# Amazon SES で送信する

[English](../../../components/mailer/amazon-ses.md) | 日本語

## 導入する

### 1. インストールする

```bash
composer require wppack/amazon-mailer
```

### 2. 権限を設定する

送信元のドメインまたはメールアドレスを SES で検証し、送信を許可します。`Resource` を検証済みの ID に限定する例です。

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
            "Resource": "arn:aws:ses:ap-northeast-1:123456789012:identity/example.com"
        }
    ]
}
```

### 3. 送信方法を設定する

```php
use WPPack\Component\Mailer\Mailer;

// IAM ロールなど、AWS の標準の順序で認証情報を取得する
$mailer = new Mailer('ses://default?region=ap-northeast-1');
$mailer->boot();
```

以降の `wp_mail()` は SES で送信されます。

アクセスキーを使用する場合は、DSN に含めます。

```text
ses://ACCESS_KEY_ID:SECRET_ACCESS_KEY@default?region=ap-northeast-1
```

アクセスキーとシークレットキーは、両方を指定する必要があります。シークレットキーは `rawurlencode()` で変換してください。

## 送信方式を選択する

通常は `ses://` を使用します。カスタムヘッダーまたは優先度を送信する場合は、`ses+https://` を使用します。

| DSN | 送信方式 | 添付ファイル、画像 | カスタムヘッダー、優先度 |
|---|---|---|---|
| `ses://`、`ses+api://` | SES の API に項目ごとに渡す | ○ | — |
| `ses+https://` | MIME 形式のメール全体を API に渡す | ○ | ○ |
| `ses+smtp://` | SMTP（ポート 587） | ○ | ○ |
| `ses+smtps://` | SMTP（ポート 465） | ○ | ○ |

SMTP では、SES で作成した SMTP 用のユーザー名とパスワードが必要です。

```text
ses+smtp://SMTP_USER:SMTP_PASSWORD@default?region=ap-northeast-1
```

## DSN のオプション

| オプション | デフォルト | 説明 |
|-----------|-----------|------|
| `region` | `us-east-1` | AWS リージョン |
| `session_token` | -- | STS 一時認証トークン（SMTP 以外） |
| `configuration_set` | -- | SES Configuration Set 名（SMTP 以外） |

SMTP 以外では、ホストに `default` 以外を指定すると、`https://{host}[:port]` に接続します。SMTP では `region` からホストが決まり、ポートだけを変更できます。

## バウンスと苦情の通知

[Amazon Mailer プラグイン](../../plugins/amazon-mailer-plugin.md#バウンス苦情通知の処理)で処理します。`configuration_set` に、通知を設定した Configuration Set の名前を指定します。

## クラス

| クラス | 説明 |
|-------|------|
| `Transport\SesApiTransport` | 構造化 API トランスポート（`ses://`, `ses+api://`） |
| `Transport\SesHttpTransport` | Raw MIME トランスポート（`ses+https://`） |
| `Transport\SesSmtpTransport` | SMTP トランスポート（`ses+smtp://`, `ses+smtps://`） |
| `Transport\SesTransportFactory` | DSN ファクトリ |
