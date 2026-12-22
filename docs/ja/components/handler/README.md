# Handler

[English](../../../components/handler/README.md) | 日本語

モダン PHP リクエストハンドラー。WordPress のフロントコントローラーとして、リクエストルーティング・静的ファイル配信・セキュリティチェックを一元管理する。

## インストール

```bash
composer require wppack/handler
```

## 概要

Symfony の `public/index.php` のように、シンプルなフロントコントローラーパターンを実現する:

```php
// web/index.php
use WPPack\Component\Handler\Handler;

require dirname(__DIR__) . '/vendor/autoload.php';

$result = (new Handler())->run();
if ($result !== null) {
    require $result;
}
```

`run()` メソッドが以下のライフサイクルを一貫して管理する:

1. 環境セットアップ（Lambda ディレクトリ作成等）
2. Request がなければ `createFromGlobals()` で生成
3. プロセッサチェーンによるリクエスト処理
4. 静的ファイルやリダイレクトは即座にレスポンス送信し `null` を返す
5. PHP ファイルの場合は `$_SERVER` 変数を準備
6. Kernel が利用可能なら `Kernel::create($request)` で Request を引き渡し
7. 解決されたファイルパスを返す — 呼び出し元がグローバルスコープで `require` する

処理中の例外は `run()` が捕捉し、レスポンスを送信して `null` を返す。`SecurityException` は 403、`FileNotFoundException` は 404、その他の `Exception` は 500 になる。500 の場合は、`Handler` の第2引数に渡した PSR-3 ロガーにエラーを記録する:

```php
$handler = new Handler($config, $logger);
```

## プロセッサチェーン

リクエストは以下の順序で処理される:

| 順序 | プロセッサ | 役割 |
|------|-----------|------|
| 1 | `SecurityProcessor` | パス検証・攻撃ブロック |
| 2 | `MultisiteProcessor` | マルチサイト URL 書き換え |
| 3 | `TrailingSlashProcessor` | ディレクトリ末尾スラッシュリダイレクト |
| 4 | `DirectoryProcessor` | ディレクトリ → インデックスファイル解決 |
| 5 | `StaticFileProcessor` | 静的ファイル配信（MIME 型自動判定） |
| 6 | `PhpFileProcessor` | PHP ファイル直接リクエスト |
| 7 | `WordPressProcessor` | WordPress index.php フォールバック |

各プロセッサは `ProcessorInterface` を実装し、以下のいずれかを返す:

- `Response` — レスポンスを即座に送信し、チェーンを停止
- `Request` — 変更されたリクエストを次のプロセッサに渡す
- `false` — チェーンを停止し、レスポンスを送信しない（サーバーに委譲。例: PHP 内蔵サーバーの静的ファイル直接配信）
- `null` — 現在のリクエストのまま次のプロセッサに進む

> [!NOTE]
> `run()` は WordPress の読み込み前に実行されるため、`StaticFileProcessor` は MIME 型を拡張子から判定し、知らない拡張子のときだけ `finfo` で内容から判定する。PHP 内蔵サーバー（ファイル配信をサーバーに委譲する）以外の環境では、静的ファイルは Web サーバーや CDN から直接配信する。

## 設定

```php
use WPPack\Component\Handler\Configuration;

$config = new Configuration([
    'web_root'        => __DIR__,
    'wordpress_index' => '/index.php',
    'wp_directory'    => '/wp',
    'index_files'     => ['index.php', 'index.html', 'index.htm'],
    'multisite'       => true,       // デフォルトパターンで有効化
    'lambda'          => true,       // Lambda モード強制
    'security'        => [
        'allow_directory_listing' => false,
        'check_symlinks'         => true,
        'blocked_patterns'       => ['/\.git/', '/\.env/'],
    ],
]);
```

ドット記法で値にアクセス可能: `$config->get('security.check_symlinks')`

| キー | デフォルト | 説明 |
|------|-----------|------|
| `web_root` | `getcwd()` | Web ルートディレクトリ |
| `wordpress_index` | `'/index.php'` | WordPress のエントリーポイント（Web ルートからのパス） |
| `wp_directory` | `'/wp'` | WordPress コアのディレクトリ。標準のプロセッサは参照しない |
| `index_files` | `['index.php', 'index.html', 'index.htm']` | ディレクトリのインデックスファイル |
| `multisite` | `false` | マルチサイトの URL 書き換え |
| `lambda` | 自動検出 | Lambda モード |
| `security.allow_directory_listing` | `false` | インデックスファイルの無いディレクトリの一覧を表示する |
| `security.check_symlinks` | `true` | ファイルの実パスを解決して検証する |
| `security.blocked_patterns` | 下記 | 403 を返すパスの正規表現 |

`blocked_patterns` のデフォルトは `/\.git/`、`/\.env/`、`/\.htaccess/`、`/composer\.(json|lock)/`、`/wp-config\.php/`、`/readme\.(txt|html|md)/i`。指定するとデフォルトに追加されず、全体が置き換わる。パターンは URL デコードしたパスに適用されるため、`/%2eenv` も `/.env` と同じく拒否される。

## マルチサイト

### シンプルモード

```php
$config = new Configuration(['multisite' => true]);
// デフォルトパターン: #^/[_0-9a-zA-Z-]+(/wp-.*)#
// デフォルトの置換:   /wp$1
```

### カスタムパターン

```php
$config = new Configuration([
    'multisite' => [
        'enabled' => true,
        'pattern' => '#^/sites/([^/]+)(/wp-.*)#',
        'replacement' => '/wp$2',
    ],
]);
```

## Lambda サポート

Lambda 環境は自動検出される（`$_ENV` の `AWS_LAMBDA_FUNCTION_NAME`、`LAMBDA_TASK_ROOT`、`_HANDLER` のいずれか）。`run()` の開始時に `/tmp/uploads`、`/tmp/cache`、`/tmp/sessions` を自動作成する。

```php
// 手動制御
$config = new Configuration([
    'lambda' => [
        'enabled' => true,
        'directories' => ['/tmp/uploads', '/tmp/cache'],
    ],
]);
```

## Kernel 統合

`wppack/kernel` がインストールされている場合、Handler は WordPress ファイルを `require` する前に `Kernel::create($request)` を呼び出す。Kernel は `boot()` 時にこの Request を再利用し、`createFromGlobals()` の再実行を避ける。

## カスタムプロセッサ

```php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;
use WPPack\Component\Handler\Processor\ProcessorInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;

class MaintenanceProcessor implements ProcessorInterface
{
    public function process(Request $request, Configuration $config): Request|Response|false|null
    {
        if (file_exists($config->get('web_root') . '/.maintenance')) {
            return new Response('メンテナンス中です', 503);
        }
        return null;
    }
}

$handler = new Handler($config);
$handler->addProcessor(new MaintenanceProcessor(), priority: 1);
```

`priority` はチェーン内の挿入位置（0 始まり）。`0` は先頭、`1` は `SecurityProcessor` の直後になる。デフォルトの `100` では末尾（`WordPressProcessor` の後）に追加される。

## セキュリティ

- ディレクトリトラバーサル防止（`../`、エンコード済みパターン）
- Null バイトインジェクション防止
- Web ルート外のパスの拒否（Web ルート内に置かれたシンボリックリンクは、リンク先が外にあっても許可される）
- 設定可能なブロックパターン（`.git`、`.env`、`wp-config.php` 等）

違反したリクエストには 403 を返す。

## 依存関係

- `wppack/http-foundation` — Request/Response
- `wppack/mime` — MIME 型判定
- `psr/log` — ロギング
- `wppack/kernel`（suggest）— Kernel 初期化

## 関連ドキュメント

- [API リファレンス](../../../../src/Component/Handler/docs/API.md)
- [名前空間実行モデル](../../../../src/Component/Handler/docs/NAMESPACE_EXECUTION.md)
- [テスト](../../../../src/Component/Handler/docs/TESTING.md)
