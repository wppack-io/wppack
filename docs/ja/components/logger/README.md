# Logger Component

[English](../../../components/logger/README.md) | 日本語

**Package:** `wppack/logger`
**Namespace:** `WPPack\Component\Logger\`
**Category:** Substrate (Observability)

WordPress の `error_log()` / デバッグログを PSR-3 準拠のインターフェースでラップするコンポーネントです。`WP_DEBUG_LOG` 設定と連携し、構造化されたコンテキスト付きのロギング、チャンネルベースのログ分離、WordPress 統合を提供します。

## インストール

```bash
composer require wppack/logger
```

## 基本コンセプト

### Before（従来の WordPress）

```php
error_log('User login failed for: ' . $username);
error_log('API request failed: ' . print_r($response, true));

if (WP_DEBUG_LOG) {
    error_log('[' . date('Y-m-d H:i:s') . '] Payment processed: $' . $amount);
}
```

### After（WPPack）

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

## PSR-3 ログレベル

RFC 5424 の重大度レベルに準拠しています：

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

// コンテキスト付きログ
$logger->info('User logged in', [
    'user_id' => $user->ID,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);

// プレースホルダー付きログ
$logger->info('User {username} logged in from {ip}', [
    'username' => $user->user_login,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
```

プレースホルダーに置き換わるのは文字列と `Stringable` の値だけです。整数などは文字列に変換して渡してください。置き換えに使った値もコンテキストに残ります。

上記以外のレベルを `log()` に渡すと `WPPack\Component\Logger\Exception\InvalidArgumentException` が発生します。

## チャンネルベースロギング

ログを異なるチャンネルに整理できます。各チャンネルは WordPress のデバッグログ（`error_log()`）に出力されますが、チャンネル名がプレフィックスとして付与されるため、ログの分類・フィルタリングが容易になります：

```php
use WPPack\Component\Logger\LoggerFactory;

final class LoggingService
{
    public function __construct(
        private readonly LoggerFactory $factory,
    ) {}

    public function createLoggers(): array
    {
        return [
            'app' => $this->factory->create('app'),
            'security' => $this->factory->create('security'),
            'api' => $this->factory->create('api'),
            'performance' => $this->factory->create('performance'),
        ];
    }
}

// 異なるチャンネルの使用
$loggers['security']->warning('Failed login attempt', [
    'username' => $username,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
// 出力例: [security.WARNING] Failed login attempt {"username":"admin","ip":"192.168.1.1"}

$loggers['api']->info('API request', [
    'endpoint' => $endpoint,
    'method' => $_SERVER['REQUEST_METHOD'],
    'duration' => $duration,
]);

$loggers['performance']->debug('Slow query detected', [
    'query' => $sql,
    'duration' => $executionTime,
]);
```

## ErrorLog ハンドラー

WordPress の `error_log()` / `WP_DEBUG_LOG` に出力するハンドラーです：

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$handler = new ErrorLogHandler(level: 'warning');
$logger->pushHandler($handler);
```

### 最小ログレベルの設定

ログレベルを指定して、不要なログの出力を抑制できます：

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

## WordPress 統合

### WP_DEBUG 設定との連携

`Logger` は `WP_DEBUG` を自動では参照しません。設定に応じて最小レベルを変えるには、ハンドラーを作るときに選びます（`Logger` は `final` なので継承できません）:

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;

// デバッグモード有効時は全レベル、それ以外は warning 以上のみ出力
$level = defined('WP_DEBUG') && WP_DEBUG ? 'debug' : 'warning';

$factory = new LoggerFactory([new ErrorLogHandler(level: $level)]);
$logger = $factory->create('app');
```

`ErrorLogHandler` は `error_log()` を呼ぶだけなので、`WP_DEBUG` と `WP_DEBUG_LOG` を有効にしていれば `wp-content/debug.log` に出力されます。

### 環境別の設定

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

## コンテキスト付きロギング

ログエントリに永続的なコンテキストを追加します。`withContext()` は PSR-3 の `LoggerInterface` にはない、`Logger` のメソッドです：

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

`withContext()` は新しいロガーを返さず、そのロガー自身にコンテキストを追加します。`LoggerFactory` は同じチャンネル名に同じインスタンスを返すため、追加したコンテキストはそのチャンネルを使うほかのコードのログにも含まれます。

## 条件付きロギング

```php
// 環境ベースのログレベル選択
if (wp_get_environment_type() === 'production') {
    $logger->pushHandler(new ErrorLogHandler(level: 'error'));
} else {
    $logger->pushHandler(new ErrorLogHandler(level: 'debug'));
}
```

## テスト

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

`TestHandler` は各レベルに `has{Level}()`（メッセージの完全一致）と `has{Level}ThatContains()`（部分一致とコンテキスト）を持ち、`getRecords()` で全レコードを取得、`reset()` で消去できます。

## DI コンテナ統合

`wppack/dependency-injection` と組み合わせて、チャンネルベースのロガー注入を自動化できます。

### 基本設定

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\DependencyInjection\RegisterLoggerPass;
use Psr\Log\LoggerInterface;

$builder = new ContainerBuilder();

// LoggerFactory をデフォルトハンドラー付きで登録
$builder->register(LoggerFactory::class)
    ->addArgument([new ErrorLogHandler()]);

// デフォルトロガー（channel: 'app'）
$builder->register(LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'app');

// #[LoggerChannel] アトリビュートの自動解決
$builder->addCompilerPass(new RegisterLoggerPass());
```

`LoggerServiceProvider` を使うと、`LoggerFactory`、`LoggerInterface`、`ErrorLogHandler`、`WordPressChannelResolver`、`ErrorHandler`、`ErrorLogInterceptor` をまとめて登録できます。`RegisterLoggerPass` は別に追加します:

```php
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

$builder->addServiceProvider(new LoggerServiceProvider(
    defaultChannel: 'app',   // LoggerInterface のチャンネル
    level: 'debug',          // ErrorLogHandler の最小レベル
    captureAllErrors: true,  // ErrorHandler に渡す
));
```

### チャンネル注入

`#[LoggerChannel]` アトリビュートをコンストラクタの `LoggerInterface` パラメータに付与すると、`RegisterLoggerPass` が自動的にチャンネル別ロガーを注入します：

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Attribute\LoggerChannel;

final class PaymentService
{
    public function __construct(
        #[LoggerChannel('payment')]
        private readonly LoggerInterface $logger,
    ) {}
}

final class SecurityService
{
    public function __construct(
        #[LoggerChannel('security')]
        private readonly LoggerInterface $logger,
    ) {}
}

// PaymentService には channel='payment' のロガーが注入される
// SecurityService には channel='security' のロガーが注入される
```

### Monolog への差し替え

`wppack/monolog-logger` パッケージの `MonologHandler`（WPPack `HandlerInterface` 実装）を `LoggerFactory` のハンドラーとして追加することで、バックエンドだけ Monolog に差し替えられます。WPPack の `LoggerFactory` / `Logger` はそのまま維持されるため、`#[LoggerChannel]` 等の DI 統合も引き続き利用可能です：

```bash
composer require wppack/monolog-logger
```

```php
use WPPack\Component\Logger\Bridge\Monolog\MonologHandler;
use WPPack\Component\Logger\Bridge\Monolog\MonologLoggerFactory;
use WPPack\Component\Logger\LoggerFactory;
use Monolog\Handler\StreamHandler;

$monologFactory = new MonologLoggerFactory(
    defaultHandlers: [new StreamHandler('/path/to/app.log')],
);

$handler = new MonologHandler($monologFactory);
$loggerFactory = new LoggerFactory(defaultHandlers: [$handler]);

$logger = $loggerFactory->create('app');
$logger->info('Monolog is working');
```

#### DI コンテナとの統合

`LoggerServiceProvider` と `MonologLoggerServiceProvider` を併用します。`MonologLoggerServiceProvider` が `LoggerFactory` のハンドラーを `MonologHandler` に差し替えます：

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\Bridge\Monolog\DependencyInjection\MonologLoggerServiceProvider;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Level;

$builder = new ContainerBuilder();

// WPPack Logger を先に登録
$builder->addServiceProvider(new LoggerServiceProvider());

// Monolog ブリッジを追加（LoggerFactory のハンドラーを差し替え）
$builder->addServiceProvider(new MonologLoggerServiceProvider(
    handlers: [
        new MonologErrorLogHandler(level: Level::Warning),
        new StreamHandler('/path/to/app.log', Level::Debug),
    ],
    level: 'debug',
));

$container = $builder->compile();

// WPPack Logger が返る（内部で MonologHandler → Monolog に委譲）
$logger = $container->get(\Psr\Log\LoggerInterface::class);
$logger->info('Hello World');
```

## PHP エラーキャプチャ（ErrorHandler）

`ErrorHandler` は PHP の `set_error_handler()` を使って警告・非推奨・通知などを PSR-3 ログに変換します。

```php
use WPPack\Component\Logger\ErrorHandler;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$factory = new LoggerFactory([new ErrorLogHandler()]);
$resolver = new DefaultChannelResolver();

$errorHandler = new ErrorHandler($factory, $resolver, captureAllErrors: true);
$errorHandler->register();
// 以降の PHP エラーは Logger 経由で処理される（PHP 標準ハンドラーは停止）
// E_WARNING      → warning
// E_NOTICE       → notice
// E_DEPRECATED   → notice + context['_type' => 'deprecation']
// E_RECOVERABLE_ERROR → error
```

`LoggerServiceProvider` は `ErrorHandler` をサービスとして登録するだけで、`register()` は呼びません。使うときは `$container->get(ErrorHandler::class)->register()` を呼びます。

### 特徴

- **`captureAllErrors` モード** — `true`（デフォルト）で全 PHP エラーをキャプチャ。`error_reporting()` を無視し、`@` 抑制も含めて Logger に送る。Monolog の `handleOnlyReportedErrors: false` と同等
- **PHP 標準ハンドラーの停止** — `return true` で PHP 組み込みのエラー処理を停止。二重出力を防ぎ、Logger が唯一のロギングパイプラインとして動作
- **再入防止** — ログ出力中に起きたエラーは Logger に送らず PHP 標準ハンドラーに任せるため、無限ループを起こさない
- **前のハンドラーチェーン** — `register()` 前に設定されていたハンドラーも呼び出す
- **冪等性** — `register()` / `restore()` は複数回呼んでも安全

### errno → PSR-3 マッピング

| PHP エラー定数 | PSR-3 レベル | `_type` コンテキスト |
|---------------|-------------|---------------------|
| `E_DEPRECATED`, `E_USER_DEPRECATED` | `notice` | `deprecation` |
| `E_NOTICE`, `E_USER_NOTICE` | `notice` | — |
| `E_WARNING`, `E_USER_WARNING` | `warning` | — |
| `E_RECOVERABLE_ERROR` | `error` | — |
| その他（`E_USER_ERROR` 等） | `warning` | — |

`E_USER_ERROR` も PHP 標準ハンドラーを停止するため、`register()` 後の `trigger_error('...', E_USER_ERROR)` はスクリプトを終了させません。`E_ERROR` や `E_PARSE` などの致命的エラーは `set_error_handler()` の対象外で、キャプチャされません。

### コンテキスト

ErrorHandler が生成するログエントリには以下のコンテキストが含まれます:

| キー | 説明 |
|------|------|
| `_file` | エラー発生ファイルパス |
| `_line` | エラー発生行番号 |
| `_error_type` | PHP エラー定数名（`E_WARNING` 等。上の表の「その他」は `E_UNKNOWN`） |
| `_type` | `deprecation`（非推奨エラーのみ） |

## WordPress でのログ収集

### WordPress の PHP エラー設定の仕組み

WordPress core（`wp-includes/load.php` の `wp_debug_mode()`）は `WP_DEBUG` の値に応じて PHP のエラー関連設定を変更します（要点の抜粋）:

```php
if ( WP_DEBUG ) {
    error_reporting( E_ALL );
    if ( WP_DEBUG_DISPLAY )
        ini_set( 'display_errors', 1 );
    elseif ( null !== WP_DEBUG_DISPLAY )
        ini_set( 'display_errors', 0 );
    if ( WP_DEBUG_LOG ) {
        ini_set( 'log_errors', 1 );
        ini_set( 'error_log', is_string( WP_DEBUG_LOG )
            ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log' );
    }
} else {
    // 通知（E_NOTICE）と非推奨（E_DEPRECATED）を除く
    error_reporting( E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_ERROR | E_WARNING
        | E_PARSE | E_USER_ERROR | E_USER_WARNING | E_RECOVERABLE_ERROR );
}
```

#### 設定の依存関係

| 定数 | デフォルト | WP_DEBUG=false 時 | WP_DEBUG=true 時 |
|------|----------|------------------|-----------------|
| `error_reporting` | — | エラーと警告のみ（`E_NOTICE`・`E_DEPRECATED` を除く） | `E_ALL` |
| `WP_DEBUG_LOG` | `false` | **無効**（if ブロック外） | `true`: `debug.log`、文字列: 指定パス |
| `WP_DEBUG_DISPLAY` | `true` | **無効**（if ブロック外） | `display_errors` を制御 |

ポイント:

- `WP_DEBUG_LOG` と `WP_DEBUG_DISPLAY` は `WP_DEBUG=true` の **if ブロック内** でのみ処理される
- `WP_DEBUG=false` 時はこれらの定数を設定しても PHP の動作は変わらない
- `display_errors` は WordPress が `WP_DEBUG=true` 時のみ設定。`WP_DEBUG=false` 時は php.ini のデフォルト

#### `error_log()` の出力先決定

| 優先順位 | 条件 | 出力先 |
|---------|------|--------|
| 1 | `WP_DEBUG=true` + `WP_DEBUG_LOG` に文字列パス | 指定パス |
| 2 | `WP_DEBUG=true` + `WP_DEBUG_LOG=true` | `wp-content/debug.log` |
| 3 | php.ini の `error_log` ディレクティブ | 指定パス |
| 4 | いずれも未設定 | SAPI デフォルト（Apache error log, syslog 等） |

### モダンアプローチ: 全エラーを Logger へ、記録は Handler が決定

WordPress の設定（`WP_DEBUG` / `error_reporting`）は PHP 組み込みのエラー表示・記録を制御します。Logger の `ErrorHandler` は `return true` で PHP 標準ハンドラーを停止し、Logger が唯一のロギングパイプラインとして動作します:

```
PHP Error
  └─→ ErrorHandler (return true → PHP 標準停止)
       └─→ Logger → Handler chain
            ├── ErrorLogHandler(level: 'warning')  → error_log()
            ├── MonologHandler(level: 'debug')     → ファイル/Slack/CloudWatch
            └── DebugHandler                       → ツールバー
```

従来の WordPress の仕組み（PHP 標準ハンドラー）との比較:

```
PHP Error
  ├── PHP 標準: error_reporting() でフィルタ → error_log() / display_errors
  │   └── WP_DEBUG=false → E_NOTICE / E_DEPRECATED は記録されない
  │   └── フィルタリングは error_reporting 単位（環境別の出力先制御は不可）
  │
  └── Logger ErrorHandler: 全エラーをキャプチャ → Handler chain
      └── 各 Handler が isHandling(level) で独立に判断
      └── production は warning+ のみ error_log、development は全レベル記録
      └── 複数の出力先を Handler で独立制御
```

### ErrorHandler の `captureAllErrors` パラメータ

| パラメータ | デフォルト | 説明 |
|-----------|----------|------|
| `captureAllErrors` | `true` | 全 PHP エラーをキャプチャ（`error_reporting()` を無視） |

**`captureAllErrors: true`（デフォルト・推奨）:**

- 全 PHP エラーが Logger に到達する（`WP_DEBUG` の設定に依存しない）
- `@` 抑制演算子も無視される（PHP 8.0+ ではハンドラー内で `@` と global `error_reporting()` を区別できないため。Monolog の `handleOnlyReportedErrors: false` と同じ設計）
- 何を記録するかは Handler の `level` パラメータで制御

**`captureAllErrors: false`:**

- `error_reporting()` マスクを尊重する
- `error_reporting()` で除外されたエラーと `@` で抑制されたエラーは Logger に送らず、PHP 標準ハンドラーに渡す。PHP 側も同じマスクで除外するため、どこにも記録されない点に注意

### `error_log` — 関数と INI 設定の区別

`error_log` には PHP 関数と INI 設定の2つがあり、混同しやすいため整理します:

| | `error_log()` 関数 | `error_log` INI 設定 |
|---|---|---|
| 役割 | メッセージをログに書き込む | `error_log()` 関数の出力先を指定 |
| 設定場所 | — | php.ini / `ini_set()` |
| デフォルト | — | SAPI デフォルト（Apache error log, syslog 等） |

```mermaid
flowchart TB
    n1["error_log('Something happened')<br/>（関数呼び出し）"]
    n2["error_log INI 設定を参照<br/>（どこに書くか）"]
    n1 --> n2
    n3["/var/log/php-errors.log に出力<br/>（実際の書き込み先）"]
    n2 --> n3
```

WordPress は `WP_DEBUG_LOG=true` 時に `ini_set('error_log', WP_CONTENT_DIR . '/debug.log')` を実行して INI 設定を変更します。これにより `error_log()` 関数の出力先が `debug.log` になります。

ErrorLogHandler は `error_log()` **関数** を呼びます。出力先は `error_log` **INI 設定** に従います:

```php
// ErrorLogHandler::handle()
error_log(sprintf('[%s.%s] %s', $channel, strtoupper($level), $message));
// → error_log INI 設定で指定されたファイルに出力
```

### `wp_trigger_error()` — WordPress 6.4+ のエラー発生関数

```php
wp_trigger_error(
    string $function_name,
    string $message,
    int $error_level = E_USER_NOTICE
): void
```

`trigger_error()` の WordPress ラッパーです。`WP_DEBUG=true` の場合のみ `trigger_error()` を呼びます:

| | `trigger_error()` | `wp_trigger_error()` |
|---|---|---|
| `WP_DEBUG=false` 時 | エラー発生する | **エラーを発生させない**（`wp_trigger_error_always_run` アクションは発火する） |
| `WP_DEBUG=true` 時 | エラー発生する | `trigger_error()` を呼ぶ（`E_USER_ERROR` のときは `WP_Exception` を投げる） |
| エラーレベル | 任意 | `E_USER_*` のみ |

**重要**: `wp_trigger_error()` は `WP_DEBUG=false` 時に `trigger_error()` 自体を呼ばないため、ErrorHandler の `captureAllErrors: true` でもキャプチャできません。これは `error_reporting()` のフィルタリングとは異なる問題です:

| エラー種別 | WP_DEBUG=false + captureAllErrors: true |
|-----------|---------------------------------------|
| PHP ネイティブ `E_DEPRECATED` | **キャプチャされる**（PHP が発生 → ErrorHandler が捕捉） |
| `trigger_error('...', E_USER_DEPRECATED)` | **キャプチャされる**（PHP が発生 → ErrorHandler が捕捉） |
| `wp_trigger_error('...', '...', E_USER_DEPRECATED)` | **キャプチャされない**（`trigger_error()` 自体が呼ばれない） |
| WordPress `_deprecated_function()` 等 | `wp_trigger_error()` 経由 → **キャプチャされない** |

WordPress の非推奨警告（`_deprecated_function()` 等）は `wp_trigger_error()` 経由で発生するため、`WP_DEBUG=false` の production 環境では ErrorHandler ではキャプチャできません。deprecation hooks（`deprecated_function_run` 等）は `WP_DEBUG` に関係なく発火するので、production でも記録したい場合は、これらのアクションにフックして Logger に書き出してください。開発環境では Debug コンポーネントの `LoggerDataCollector` がこのフックを直接リッスンし、ツールバーに表示します（DebugPlugin は `WP_DEBUG=false` ではロードされません）。

### 自動キャプチャ vs 手動ログ

| 方式 | 対象 | WP_DEBUG=false 時 | チャンネル |
|------|------|------------------|----------|
| ErrorHandler（自動） | PHP ネイティブエラー: `E_WARNING`, `E_DEPRECATED` 等 | `captureAllErrors: true` でキャプチャ可 | `WordPressChannelResolver` で自動解決 |
| ErrorHandler（自動） | `trigger_error()` によるユーザーエラー | `captureAllErrors: true` でキャプチャ可 | 同上 |
| ErrorHandler（自動） | `wp_trigger_error()` によるエラー | **キャプチャ不可**（関数が発火しない） | — |
| LoggerDataCollector（自動、ツールバーのみ） | WordPress deprecation hooks（`deprecated_function_run` 等） | **キャプチャ不可**（DebugPlugin がロードされない） | `wordpress` |
| 手動ログ | アプリケーションイベント | 常に可 | `$logger->info(...)` で任意 |

### 環境別推奨設定

```php
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

// === Development ===
new LoggerServiceProvider(
    level: 'debug',              // ErrorLogHandler: 全レベルを error_log()
    captureAllErrors: true,      // 全 PHP エラーをキャプチャ
);
// wp-config.php: WP_DEBUG=true, WP_DEBUG_LOG=true, WP_DEBUG_DISPLAY=false
// Debug コンポーネントを使う場合は WP_DEBUG_LOG=false（後述の「WP_DEBUG_LOG との関係」を参照）

// === Staging ===
new LoggerServiceProvider(
    level: 'info',               // ErrorLogHandler: info 以上を error_log()
    captureAllErrors: true,      // 全 PHP エラーをキャプチャ
);

// === Production ===
new LoggerServiceProvider(
    level: 'warning',            // ErrorLogHandler: warning 以上のみ error_log()
    captureAllErrors: true,      // 全 PHP エラーをキャプチャ（Handler が notice 以下を除外）
);
// E_DEPRECATED は notice レベルで Logger に到達するが、
// ErrorLogHandler(level: 'warning') がフィルタ → error_log には出力されない
// Monolog 連携時は StreamHandler(level: 'debug') で全レベルをファイルに記録可能
```

### WordPress 設定 vs Logger 設定の対照表

| 目的 | WordPress 設定 | WPPack Logger |
|------|---------------|---------------|
| エラー画面表示 | `WP_DEBUG_DISPLAY` (`WP_DEBUG=true` 時のみ有効) | — (Logger は表示しない) |
| PHP 組み込みファイルログ | `WP_DEBUG_LOG` (`WP_DEBUG=true` 時のみ有効) | — |
| Logger のファイルログ | — | `ErrorLogHandler` / `MonologHandler` |
| 記録レベル制御 | `error_reporting()` (エラー種別の表示制御) | Handler の `level` パラメータ |
| E_DEPRECATED の記録 | `WP_DEBUG=true` 必須 | `captureAllErrors: true` で WP_DEBUG 不問 |
| production ログ | `WP_DEBUG=false` → PHP 組み込みは warning+ のみ | `ErrorLogHandler(level: 'warning')` で明示制御 |

### Logger なしの WordPress と Logger ありの比較

**Logger なし（`WP_DEBUG` のみ）:**

- `WP_DEBUG=false` → `E_NOTICE` と `E_DEPRECATED` は記録されない、error/warning は php.ini 次第
- `WP_DEBUG=true` + `WP_DEBUG_LOG=true` → 全レベルが `debug.log` に出力（フィルタリング不可）
- テキスト形式の非構造化出力

**Logger あり:**

- `ErrorHandler`（`captureAllErrors: true`） → `WP_DEBUG` に関係なく、致命的エラーを除く PHP エラーが Logger に到達
- Handler の `level` で環境ごとに記録レベルを制御
- チャンネルベースの分類（`plugin:akismet`, `theme:mytheme` 等）
- 構造化コンテキスト（JSON）
- 複数の出力先を Handler で独立制御（error_log, ファイル, Slack, CloudWatch 等）
- Debug ツールバーとの統合

## チャンネル自動解決（ChannelResolver）

`ChannelResolverInterface` は、ファイルパスからログチャンネル名を解決するインターフェースです。

```php
namespace WPPack\Component\Logger\ChannelResolver;

interface ChannelResolverInterface
{
    public function resolve(string $filePath): string;
}
```

### DefaultChannelResolver

Logger コンポーネントに含まれるデフォルト実装。常に固定のチャンネル名（デフォルト: `php`）を返します。

```php
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;

$resolver = new DefaultChannelResolver();
$resolver->resolve('/any/path');  // 'php'

$resolver = new DefaultChannelResolver('custom');
$resolver->resolve('/any/path');  // 'custom'
```

### WordPressChannelResolver

WordPress 環境対応の実装。エラー発生元のファイルパスからプラグイン/テーマ名を自動解決します。WordPress の定数（`WP_PLUGIN_DIR`、`WPMU_PLUGIN_DIR`、`ABSPATH`）を参照するため、WordPress の外では `DefaultChannelResolver` を使ってください。

```php
use WPPack\Component\Logger\ChannelResolver\WordPressChannelResolver;

$resolver = new WordPressChannelResolver();
$resolver->resolve(WP_PLUGIN_DIR . '/akismet/akismet.php');  // 'plugin:akismet'
```

| パス | 解決結果 |
|------|---------|
| `WP_PLUGIN_DIR/akismet/...` | `plugin:akismet` |
| `WPMU_PLUGIN_DIR/foo/...` | `plugin:foo` |
| `ABSPATH/wp-content/themes/twentytwentyfour/...` | `theme:twentytwentyfour` |
| `ABSPATH/wp-includes/...` or `wp-admin/...` | `wordpress` |
| その他 | `php` |

`LoggerServiceProvider` はデフォルトで `WordPressChannelResolver` を `ChannelResolverInterface` として登録します。

## error_log() キャプチャ（ErrorLogInterceptor）

WordPress コアやサードパーティプラグインが `error_log()` を直接呼び出す場合、Logger パイプラインを経由しないため通常は Debug ツールバーに表示されません。`ErrorLogInterceptor` はこの問題を解決します。

### 仕組み

1. `register()` — リクエスト開始時に仮ファイルを作成し、`ini_set('error_log', $tempFile)` で PHP の出力先を差し替え
2. リクエスト処理中 — すべての `error_log()` 呼び出しが仮ファイルに書き込まれる
3. `collect()` — 仮ファイルを読み取り、内容を元のログ（`debug.log` かサーバーのエラーログ）に追記し、エントリをパースしてリスナーに通知
4. `restore()` — 元の `error_log` 設定に復元し、仮ファイルを削除

`register()` は、リクエスト終了時に `collect()` と `restore()` を呼ぶシャットダウン関数も登録します。

リクエストごとに独立した仮ファイルを使用するため、同時リクエスト間でのログ混在が発生しません。

キャプチャした出力（`ErrorLogHandler` の出力も含む）が元のログに書かれるのは、`error_log()` を呼んだ時点ではなく `collect()` の実行時です。

### シングルトンパターン

`ErrorLogInterceptor` はシングルトンとして設計されています。drop-in（early boot）と DI（late boot）の両方から同一インスタンスにアクセスするためです:

```php
use WPPack\Component\Logger\ErrorLogInterceptor;

$interceptor = ErrorLogInterceptor::create(); // singleton を取得または作成
$interceptor->register();

// リスナーの追加
$interceptor->addListener(function (string $level, string $message): void {
    // $level: 'debug', 'notice', 'warning', 'critical'
});

$interceptor->collect(); // エントリを読み取り、リスナーに通知
```

`setLoggerFactory(LoggerFactory $loggerFactory)` を呼ぶと、キャプチャしたエントリを `error_log` チャンネルの Logger に流すリスナーが追加されます。このとき `ErrorLogHandler` を使っていると、`ErrorLogHandler` が書いた行も再びキャプチャされるため、同じログが元のチャンネルと `error_log` チャンネルの両方に現れます。

### ログレベルの自動判定

PHP エラーフォーマット（`[timestamp] PHP Warning: ...`）を自動的にパースし、適切なログレベルに変換します:

| PHP エラー種別 | ログレベル |
|---------------|----------|
| `Fatal error`, `Parse error` | `critical` |
| `Warning` | `warning` |
| `Notice`, `Deprecated`, `Strict Standards` | `notice` |
| その他（タイムスタンプ付きメッセージ） | `debug` |
| タイムスタンプなし | `debug` |

マルチラインエントリ（スタックトレース含む）も正しくパースされます。

### WP_DEBUG_LOG との関係

WordPress は `WP_DEBUG_LOG = true` の場合、`wp_debug_mode()` で `ini_set('error_log', 'wp-content/debug.log')` を実行します。drop-in で先に登録した `ErrorLogInterceptor` の `ini_set` が上書きされ、`muplugins_loaded` で再登録されるまでの出力は `debug.log` に書かれます。最初からキャプチャするには、**`WP_DEBUG_LOG = false` を推奨**します:

```php
// wp-config.php（推奨設定）
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', false);    // ErrorLogInterceptor が error_log を管理
define('WP_DEBUG_DISPLAY', false);
```

キャプチャした出力は元のログにも書かれます。`WP_DEBUG_LOG = true` なら `debug.log`、`false` なら `php.ini` の `error_log` かサーバーのエラーログです。

### drop-in との連携

Debug コンポーネントの `fatal-error-handler.php` drop-in は、WordPress のブートプロセスの最初期に `ErrorLogInterceptor` を登録します。さらに `muplugins_loaded`・`network_plugin_loaded`・`plugins_loaded` フックで再登録し、`wp_debug_mode()` による `ini_set` の上書きに対応します:

```mermaid
flowchart TB
    n1["fatal-error-handler.php<br/>ErrorLogInterceptor::register()"]
    n2["wp_debug_mode() が ini_set('error_log') を上書き<br/>（WP_DEBUG_LOG=true の場合）"]
    n1 --> n2
    n3["muplugins_loaded<br/>ErrorLogInterceptor::register()（再適用）"]
    n2 --> n3
    n4["通常プラグイン読み込み<br/>error_log() は仮ファイルへ"]
    n3 --> n4
```

drop-in が未インストールの場合は、`LoggerServiceProvider` が登録した `ErrorLogInterceptor` サービスがコンテナから生成されたときに `register()` が呼ばれます。Debug コンポーネントのツールバーを使うと、このサービスが生成されます。

## LoggerFactory::pushHandler()

`LoggerFactory` にハンドラーを後から追加できます。既に `create()` 済みのロガーインスタンスにも自動的に push されます:

```php
$factory->pushHandler(new CustomHandler());
// 既存の全ロガー + 今後作成されるロガーに CustomHandler が追加される
```

Debug コンポーネントはこのメソッドを使って `DebugHandler` を DI 経由で注入します。

## Debug コンポーネント統合

Logger と Debug の両方のサービスプロバイダーを登録している場合、次の4つのソースからログがツールバーに集約されます:

1. **アプリケーションコード**（`$logger->info(...)`）→ `DebugHandler` → `LoggerDataCollector` → ツールバー
2. **PHP エラー**（`E_WARNING` 等）→ `ErrorHandler`（登録している場合）→ Logger → `DebugHandler` → ツールバー
3. **`error_log()` 呼び出し** → 仮ファイル → `ErrorLogInterceptor::collect()` → Logger（`error_log` チャンネル）→ `DebugHandler` → ツールバー
4. **WordPress deprecation** フック → `LoggerDataCollector` が直接キャプチャ → ツールバー

```mermaid
flowchart LR
    info["$logger->info()"] --> log["Logger::log()"]
    php["PHP Error"] --> eh["ErrorHandler"] --> log
    raw["error_log('...')"] --> temp["仮ファイル"] --> interceptor["ErrorLogInterceptor::collect()"] --> log
    log --> dh["DebugHandler"] --> collector["LoggerDataCollector"]
    dep["WP deprecation hook"] --> collector
```

## 主要クラス

| クラス | 説明 |
|-------|------|
| `Logger` | PSR-3 準拠ロガー |
| `LoggerFactory` | 名前付きロガーインスタンスの生成 |
| `ErrorHandler` | PHP エラー → PSR-3 ログ変換 |
| `ChannelResolver\ChannelResolverInterface` | ファイルパス → チャンネル名解決 |
| `ChannelResolver\DefaultChannelResolver` | 固定チャンネルリゾルバー |
| `ChannelResolver\WordPressChannelResolver` | WordPress パス解決リゾルバー |
| `Handler\HandlerInterface` | カスタムハンドラー用インターフェース |
| `Handler\ErrorLogHandler` | PHP `error_log()` ハンドラー |
| `Context\LoggerContext` | 永続的なロギングコンテキスト |
| `ErrorLogInterceptor` | `error_log()` 出力キャプチャ（仮ファイル方式、シングルトン） |
| `Test\TestHandler` | テスト用ハンドラー |
| `Attribute\LoggerChannel` | DI チャンネル指定アトリビュート |
| `DependencyInjection\LoggerServiceProvider` | Logger のサービスをまとめて登録 |
| `DependencyInjection\RegisterLoggerPass` | チャンネルロガー自動登録コンパイラーパス |
| `Exception\InvalidArgumentException` | 不正なログレベルを渡したときの例外 |
