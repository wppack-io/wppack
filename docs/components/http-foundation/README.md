# HttpFoundation

English | [日本語](../../ja/components/http-foundation/README.md)

Handles HTTP requests and responses as objects. Values of `$_GET`, `$_POST`, `$_FILES` and so on can be read with a type. The classes for responses and HTTP errors are also used by the [Routing](../routing/README.md), [Rest](../rest/README.md) and [Ajax](../ajax/README.md) components.

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Read a request and return a response](#read-a-request-and-return-a-response) on this page |
| Get parameters, headers and JSON | [Getting request values](#getting-request-values) on this page |
| Handle uploaded files | [Files](files.md) |
| Return JSON, redirects and files, throw HTTP errors | [Responses and HTTP exceptions](responses.md) |
| Pass values to method parameters automatically | [Resolving arguments](argument-resolver.md) |
| Look up classes and methods | [Reference](reference.md) |

## Installation

```bash
composer require wppack/http-foundation
```

## Read a request and return a response

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

$request = Request::createFromGlobals();

$name = $request->post->getString('name');
$page = $request->query->getInt('page', 1);

$response = $name === ''
    ? new JsonResponse(['error' => 'Name is required'], 400)
    : new JsonResponse(['name' => $name, 'page' => $page]);

$response->send();
exit;
```

WordPress escapes the values of `$_GET`, `$_POST`, `$_COOKIE` and `$_SERVER` with slashes. `createFromGlobals()` detects whether they are escaped and restores the original values, so you do not need to call `wp_unslash()`.

If the detection does not fit your case, call `Request::enableMagicQuotesHandling()` (always restore) or `Request::disableMagicQuotesHandling()` (never restore).

## Getting request values

### Parameters

```php
// $_GET
$page = $request->query->getInt('page', 1);
$active = $request->query->getBoolean('active', true);
$search = $request->query->getString('q');

// $_POST
$name = $request->post->getString('name');
$count = $request->post->getInt('count');

// Keep only letters, or only letters and digits
$type = $request->query->getAlpha('type');
$code = $request->query->getAlnum('code');

// Cookie
$theme = $request->cookies->getString('theme');

// Look in attributes, query and post, in that order
$value = $request->get('param');
```

Routing and Rest store the route parameters in `$request->attributes`.

### Headers and JSON

```php
$userAgent = $request->headers->get('User-Agent');
$authorization = $request->headers->get('Authorization');

if ($request->isJson()) {
    $data = $request->toArray();
}

// From the POST parameters if there are any, otherwise from the JSON body
$name = $request->getPayload()->getString('name');
```

If the body is invalid JSON, `toArray()` and `getPayload()` throw a `\JsonException`. An empty body is treated as an empty array.

### Request information

```php
$method = $request->getMethod();       // HTTP method
$isPost = $request->isMethod('POST');  // Compare the method
$path = $request->getPathInfo();       // Path without the query string
$isSecure = $request->isSecure();      // Whether it is HTTPS
$isAjax = $request->isAjax();          // Whether X-Requested-With is XMLHttpRequest
$clientIp = $request->getClientIp();   // IP address of the client
```

> [!WARNING]
> `getClientIp()` returns the first value of the `X-Forwarded-For` header if the header is present. Clients can set this header freely. Do not use it for access restrictions or similar decisions unless a trusted proxy overwrites it.

## Injecting from a DI container

With the [Kernel component](../kernel/README.md), the current `Request` is registered in the container at boot, and constructors can receive it.

```php
use WPPack\Component\HttpFoundation\Request;

final class ProductSearch
{
    public function __construct(
        private readonly Request $request,
    ) {}

    public function getPage(): int
    {
        return $this->request->query->getInt('page', 1);
    }
}
```

## Creating requests for tests

`Request::create()` creates a request with any content.

```php
use WPPack\Component\HttpFoundation\Request;

$request = Request::create('/search?q=foo');
$request = Request::create('/contact', 'POST', ['name' => 'John']);
```
