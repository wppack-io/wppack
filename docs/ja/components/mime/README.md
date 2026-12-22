# Mime コンポーネント

[English](../../../components/mime/README.md) | 日本語

MIME 型の判定・拡張子マッピングを統一的に提供するコンポーネント。WordPress の MIME 関連関数を使い、WordPress が知らない型は静的マップと finfo で補う。

## インストール

```bash
composer require wppack/mime
```

## 概要

- ファイル名と内容からの MIME 型判定（WordPress / finfo）
- 拡張子 ↔ MIME 型の双方向マッピング
- WordPress `upload_mimes` フィルター対応のアップロード許可リスト
- ファイルタイプカテゴリ判定（image, audio, video, document 等）
- ファイル検証（コンテンツ + ファイル名の整合性チェック）
- MIME 型文字列のサニタイズ

## 基本的な使い方

### MIME 型の判定

```php
use WPPack\Component\Mime\MimeTypes;

$mimeTypes = MimeTypes::getDefault();

// ファイルの MIME 型を判定
$mimeType = $mimeTypes->guessMimeType('/path/to/image.png');
// => 'image/png'
```

WordPress が許可している拡張子のファイルは、内容を読まずに拡張子から判定する。内容と拡張子が一致するかを確かめるには `validateFile()` を使う。

### 拡張子 ↔ MIME 型の変換

```php
// MIME 型 → 拡張子
$extensions = $mimeTypes->getExtensions('image/jpeg');
// => ['jpg', 'jpeg', 'jpe']

// 拡張子 → MIME 型
$types = $mimeTypes->getMimeTypes('jpg');
// => ['image/jpeg']
```

### ファイルタイプカテゴリ

```php
$type = $mimeTypes->getExtensionType('mp4');
// => 'video'

$type = $mimeTypes->getExtensionType('docx');
// => 'document'
```

### ファイル検証

```php
$info = $mimeTypes->validateFile('/tmp/upload.tmp', 'photo.jpg');

if ($info->isValid()) {
    echo $info->extension;      // 'jpg'
    echo $info->mimeType;       // 'image/jpeg'
    echo $info->properFilename; // null or corrected filename
}
```

### アップロード許可 MIME 型

```php
// get_allowed_mime_types() を使用（upload_mimes フィルター適用済み）
$allowed = $mimeTypes->getAllowedMimeTypes();
// => ['jpg|jpeg|jpe' => 'image/jpeg', ...]

// ユーザーを指定
$allowed = $mimeTypes->getAllowedMimeTypes($userId);
```

### MIME 型のサニタイズ

```php
$clean = $mimeTypes->sanitize('image/<jpeg>');
// => 'image/jpeg'
```

使えない文字を取り除くだけなので、`; charset=utf-8` のようなパラメータは事前に取り除くこと。

## Guesser チェーン

`MimeTypes` は以下の順序で guesser を登録する（後ろが高優先）:

1. **`FileinfoMimeTypeGuesser`** — PHP `finfo` でファイル内容から判定（フォールバック）
2. **`ExtensionMimeTypeGuesser`** — ファイル拡張子から静的マップを参照
3. **`WordPressMimeTypeGuesser`** — `wp_check_filetype()` でファイル名の拡張子から判定（WordPress が許可している型のみ。WordPress がロードされているときだけ使われる）

### カスタム guesser の追加

```php
use WPPack\Component\Mime\MimeTypeGuesserInterface;
use WPPack\Component\Mime\MimeTypes;

class CustomGuesser implements MimeTypeGuesserInterface
{
    public function isGuesserSupported(): bool
    {
        return true;
    }

    public function guessMimeType(string $path): ?string
    {
        // カスタムロジック
        return null;
    }
}

$mimeTypes = MimeTypes::getDefault();
$mimeTypes->registerGuesser(new CustomGuesser());
```

最後に登録した guesser が最初に呼ばれる。`null` を返すと次の guesser に進む。`new MimeTypes([new CustomGuesser()])` のようにコンストラクタで渡すこともできる。

## DI コンテナとの統合

`MimeServiceProvider` は `MimeTypes` と、`MimeTypesInterface` / `MimeTypeGuesserInterface` から `MimeTypes` へのエイリアスを登録する。コンテナが作った `MimeTypes` は `MimeTypes::getDefault()` が返すインスタンスにもなる。`RegisterMimeTypeGuessersPass` を追加すると、`mime.mime_type_guesser` タグを付けたサービスが guesser として登録される。

```php
use WPPack\Component\Mime\DependencyInjection\MimeServiceProvider;
use WPPack\Component\Mime\DependencyInjection\RegisterMimeTypeGuessersPass;

$builder->addServiceProvider(new MimeServiceProvider());
$builder->addCompilerPass(new RegisterMimeTypeGuessersPass());
$builder->register(CustomGuesser::class)->addTag('mime.mime_type_guesser');
```

## WordPress 統合

このコンポーネントは以下の WordPress 関数を使用する。WordPress のロード前に使えるのは `guessMimeType()` だけで、拡張子マップと finfo で判定する。ほかのメソッドには WordPress が必要:

| メソッド | WordPress 関数 | WordPress で決まらない場合 |
|----------|---------------|---------------|
| `guessMimeType()` | `wp_check_filetype()` | 拡張子マップ + finfo |
| `getExtensions()` | `wp_get_mime_types()` | 静的マップ |
| `getMimeTypes()` | `wp_get_mime_types()` | 静的マップ |
| `getAllowedMimeTypes()` | `get_allowed_mime_types()` | — |
| `getExtensionType()` | `wp_ext2type()` | `null` を返す |
| `validateFile()` | `wp_check_filetype_and_ext()` | `isValid()` が `false` になる |
| `sanitize()` | `sanitize_mime_type()` | — |
