# Mailer リファレンス

[English](../../../components/mailer/reference.md) | 日本語

送信の流れ、フック、独自の送信方法の追加、クラスの一覧です。使い方は [Mailer](README.md) を参照してください。

## 送信の流れ

`Mailer` は、WordPress に同梱された PHPMailer を拡張した `PhpMailer` を使用します。`PhpMailer` は、作成したメールをトランスポートに渡します。

### wp_mail()

`boot()` が登録した `wp_mail` フィルターで、WordPress の `$phpmailer` を置き換えます。

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["wp_mail()"]
    n2["Mailer::onWpMail()<br/>wp_mail フィルターでグローバル $phpmailer を差し替え"]
    n1 --> n2
    n3["WordPress が PHPMailer を設定<br/>（From, To, Body, Attachments...）"]
    n2 --> n3
    n4["WordPress が wp_mail_from, wp_mail_content_type<br/>等のフィルターを適用"]
    n3 --> n4
    n5["phpmailer_init アクション<br/>（WordPress が発火、他プラグインが設定変更可能）"]
    n4 --> n5
    n6["PhpMailer::send() → preSend() → postSend()"]
    n5 --> n6
    n7["postSend() がトランスポートの send() を呼び出し"]
    n6 --> n7
    n8["wp_mail_succeeded / wp_mail_failed"]
    n7 --> n8
```

### Mailer::send()

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["$mailer->send($email)"]
    n2["PhpMailer のメッセージ状態をクリア<br/>（clearAllRecipients 等）"]
    n1 --> n2
    n3["Email の内容で PHPMailer を設定<br/>（populatePhpMailer）"]
    n2 --> n3
    n4["wp_mail_from / wp_mail_from_name フィルターを適用"]
    n3 --> n4
    n5["phpmailer_init アクションを発火<br/>（プラグイン互換）"]
    n4 --> n5
    n6["PhpMailer::send() → preSend() → postSend()"]
    n5 --> n6
    n7["postSend() がトランスポートの send() を呼び出し"]
    n6 --> n7
    n8["wp_mail_succeeded / wp_mail_failed"]
    n7 --> n8
```

## フック

| フック | `wp_mail()` | `send()` | 内容 |
|---|---|---|---|
| `wp_mail` | ○ | — | メールの内容を変更する |
| `wp_mail_content_type` | ○ | — | Content-Type を変更する |
| `wp_mail_charset` | ○ | — | 文字コードを変更する |
| `wp_mail_from` | ○ | ○ | From のアドレスを変更する |
| `wp_mail_from_name` | ○ | ○ | From の名前を変更する |
| `phpmailer_init` | ○ | ○ | 送信前の PHPMailer を変更する |
| `wp_mail_succeeded` | ○ | ○ | 送信に成功した |
| `wp_mail_failed` | ○ | ○ | 送信に失敗した |

## Mailer のコンストラクター

| パラメータ | 型 | 説明 |
|---|---|---|
| `transport` | `string\|TransportInterface` | DSN、またはトランスポート |
| `phpMailer` | `?PhpMailer` | 拡張した `PhpMailer`。`new MyPhpMailer(true)` のように、例外を有効にして作成する |
| `mimeTypes` | `?MimeTypesInterface` | 添付ファイルの MIME タイプの判定（`wppack/mime`） |

## Envelope

`send()` の第 2 引数で、`SentMessage` とフックに渡す送信者と宛先を指定できます。実際の送信先は変わりません。エラーメールの返送先を指定するには、`Email::returnPath()` を使用します。

```php
use WPPack\Component\Mailer\Address;
use WPPack\Component\Mailer\Envelope;

// Email から自動生成（From, To, Cc, Bcc を集約）
$envelope = Envelope::create($email);
echo $envelope->getSender()->address;       // From アドレス
echo count($envelope->getRecipients());     // To + Cc + Bcc の合計

// 明示的に指定（フックと SentMessage に渡される）
$mailer->send($email, new Envelope(
    new Address('bounce@example.com'),
    [new Address('user@example.com')],
));
```

## 独自の送信方法を追加する

送信方法に応じて、次のクラスを継承します。

| クラス | 用途 |
|---|---|
| `AbstractApiTransport` | 宛先や本文を API に渡す |
| `AbstractTransport` | MIME 形式のメール全体を渡す |
| `SmtpTransport` | SMTP で接続する |

### API

`doSendApi()` は、メッセージ ID を返します。

```php
use WPPack\Component\Mailer\Transport\AbstractApiTransport;
use WPPack\Component\Mailer\PhpMailer;

final class MyApiTransport extends AbstractApiTransport
{
    public function __construct(
        private readonly MyApiClient $client,
    ) {}

    public function getName(): string
    {
        return 'myapi';
    }

    protected function doSendApi(PhpMailer $phpMailer): string
    {
        $result = $this->client->send([
            'from' => $phpMailer->From,
            'to' => array_column($phpMailer->getToAddresses(), 0),
            'subject' => $phpMailer->Subject,
            'body' => $phpMailer->Body,
        ]);

        return $result->getMessageId();
    }
}
```

### MIME

```php
use WPPack\Component\Mailer\Transport\AbstractTransport;
use WPPack\Component\Mailer\PhpMailer;

final class MyRawTransport extends AbstractTransport
{
    public function getName(): string
    {
        return 'myraw';
    }

    protected function doSend(PhpMailer $phpMailer): void
    {
        $mime = $phpMailer->getSentMIMEMessage();
        // $mime を外部サービスに送信
        $messageId = $this->sendRaw($mime);
        $phpMailer->setLastMessageId('<' . $messageId . '>');
    }
}
```

### SMTP

```php
use WPPack\Component\Mailer\Transport\SmtpTransport;

final class MySmtpTransport extends SmtpTransport
{
    public function __construct(string $username, string $password, string $region)
    {
        parent::__construct(
            host: sprintf('smtp.%s.example.com', $region),
            port: 587,
            username: $username,
            password: $password,
            encryption: 'tls',
        );
    }

    public function getName(): string
    {
        return 'mysmtp';
    }
}
```

### DSN に対応する

トランスポートは `new Mailer(new MyApiTransport($client))` のように直接渡せます。DSN で指定する場合は、ファクトリを作成します。

```php
use WPPack\Component\Dsn\Dsn;
use WPPack\Component\Mailer\Exception\UnsupportedSchemeException;
use WPPack\Component\Mailer\Transport\TransportDefinition;
use WPPack\Component\Mailer\Transport\TransportFactoryInterface;
use WPPack\Component\Mailer\Transport\TransportField;
use WPPack\Component\Mailer\Transport\TransportInterface;

final class MyTransportFactory implements TransportFactoryInterface
{
    public static function definitions(): array
    {
        return [
            new TransportDefinition(
                scheme: 'myapi',
                label: 'My API',
                fields: [
                    new TransportField('key', 'API Key', required: true, dsnPart: 'user'),
                    new TransportField('secret', 'API Secret', type: 'password', required: true, dsnPart: 'password'),
                ],
            ),
        ];
    }

    public function create(Dsn $dsn): TransportInterface
    {
        return match ($dsn->getScheme()) {
            'myapi' => new MyApiTransport(new MyApiClient($dsn->getUser(), $dsn->getPassword())),
            'mysmtp' => new MySmtpTransport($dsn->getUser(), $dsn->getPassword(), $dsn->getOption('region', 'us-east-1')),
            default => throw new UnsupportedSchemeException($dsn),
        };
    }

    public function supports(Dsn $dsn): bool
    {
        return in_array($dsn->getScheme(), ['myapi', 'mysmtp'], true);
    }
}
```

`definitions()` は、設定画面の入力欄を作成するための情報です。

```php
use WPPack\Component\Mailer\Mailer;
use WPPack\Component\Mailer\Transport\Transport;

$transport = (new Transport([new MyTransportFactory()]))->fromString('myapi://key:secret@default');
$mailer = new Mailer($transport);
```

DI コンテナでは、ファクトリに `mailer.transport_factory` タグを付けます（[設定](configuration.md#di-コンテナに登録する)）。

## クラス

| クラス | 説明 |
|-------|------|
| `Mailer` | 2つの送信パスのエントリポイント |
| `Email` | Fluent メールビルダー |
| `TemplatedEmail` | テンプレート対応メールビルダー（Email 拡張） |
| `Address` | メールアドレス値オブジェクト |
| `Attachment` | 添付ファイル値オブジェクト |
| `Envelope` | Sender/Recipients メタデータ |
| `SentMessage` | 送信結果（メッセージ ID） |
| `PhpMailer` | 拡張 PHPMailer（トランスポート保持） |
| `TemplateRendererInterface` | テンプレート連携インターフェース |
| `Header\Headers` | メールヘッダー管理 |
| `Transport\TransportInterface` | トランスポートインターフェース |
| `Transport\AbstractTransport` | トランスポート基底クラス |
| `Transport\AbstractApiTransport` | API トランスポート基底クラス |
| `Transport\NativeTransport` | PHP `mail()` トランスポート |
| `Transport\SmtpTransport` | SMTP トランスポート |
| `Transport\NullTransport` | テスト用 no-op トランスポート |
| `Transport\TransportDefinition` | トランスポートの定義（スキーム・表示名・入力項目） |
| `Transport\TransportField` | トランスポートの入力項目 |
| `Transport\TransportFactoryInterface` | ファクトリインターフェース |
| `Transport\NativeTransportFactory` | コアトランスポートファクトリ |
| `Transport\Transport` | DSN ルーター |
| `DependencyInjection\MailerServiceProvider` | DI サービスプロバイダー |
| `DependencyInjection\RegisterTransportFactoriesPass` | タグ付きファクトリを `Transport` に注入するコンパイラーパス |
| `Exception\TransportException` | 送信失敗 |
| `Exception\InvalidArgumentException` | 不正な引数 |
| `Exception\UnsupportedSchemeException` | 対応していない DSN スキーム |
| `Test\TestMailer` | テスト用メーラー |
| `Test\MailerAssertions` | テストアサーショントレイト |
