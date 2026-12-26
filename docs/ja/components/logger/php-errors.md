# PHP エラーの記録

[English](../../../components/logger/php-errors.md) | 日本語

`ErrorHandler` は、PHP の警告、通知、非推奨エラーなどを `set_error_handler()` で受け取り、[Logger](README.md) のログとして記録します。

```mermaid
flowchart LR
    error["PHP Error"] --> handler["ErrorHandler"] --> logger["Logger"]
    logger --> errorlog["ErrorLogHandler<br/>(level: 'warning')"] --> function["error_log()"]
    logger --> monolog["MonologHandler<br/>(level: 'debug')"] --> external["File / Slack / CloudWatch"]
```

何を記録するかは、ハンドラーごとの `level` で決まります。

## ErrorHandler を登録する

```php
use WPPack\Component\Logger\ErrorHandler;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$factory = new LoggerFactory([new ErrorLogHandler()]);
$resolver = new DefaultChannelResolver();

$errorHandler = new ErrorHandler($factory, $resolver, captureAllErrors: true);
$errorHandler->register();
```

DI コンテナの `LoggerServiceProvider` は、`ErrorHandler` をサービスとして登録しますが、`register()` は呼び出しません。使用する場合は、`$container->get(ErrorHandler::class)->register()` を呼び出します。

登録後の動作は次のとおりです。

- PHP 標準のエラー処理は実行されません。`E_USER_ERROR` も同じため、`trigger_error('...', E_USER_ERROR)` を呼び出してもスクリプトは終了しません。
- 以前に登録されていたエラーハンドラーも呼び出します。
- ログの出力中に発生したエラーは記録せず、PHP 標準のエラー処理に渡します。
- `E_ERROR` や `E_PARSE` などの致命的なエラーは `set_error_handler()` の対象外のため、記録されません。
- `register()` と `restore()` は、複数回呼び出しても問題ありません。

## 対象とするエラーを設定する

`ErrorHandler` の `captureAllErrors` で指定します。

| 値 | 動作 |
|---|---|
| `true`（デフォルト、推奨） | `error_reporting()` の設定にかかわらず、すべてのエラーを Logger に渡す。`@` で抑制したエラーも対象になる |
| `false` | `error_reporting()` で除外されたエラーと、`@` で抑制したエラーは Logger に渡さず、PHP 標準のエラー処理に渡す。PHP も同じ設定で除外するため、どこにも記録されない |

`true` は、Monolog の `handleOnlyReportedErrors: false` と同じ動作です。PHP 8.0 以降のハンドラーでは、`@` による抑制と `error_reporting()` の設定を区別できないため、両方が対象になります。

## レベルとコンテキスト

PHP エラーは、次のレベルで記録されます。

| PHP エラー定数 | PSR-3 レベル | `_type` コンテキスト |
|---------------|-------------|---------------------|
| `E_DEPRECATED`, `E_USER_DEPRECATED` | `notice` | `deprecation` |
| `E_NOTICE`, `E_USER_NOTICE` | `notice` | — |
| `E_WARNING`, `E_USER_WARNING` | `warning` | — |
| `E_RECOVERABLE_ERROR` | `error` | — |
| その他（`E_USER_ERROR` 等） | `warning` | — |

ログには次のコンテキストが付きます。

| キー | 説明 |
|------|------|
| `_file` | エラー発生ファイルパス |
| `_line` | エラー発生行番号 |
| `_error_type` | PHP エラー定数名（`E_WARNING` 等。上の表の「その他」は `E_UNKNOWN`） |
| `_type` | `deprecation`（非推奨エラーのみ） |

## チャンネルの決定

チャンネル名は、エラーが発生したファイルのパスから `ChannelResolverInterface` が決定します。

| クラス | チャンネル名 |
|---|---|
| `WordPressChannelResolver` | プラグイン名またはテーマ名。`LoggerServiceProvider` が登録する |
| `DefaultChannelResolver` | 固定の名前（デフォルト: `php`）。WordPress の定数を参照しないため、WordPress 以外でも使用できる |

`WordPressChannelResolver` は、パスを次のように変換します。

| パス | 解決結果 |
|------|---------|
| `WP_PLUGIN_DIR/akismet/...` | `plugin:akismet` |
| `WPMU_PLUGIN_DIR/foo/...` | `plugin:foo` |
| `ABSPATH/wp-content/themes/twentytwentyfour/...` | `theme:twentytwentyfour` |
| `ABSPATH/wp-includes/...`、`ABSPATH/wp-admin/...` | `wordpress` |
| その他 | `php` |

```php
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;
use WPPack\Component\Logger\ChannelResolver\WordPressChannelResolver;

$resolver = new WordPressChannelResolver();
$resolver->resolve(WP_PLUGIN_DIR . '/akismet/akismet.php'); // 'plugin:akismet'

$resolver = new DefaultChannelResolver('custom');
$resolver->resolve('/any/path'); // 'custom'
```

## WordPress の設定との関係

`ErrorHandler` が受け取るエラーは、`captureAllErrors: true` の場合、`WP_DEBUG` の値に影響されません。WordPress の設定と Logger の設定は、次のように対応します。

| 目的 | WordPress の設定 | Logger の設定 |
|---|---|---|
| エラーを画面に表示する | `WP_DEBUG_DISPLAY`（`WP_DEBUG` が `true` の場合のみ有効） | なし（Logger は画面に表示しない） |
| ファイルに記録する | `WP_DEBUG_LOG`（`WP_DEBUG` が `true` の場合のみ有効） | `ErrorLogHandler` または `MonologHandler` |
| 記録するレベルを変更する | `error_reporting()`（エラーの種類で指定） | ハンドラーの `level` |
| `E_DEPRECATED` を記録する | `WP_DEBUG` を `true` にする | `captureAllErrors: true`（`WP_DEBUG` に依存しない） |

### WordPress が変更する PHP の設定

WordPress の `wp_debug_mode()`（`wp-includes/load.php`）は、`WP_DEBUG` に応じて PHP の設定を変更します。次のコードは要点の抜粋です。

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

| 設定 | デフォルト | `WP_DEBUG` が `false` の場合 | `WP_DEBUG` が `true` の場合 |
|---|---|---|---|
| `error_reporting()` | — | エラーと警告のみ（`E_NOTICE` と `E_DEPRECATED` を除く） | `E_ALL` |
| `WP_DEBUG_LOG` | `false` | 無効 | `true` の場合は `debug.log`、文字列の場合は指定したパスに記録する |
| `WP_DEBUG_DISPLAY` | `true` | 無効。`display_errors` は php.ini の値になる | `display_errors` を変更する |

### error_log() の出力先

`ErrorLogHandler` が呼び出す `error_log()` 関数の出力先は、PHP の INI 設定 `error_log` で決まります。WordPress は `WP_DEBUG_LOG` に応じて、この設定を `ini_set()` で変更します。

| 優先順位 | 条件 | 出力先 |
|---|---|---|
| 1 | `WP_DEBUG` が `true` で、`WP_DEBUG_LOG` が文字列 | 指定したパス |
| 2 | `WP_DEBUG` が `true` で、`WP_DEBUG_LOG` が `true` | `wp-content/debug.log` |
| 3 | php.ini に `error_log` の設定がある | 設定したパス |
| 4 | いずれにも該当しない | SAPI のデフォルト（Apache のエラーログ、syslog など） |

### 記録されないエラー

WordPress の `wp_trigger_error()`（6.4 以降）は、`WP_DEBUG` が `true` の場合だけ `trigger_error()` を呼び出します。`false` の場合は PHP のエラーが発生しないため、`captureAllErrors: true` でも記録されません。

| 発生元 | `WP_DEBUG` が `false` の場合 |
|---|---|
| PHP が発生させる `E_WARNING`、`E_DEPRECATED` など | 記録される |
| `trigger_error()` | 記録される |
| `wp_trigger_error()` | 記録されない（`wp_trigger_error_always_run` アクションは実行される） |
| `_deprecated_function()` など、WordPress の非推奨警告 | 記録されない（`wp_trigger_error()` を使用するため） |

`wp_trigger_error()` に指定できるレベルは `E_USER_*` だけです。`WP_DEBUG` が `true` の場合に `E_USER_ERROR` を指定すると、`trigger_error()` を呼び出さずに `WP_Exception` をスローします。

WordPress の非推奨警告のアクション（`deprecated_function_run` など）は、`WP_DEBUG` にかかわらず実行されます。本番環境でも記録する場合は、これらのアクションから Logger に出力してください。開発環境では、Debug コンポーネントの `LoggerDataCollector` がこれらのアクションを受け取り、ツールバーに表示します。DebugPlugin は、`WP_DEBUG` が `false` の場合は読み込まれません。

## 環境ごとに設定する

```php
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

// 開発環境: すべてのレベルを error_log() に出力する
// wp-config.php: WP_DEBUG=true, WP_DEBUG_LOG=true, WP_DEBUG_DISPLAY=false
new LoggerServiceProvider(level: 'debug');

// ステージング環境: info 以上を出力する
new LoggerServiceProvider(level: 'info');

// 本番環境: warning 以上を出力する（notice で記録される E_DEPRECATED は出力されない）
new LoggerServiceProvider(level: 'warning');
```

Debug コンポーネントを使用する場合は、`WP_DEBUG_LOG` を `false` にします。理由は [`WP_DEBUG_LOG` の設定](error-log.md#wp_debug_log-の設定)を参照してください。[Monolog](monolog-logger.md) を使用すると、すべてのレベルをファイルに記録し、`error_log()` には `warning` 以上だけを出力するように設定できます。
