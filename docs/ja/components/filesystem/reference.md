# Filesystem リファレンス

[English](../../../components/filesystem/reference.md) | 日本語

クラスとメソッドの一覧です。使い方は [Filesystem](README.md) を参照してください。

## Filesystem

`WPPack\Component\Filesystem\Filesystem`

### コンストラクタ

| 引数 | 型 | 説明 |
|---|---|---|
| `wpFilesystem` | `\WP_Filesystem_Base` | ファイルの操作に使用するオブジェクト |
| `mimeTypes` | `?MimeTypesInterface` | `mimeType()` の判定に使用するオブジェクト（`wppack/mime`）。省略時は `MimeTypes::getDefault()` |

### メソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `read(string $path)` | `?string` | ファイルを読み込む |
| `write(string $path, string $content)` | `bool` | ファイルに書き込む |
| `append(string $path, string $content)` | `bool` | ファイルに追記する |
| `exists(string $path)` | `bool` | 存在を確認する |
| `isFile(string $path)` | `bool` | ファイルかどうかを確認する |
| `isDirectory(string $path)` | `bool` | ディレクトリかどうかを確認する |
| `delete(string $path)` | `bool` | ファイルを削除する |
| `deleteDirectory(string $path)` | `bool` | ディレクトリを再帰的に削除する |
| `copy(string $source, string $dest)` | `bool` | コピーする |
| `move(string $source, string $dest)` | `bool` | 移動する |
| `mkdir(string $path, bool $recursive = false)` | `bool` | ディレクトリを作成する |
| `chmod(string $path, int $mode)` | `bool` | パーミッションを変更する |
| `size(string $path)` | `?int` | サイズを取得する |
| `lastModified(string $path)` | `?int` | 更新日時を取得する |
| `mimeType(string $path)` | `?string` | MIME タイプを取得する |
| `files(string $directory)` | `list<string>` | ファイルの一覧を取得する |
| `directories(string $directory)` | `list<string>` | ディレクトリの一覧を取得する |
| `listContents(string $directory, bool $recursive = false)` | `list<string>` | ファイルとディレクトリの一覧を取得する |

## UploadPath

`WPPack\Component\Filesystem\WordPress\UploadPath`

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `getBasePath()` | `string` | アップロードディレクトリのパス |
| `getBaseUrl()` | `string` | アップロードディレクトリの URL |
| `getCurrentPath()` | `string` | 年月のサブディレクトリのパス |
| `getCurrentUrl()` | `string` | 年月のサブディレクトリの URL |
| `subdir(string $name)` | `string` | 独自のサブディレクトリのパス。存在しない場合は作成する |
