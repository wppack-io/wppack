# Mime

English | [日本語](../../ja/components/mime/README.md)

Determines the MIME type of files and converts between extensions and MIME types. It uses the functions of WordPress, and its own map and the `finfo` of PHP for the types that WordPress does not know.

## Where to start

| Goal | Page |
|---|---|
| Determine the MIME type of a file | [Determine the MIME type](#determine-the-mime-type) on this page |
| Check an uploaded file | [Validate files](#validate-files) on this page |
| Convert between extensions and MIME types | [Convert extensions and MIME types](#convert-extensions-and-mime-types) on this page |
| Add your own way to determine the type | [Add a guesser](#add-a-guesser) on this page |
| Look up the WordPress functions that are used | [Reference](#reference) on this page |

## Installation

```bash
composer require wppack/mime
```

## Determine the MIME type

```php
use WPPack\Component\Mime\MimeTypes;

$mimeTypes = MimeTypes::getDefault();

$mimeTypes->guessMimeType('/path/to/image.png'); // 'image/png'
```

It returns `null` if the type cannot be determined. For files with an extension that WordPress allows, only the extension is used and the content is not read. To check that the content matches the extension, use `validateFile()`.

## Validate files

Checks that the content of the file matches the file name and that WordPress allows the type.

```php
$info = $mimeTypes->validateFile('/tmp/upload.tmp', 'photo.jpg');

if ($info->isValid()) {
    echo $info->extension;      // 'jpg'
    echo $info->mimeType;       // 'image/jpeg'
    echo $info->properFilename; // The corrected file name, or null if it was correct
}
```

`getAllowedMimeTypes()` returns the MIME types allowed for uploads, after the `upload_mimes` filter.

```php
$mimeTypes->getAllowedMimeTypes();        // ['jpg|jpeg|jpe' => 'image/jpeg', ...]
$mimeTypes->getAllowedMimeTypes($userId); // For a specific user
```

## Convert extensions and MIME types

```php
// Get the extensions of a MIME type
$mimeTypes->getExtensions('image/jpeg'); // ['jpg', 'jpeg', 'jpe']

// Get the MIME types of an extension
$mimeTypes->getMimeTypes('jpg'); // ['image/jpeg']

// Get the kind of file (image, audio, video, document and others) of an extension
$mimeTypes->getExtensionType('mp4');  // 'video'
$mimeTypes->getExtensionType('docx'); // 'document'
```

## Sanitize a MIME type

```php
$mimeTypes->sanitize('image/<jpeg>'); // 'image/jpeg'
```

It only removes characters that are not allowed. Remove parameters such as `; charset=utf-8` beforehand.

## Add a guesser

Implement `MimeTypeGuesserInterface` and add it with `registerGuesser()`. If it returns `null`, the next guesser is asked.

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

The last one added is asked first. You can also pass guessers to the constructor, as in `new MimeTypes([new CustomGuesser()])`.

By default, these guessers are asked in this order.

| Order | Class | Method |
|---|---|---|
| 1 | `WordPressMimeTypeGuesser` | The extension, with `wp_check_filetype()`. Knows only the types that WordPress allows. Not used before WordPress is loaded |
| 2 | `ExtensionMimeTypeGuesser` | The extension, with the map of this component |
| 3 | `FileinfoMimeTypeGuesser` | The content of the file, with the `finfo` of PHP |

## Register in the DI container

`MimeServiceProvider` registers `MimeTypes` and its aliases `MimeTypesInterface` and `MimeTypeGuesserInterface`. `MimeTypes::getDefault()` returns the `MimeTypes` that the container created.

To add your own guessers, add `RegisterMimeTypeGuessersPass` and tag the services with `mime.mime_type_guesser`.

```php
use WPPack\Component\Mime\DependencyInjection\MimeServiceProvider;
use WPPack\Component\Mime\DependencyInjection\RegisterMimeTypeGuessersPass;

$builder->addServiceProvider(new MimeServiceProvider());
$builder->addCompilerPass(new RegisterMimeTypeGuessersPass());
$builder->register(CustomGuesser::class)->addTag('mime.mime_type_guesser');
```

## Reference

The WordPress functions used by the methods of `MimeTypes`. Only `guessMimeType()` can be used before WordPress is loaded.

| Method | WordPress function | If WordPress does not know the type |
|---|---|---|
| `guessMimeType($path)` | `wp_check_filetype()` | Uses the map of this component and `finfo` |
| `getExtensions($mimeType)` | `wp_get_mime_types()` | Uses the map of this component. Returns an empty array if it is not there either |
| `getMimeTypes($extension)` | `wp_get_mime_types()` | Uses the map of this component. Returns an empty array if it is not there either |
| `getAllowedMimeTypes($userId = null)` | `get_allowed_mime_types()` | None |
| `getExtensionType($extension)` | `wp_ext2type()` | Returns `null` |
| `validateFile($filePath, $filename)` | `wp_check_filetype_and_ext()` | `isValid()` returns `false` |
| `sanitize($mimeType)` | `sanitize_mime_type()` | None |
