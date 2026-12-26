# Filesystem Named Hook アトリビュート

[English](../../../components/hook/filesystem.md) | 日本語

ファイルシステムとアップロード先のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Filesystem\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[FilesystemMethodFilter]` | `filesystem_method` | ファイルシステムの接続方式を選択する |
| `#[FilesystemMethodFileFilter]` | `filesystem_method_file` | 接続方式のクラスを定義するファイルを変更する |
| `#[UploadDirFilter]` | `upload_dir` | アップロード先のパスと URL を変更する |
| `#[WpUniqueFilenameFilter]` | `wp_unique_filename` | 重複しないファイル名を変更する |
| `#[WpHandleSideloadPrefilterFilter]` | `wp_handle_sideload_prefilter` | サイドロードするファイルを検証する |
| `#[PreWpUniqueFilenameFileListFilter]` | `pre_wp_unique_filename_file_list` | 重複の確認に使用するファイルの一覧を差し替える |
| `#[WpDeleteFileFilter]` | `wp_delete_file` | 削除するファイルのパスを変更する |
| `#[FileIsDisplayableImageFilter]` | `file_is_displayable_image` | 表示できる画像かどうかを判定する |
| `#[WpUploadBitsFilter]` | `wp_upload_bits` | `wp_upload_bits()` に渡されたファイルのデータを変更する |
| `#[LoadImageToEditPathFilter]` | `load_image_to_edit_path` | 画像エディターが読み込む画像のパスを変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFileFilter;
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFilter;
use WPPack\Component\Hook\Attribute\Filesystem\Filter\UploadDirFilter;
use WPPack\Component\Hook\Attribute\Filesystem\Filter\WpUniqueFilenameFilter;

final class FilesystemSubscriber
{
    #[FilesystemMethodFilter]
    public function selectMethod(
        string|false $method,
        array|false $args,
        string|false $context,
        bool $allowRelaxedFileOwnership,
    ): string|false {
        return defined('WP_LOCAL_DEV') && WP_LOCAL_DEV ? 'direct' : $method;
    }

    #[FilesystemMethodFileFilter]
    public function selectMethodFile(string $file, string $method): string
    {
        return $file;
    }

    #[UploadDirFilter]
    public function useCdn(array $uploads): array
    {
        $uploads['baseurl'] = 'https://cdn.example.com/uploads';

        return $uploads;
    }

    // $ext は先頭のドットを含む（例: ".png"）
    #[WpUniqueFilenameFilter]
    public function normalizeFilename(string $filename, string $ext, string $dir, ?callable $callback): string
    {
        $name = preg_replace('/[^a-z0-9_-]/', '-', strtolower(pathinfo($filename, PATHINFO_FILENAME)));
        $candidate = $name . strtolower($ext);

        // 既存のファイルと重複する場合は、WordPress が決めた名前を使用する
        return file_exists($dir . '/' . $candidate) ? $filename : $candidate;
    }
}
```
