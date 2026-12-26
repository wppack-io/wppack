# error_log() の収集

[English](../../../components/logger/error-log.md) | 日本語

WordPress 本体やプラグインが直接呼び出す `error_log()` の出力は、[Logger](README.md) を経由しません。`ErrorLogInterceptor` は、この出力を収集してリスナーに渡します。Debug コンポーネントのツールバーは、この機能で `error_log()` の出力を表示します。

## 使用する

```php
use WPPack\Component\Logger\ErrorLogInterceptor;

$interceptor = ErrorLogInterceptor::create(); // 既存のインスタンスがあれば、それを返す
$interceptor->register();

$interceptor->addListener(function (string $level, string $message): void {
    // $level: 'debug', 'notice', 'warning', 'critical'
});

$interceptor->collect(); // 出力を読み取り、リスナーに渡す
```

`setLoggerFactory(LoggerFactory $loggerFactory)` を呼び出すと、収集した出力を `error_log` チャンネルのロガーに渡すリスナーが追加されます。`LoggerServiceProvider` は、この設定を済ませたサービスを登録します。

`ErrorLogHandler` が出力した行も収集されます。`setLoggerFactory()` を併用すると、同じログが元のチャンネルと `error_log` チャンネルの両方に記録されます。

## 収集の流れ

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    register["register()<br/>一時ファイルを作成し、INI 設定 error_log をそのファイルに変更する"]
    register --> write["error_log() の出力が一時ファイルに書き込まれる"]
    write --> collect["collect()<br/>内容を元のログに追記し、リスナーに渡す"]
    collect --> restore["restore()<br/>INI 設定を元に戻し、一時ファイルを削除する"]
```

- `register()` は、リクエストの終了時に `collect()` と `restore()` を実行するシャットダウン関数も登録します。
- 元のログ（`debug.log` またはサーバーのエラーログ）に書き込まれるのは、`error_log()` の呼び出し時ではなく、`collect()` の実行時です。
- 一時ファイルはリクエストごとに作成されるため、同時に処理されるほかのリクエストの出力は含まれません。

## レベルの判定

PHP のエラー形式（`[timestamp] PHP Warning: ...`）を解析し、次のレベルに変換します。スタックトレースなど、複数行の出力にも対応しています。

| 出力 | レベル |
|---|---|
| `Fatal error`、`Parse error` | `critical` |
| `Warning` | `warning` |
| `Notice`、`Deprecated`、`Strict Standards` | `notice` |
| それ以外 | `debug` |

## 登録のタイミング

Debug コンポーネントの `fatal-error-handler.php` ドロップインは、WordPress の起動処理の早い段階で `register()` を呼び出します。同じインスタンスを DI コンテナからも使用するため、`ErrorLogInterceptor` はシングルトンです。

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    dropin["fatal-error-handler.php<br/>register()"]
    dropin --> debug["wp_debug_mode()<br/>WP_DEBUG_LOG が有効な場合は INI 設定 error_log を上書きする"]
    debug --> mu["muplugins_loaded<br/>register() を再度呼び出す"]
    mu --> plugins["network_plugin_loaded、plugins_loaded<br/>register() を再度呼び出す"]
```

ドロップインがない場合は、`LoggerServiceProvider` が登録したサービスをコンテナが生成するときに `register()` が呼び出されます。Debug コンポーネントのツールバーを使用すると、このサービスが生成されます。

## WP_DEBUG_LOG の設定

`WP_DEBUG_LOG` が `true` の場合、`wp_debug_mode()` が INI 設定を上書きするため、`muplugins_loaded` で再度登録されるまでの出力は収集されず、`debug.log` に書き込まれます。最初から収集するには、`WP_DEBUG_LOG` を `false` にします。

```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', false);
define('WP_DEBUG_DISPLAY', false);
```

この場合、収集した出力が書き込まれる元のログは、php.ini の `error_log` で指定したファイル、またはサーバーのエラーログです。
