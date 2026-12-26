# Mailer の設定

[English](../../../components/mailer/configuration.md) | 日本語

## DSN

送信方法、接続先、認証情報を 1 つの文字列で指定します。

```text
smtp://user:password@smtp.example.com:587?encryption=tls
```

ユーザー名やパスワードに `+`、`/`、`@`、`?` などの記号が含まれる場合は、`rawurlencode()` で変換した値を使用します。

| DSN | 送信方法 |
|---|---|
| `smtp://user:password@host` | SMTP。ポートは 587、暗号化は STARTTLS |
| `smtps://user:password@host` | SMTP。ポートは 465、暗号化は SSL/TLS |
| `native://default` | PHP の `mail()`（WordPress の標準） |
| `null://default` | 送信しない（テスト用） |
| `ses://…` | [Amazon SES](amazon-ses.md) |
| `azure://…` | [Azure Communication Services](azure.md) |
| `sendgrid://…` | [SendGrid](sendgrid.md) |

`smtp://` では、`encryption` に `tls`（既定値）または `ssl` を指定できます。

解析できない DSN は `InvalidDsnException`、対応するパッケージがない DSN は `UnsupportedSchemeException` をスローします。

## 環境変数から設定する

認証情報をコードに含めないため、環境変数から取得した値を渡します。

```php
// wp-config.php
define('MAILER_DSN', getenv('MAILER_DSN'));
```

```php
// プラグインまたはテーマ
use WPPack\Component\Mailer\Mailer;

$mailer = new Mailer(MAILER_DSN);
$mailer->boot();
```

`wppack/mailer` は `MAILER_DSN` を自動では読み取りません。

`Dsn` オブジェクトを `var_dump()` などで出力すると、パスワードが表示されます。また、PHP の設定が `zend.exception_ignore_args=Off` の場合は、スタックトレースに DSN が含まれることがあります。

## DI コンテナに登録する

`MailerServiceProvider` が `Mailer` を登録します。SMTP 以外の送信方法は、ファクトリも登録します。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory;
use WPPack\Component\Mailer\DependencyInjection\MailerServiceProvider;
use WPPack\Component\Mailer\DependencyInjection\RegisterTransportFactoriesPass;
use WPPack\Component\Mailer\Mailer;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new MailerServiceProvider(MAILER_DSN)); // デフォルト: 'native://default'

// ブリッジパッケージのファクトリは自分で登録する
$builder->register(SesTransportFactory::class)->addTag('mailer.transport_factory');

$builder->addCompilerPass(new RegisterTransportFactoriesPass());
$container = $builder->compile();

$container->get(Mailer::class)->boot();
```
