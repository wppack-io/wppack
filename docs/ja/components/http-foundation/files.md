# ファイル

[English](../../../components/http-foundation/files.md) | 日本語

アップロードされたファイルと、サーバー上のファイルの扱い方を説明します。

## アップロードされたファイルを保存する

`$request->files` は、`$_FILES` の内容を `UploadedFile` として返します。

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

`wpHandleUpload()` は、WordPress の `wp_handle_upload()` でファイルを保存します。引数は `wp_handle_upload()` の `$overrides` です。`['test_form' => false]` を渡さない場合、WordPress は `$_POST['action']` が `wp_handle_upload` であることを確認し、それ以外のリクエストをエラーにします。

### 保存先とファイル名を指定する

`move()` は、指定したディレクトリにファイルを移動し、移動後のファイルを `File` として返します。

```php
$uploadDir = wp_upload_dir();
$filename = uniqid() . '.' . $file->guessExtension();

$movedFile = $file->move($uploadDir['path'], $filename);
```

### ファイルの情報を取得する

```php
$size = $file->getSize();                          // バイト数
$mimeType = $file->getMimeType();                  // ファイルの内容から判定した MIME タイプ
$extension = $file->guessExtension();              // MIME タイプから推測した拡張子
$clientMimeType = $file->getClientMimeType();      // クライアントが送信した MIME タイプ
$originalName = $file->getClientOriginalName();    // クライアントが送信したファイル名
```

### 複数のファイルを受け取る

1 つの名前で複数のファイルを受け取る場合、`get()` は `UploadedFile` の配列を返します。入れ子の名前は、入れ子の配列になります。

| フィールド | 取得方法 |
|---|---|
| `<input type="file" name="photos[]" multiple>` | `$request->files->get('photos')` |
| `<input type="file" name="rows[0][image]">` | `$request->files->get('rows')[0]['image']` |

## サーバー上のファイルを扱う

`File` は `\SplFileInfo` を継承し、MIME タイプの判定、拡張子の推測、移動の機能を追加したクラスです。`UploadedFile` は `File` を継承しています。

```php
use WPPack\Component\HttpFoundation\File\File;

$file = new File('/path/to/document.pdf');

$file->getPathname();     // /path/to/document.pdf
$file->getBasename();     // document.pdf
$file->getSize();         // バイト数
$file->getMimeType();     // application/pdf
$file->guessExtension();  // pdf

$moved = $file->move('/new/directory', 'renamed.pdf');
```

ファイルが存在しない場合、コンストラクターは `FileNotFoundException` をスローします。移動に失敗した場合、`move()` は `FileException` をスローします。
