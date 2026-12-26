# HttpClient

English | [日本語](../../ja/components/http-client/README.md)

Sends HTTP requests, for example to external APIs, through the HTTP API of WordPress. Requests are configured with method chaining, and the client can also be used as a PSR-18 HTTP client.

It calls `wp_remote_request()` internally, so WordPress filters such as `pre_http_request` apply too.

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Send the first request](#send-the-first-request) on this page |
| Set JSON, forms, headers and authentication | [Configuring requests](#configuring-requests) on this page |
| Handle responses and errors | [Handling responses](#handling-responses) on this page |
| Create an API client class | [Creating an API client](#creating-an-api-client) on this page |
| Connect safely to URLs entered by users (SSRF protection) | [Safe requests](safe-requests.md) |
| Use it with libraries that support PSR-18 | [PSR-18](psr-18.md) |
| Register HTTP-related hooks with attributes | [HttpClient in Hook](../hook/http-client.md) |
| Look up classes and methods | [Reference](reference.md) |

## Installation

```bash
composer require wppack/http-client
```

## Send the first request

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();

$response = $http
    ->withHeaders(['Authorization' => 'Bearer ' . get_option('api_token')])
    ->timeout(30)
    ->get('https://api.example.com/users');

if ($response->successful()) {
    $users = $response->json();
}
```

Methods that configure the request, such as `withHeaders()` and `timeout()`, do not change the original object. They return a new instance.

In a DI container, add `HttpClientServiceProvider` to inject `HttpClient`.

```php
use WPPack\Component\HttpClient\DependencyInjection\HttpClientServiceProvider;

$builder->addServiceProvider(new HttpClientServiceProvider());
```

## Configuring requests

### Query parameters and base URI

```php
$api = $http->baseUri('https://api.example.com/v1');

$response = $api
    ->query(['page' => '1', 'limit' => '20'])
    ->get('/users'); // https://api.example.com/v1/users?page=1&limit=20
```

The base URI is not added to a URL that contains `://`.

### Sending data

```php
// JSON
$response = $http->asJson()->post('https://api.example.com/users', [
    'json' => ['name' => 'John Doe', 'email' => 'john@example.com'],
]);

// Form
$response = $http->asForm()->post('https://api.example.com/login', [
    'form_params' => ['username' => 'john', 'password' => 'secret'],
]);
```

The second argument of `get()`, `post()` and so on accepts these keys. Other keys are ignored.

| Key | Description |
|---|---|
| `headers` | Headers added to this request only |
| `json` | Data to encode as JSON and send |
| `form_params` | Data to encode as a form and send |
| `body` | String to send as it is. After `asJson()` or `asForm()`, data to encode in that format |

### Authentication

```php
$response = $http
    ->withBasicAuth('username', 'password')
    ->get('https://api.example.com/protected');
```

### Passing arguments to the HTTP API of WordPress

The array given to `withOptions()` is passed to `wp_remote_request()` as it is, for arguments such as `redirection`, `sslverify` and `user-agent`.

```php
$response = $http
    ->withOptions(['redirection' => 0, 'sslverify' => true])
    ->get('https://api.example.com/data');
```

The values of `withOptions()` are applied last and replace the values of the same keys. `headers` would replace all headers set by `withHeaders()` or `asJson()`, so set headers with `withHeaders()`.

## Handling responses

```php
$response = $http->get('https://api.example.com/data');

if ($response->successful()) {          // 2xx
    $data = $response->json();
} elseif ($response->clientError()) {   // 4xx
    $error = $response->json()['message'] ?? '';
} elseif ($response->serverError()) {   // 5xx
    $status = $response->status();
}
```

`json()` returns an empty array if the body cannot be decoded to an array. `body()` returns the string before decoding.

### Handling errors with exceptions

A 4xx or 5xx response becomes a `RequestException` only if you call `throw()`. A network error, such as a failed connection, always throws a `ConnectionException`.

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;
use WPPack\Component\HttpClient\Exception\RequestException;

try {
    $data = $http
        ->timeout(10)
        ->get('https://api.example.com/data')
        ->throw()
        ->json();
} catch (ConnectionException $e) {
    // Network error
    $logger->error('API connection failed', ['exception' => $e]);
} catch (RequestException $e) {
    // 4xx / 5xx
    $logger->error('API request failed', ['status' => $e->response->status(), 'exception' => $e]);
}
```

## Creating an API client

Store an `HttpClient` with the common settings in a property.

```php
use WPPack\Component\HttpClient\HttpClient;

final class BlogApiClient
{
    private readonly HttpClient $http;

    public function __construct(HttpClient $http, string $apiToken)
    {
        $this->http = $http
            ->baseUri('https://api.example.com')
            ->timeout(30)
            ->withHeaders(['Authorization' => 'Bearer ' . $apiToken]);
    }

    public function getPosts(int $page = 1): array
    {
        return $this->http
            ->query(['page' => (string) $page])
            ->get('/posts')
            ->throw()
            ->json();
    }

    public function createPost(array $data): array
    {
        return $this->http
            ->asJson()
            ->post('/posts', ['json' => $data])
            ->throw()
            ->json();
    }

    public function deletePost(int $id): bool
    {
        return $this->http->delete("/posts/{$id}")->successful();
    }
}
```
