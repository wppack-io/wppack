# HttpFoundation Component

English | [日本語](../../ja/components/http-foundation/README.md)

**Package:** `wppack/http-foundation`
**Namespace:** `WPPack\Component\HttpFoundation\`
**Category:** HTTP

Provides an object-oriented layer for handling HTTP requests in WordPress. It gives type-safe access to superglobals such as `$_GET`, `$_POST`, and `$_FILES`, and provides basic response classes.

## Installation

```bash
composer require wppack/http-foundation
```

## Basic concept

### Before (plain WordPress)

```php
// Plain WordPress - direct access to superglobals
$name = $_POST['name'] ?? '';
$email = $_POST['email'] ?? '';
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$file = $_FILES['upload'] ?? null;

// Manual validation
if (empty($name) || !is_email($email)) {
    wp_die('Invalid input');
}

// Manual file upload handling
if ($file && $file['error'] === UPLOAD_ERR_OK) {
    $upload = wp_handle_upload($file, ['test_form' => false]);
    if (isset($upload['error'])) {
        wp_die($upload['error']);
    }
}

// Manual response output
header('Content-Type: application/json');
echo json_encode(['success' => true]);
exit;
```

### After (WPPack)

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\JsonResponse;

class FormController
{
    public function handleSubmit(Request $request): JsonResponse
    {
        $name = $request->post->getString('name');
        $email = $request->post->getString('email');
        $page = $request->query->getInt('page', 1);

        if (empty($name) || empty($email)) {
            return new JsonResponse(
                ['error' => 'Name and email are required'],
                400
            );
        }

        if ($file = $request->files->get('upload')) {
            if ($file->isValid()) {
                $upload = $file->wpHandleUpload(['test_form' => false]);
            }
        }

        return new JsonResponse(['success' => true, 'name' => $name]);
    }
}
```

## Request class

### Getting the request

```php
use WPPack\Component\HttpFoundation\Request;

// Create an instance from the current HTTP request
$request = Request::createFromGlobals();
```

WordPress escapes the values of `$_GET`, `$_POST`, `$_COOKIE`, and `$_SERVER` with slashes (`wp_magic_quotes()`). `createFromGlobals()` detects whether they are escaped and applies `wp_unslash()`, so the values in `Request` are always unescaped. You do not need to call `wp_unslash()` yourself. If the detection does not fit your case, set it explicitly with `Request::enableMagicQuotesHandling()` / `Request::disableMagicQuotesHandling()`.

Use `Request::create()` to build an arbitrary request, for example in tests:

```php
$request = Request::create('/search?q=foo', 'GET');
$request = Request::create('/contact', 'POST', ['name' => 'John']);
```

### Type-safe parameter access

`ParameterBag` gives type-safe access to request parameters:

```php
// GET parameters ($_GET)
$page = $request->query->getInt('page', 1);
$active = $request->query->getBoolean('active', true);
$search = $request->query->getString('q', '');

// POST parameters ($_POST)
$name = $request->post->getString('name');
$email = $request->post->getString('email');
$count = $request->post->getInt('count', 0);

// Keep only letters / only letters and digits
$type = $request->query->getAlpha('type');
$code = $request->query->getAlnum('code');

// Look in attributes → query → post, in that order
$value = $request->get('param');
```

`ParameterBag` also has `all()`, `keys()`, `has()`, `set()`, `remove()`, and `count()`. The Routing and Rest components store route parameters in `$request->attributes`.

### HTTP header access

```php
$contentType = $request->headers->get('Content-Type');
$userAgent = $request->headers->get('User-Agent');
$authorization = $request->headers->get('Authorization');
```

### Request information

```php
$method = $request->getMethod();       // HTTP method
$isAjax = $request->isAjax();         // whether it is an AJAX request
$isSecure = $request->isSecure();     // whether it is HTTPS
$clientIp = $request->getClientIp();  // client IP

$uri = $request->getUri();             // REQUEST_URI (e.g. '/search?q=foo')
$path = $request->getPathInfo();       // path without the query string
$query = $request->getQueryString();   // query string (null if there is none)
$scheme = $request->getScheme();       // 'http' or 'https'
$host = $request->getHost();           // host name without the port
$port = $request->getPort();           // port number
$isPost = $request->isMethod('POST');  // compare the method
$type = $request->getContentType();    // Content-Type header
$body = $request->getContent();        // request body
```

> [!WARNING]
> `getClientIp()` returns the first value of the `X-Forwarded-For` header if the header is present. Clients can set this header freely, so do not use it for access restrictions or similar decisions unless a trusted proxy overwrites it.

### JSON payload

```php
if ($request->isJson()) {
    $data = $request->toArray();
}

// Get the POST parameters if there are any, otherwise the JSON body, as a ParameterBag
$name = $request->getPayload()->getString('name');
```

If the body is invalid JSON, `toArray()` and `getPayload()` throw `\JsonException`. If the body is empty, the result is an empty array.

## File class

`File` is a general-purpose file class that extends `\SplFileInfo`. It provides MIME type detection, extension guessing, and file moving:

```php
use WPPack\Component\HttpFoundation\File\File;

$file = new File('/path/to/document.pdf');

// SplFileInfo methods work as usual
$path = $file->getPathname();  // '/path/to/document.pdf'
$size = $file->getSize();       // file size
$name = $file->getBasename();   // 'document.pdf'

// MIME type detection (uses the Mime component)
$mimeType = $file->getMimeType();     // 'application/pdf'
$extension = $file->guessExtension(); // 'pdf'

// Move the file (returns a new File instance)
$moved = $file->move('/new/directory', 'renamed.pdf');
```

If the file does not exist, a `FileNotFoundException` is thrown:

```php
use WPPack\Component\HttpFoundation\File\Exception\FileNotFoundException;

try {
    $file = new File('/nonexistent/file.txt');
} catch (FileNotFoundException $e) {
    // The file does not exist
}
```

## File uploads

`UploadedFile` extends `File` and adds upload-specific features. It wraps `$_FILES` in `UploadedFile` objects that you can use in a type-safe way:

```php
use WPPack\Component\HttpFoundation\File\UploadedFile;

$file = $request->files->get('upload');

if ($file === null) {
    return new JsonResponse(['error' => 'No file uploaded'], 400);
}

if (!$file->isValid()) {
    return new JsonResponse(
        ['error' => $file->getErrorMessage()],
        400
    );
}

// Get file information
$size = $file->getSize();
$mimeType = $file->getMimeType();           // detected from disk
$clientMime = $file->getClientMimeType();   // MIME type provided by the client
$originalName = $file->getClientOriginalName();
$extension = $file->guessExtension();

// Upload with wp_handle_upload()
$result = $file->wpHandleUpload(['test_form' => false]);

if (isset($result['error'])) {
    return new JsonResponse(['error' => $result['error']], 400);
}
```

The argument of `wpHandleUpload()` is the `$overrides` argument of `wp_handle_upload()`. Without `['test_form' => false]`, WordPress checks that `$_POST['action']` is `wp_handle_upload` and rejects any other request with an error.

For a field that accepts multiple files under one name (`<input type="file" name="photos[]" multiple>`), `$request->files->get('photos')` returns an array of `UploadedFile`. Nested field names give nested arrays: the file of `<input type="file" name="rows[0][image]">` is `$request->files->get('rows')[0]['image']`.

### File validation

```php
$file = $request->files->get('image');

// Check the size
$maxSize = 5 * 1024 * 1024; // 5MB
if ($file->getSize() > $maxSize) {
    return new JsonResponse(['error' => 'File too large'], 400);
}

// Check the MIME type (uses the MIME type detected from disk)
$allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
if (!in_array($file->getMimeType(), $allowedTypes, true)) {
    return new JsonResponse(['error' => 'File type not allowed'], 400);
}

// Move to the WordPress upload directory (returns a File instance)
$uploadDir = wp_upload_dir();
$filename = uniqid() . '.' . $file->guessExtension();
$movedFile = $file->move($uploadDir['path'], $filename);
```

## JsonResponse

Creates JSON responses easily:

```php
use WPPack\Component\HttpFoundation\JsonResponse;

// Basic JSON response
$response = new JsonResponse(['message' => 'Success']);

// With a status code
$response = new JsonResponse(
    ['error' => 'Not found'],
    404
);

// With headers
$response = new JsonResponse(
    ['data' => $result],
    200,
    ['X-Custom-Header' => 'value']
);

// Send the response
$response->send();
```

By default, the data is encoded with `JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE`. To change this, pass the fourth argument, `$encodingOptions`.

## Example: WordPress AJAX handler

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\JsonResponse;

final class UserApiHandler
{
    public function __construct(
        private readonly Request $request,
    ) {}

    #[Action('wp_ajax_get_users', priority: 10)]
    public function onWpAjaxGetUsers(): void
    {
        if (!current_user_can('list_users')) {
            (new JsonResponse(['error' => 'Forbidden'], 403))->send();
            exit;
        }

        $page = $this->request->query->getInt('page', 1);
        $perPage = $this->request->query->getInt('per_page', 20);
        $search = $this->request->query->getString('search', '');

        $users = get_users([
            'number' => $perPage,
            'offset' => ($page - 1) * $perPage,
            'search' => $search ? "*{$search}*" : '',
        ]);

        $response = new JsonResponse([
            'success' => true,
            'data' => array_map(fn($u) => [
                'id' => $u->ID,
                'name' => $u->display_name,
                'email' => $u->user_email,
            ], $users),
        ]);

        $response->send();
        exit;
    }

    #[Action('wp_ajax_update_user', priority: 10)]
    public function onWpAjaxUpdateUser(): void
    {
        if ($this->request->getMethod() !== 'POST') {
            (new JsonResponse(['error' => 'Method not allowed'], 405))->send();
            exit;
        }

        $userId = $this->request->post->getInt('user_id');
        $name = $this->request->post->getString('name');
        $email = $this->request->post->getString('email');

        check_ajax_referer('update_user');

        if (!current_user_can('edit_user', $userId)) {
            (new JsonResponse(['error' => 'Forbidden'], 403))->send();
            exit;
        }

        if (empty($name) || empty($email)) {
            (new JsonResponse(['error' => 'Name and email are required'], 400))->send();
            exit;
        }

        wp_update_user([
            'ID' => $userId,
            'display_name' => $name,
            'user_email' => $email,
        ]);

        (new JsonResponse(['success' => true]))->send();
        exit;
    }
}
```

After `send()`, end the request with `exit`, not `wp_die()`. In AJAX requests, `wp_die()` sets the status code back to 200.

## Example: file upload handler

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\JsonResponse;

final class FileUploadHandler
{
    #[Action('wp_ajax_upload_file', priority: 10)]
    public function onWpAjaxUploadFile(): void
    {
        check_ajax_referer('upload_file');

        if (!current_user_can('upload_files')) {
            (new JsonResponse(['success' => false, 'error' => 'Forbidden'], 403))->send();
            exit;
        }

        $request = Request::createFromGlobals();

        $file = $request->files->get('file');
        if ($file === null || !$file->isValid()) {
            (new JsonResponse([
                'success' => false,
                'error' => $file?->getErrorMessage() ?? 'No file uploaded',
            ], 400))->send();
            exit;
        }

        $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
        if (!in_array($file->getMimeType(), $allowedTypes, true)) {
            (new JsonResponse([
                'success' => false,
                'error' => 'File type not allowed',
            ], 400))->send();
            exit;
        }

        $result = $file->wpHandleUpload(['test_form' => false]);

        if (isset($result['error'])) {
            (new JsonResponse(['success' => false, 'error' => $result['error']], 400))->send();
            exit;
        }

        (new JsonResponse([
            'success' => true,
            'file' => [
                'url' => $result['url'],
                'type' => $result['type'],
            ],
        ]))->send();
        exit;
    }
}
```

## Quick reference

### Request methods

```php
$request = Request::createFromGlobals();

// Parameter access
$request->get('param')               // from attributes → query → post, in that order
$request->query->get('param')        // GET parameters
$request->post->get('param')         // POST parameters
$request->headers->get('header')     // HTTP headers
$request->cookies->get('cookie')     // Cookie
$request->files->get('file')         // uploaded files

// Typed getters
$request->query->getInt('page', 1)
$request->query->getBoolean('active')
$request->query->getString('name', '')

// Request information
$request->getMethod()                // HTTP method
$request->isAjax()                   // whether it is an AJAX request
$request->isSecure()                 // whether it is HTTPS
$request->isJson()                   // whether it is a JSON request
$request->getClientIp()              // client IP
$request->toArray()                  // convert the JSON body to an array
$request->getPayload()               // POST parameters or the JSON body
```

### JsonResponse

```php
new JsonResponse($data, $statusCode, $headers, $encodingOptions)
$response->send()
```

## Response classes

### Response (base)

```php
use WPPack\Component\HttpFoundation\Response;

$response = new Response('Hello', 200, ['X-Custom' => 'value']);
$response->send(); // send headers + echo
```

### RedirectResponse

```php
use WPPack\Component\HttpFoundation\RedirectResponse;

$response = new RedirectResponse('/new-url', 302, safe: true);
// The Location header is set automatically
```

`safe` is used by the Routing component. When it is `true` (the default), redirects to external hosts that are not allowed are blocked. If you send the response directly with `send()`, the redirect target is not validated.

### BinaryFileResponse

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;

$response = new BinaryFileResponse('/path/to/file.pdf', 'report.pdf', 'attachment');
```

The Routing component adds the `Content-Type`, `Content-Disposition`, and `Content-Length` headers when it sends this response. If you send it directly with `send()`, set them yourself through the `$headers` constructor argument.

## HTTP exceptions

You can throw HTTP errors as exceptions. The Rest, Routing, and Ajax components all use them:

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;
use WPPack\Component\HttpFoundation\Exception\BadRequestException;

throw new NotFoundException('User not found.');       // 404
throw new ForbiddenException('Access denied.');       // 403
throw new BadRequestException('Invalid input.');      // 400
```

| Exception class | Status code | Default errorCode |
|-----------|----------------|---------------------|
| `BadRequestException` | 400 | `http_bad_request` |
| `UnauthorizedException` | 401 | `http_unauthorized` |
| `ForbiddenException` | 403 | `http_forbidden` |
| `NotFoundException` | 404 | `http_not_found` |
| `MethodNotAllowedException` | 405 | `http_method_not_allowed` |
| `ConflictException` | 409 | `http_conflict` |
| `UnprocessableEntityException` | 422 | `http_unprocessable_entity` |

All of them take the constructor arguments `(string $message, string $errorCode, ?\Throwable $previous)`. They all extend `HttpException` and have `getStatusCode()` and `getErrorCode()`. For status codes that are not in the table, use `HttpException` directly:

```php
use WPPack\Component\HttpFoundation\Exception\HttpException;

throw new HttpException('Too many requests.', 429, 'too_many_requests');
```

## Kernel integration

`Kernel::boot()` calls `Request::createFromGlobals()` and registers the result as a synthetic service in the DI container. Controllers and services can receive it through constructor injection:

```php
use WPPack\Component\HttpFoundation\Request;

final class MyService
{
    public function __construct(
        private readonly Request $request,
    ) {}

    public function doSomething(): void
    {
        $page = $this->request->query->getInt('page', 1);
    }
}
```

## Main classes

| Class | Description |
|-------|------|
| `Request` | HTTP request wrapper |
| `Response` | Base response |
| `JsonResponse` | JSON response |
| `RedirectResponse` | Redirect response |
| `BinaryFileResponse` | File download response |
| `ParameterBag` | Parameter collection with type-safe getters |
| `HeaderBag` | HTTP header collection |
| `ServerBag` | Server variable collection |
| `FileBag` | Uploaded file collection |
| `File\File` | General-purpose file class (extends `\SplFileInfo`) |
| `File\UploadedFile` | Uploaded file wrapper (extends `File`) |
| `File\Exception\FileException` | File operation exception |
| `File\Exception\FileNotFoundException` | Missing file exception |
| `Exception\HttpException` | Base class of the HTTP exceptions |
| `Exception\ExceptionInterface` | Common interface of the exceptions in this component |
| `ValueResolverInterface` | Interface for resolving parameter values |
| `ArgumentResolver` | Resolves method parameters through a chain of resolvers |
| `RequestValueResolver` | Resolves parameters type-hinted as `Request` |

## ArgumentResolver

`ArgumentResolver` provides automatic injection of method parameters. It uses a chain of resolvers that implement `ValueResolverInterface` to resolve the value for each method parameter.

### ValueResolverInterface

The interface that defines the resolution logic for each parameter.

```php
namespace WPPack\Component\HttpFoundation;

interface ValueResolverInterface
{
    public function supports(\ReflectionParameter $parameter): bool;
    public function resolve(\ReflectionParameter $parameter): mixed;
}
```

### Using ArgumentResolver

`ArgumentResolver` takes an array of resolvers, and `createResolver()` creates the parameter resolver for a target method.

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);

// Create a resolver for a method of the target object
$resolver = $argumentResolver->createResolver($target, '__invoke');
```

`createResolver()` returns a `\Closure` if the target method has resolvable parameters, and `null` if it does not. Calling the `\Closure` returns an array of values keyed by parameter position. Parameters that no resolver supports are not included.

### RequestValueResolver

Injects the current request object into parameters type-hinted as `Request`.

```php
use WPPack\Component\HttpFoundation\RequestValueResolver;

$resolver = new RequestValueResolver($request);
```

Resolvers provided by other components:

| Resolver | Package | Resolved parameters |
|---------|-----------|------------------|
| `CurrentUserValueResolver` | `wppack/security` | Parameters with `#[CurrentUser]` |
| `ContainerValueResolver` | `wppack/dependency-injection` | Parameters whose type is a class registered in the DI container |

### Implementing a custom resolver

Implement `ValueResolverInterface` to add a custom resolver.

```php
use WPPack\Component\HttpFoundation\ValueResolverInterface;

final class MyServiceValueResolver implements ValueResolverInterface
{
    public function __construct(
        private readonly MyService $service,
    ) {}

    public function supports(\ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        return $type instanceof \ReflectionNamedType
            && $type->getName() === MyService::class;
    }

    public function resolve(\ReflectionParameter $parameter): mixed
    {
        return $this->service;
    }
}
```

```php
$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
    new MyServiceValueResolver($myService),
]);
```

The `RouteRegistry` class of the Routing component takes an `ArgumentResolver` in its constructor and sets up parameter injection for route handlers.

## Dependencies

### Required
- **Mime Component** - MIME type detection and extension guessing

### Recommended
- **Kernel Component** - automatic registration in the DI container
- **Hook Component** - integration with the WordPress request lifecycle
