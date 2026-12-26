# Files

English | [日本語](../../ja/components/http-foundation/files.md)

How to handle uploaded files and files on the server.

## Saving uploaded files

`$request->files` returns the contents of `$_FILES` as `UploadedFile` objects.

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

#[AsHookSubscriber]
final class FileUploadHandler
{
    public function __construct(
        private readonly Request $request,
    ) {}

    #[Action('wp_ajax_upload_file')]
    public function onWpAjaxUploadFile(): void
    {
        check_ajax_referer('upload_file');

        $this->handle()->send();
        exit;
    }

    private function handle(): JsonResponse
    {
        if (!current_user_can('upload_files')) {
            return new JsonResponse(['error' => 'Forbidden'], 403);
        }

        $file = $this->request->files->get('file');

        if ($file === null) {
            return new JsonResponse(['error' => 'No file uploaded'], 400);
        }

        if (!$file->isValid()) {
            return new JsonResponse(['error' => $file->getErrorMessage()], 400);
        }

        $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
        if (!in_array($file->getMimeType(), $allowedTypes, true)) {
            return new JsonResponse(['error' => 'File type not allowed'], 400);
        }

        if ($file->getSize() > 5 * 1024 * 1024) { // 5 MB
            return new JsonResponse(['error' => 'File too large'], 400);
        }

        $result = $file->wpHandleUpload(['test_form' => false]);

        if (isset($result['error'])) {
            return new JsonResponse(['error' => $result['error']], 400);
        }

        return new JsonResponse(['url' => $result['url'], 'type' => $result['type']]);
    }
}
```

`wpHandleUpload()` saves the file with `wp_handle_upload()` of WordPress. Its argument is `$overrides` of `wp_handle_upload()`. Without `['test_form' => false]`, WordPress checks that `$_POST['action']` is `wp_handle_upload` and rejects any other request with an error.

### Choosing the directory and file name

`move()` moves the file to the given directory and returns the moved file as a `File`.

```php
$uploadDir = wp_upload_dir();
$filename = uniqid() . '.' . $file->guessExtension();

$movedFile = $file->move($uploadDir['path'], $filename);
```

### Getting file information

```php
$size = $file->getSize();                          // Bytes
$mimeType = $file->getMimeType();                  // MIME type detected from the file
$extension = $file->guessExtension();              // Extension guessed from the MIME type
$clientMimeType = $file->getClientMimeType();      // MIME type sent by the client
$originalName = $file->getClientOriginalName();    // File name sent by the client
```

### Receiving multiple files

For several files under one name, `get()` returns an array of `UploadedFile`. Nested names give nested arrays.

| Field | How to get it |
|---|---|
| `<input type="file" name="photos[]" multiple>` | `$request->files->get('photos')` |
| `<input type="file" name="rows[0][image]">` | `$request->files->get('rows')[0]['image']` |

## Handling files on the server

`File` extends `\SplFileInfo` and adds MIME type detection, extension guessing and moving. `UploadedFile` extends `File`.

```php
use WPPack\Component\HttpFoundation\File\File;

$file = new File('/path/to/document.pdf');

$file->getPathname();     // /path/to/document.pdf
$file->getBasename();     // document.pdf
$file->getSize();         // Bytes
$file->getMimeType();     // application/pdf
$file->guessExtension();  // pdf

$moved = $file->move('/new/directory', 'renamed.pdf');
```

If the file does not exist, the constructor throws a `FileNotFoundException`. If moving fails, `move()` throws a `FileException`.
