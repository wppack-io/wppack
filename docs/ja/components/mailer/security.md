# Mailer セキュリティガイド

[English](../../../components/mailer/security.md) | 日本語

Mailer コンポーネントのセキュリティ設計と推奨設定について説明します。

## ヘッダーインジェクション防止

### Address クラス

メールアドレスと名前に `\r`, `\n`, `\0` を含む値を拒否します。

```php
use WPPack\Component\Mailer\Address;

// 安全: InvalidArgumentException がスローされる
new Address("user@example.com\r\nBcc: evil@example.com");
new Address('user@example.com', "Name\nEvil-Header: value");
```

### Headers クラス

ヘッダー名・値の CRLF インジェクションを防止します。

```php
use WPPack\Component\Mailer\Header\Headers;

$headers = new Headers();
// 安全: InvalidArgumentException がスローされる
$headers->add("X-Bad\r\n", 'value');
$headers->add('X-Custom', "value\r\nEvil: header");
```

### メールアドレスバリデーション

`filter_var($address, FILTER_VALIDATE_EMAIL)` で検証します。

```php
// 安全: InvalidArgumentException がスローされる
new Address('not-an-email');
```

## クレデンシャル管理

### DSN のベストプラクティス

DSN を解析できないときの例外メッセージに、DSN 文字列は含まれません。一方、`Dsn` オブジェクトを `var_dump()` や `print_r()` で出力するとパスワードが表示されます。`new Mailer()` や `Transport::fromDsn()` に渡した DSN 文字列は、PHP の設定（`zend.exception_ignore_args=Off`）によってはスタックトレースにも出ます。どちらもログに出力しないでください。クレデンシャルは環境変数で管理し、コードに埋め込まないことを推奨します。

### 環境変数の使用（推奨）

```php
// wp-config.php
define('MAILER_DSN', getenv('MAILER_DSN'));
```

`wppack/mailer` 自体は `MAILER_DSN` を読み取りません。`new Mailer(MAILER_DSN)` のように渡します。

### IAM ロールの使用（最も安全）

DSN にクレデンシャルを含めず、IAM ロールを使用します。

```php
define('MAILER_DSN', 'ses://default?region=ap-northeast-1');
```

async-aws が自動的に Instance Profile や ECS タスクロールから認証情報を取得します。

### TransportException のメッセージ

送信に失敗すると、元の例外を `TransportException` でラップします。メッセージには送信先のサーバーや API の応答がそのまま入ります。クレデンシャルを取り除く処理はないので、ログの閲覧権限を絞り、ユーザーにはそのまま表示しないでください。

## SMTP セキュリティ

### デフォルト設定

| トランスポート | プロトコル | ポート | 暗号化 |
|--------------|----------|-------|--------|
| `smtp://` | STARTTLS | 587 | TLS |
| `smtps://` | SSL/TLS | 465 | SSL |
| `ses+smtp://` | STARTTLS | 587 | TLS |
| `ses+smtps://` | SSL/TLS | 465 | SSL |
| `sendgrid+smtp://` | STARTTLS | 587 | TLS |
| `sendgrid+smtps://` | SSL/TLS | 465 | SSL |

### TLS の強制

SmtpTransport はデフォルトで TLS（ポート 587）を使用します。`smtp://` で暗号化を外すには、`encryption` オプションを空にする明示的な設定が必要です。

```php
// TLS（デフォルト、推奨）
define('MAILER_DSN', 'smtp://user:pass@smtp.example.com:587?encryption=tls');

// SSL
define('MAILER_DSN', 'smtp://user:pass@smtp.example.com:465?encryption=ssl');
```

## 入力バリデーション

### 添付ファイル

パスの存在確認と `is_readable()` チェックを行います。

```php
use WPPack\Component\Mailer\Attachment;

// 安全: InvalidArgumentException がスローされる
new Attachment('/nonexistent/file.pdf');
new Attachment('/etc/shadow'); // 読み取り権限がない場合
```

### DSN パース

不正な DSN は `InvalidDsnException`（`\InvalidArgumentException` の派生クラス）で拒否します。

```php
use WPPack\Component\Dsn\Dsn;

// 安全: InvalidDsnException がスローされる
Dsn::fromString('not-a-valid-dsn');
```

### Configuration Set 名

SES の Configuration Set 名は検証されず、DSN の値がそのまま SES API に渡されます。信頼できない入力を DSN に含めないでください。

## AWS SES 固有のセキュリティ

### 最小権限の IAM ポリシー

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
            "Resource": "arn:aws:ses:REGION:ACCOUNT_ID:identity/DOMAIN"
        }
    ]
}
```

### Configuration Set

SES Configuration Set を使用してイベント通知（配信、バウンス、苦情）を管理できます。`configuration_set` は SMTP の DSN（`ses+smtp://` / `ses+smtps://`）では無視されます。

```php
define('MAILER_DSN', 'ses://default?region=ap-northeast-1&configuration_set=my-config');
```

## エラーハンドリングとログ

### wp_mail_failed アクション

送信失敗時に発火するアクション。`WP_Error` のメッセージには送信先の応答が、データには宛先・件名・本文が入ります。ログに出力する項目を選び、閲覧権限を絞ってください。

```php
add_action('wp_mail_failed', function (\WP_Error $error) use ($logger) {
    $logger->error('Mail failed', ['error' => $error->get_error_message()]);
});
```

### TransportException

内部例外をチェーンします。メッセージには送信先の応答が含まれるため、ユーザーにはそのまま表示せず、ログにだけ残してください。

```php
use WPPack\Component\Mailer\Exception\TransportException;

try {
    $mailer->send($email);
} catch (TransportException $e) {
    $logger->error('Mail transport failed', ['exception' => $e]);
}
```

## PHPMailer セキュリティ設定

`Mailer` は `PhpMailer` を例外モード（`true`）で初期化します。独自の `PhpMailer` を渡すときも、必ず例外モードにしてください。`Mailer` は `send()` の戻り値を確認しないため、例外モードでないと送信前の失敗を検知できません。

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\PhpMailer;

$phpMailer = new PhpMailer(true); // 例外モード
$mailer = new Mailer(MAILER_DSN, $phpMailer);
```

## 推奨設定チェックリスト

- [ ] IAM ロールを使用してクレデンシャルを DSN に含めない
- [ ] SMTP は TLS/SSL を使用し、平文を避ける
- [ ] `MAILER_DSN` は環境変数経由で設定する
- [ ] SES Configuration Set でイベント通知を設定する
- [ ] IAM ポリシーで送信元ドメインを制限する
- [ ] `wp_mail_failed` アクションでエラーをログに記録する
- [ ] 本番環境では `null://default` を使用しない
- [ ] 定期的に IAM アクセスキーをローテーションする（使用する場合）
