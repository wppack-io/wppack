# Mime

[English](../../../components/mime/README.md) | 日本語

ファイルの MIME タイプを判定し、拡張子と MIME タイプを相互に変換するコンポーネントです。WordPress の関数を使用し、WordPress が対応していない形式は、独自の対応表と PHP の `finfo` で判定します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ファイルの MIME タイプを判定する | このページの [MIME タイプを判定する](#mime-タイプを判定する) |
| アップロードされたファイルを検証する | このページの[ファイルを検証する](#ファイルを検証する) |
| 拡張子と MIME タイプを変換する | このページの[拡張子と MIME タイプを変換する](#拡張子と-mime-タイプを変換する) |
| 判定の方法を追加する | このページの[判定方法を追加する](#判定方法を追加する) |
| 使用する WordPress 関数を調べる | このページの[リファレンス](#リファレンス) |

## インストール

```bash
composer require wppack/mime
```

## MIME タイプを判定する

```php
use WPPack\Component\Mime\MimeTypes;

$mimeTypes = MimeTypes::getDefault();

$mimeTypes->guessMimeType('/path/to/image.png'); // 'image/png'
```

判定できない場合は、`null` を返します。WordPress が許可している拡張子のファイルは、内容を読み取らず、拡張子だけで判定します。内容と拡張子が一致するかどうかは、`validateFile()` で確認します。

## ファイルを検証する

ファイルの内容とファイル名が一致し、WordPress が許可している形式かどうかを確認します。

```php
$info = $mimeTypes->validateFile('/tmp/upload.tmp', 'photo.jpg');

if ($info->isValid()) {
    echo $info->extension;      // 'jpg'
    echo $info->mimeType;       // 'image/jpeg'
    echo $info->properFilename; // 修正後のファイル名。修正が不要な場合は null
}
```

アップロードを許可している MIME タイプは、`getAllowedMimeTypes()` で取得します。`upload_mimes` フィルターが適用されます。

```php
$mimeTypes->getAllowedMimeTypes();        // ['jpg|jpeg|jpe' => 'image/jpeg', ...]
$mimeTypes->getAllowedMimeTypes($userId); // ユーザーを指定する
```

## 拡張子と MIME タイプを変換する

```php
// MIME タイプから拡張子を取得する
$mimeTypes->getExtensions('image/jpeg'); // ['jpg', 'jpeg', 'jpe']

// 拡張子から MIME タイプを取得する
$mimeTypes->getMimeTypes('jpg'); // ['image/jpeg']

// 拡張子からファイルの種類（image、audio、video、document など）を取得する
$mimeTypes->getExtensionType('mp4');  // 'video'
$mimeTypes->getExtensionType('docx'); // 'document'
```

## MIME タイプの文字列をサニタイズする

```php
$mimeTypes->sanitize('image/<jpeg>'); // 'image/jpeg'
```

使用できない文字だけを取り除きます。`; charset=utf-8` のようなパラメータは、事前に取り除いてください。

## 判定方法を追加する

`MimeTypeGuesserInterface` を実装し、`registerGuesser()` で登録します。`null` を返すと、次の方法で判定します。

```php
use WPPack\Component\Mime\MimeTypeGuesserInterface;
use WPPack\Component\Mime\MimeTypes;

final class CustomGuesser implements MimeTypeGuesserInterface
{
    public function isGuesserSupported(): bool
    {
        return true;
    }

    public function guessMimeType(string $path): ?string
    {
        return str_ends_with($path, '.custom') ? 'application/x-custom' : null;
    }
}

MimeTypes::getDefault()->registerGuesser(new CustomGuesser());
```

最後に登録したものが、最初に呼び出されます。`new MimeTypes([new CustomGuesser()])` のように、コンストラクタで渡すこともできます。

標準では、次の順に判定します。

| 順序 | クラス | 判定方法 |
|---|---|---|
| 1 | `WordPressMimeTypeGuesser` | `wp_check_filetype()` で、拡張子から判定する。WordPress が許可している形式だけに対応する。WordPress の読み込み前は使用しない |
| 2 | `ExtensionMimeTypeGuesser` | 独自の対応表で、拡張子から判定する |
| 3 | `FileinfoMimeTypeGuesser` | PHP の `finfo` で、ファイルの内容から判定する |

## DI コンテナに登録する

`MimeServiceProvider` は、`MimeTypes` と、そのエイリアスの `MimeTypesInterface`、`MimeTypeGuesserInterface` を登録します。コンテナが作成した `MimeTypes` は、`MimeTypes::getDefault()` でも取得できます。

独自の判定方法を追加するには、`RegisterMimeTypeGuessersPass` を追加し、サービスに `mime.mime_type_guesser` タグを付けます。

```php
use WPPack\Component\Mime\DependencyInjection\MimeServiceProvider;
use WPPack\Component\Mime\DependencyInjection\RegisterMimeTypeGuessersPass;

$builder->addServiceProvider(new MimeServiceProvider());
$builder->addCompilerPass(new RegisterMimeTypeGuessersPass());
$builder->register(CustomGuesser::class)->addTag('mime.mime_type_guesser');
```

## リファレンス

`MimeTypes` のメソッドが使用する WordPress 関数です。WordPress の読み込み前に使用できるのは、`guessMimeType()` だけです。

| メソッド | WordPress 関数 | WordPress が対応していない場合 |
|---|---|---|
| `guessMimeType($path)` | `wp_check_filetype()` | 独自の対応表と `finfo` で判定する |
| `getExtensions($mimeType)` | `wp_get_mime_types()` | 独自の対応表を使用する。対応表にもない場合は、空の配列を返す |
| `getMimeTypes($extension)` | `wp_get_mime_types()` | 独自の対応表を使用する。対応表にもない場合は、空の配列を返す |
| `getAllowedMimeTypes($userId = null)` | `get_allowed_mime_types()` | なし |
| `getExtensionType($extension)` | `wp_ext2type()` | `null` を返す |
| `validateFile($filePath, $filename)` | `wp_check_filetype_and_ext()` | `isValid()` が `false` を返す |
| `sanitize($mimeType)` | `sanitize_mime_type()` | なし |
