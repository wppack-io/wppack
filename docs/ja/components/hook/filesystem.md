# Filesystem Named Hook アトリビュート

[English](../../../components/hook/filesystem.md) | 日本語

## Named Hook アトリビュート

> Named Hook を使用するサブスクライバーの推奨配置先: `src/Filesystem/Subscriber/`

### Filesystem Method フック

#### `#[FilesystemMethodFilter]`

**WordPress Hook:** `filesystem_method`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFilter;

final class FilesystemMethodSelector
{
    #[FilesystemMethodFilter(priority: 10)]
    public function selectFilesystemMethod(
        string|false $method,
        array|false $args,
        string|false $context,
        bool $allow_relaxed_file_ownership,
    ): string|false {
        if (defined('WP_LOCAL_DEV') && WP_LOCAL_DEV) {
            return 'direct';
        }

        return $method;
    }
}
```

#### `#[FilesystemMethodFileFilter]`

**WordPress Hook:** `filesystem_method_file`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFileFilter;

final class FilesystemDetectionCustomizer
{
    #[FilesystemMethodFileFilter(priority: 10)]
    public function customizeDetectionFile(string $file, string $method): string
    {
        return $file;
    }
}
```

### アップロードディレクトリフック

#### `#[UploadDirFilter]`

**WordPress Hook:** `upload_dir`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\UploadDirFilter;

final class UploadDirectoryManager
{
    #[UploadDirFilter(priority: 10)]
    public function customizeUploadDirectory(array $uploads): array
    {
        // 本番環境では CDN を使用
        if ($this->shouldUseCDN()) {
            $uploads['baseurl'] = 'https://cdn.example.com/uploads';
        }

        return $uploads;
    }
}
```

#### `#[WpUniqueFilenameFilter]`

**WordPress Hook:** `wp_unique_filename`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\WpUniqueFilenameFilter;

final class FilenameGenerator
{
    #[WpUniqueFilenameFilter(priority: 10)]
    public function generateUniqueFilename(
        string $filename,
        string $ext,
        string $dir,
        ?callable $unique_filename_callback,
    ): string {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $name = preg_replace('/[^a-z0-9_-]/', '-', strtolower($name));

        // $ext は先頭のドットを含む（例: ".png"）
        $candidate = $name . strtolower($ext);

        // 既存のファイルと重複する場合は WordPress が決めた名前を使う
        return file_exists($dir . '/' . $candidate) ? $filename : $candidate;
    }
}
```

## クイックリファレンス

```php
// Filesystem Method
#[FilesystemMethodFilter(priority: 10)]          // ファイルシステムメソッドの選択
#[FilesystemMethodFileFilter(priority: 10)]      // メソッドのクラスを定義するファイル

// アップロード管理
#[UploadDirFilter(priority: 10)]                 // アップロードパスの変更
#[WpUniqueFilenameFilter(priority: 10)]          // ユニークファイル名の生成
#[WpHandleSideloadPrefilterFilter(priority: 10)] // サイドロードバリデーション
#[PreWpUniqueFilenameFileListFilter(priority: 10)] // 重複チェックに使うファイル一覧の差し替え

// ファイル操作
#[WpDeleteFileFilter(priority: 10)]              // ファイル削除の制御
#[FileIsDisplayableImageFilter(priority: 10)]    // 表示可能画像のチェック

// パスフィルター
#[WpUploadBitsFilter(priority: 10)]              // アップロードファイルデータのフィルタリング
#[LoadImageToEditPathFilter(priority: 10)]       // 画像エディタパス

// 初期化
#[WpFilesystemInitAction(priority: 10)]          // WP_Filesystem 初期化
#[WpMkdirModeFilter(priority: 10)]               // mkdir パーミッション
```

`#[WpFilesystemInitAction]` は `WPPack\Component\Hook\Attribute\Filesystem\Action`、それ以外は `WPPack\Component\Hook\Attribute\Filesystem\Filter` 名前空間にあります。

> WordPress コアは `wp_filesystem_init` と `wp_mkdir_mode` を発火しません。
