# Debug のエラーページ

[English](../../../components/debug/error-pages.md) | 日本語

例外、`wp_die()`、致命的なエラー、リダイレクトが発生したときの表示を説明します。導入方法は [Debug](README.md) を参照してください。

| クラス | 対象 | 表示 |
|---|---|---|
| `ExceptionHandler` | キャッチされなかった例外 | エラーページ |
| `WpDieHandler` | `wp_die()` | エラーページまたは JSON |
| `FatalErrorHandler` | 致命的な PHP エラー | エラーページ |
| `RedirectHandler` | `wp_redirect()` | 中間ページ |

## 例外

`ExceptionHandler` は、`set_exception_handler()` でキャッチされなかった例外を受け取り、エラーページを表示します。エラーページの内容は次のとおりです。

- 例外のクラス名、コード、メッセージ
- スタックトレース。各フレームにファイル、行、引数と、該当行の前後 10 行のコードを表示する
- 前の例外（previous exception）
- 例外とスタックトレースをテキストでコピーするボタン
- デバッグツールバー。コンストラクタに `ToolbarRenderer` と `Profile` を渡した場合に表示する

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\ErrorHandler\ErrorRenderer;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;

$config = new DebugConfig(enabled: true);
$renderer = new ErrorRenderer();
$handler = new ExceptionHandler($renderer, $config);

// PHP 例外ハンドラーとして登録
$handler->register();

// Routing コンポーネントの wppack_routing_exception アクションにもフック可能
add_action('wppack_routing_exception', [$handler, 'onRoutingException']);
```

`DebugConfig::isAccessAllowed()` が `false` の場合は、以前に登録されていた例外ハンドラーに渡します。登録されていない場合は、例外を再度スローします。

## wp_die()

`WpDieHandler` は、`wp_die()` の種類に応じて次のフィルターで処理を置き換えます。

| フィルター | 応答 |
|---|---|
| `wp_die_handler` | 例外と同じ形式のエラーページ |
| `wp_die_ajax_handler` | JSON |
| `wp_die_json_handler` | JSON |

JSON のキーは `error`、`message`、`status`、`wp_error_codes`、`file`、`line` です。

エラーページには、`wp_die()` を呼び出したファイルと行を表示します。`WP_Error` を渡した場合は、エラーコードとデータに加えて、`WP_Error` を生成した箇所を前の例外として表示します。

`DebugConfig::isAccessAllowed()` が `false` の場合と、`wp_send_json()` の終了処理では、元のハンドラーを呼び出します。

## 致命的なエラー

`FatalErrorHandler` は、`E_ERROR`、`E_PARSE`、`E_CORE_ERROR`、`E_COMPILE_ERROR`、`E_USER_ERROR` をシャットダウン時に検出し、エラーページを表示します。WordPress の `WP_Fatal_Error_Handler` の代わりに使用するクラスで、`fatal-error-handler.php` ドロップインの戻り値として WordPress に渡されます。

## リダイレクト

`RedirectHandler` は、`wp_redirect` フィルター（優先度 `PHP_INT_MAX`）でリダイレクトを停止し、中間ページを表示します。フォームの送信後にリダイレクトする処理など、通常は画面に表示されないリクエストの情報を確認できます。

- 「Follow redirect」リンクを選択すると、リダイレクト先に移動します。`http` と `https` 以外のスキームは、リンクとして表示しません。
- コンストラクタに `ToolbarRenderer` と `Profile` を渡すと、中間ページにツールバーを表示します。
- `DebugConfig::shouldShowToolbar()` が `false` の場合と、WP-CLI などの CLI では、中間ページを表示しません。

## プラグインの読み込み中のエラー

`fatal-error-handler.php` ドロップインは、`mu-plugins` の読み込みより前に実行されます。プラグインの読み込み中や DI コンテナのコンパイル中に発生した例外も、エラーページに表示できます。

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    dropin["fatal-error-handler.php<br/>DI コンテナなしで ExceptionHandler などを登録する"]
    dropin --> load["mu-plugins とプラグインの読み込み、DI コンテナのコンパイル"]
    load --> boot["DebugPlugin::boot()<br/>DI コンテナの ExceptionHandler などに置き換える"]
```

ドロップインが登録するものは次のとおりです。

| クラス | 登録方法 |
|---|---|
| `ExceptionHandler` | `set_exception_handler()`。ツールバーは表示しない |
| `WpErrorDataCollector` | `wp_error_added` アクション。DI コンテナの起動前に生成された `WP_Error` も記録する |
| `ErrorLogInterceptor` | `wppack/logger` がある場合に、[`error_log()` の出力を収集](../logger/error-log.md)する |
| `FatalErrorHandler` | ドロップインの戻り値 |

ドロップインは、`WP_DEBUG` が `true` の場合だけ処理を行います。この段階で確認するのは IP アドレス（`127.0.0.1` と `::1`）だけで、ロールは確認しません。

## 例外の情報を取得する

エラーページが使用する `FlattenException` は、例外を表示用の情報に変換します。

```php
use WPPack\Component\Debug\ErrorHandler\FlattenException;

$flat = FlattenException::createFromThrowable($exception);

$flat->getClass();      // 例外クラス名
$flat->getMessage();    // メッセージ
$flat->getFile();       // ファイルパス
$flat->getLine();       // 行番号
$flat->getStatusCode(); // HTTP ステータスコード（HttpException 対応）
$flat->getTrace();      // コードコンテキスト付きトレース
$flat->getChain();      // 例外自身から始まる Previous exception チェーン
$flat->toPlainText(fn(string $path): string => $path); // プレーンテキスト表現（引数はパスの短縮処理）
```
