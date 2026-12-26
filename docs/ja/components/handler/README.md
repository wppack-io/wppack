# Handler

[English](../../../components/handler/README.md) | 日本語

WordPress のフロントコントローラーとして動作するコンポーネントです。すべてのリクエストを 1 つの PHP ファイルで受け取り、パスの検証、静的ファイルの配信、WordPress の読み込みを行います。

```mermaid
flowchart LR
    request["リクエスト"] --> handler["Handler"]
    handler -->|"静的ファイル、リダイレクト、エラー"| response["レスポンスを送信"]
    handler -->|"PHP ファイル、WordPress の URL"| path["ファイルパスを返す"] --> wp["呼び出し元が require"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| フロントコントローラーを作成する | このページの[フロントコントローラーを作成する](#フロントコントローラーを作成する) |
| Web ルートや拒否するパスを設定する | このページの[設定](#設定) |
| サブディレクトリ型のマルチサイトで使用する | このページの[マルチサイト](#マルチサイト) |
| AWS Lambda で実行する | このページの [AWS Lambda](#aws-lambda) |
| 独自の処理を追加する、処理の順序を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/handler
```

## フロントコントローラーを作成する

WordPress を `web/wp/` に配置した場合の例です。Web サーバーは、リクエストを `web/handler.php` に転送するように設定します。

```php
// web/handler.php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
]);

$result = (new Handler($config))->run();
if ($result !== null) {
    require $result;
}
```

`run()` は、実行する PHP ファイルのパスを返します。WordPress をグローバルスコープで読み込むため、`require` は関数の外で実行します。レスポンスを送信済みの場合と、ファイルの配信をサーバーに委譲する場合は、`null` を返します。

> [!NOTE]
> PHP 内蔵サーバーでは、静的ファイルの配信をサーバーに委譲します。それ以外の環境では、静的ファイルを Web サーバーや CDN から直接配信してください。

## エラーを記録する

処理中に例外が発生すると、`run()` はエラーのレスポンスを送信し、`null` を返します。

| 例外 | ステータスコード |
|---|---|
| `SecurityException` | 403 |
| `FileNotFoundException` | 404 |
| その他の `Exception` | 500 |

500 の場合は、`Handler` の第 2 引数に渡した PSR-3 ロガーにエラーを記録します。

```php
$handler = new Handler($config, $logger);
```

## 設定

`Configuration` に配列で指定します。

```php
use WPPack\Component\Handler\Configuration;

$config = new Configuration([
    'web_root' => __DIR__,
    'wordpress_index' => '/wp/index.php',
    'index_files' => ['index.php', 'index.html'],
    'security' => [
        'check_symlinks' => true,
        'blocked_patterns' => ['/\.git/', '/\.env/'],
    ],
]);

$config->get('security.check_symlinks'); // ドット記法で値を取得
```

| キー | デフォルト | 説明 |
|---|---|---|
| `web_root` | `getcwd()` | Web ルートディレクトリ |
| `wordpress_index` | `'/index.php'` | WordPress のエントリーポイント（Web ルートからのパス） |
| `wp_directory` | `'/wp'` | WordPress コアのディレクトリ。標準のプロセッサは参照しない |
| `index_files` | `['index.php', 'index.html', 'index.htm']` | ディレクトリのインデックスファイル |
| `multisite` | `false` | [マルチサイト](#マルチサイト)の URL の書き換え |
| `lambda` | 自動検出 | [Lambda](#aws-lambda) モード |
| `security.allow_directory_listing` | `false` | インデックスファイルがないディレクトリの一覧を表示する |
| `security.check_symlinks` | `true` | ファイルの実パスを解決して検証する |
| `security.blocked_patterns` | 下記 | 403 を返すパスの正規表現 |

`blocked_patterns` のデフォルトは次のとおりです。値を指定すると、デフォルトに追加されず、全体が置き換わります。

- `/\.git/`、`/\.env/`、`/\.htaccess/`
- `/composer\.(json|lock)/`、`/wp-config\.php/`
- `/readme\.(txt|html|md)/i`

パターンは、URL デコードしたパスに適用されます。`/%2eenv` も `/.env` と同じく拒否されます。

## マルチサイト

`multisite` を `true` にすると、サイトのパスを含む URL を、WordPress のディレクトリに書き換えます。たとえば `/site1/wp-admin/` は `/wp/wp-admin/` になります。

```php
$config = new Configuration(['multisite' => true]);
// パターン: #^/[_0-9a-zA-Z-]+(/wp-.*)#
// 置換:     /wp$1
```

URL の形式が異なる場合は、パターンと置換を指定します。

```php
$config = new Configuration([
    'multisite' => [
        'enabled' => true,
        'pattern' => '#^/sites/([^/]+)(/wp-.*)#',
        'replacement' => '/wp$2',
    ],
]);
```

## AWS Lambda

`$_ENV` に `AWS_LAMBDA_FUNCTION_NAME`、`LAMBDA_TASK_ROOT`、`_HANDLER` のいずれかがある場合は、Lambda 環境と判定します。Lambda 環境では、`run()` の開始時に `/tmp/uploads`、`/tmp/cache`、`/tmp/sessions` を作成します。

判定方法と作成するディレクトリは、設定で変更できます。`'lambda' => true` で常に有効、`'lambda' => false` で常に無効になります。

```php
$config = new Configuration([
    'lambda' => [
        'enabled' => true,
        'directories' => ['/tmp/uploads', '/tmp/cache'],
    ],
]);
```

## Kernel との連携

[Kernel](../kernel/README.md) がインストールされている場合、`run()` はファイルパスを返す前に `Kernel::create($request)` を呼び出します。Kernel はブート時にこの `Request` を使用し、`createFromGlobals()` を再度実行しません。
