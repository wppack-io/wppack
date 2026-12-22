# Filesystem Component

[English](../../../components/filesystem/README.md) | 日本語

**Package:** `wppack/filesystem`
**Namespace:** `WPPack\Component\Filesystem\`
**Category:** Substrate (Runtime)

WordPress のファイル操作をモダンなオブジェクト指向 API でラップするコンポーネントです。`WP_Filesystem_Base` を DI 注入可能にし、ファイルの読み書き・コピー・移動・削除などの基本操作、WordPress アップロードディレクトリの統合、Named Hook Attributes を提供します。

## インストール

```bash
composer require wppack/filesystem
```

## 基本コンセプト

### Before（従来の WordPress）

```php
// 従来の WordPress - WP_Filesystem の初期化が複雑
global $wp_filesystem;

if (!function_exists('WP_Filesystem')) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
}

WP_Filesystem();

if (!$wp_filesystem) {
    return new WP_Error('fs_unavailable', 'Filesystem not available');
}

$content = $wp_filesystem->get_contents('/path/to/file.txt');
$wp_filesystem->put_contents('/path/to/file.txt', $data, FS_CHMOD_FILE);
```

### After（WPPack）

```php
use WPPack\Component\Filesystem\Filesystem;

// DI コンテナから取得（WP_Filesystem_Base は必須）
$filesystem = $container->get(Filesystem::class);

$content = $filesystem->read('/path/to/file.txt');
$filesystem->write('/path/to/file.txt', $content);
```

DI コンテナでは、`WordPressServiceProvider` が提供する `WP_Filesystem_Base` をオートワイヤリングで注入できます：

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Filesystem\Filesystem;

$builder->addServiceProvider(new WordPressServiceProvider());
$builder->register(Filesystem::class)->autowire();
```

`Filesystem` を取得する前に `WP_Filesystem()` を呼び、グローバル変数 `$wp_filesystem` を初期化しておく必要があります。初期化されていなければ `RuntimeException` がスローされます。

## Filesystem クラス

`WP_Filesystem_Base` をラップし DI 注入可能にするサービスクラスです。`WP_Filesystem_Base` の注入は必須です。

### コンストラクタ

```php
use WPPack\Component\Filesystem\Filesystem;

// WP_Filesystem_Base を注入（必須）
$filesystem = new Filesystem($wp_filesystem);

// テスト環境では WP_Filesystem_Direct を使用
$filesystem = new Filesystem(new \WP_Filesystem_Direct(null));
```

第2引数に `WPPack\Component\Mime\MimeTypesInterface` を渡すと、`mimeType()` の判定方法を変更できます。省略時は `MimeTypes::getDefault()` を使います。

### ファイルの読み書き

```php
// 読み込み
$content = $filesystem->read('/path/to/file.txt');

// 書き込み
$filesystem->write('/path/to/file.txt', 'content');

// 追記
$filesystem->append('/path/to/file.txt', 'more content');
```

`read()` はファイルを読み込めなければ `null` を返します。

### 存在チェック

```php
$filesystem->exists('/path/to/file.txt');     // ファイルまたはディレクトリ
$filesystem->isFile('/path/to/file.txt');     // ファイルのみ
$filesystem->isDirectory('/path/to/dir');     // ディレクトリのみ
```

### 削除

```php
$filesystem->delete('/path/to/file.txt');            // ファイル削除
$filesystem->deleteDirectory('/path/to/dir');        // ディレクトリ再帰削除
```

### コピー・移動

```php
$filesystem->copy('/path/from.txt', '/path/to.txt');
$filesystem->move('/path/from.txt', '/path/to.txt');
```

コピー先・移動先が既に存在する場合は上書きせず、`false` を返します。

### ディレクトリ作成

```php
$filesystem->mkdir('/path/to/new-dir');
$filesystem->mkdir('/path/to/a/b/c', recursive: true);
```

### パーミッション

```php
$filesystem->chmod('/path/to/file.txt', 0644);
```

### ファイル情報

```php
$size = $filesystem->size('/path/to/file.txt');           // バイト数
$mtime = $filesystem->lastModified('/path/to/file.txt');  // UNIX タイムスタンプ
$mime = $filesystem->mimeType('/path/to/file.txt');       // MIME タイプ
```

いずれも、取得できなければ `null` を返します。

### ディレクトリ一覧

```php
$files = $filesystem->files('/path/to/directory');           // ファイル名のみ
$dirs = $filesystem->directories('/path/to/directory');      // ディレクトリ名のみ
$all = $filesystem->listContents('/path/to/directory');      // 全エントリ
$all = $filesystem->listContents('/path/to/dir', recursive: true);  // 再帰
```

結果は名前順です。再帰した場合は、`sub/file.txt` のように `$directory` からの相対パスを返します。ディレクトリを読み込めなければ空の配列を返します。

### メソッドリファレンス

| メソッド | 戻り値 | 説明 |
|---------|--------|------|
| `read(string $path)` | `?string` | ファイル読み込み |
| `write(string $path, string $content)` | `bool` | ファイル書き込み |
| `append(string $path, string $content)` | `bool` | 追記 |
| `exists(string $path)` | `bool` | 存在チェック |
| `isFile(string $path)` | `bool` | ファイル判定 |
| `isDirectory(string $path)` | `bool` | ディレクトリ判定 |
| `delete(string $path)` | `bool` | ファイル削除 |
| `deleteDirectory(string $path)` | `bool` | ディレクトリ再帰削除 |
| `copy(string $source, string $dest)` | `bool` | コピー |
| `move(string $source, string $dest)` | `bool` | 移動 |
| `mkdir(string $path, bool $recursive = false)` | `bool` | ディレクトリ作成 |
| `chmod(string $path, int $mode)` | `bool` | パーミッション変更 |
| `size(string $path)` | `?int` | サイズ取得 |
| `lastModified(string $path)` | `?int` | 更新日時取得 |
| `mimeType(string $path)` | `?string` | MIME タイプ取得 |
| `files(string $directory)` | `list<string>` | ファイル一覧 |
| `directories(string $directory)` | `list<string>` | ディレクトリ一覧 |
| `listContents(string $directory, bool $recursive = false)` | `list<string>` | 全コンテンツ一覧 |

## WordPress アップロードディレクトリ統合

`UploadPath` は `wp_upload_dir()` のラッパーで、DI 注入可能です。

```php
use WPPack\Component\Filesystem\WordPress\UploadPath;

$uploadPath = new UploadPath();

// WordPress アップロードベースパス
$basePath = $uploadPath->getBasePath();    // /var/www/html/wp-content/uploads
$baseUrl = $uploadPath->getBaseUrl();      // https://example.com/wp-content/uploads

// 年月ベースのサブディレクトリ
$currentPath = $uploadPath->getCurrentPath();  // /var/www/html/wp-content/uploads/2024/01
$currentUrl = $uploadPath->getCurrentUrl();    // https://example.com/wp-content/uploads/2024/01

// カスタムサブディレクトリ（自動作成）
$customPath = $uploadPath->subdir('exports');
// /var/www/html/wp-content/uploads/exports
```

`subdir()` に `..` またはヌルバイトを含む名前を渡すと、`InvalidArgumentException` がスローされます。

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — Filesystem](../hook/filesystem.md) を参照してください。

## テスト

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Filesystem\Filesystem;

class FileOperationsTest extends TestCase
{
    private Filesystem $filesystem;
    private string $testDir;

    protected function setUp(): void
    {
        // WP_Filesystem() が定義する定数。呼ばずに使う場合は自分で定義する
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

## 主要クラス

| クラス | 説明 |
|-------|------|
| `Filesystem` | `WP_Filesystem_Base` DI ラッパー |
| `WordPress\UploadPath` | `wp_upload_dir()` DI ラッパー |

## 依存関係

### 必須
- **WordPress** - `WP_Filesystem_Base`（コンストラクタ注入）
- **Mime コンポーネント** - `mimeType()` の判定

### 推奨
- **Hook コンポーネント** - Named Hook Attributes 使用時
