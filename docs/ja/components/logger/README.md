# Logger

[English](../../../components/logger/README.md) | 日本語

PSR-3 に準拠したロガーです。ログをチャンネルとレベルで分類し、コンテキスト付きで `error_log()` や Monolog に出力します。PHP のエラーと `error_log()` の出力を収集することもできます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ログを出力する | このページの[ログを出力する](#ログを出力する) |
| ログをチャンネルに分ける | このページの[チャンネルに分ける](#チャンネルに分ける) |
| 出力するレベルを環境ごとに変更する | このページの[出力するレベルを設定する](#出力するレベルを設定する) |
| ログの出力をテストする | このページの[テストする](#テストする) |
| DI コンテナでロガーを注入する | [DI コンテナでの使用](dependency-injection.md) |
| ファイルや Slack などに Monolog で出力する | [Monolog](monolog-logger.md) |
| PHP の警告や非推奨エラーを記録する | [PHP エラーの記録](php-errors.md) |
| `error_log()` の出力を収集する | [error_log() の収集](error-log.md) |
| クラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/logger
```

## ログを出力する

`Logger` にハンドラーを追加し、レベルに対応するメソッドを呼び出します。レベルは RFC 5424 の重大度に対応します。

```php
use WPPack\Component\Logger\Logger;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$logger = new Logger('app');
$logger->pushHandler(new ErrorLogHandler());

$logger->emergency('System is unusable');
$logger->alert('Action must be taken immediately');
$logger->critical('Critical conditions');
$logger->error('Runtime errors');
$logger->warning('Exceptional occurrences that are not errors');
$logger->notice('Normal but significant events');
$logger->info('Interesting events');
$logger->debug('Detailed debug information');
```

`ErrorLogHandler` は `error_log()` で出力します。WordPress で `WP_DEBUG` と `WP_DEBUG_LOG` を有効にしている場合、出力先は `wp-content/debug.log` です。ほかの設定での出力先は [`error_log()` の出力先](php-errors.md#error_log-の出力先)を参照してください。

上記以外のレベルを `log()` に渡すと、`WPPack\Component\Logger\Exception\InvalidArgumentException` がスローされます。

### 値を付ける

第2引数に、ログに付ける値（コンテキスト）を渡します。メッセージの `{キー}` はコンテキストの値に置き換えられます。

```php
$logger->info('User logged in', [
    'user_id' => $user->ID,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);

$logger->info('User {username} logged in from {ip}', [
    'username' => $user->user_login,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
```

置き換えられるのは、文字列と `Stringable` の値だけです。整数などは文字列に変換して渡してください。置き換えに使用した値も、コンテキストに残ります。

### クラスから使用する

クラスでは、PSR-3 の `LoggerInterface` をコンストラクタで受け取ります。

```php
use Psr\Log\LoggerInterface;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly LoggerInterface $logger,
    ) {}

    public function processPayment(array $data): bool
    {
        $this->logger->info('Processing payment', [
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'customer_id' => $data['customer_id'],
        ]);

        try {
            $result = $this->gateway->charge($data);

            $this->logger->info('Payment successful', [
                'transaction_id' => $result->id,
                'amount' => $data['amount'],
            ]);

            return true;
        } catch (\Exception $e) {
            $this->logger->error('Payment failed', [
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
                'amount' => $data['amount'],
            ]);

            return false;
        }
    }
}
```

## チャンネルに分ける

`LoggerFactory` は、チャンネル名を指定してロガーを生成します。同じチャンネル名には同じインスタンスを返します。`ErrorLogHandler` は、出力の先頭にチャンネル名とレベルを付けます。

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;

$factory = new LoggerFactory([new ErrorLogHandler()]);

$factory->create('security')->warning('Failed login attempt', [
    'username' => $username,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
// 出力例: [security.WARNING] Failed login attempt {"username":"admin","ip":"192.168.1.1"}

$factory->create('api')->info('API request', [
    'endpoint' => $endpoint,
    'duration' => $duration,
]);
```

ハンドラーは `pushHandler()` で後から追加できます。生成済みのロガーと、以降に生成するロガーの両方に追加されます。

```php
$factory->pushHandler(new CustomHandler());
```

## 出力するレベルを設定する

ハンドラーの `level` に最小のレベルを指定します。下回るレベルのログは出力されません。

```php
use WPPack\Component\Logger\Logger;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$logger = new Logger('app');

// warning 以上のみ error_log() に出力
$logger->pushHandler(new ErrorLogHandler(level: 'warning'));

$logger->debug('This will not be logged');   // 出力されない
$logger->info('This will not be logged');    // 出力されない
$logger->warning('This will be logged');     // 出力される
$logger->error('This will be logged');       // 出力される
```

`Logger` は `WP_DEBUG` を参照しません。環境に応じて変更する場合は、ハンドラーの生成時にレベルを選択します。

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;

$level = match (wp_get_environment_type()) {
    'local', 'development' => 'debug',
    'staging' => 'info',
    default => 'warning', // production
};

$factory = new LoggerFactory([new ErrorLogHandler(level: $level)]);
```

`WP_DEBUG` に応じて変更する場合は、次のようにします。

```php
$level = defined('WP_DEBUG') && WP_DEBUG ? 'debug' : 'warning';
```

## 共通の値を付ける

`withContext()` を呼び出すと、以降のすべてのログに同じコンテキストが付きます。PSR-3 の `LoggerInterface` にはない、`Logger` のメソッドです。

```php
use WPPack\Component\Logger\Context\LoggerContext;
use WPPack\Component\Logger\Logger;

final class OrderService
{
    public function __construct(
        private readonly Logger $logger,
    ) {}

    public function processOrder(Order $order): void
    {
        $context = new LoggerContext([
            'order_id' => $order->id,
            'customer_id' => $order->customerId,
            'order_total' => $order->total,
        ]);

        $this->logger->withContext($context);

        // 以降のすべてのログにオーダーコンテキストが含まれる
        $this->logger->info('Starting order processing');
        $this->validateOrder($order);
        $this->chargePayment($order);
        $this->logger->info('Order processing completed');
    }
}
```

`withContext()` は新しいロガーを返さず、呼び出したロガーにコンテキストを追加します。`LoggerFactory` は同じチャンネル名に同じインスタンスを返すため、追加したコンテキストは、そのチャンネルを使用するほかのコードのログにも含まれます。

## テストする

`TestHandler` は、ログを出力せずに記録します。

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Logger\Logger;
use WPPack\Component\Logger\Test\TestHandler;

class PaymentServiceTest extends TestCase
{
    private TestHandler $testHandler;
    private PaymentService $service;

    protected function setUp(): void
    {
        $logger = new Logger('test');
        $this->testHandler = new TestHandler();
        $logger->pushHandler($this->testHandler);

        $gateway = $this->createStub(PaymentGateway::class);
        $gateway->method('charge')->willReturnCallback(
            fn (array $data): object => $data['amount'] > 0
                ? (object) ['id' => 'tx_1']
                : throw new \RuntimeException('Invalid amount'),
        );

        $this->service = new PaymentService($gateway, $logger);
    }

    public function testLogsPaymentSuccess(): void
    {
        $this->service->processPayment([
            'amount' => 100,
            'currency' => 'USD',
            'customer_id' => 1,
        ]);

        $this->assertTrue($this->testHandler->hasInfo('Payment successful'));
        $this->assertTrue($this->testHandler->hasInfoThatContains(
            'Payment successful',
            ['amount' => 100],
        ));
    }

    public function testLogsPaymentError(): void
    {
        $this->service->processPayment([
            'amount' => -1,
            'currency' => 'USD',
            'customer_id' => 1,
        ]);

        $this->assertTrue($this->testHandler->hasError('Payment failed'));
    }
}
```

| メソッド | 説明 |
|---|---|
| `has{Level}()` | メッセージが完全に一致するログがあるかを返す（例: `hasInfo()`） |
| `has{Level}ThatContains()` | メッセージが部分一致し、コンテキストも一致するログがあるかを返す |
| `getRecords()` | すべてのログを返す |
| `reset()` | 記録したログを削除する |
