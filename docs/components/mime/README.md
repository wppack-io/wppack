# Mime component

English | [日本語](../../ja/components/mime/README.md)

A component that provides MIME type detection and extension mapping in one place. It uses the WordPress MIME functions and fills in types that WordPress does not know with a static map and finfo.

## Installation

```bash
composer require wppack/mime
```

## Overview

- MIME type detection from the file name and content (WordPress / finfo)
- Two-way mapping between extensions and MIME types
- Upload allowlist that respects the WordPress `upload_mimes` filter
- File type categories (image, audio, video, document, and more)
- File validation (checks that the content matches the file name)
- MIME type string sanitization

## Basic usage

### Detecting the MIME type

```php
use WPPack\Component\Mime\MimeTypes;

$mimeTypes = MimeTypes::getDefault();

// Detect the MIME type of a file
$mimeType = $mimeTypes->guessMimeType('/path/to/image.png');
// => 'image/png'
```

For files with an extension that WordPress allows, the type is determined from the extension without reading the content. To check that the content matches the extension, use `validateFile()`.

### Converting between extensions and MIME types

```php
// MIME type → extensions
$extensions = $mimeTypes->getExtensions('image/jpeg');
// => ['jpg', 'jpeg', 'jpe']

// Extension → MIME types
$types = $mimeTypes->getMimeTypes('jpg');
// => ['image/jpeg']
```

### File type categories

```php
$type = $mimeTypes->getExtensionType('mp4');
// => 'video'

$type = $mimeTypes->getExtensionType('docx');
// => 'document'
```

### File validation

```php
$info = $mimeTypes->validateFile('/tmp/upload.tmp', 'photo.jpg');

if ($info->isValid()) {
    echo $info->extension;      // 'jpg'
    echo $info->mimeType;       // 'image/jpeg'
    echo $info->properFilename; // null or corrected filename
}
```

### MIME types allowed for upload

```php
// Uses get_allowed_mime_types() (with the upload_mimes filter applied)
$allowed = $mimeTypes->getAllowedMimeTypes();
// => ['jpg|jpeg|jpe' => 'image/jpeg', ...]

// For a specific user
$allowed = $mimeTypes->getAllowedMimeTypes($userId);
```

### Sanitizing MIME types

```php
$clean = $mimeTypes->sanitize('image/<jpeg>');
// => 'image/jpeg'
```

This only removes characters that are not allowed, so strip parameters such as `; charset=utf-8` beforehand.

## Guesser chain

`MimeTypes` registers guessers in the following order (later ones have higher priority):

1. **`FileinfoMimeTypeGuesser`** — determines the type from the file content with PHP `finfo` (fallback)
2. **`ExtensionMimeTypeGuesser`** — looks up the file extension in the static map
3. **`WordPressMimeTypeGuesser`** — determines the type from the file name extension with `wp_check_filetype()` (only types that WordPress allows; used only when WordPress is loaded)

### Adding a custom guesser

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
        // Custom logic
        return null;
    }
}

$mimeTypes = MimeTypes::getDefault();
$mimeTypes->registerGuesser(new CustomGuesser());
```

The guesser registered last is called first. If it returns `null`, the next guesser is tried. You can also pass guessers to the constructor, as in `new MimeTypes([new CustomGuesser()])`.

## DI container integration

`MimeServiceProvider` registers `MimeTypes` and aliases from `MimeTypesInterface` / `MimeTypeGuesserInterface` to `MimeTypes`. The `MimeTypes` created by the container also becomes the instance that `MimeTypes::getDefault()` returns. When you add `RegisterMimeTypeGuessersPass`, services tagged with `mime.mime_type_guesser` are registered as guessers.

```php
use WPPack\Component\Mime\DependencyInjection\MimeServiceProvider;
use WPPack\Component\Mime\DependencyInjection\RegisterMimeTypeGuessersPass;

$builder->addServiceProvider(new MimeServiceProvider());
$builder->addCompilerPass(new RegisterMimeTypeGuessersPass());
$builder->register(CustomGuesser::class)->addTag('mime.mime_type_guesser');
```

## WordPress integration

This component uses the following WordPress functions. Only `guessMimeType()` works before WordPress is loaded, with the extension map and finfo; the other methods need WordPress.

| Method | WordPress function | When WordPress gives no result |
|----------|---------------|---------------|
| `guessMimeType()` | `wp_check_filetype()` | extension map + finfo |
| `getExtensions()` | `wp_get_mime_types()` | Static map |
| `getMimeTypes()` | `wp_get_mime_types()` | Static map |
| `getAllowedMimeTypes()` | `get_allowed_mime_types()` | — |
| `getExtensionType()` | `wp_ext2type()` | Returns `null` |
| `validateFile()` | `wp_check_filetype_and_ext()` | `isValid()` is `false` |
| `sanitize()` | `sanitize_mime_type()` | — |
