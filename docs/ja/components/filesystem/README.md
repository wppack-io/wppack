# Filesystem

[English](../../../components/filesystem/README.md) | 日本語

WordPress の `WP_Filesystem` を使用して、ファイルの読み書き、コピー、移動、削除などを行うコンポーネントです。`WP_Filesystem_Base` と `wp_upload_dir()` をクラスとして扱えるため、DI コンテナから注入できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[ファイルを読み書きする](#ファイルを読み書きする) |
| DI コンテナに登録する | このページの [DI コンテナに登録する](#di-コンテナに登録する) |
| コピー、移動、削除、一覧の取得などを行う | このページの[ファイルとディレクトリの操作](#ファイルとディレクトリの操作) |
| アップロードディレクトリのパスを取得する | このページの[アップロードディレクトリ](#アップロードディレクトリ) |
| テストを作成する | このページの[テストする](#テストする) |
| ファイル関連のフックをアトリビュートで登録する | [Hook の Filesystem](../hook/filesystem.md) |
| メソッドの一覧を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/filesystem
```

## ファイルを読み書きする

`WP_Filesystem()` を呼び出してグローバル変数 `$wp_filesystem` を初期化し、`Filesystem` に渡します。

```php
use WPPack\Component\Filesystem\Filesystem;

require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();

$filesystem = new Filesystem($GLOBALS['wp_filesystem']);

$filesystem->write('/path/to/file.txt', 'content');
$filesystem->append('/path/to/file.txt', 'more content');

$content = $filesystem->read('/path/to/file.txt');
```

`read()` は、ファイルを読み込めない場合に `null` を返します。

## DI コンテナに登録する

`WordPressServiceProvider` が、`$wp_filesystem` を `WP_Filesystem_Base` として登録します。`Filesystem` には、オートワイヤリングで注入されます。

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Filesystem\Filesystem;

$builder->addServiceProvider(new WordPressServiceProvider());
$builder->register(Filesystem::class)->autowire();
```

`Filesystem` を取得する前に、`WP_Filesystem()` を呼び出してください。`$wp_filesystem` が初期化されていない場合は、`RuntimeException` がスローされます。

## ファイルとディレクトリの操作

### 存在を確認する

```php
$filesystem->exists('/path/to/file.txt');     // ファイルまたはディレクトリ
$filesystem->isFile('/path/to/file.txt');     // ファイルのみ
$filesystem->isDirectory('/path/to/dir');     // ディレクトリのみ
```

### コピー、移動、削除

```php
$filesystem->copy('/path/from.txt', '/path/to.txt');
$filesystem->move('/path/from.txt', '/path/to.txt');

$filesystem->delete('/path/to/file.txt');
$filesystem->deleteDirectory('/path/to/dir'); // 中のファイルも削除
```

コピー先または移動先がすでに存在する場合は、上書きせずに `false` を返します。

### ディレクトリの作成とパーミッション

```php
$filesystem->mkdir('/path/to/new-dir');
$filesystem->mkdir('/path/to/a/b/c', recursive: true);

$filesystem->chmod('/path/to/file.txt', 0644);
```

### ファイルの情報を取得する

```php
$size = $filesystem->size('/path/to/file.txt');           // バイト数
$mtime = $filesystem->lastModified('/path/to/file.txt');  // UNIX タイムスタンプ
$mime = $filesystem->mimeType('/path/to/file.txt');       // MIME タイプ
```

いずれも、取得できない場合は `null` を返します。

### ディレクトリの一覧を取得する

```php
$files = $filesystem->files('/path/to/dir');            // ファイル名のみ
$dirs = $filesystem->directories('/path/to/dir');       // ディレクトリ名のみ
$all = $filesystem->listContents('/path/to/dir');       // 両方
$all = $filesystem->listContents('/path/to/dir', recursive: true);
```

結果は名前順です。`recursive: true` を指定すると、`sub/file.txt` のように、指定したディレクトリからの相対パスを返します。ディレクトリを読み込めない場合は、空の配列を返します。

## アップロードディレクトリ

`UploadPath` は、`wp_upload_dir()` の値を返します。

```php
use WPPack\Component\Filesystem\WordPress\UploadPath;

$uploadPath = new UploadPath();

$uploadPath->getBasePath();     // /var/www/html/wp-content/uploads
$uploadPath->getBaseUrl();      // https://example.com/wp-content/uploads

// 年月のサブディレクトリ
$uploadPath->getCurrentPath();  // /var/www/html/wp-content/uploads/2024/01
$uploadPath->getCurrentUrl();   // https://example.com/wp-content/uploads/2024/01

// 独自のサブディレクトリ。存在しない場合は作成される
$uploadPath->subdir('exports'); // /var/www/html/wp-content/uploads/exports
```

`subdir()` に `..` またはヌルバイトを含む名前を渡すと、`InvalidArgumentException` がスローされます。

## テストする

テストでは、`WP_Filesystem_Direct` を使用します。

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Filesystem\Filesystem;

class FileOperationsTest extends TestCase
{
    private Filesystem $filesystem;
    private string $testDir;

    protected function setUp(): void
    {
        // WP_Filesystem() が定義する定数。呼び出さない場合は定義が必要
        if (!defined('FS_CHMOD_DIR')) {
            define('FS_CHMOD_DIR', 0755);
        }
        if (!defined('FS_CHMOD_FILE')) {
            define('FS_CHMOD_FILE', 0644);
        }

        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

        $this->filesystem = new Filesystem(new \WP_Filesystem_Direct(null));
        $this->testDir = sys_get_temp_dir() . '/wppack_test_' . uniqid();
        mkdir($this->testDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory($this->testDir);
    }

    public function testWriteAndRead(): void
    {
        $path = $this->testDir . '/test.txt';

        $this->assertTrue($this->filesystem->write($path, 'Hello'));
        $this->assertSame('Hello', $this->filesystem->read($path));
    }
}
```
