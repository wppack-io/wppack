# DebugPlugin

[English](../../plugins/debug-plugin.md) | 日本語

WordPress の開発環境に、デバッグツールバーとエラーページを追加するプラグインです。[Debug コンポーネント](../components/debug/README.md)を、設定済みの状態で使用できるようにします。

| 目的 | ページ |
|---|---|
| ツールバーを表示する | [セットアップ](#セットアップ) |
| Docker やプロキシを使用する環境で表示する | [IP アドレスとロールを変更する](#ip-アドレスとロールを変更する) |
| ツールバーに表示される内容を調べる | [データコレクター](../components/debug/collectors.md) |
| 例外、`wp_die()`、致命的なエラー、リダイレクトの表示を調べる | [エラーページ](../components/debug/error-pages.md) |
| 独自のデータをツールバーに表示する | [独自のデータを表示する](#独自のデータを表示する) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。

```bash
composer require wppack/debug-plugin
```

`wp-config.php` で `WP_DEBUG` を `true` にし、環境タイプを `production` 以外にして、プラグインを有効化します。

```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_ENVIRONMENT_TYPE', 'local'); // または 'development' / 'staging'
```

環境タイプを指定しない場合、WordPress は `production` とみなすため、ツールバーもエラーページも表示されません。

環境タイプが `local` または `development` の場合と、開発モードが有効な場合は、`WP_DEBUG` を省略できます。WordPress が `WP_DEBUG` を `true` に定義します。この環境でデバッグ機能を無効にするには、`define('WP_DEBUG', false);` を指定します。

## 表示される条件

`WP_DEBUG` が `false` の場合、プラグインは何も登録しません。それ以外の場合も、次のすべてを満たすリクエストだけが対象です。

| 条件 | ツールバー、リダイレクトの中間ページ | エラーページ |
|---|---|---|
| 環境タイプが `production` ではない | 必要 | 必要 |
| リクエスト元の IP アドレスが許可されている（デフォルト: `127.0.0.1` と `::1`） | 必要 | 必要 |
| ユーザーが許可されたロールを持つ（デフォルト: `administrator`） | 必要 | 必要 |
| Ajax、WP-Cron、REST API のリクエストではない | 必要 | — |

## IP アドレスとロールを変更する

Docker やプロキシを使用する環境では、`REMOTE_ADDR` が `127.0.0.1` 以外の IP アドレスになります。独自のプラグインの `register()` で、`DebugConfig` を登録し直してください。DebugPlugin より後に登録されたプラグインの定義が使用されます。

```php
use WPPack\Component\Debug\DebugConfig;

$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true)
    ->setArgument('$ipWhitelist', ['127.0.0.1', '::1', '172.18.0.1'])
    ->setArgument('$roleWhitelist', ['administrator']);
```

引数は[設定する](../components/debug/README.md#設定する)を参照してください。

## 独自のデータを表示する

[カスタムコレクター](../components/debug/collectors.md#カスタムコレクターの作成)を作成し、独自のプラグインの `register()` でサービスとして登録します。

```php
$builder->register(ApiCallsDataCollector::class);
```

## fatal-error-handler.php ドロップイン

プラグインを有効化すると、`wp-content/fatal-error-handler.php` が作成されます。このドロップインは、プラグインの読み込み中の例外と、致命的な PHP エラーをエラーページに表示します（[仕組み](../components/debug/error-pages.md#プラグインの読み込み中のエラー)）。

- `wppack/debug` のファイルへのシンボリックリンクを作成します。作成できない環境ではコピーします。
- 同じ名前のファイルがすでにある場合と、`wp-content` に書き込めない場合は、作成しません。
- `WP_DEBUG` が `true` の場合だけ動作します。
- 許可する IP アドレスは `127.0.0.1` と `::1` だけです。`DebugConfig` の変更は適用されません。ログイン中のユーザーを判定できない段階で動作するため、ロールは確認しません。
- プラグインを無効化すると削除されます。WPPack が作成したファイルだけが対象です。

## プラグインが登録する内容

| 対象 | 内容 |
|---|---|
| サービス | `DebugServiceProvider` と `LoggerServiceProvider` のサービス、`logger.debug` チャンネル。`DebugConfig` は `enabled` と `showToolbar` を `true` にして登録する |
| コンパイラーパス | `RegisterLoggerPass`、`RegisterHookSubscribersPass` と、[Debug のコンパイラーパス](../components/debug/reference.md#コンパイラーパス) |
| フックとハンドラー | `ToolbarSubscriber`、`RedirectHandler`、`ExceptionHandler`、`WpDieHandler` |

## 関連ドキュメント

- [Debug コンポーネント](../components/debug/README.md)
- [Logger との連携](../components/debug/logger.md): ログと PHP エラーの表示
- [ツールバー](../components/debug/toolbar.md): 独自のパネル、Debug Bar の拡張の表示
