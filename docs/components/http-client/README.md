# HttpClient component

English | [日本語](../../ja/components/http-client/README.md)

**Package:** `wppack/http-client`
**Namespace:** `WPPack\Component\HttpClient\`
**Category:** HTTP

A component that wraps the WordPress HTTP API (`wp_remote_get()` / `wp_remote_post()`) as a PSR-18 compliant HTTP client. It provides a type-safe API with a fluent interface, and interfaces compatible with PSR-7 / PSR-18.

## Installation

```bash
composer require wppack/http-client
```

## Basic concept

### Before (plain WordPress)

```php
$response = wp_remote_get('https://api.example.com/users', [
    'timeout' => 30,
    'headers' => [
        'Authorization' => 'Bearer ' . get_option('api_token'),
        'Accept' => 'application/json',
    ],
]);

if (is_wp_error($response)) {
    error_log('API request failed: ' . $response->get_error_message());
    return false;
}

$status_code = wp_remote_retrieve_response_code($response);
if ($status_code !== 200) {
    error_log('API returned status: ' . $status_code);
    return false;
}

$body = wp_remote_retrieve_body($response);
$data = json_decode($body, true);
```

### After (WPPack)

```php
use WPPack\Component\HttpClient\HttpClient;

$http = $container->get(HttpClient::class);

$response = $http
    ->withHeaders([
        'Authorization' => 'Bearer ' . get_option('api_token'),
    ])
    ->timeout(30)
    ->get('https://api.example.com/users');

if ($response->successful()) {
    $data = $response->json();
}
```

## PSR-18 compliance

HttpClient implements PSR-18 (`Psr\Http\Client\ClientInterface`) and works with PSR-7 (`Psr\Http\Message\RequestInterface` / `ResponseInterface`). Internally it uses the WordPress function `wp_remote_request()` as its transport.

```php
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

class ExternalApiService
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
    ) {}

    public function fetchData(): array
    {
        $request = $this->requestFactory
            ->createRequest('GET', 'https://api.example.com/data')
            ->withHeader('Accept', 'application/json');

        $response = $this->client->sendRequest($request);

        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('API error');
        }

        return json_decode($response->getBody()->getContents(), true);
    }
}
```

`sendRequest()` does not throw for 4xx / 5xx responses. Only network errors throw (`ConnectionException`).

`HttpClientServiceProvider` registers `HttpClient`, `SafeHttpClient`, and an alias from `ClientInterface` to `HttpClient`. It does not register `RequestFactoryInterface`. To inject it, register an alias to `RequestFactory` yourself.

### PSR interface implementations

| PSR | Interface | WPPack implementation |
|-----|----------------|------------|
| PSR-7 | `RequestInterface` | `Request` |
| PSR-7 | `ResponseInterface` | `Response` |
| PSR-7 | `UriInterface` | `Uri` |
| PSR-7 | `StreamInterface` | `Stream` |
| PSR-17 | `RequestFactoryInterface` / `StreamFactoryInterface` / `UriFactoryInterface` | `RequestFactory` |
| PSR-18 | `ClientInterface` | `HttpClient` |

Because the internal transport is `wp_remote_request()`, WordPress filter hooks such as `pre_http_request` work as usual.

## Fluent API

In addition to PSR-18, the component provides a more concise fluent API.

### Sending requests

```php
use WPPack\Component\HttpClient\HttpClient;

// GET request
$response = $http
    ->withHeaders(['Accept' => 'application/json'])
    ->timeout(30)
    ->query(['page' => '1', 'limit' => '20'])
    ->get('https://api.example.com/users');

// JSON POST request
$response = $http->asJson()->post('https://api.example.com/users', [
    'json' => [
        'name' => 'John Doe',
        'email' => 'john@example.com',
    ],
]);

// Form POST request
$response = $http->asForm()->post('https://api.example.com/login', [
    'form_params' => [
        'username' => 'john',
        'password' => 'secret',
    ],
]);
```

The second argument of `get()`, `post()`, and the other request methods accepts the following four keys. Other keys are ignored.

| Key | Description |
|-----|------|
| `headers` | Headers to add to this request only |
| `json` | Data to send encoded as JSON |
| `form_params` | Data to send encoded as a form |
| `body` | A string to send as is. After `asJson()` / `asForm()`, data to encode in that format |

Use `query()` for query parameters and `timeout()` for the timeout.

### Base URI

```php
$api = $http->baseUri('https://api.example.com/v1');

$api->get('/users'); // https://api.example.com/v1/users
```

The base URI is not added to URLs that contain `://`.

### Passing WordPress HTTP API arguments

The array given to `withOptions()` is passed as is to `wp_remote_request()` as its arguments (`redirection`, `sslverify`, `user-agent`, and so on).

```php
$response = $http
    ->withOptions(['redirection' => 0, 'sslverify' => true])
    ->get('https://api.example.com/data');
```

Values from `withOptions()` are applied last and replace existing values with the same key. Passing `headers` replaces all headers, including those set by `withHeaders()` and `asJson()`, so set headers with `withHeaders()`.

### Handling responses

```php
$response = $http->get('https://api.example.com/data');

// Status checks
if ($response->successful()) {
    $data = $response->json();
} elseif ($response->clientError()) {
    $error = $response->json()['message'];
} elseif ($response->serverError()) {
    // Handle the server error
}

// Data access methods
$status = $response->status();          // int
$headers = $response->headers();        // array
$body = $response->body();              // string
$json = $response->json();              // array ([] if the body does not decode to an array)

// PSR-7 compatible methods
$statusCode = $response->getStatusCode();
$body = $response->getBody()->getContents();
$contentType = $response->getHeaderLine('Content-Type');
```

### Error handling

```php
use WPPack\Component\HttpClient\Exception\RequestException;
use WPPack\Component\HttpClient\Exception\ConnectionException;
use Psr\Http\Client\ClientExceptionInterface;

try {
    $response = $http
        ->timeout(10)
        ->get('https://api.example.com/data')
        ->throw();

    return $response->json();
} catch (ConnectionException $e) {
    // Network error (wp_remote_* returned a WP_Error)
    $logger->error('API connection failed', ['exception' => $e]);
    return null;
} catch (RequestException $e) {
    // HTTP error (4xx / 5xx)
    $logger->error('API request failed', ['status' => $e->response->status(), 'exception' => $e]);
    return null;
}
```

## Quick start

### API client class

```php
use WPPack\Component\HttpClient\HttpClient;

class BlogApiClient
{
    public function __construct(private HttpClient $http)
    {
        $this->http = $this->http
            ->baseUri('https://jsonplaceholder.typicode.com')
            ->timeout(30)
            ->withHeaders(['Accept' => 'application/json']);
    }

    public function getPosts(int $page = 1, int $limit = 10): array
    {
        $response = $this->http
            ->query([
                '_page' => (string) $page,
                '_limit' => (string) $limit,
            ])
            ->get('/posts');

        if ($response->failed()) {
            throw new \RuntimeException('Failed to fetch posts');
        }

        return $response->json();
    }

    public function getPost(int $id): array
    {
        $response = $this->http->get("/posts/{$id}");

        if ($response->status() === 404) {
            throw new \RuntimeException('Post not found');
        }

        return $response->json();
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
        $response = $this->http->delete("/posts/{$id}");
        return $response->successful();
    }
}
```

### Authenticated API client

```php
class AuthenticatedApiClient
{
    public function __construct(
        private HttpClient $http,
        private string $apiToken,
    ) {
        $this->http = $this->http->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiToken,
        ]);
    }

    public function getProfile(): array
    {
        return $this->http
            ->get('https://api.example.com/user/profile')
            ->throw()
            ->json();
    }
}

// Basic authentication
$response = $http
    ->withBasicAuth('username', 'password')
    ->get('https://api.example.com/protected');
```

### Integrating third-party libraries through PSR-18

Because the client is PSR-18 compliant, you can use it with any third-party library that supports PSR-18.

```php
use Psr\Http\Client\ClientInterface;

// Inject the WPPack HttpClient as the PSR-18 client
// Internally, WordPress's wp_remote_request() is used
$thirdPartyService = new SomeExternalSdk(
    client: $container->get(ClientInterface::class),
);
```

## Safe requests (SSRF protection)

When you send requests to URLs provided by users (webhook callbacks, external API endpoints, and so on), you need protection against SSRF (Server-Side Request Forgery).

SSRF is an attack in which the attacker manipulates a URL parameter to make the server access internal networks or local services. For example, by setting a webhook URL to `http://169.254.169.254/latest/meta-data/`, an attacker may be able to read EC2 instance metadata, such as the temporary credentials of an IAM role.

### How `reject_unsafe_urls` works

By default, `HttpClient` does not validate URLs and passes them straight to `wp_remote_request()`. The `safe()` method or `SafeHttpClient` enables validation with the WordPress function `wp_http_validate_url()` (the same mechanism as `wp_safe_remote_request()` in WordPress).

Validation runs before the request is sent. It **resolves the host name of the URL through DNS and then checks the IP address**. This also blocks URLs such as `http://evil.example.com/` (a domain that resolves to an internal IP). Only IPv4 addresses are checked, and the name is resolved again when the connection is made. Attacks that change the DNS response between the check and the connection (DNS rebinding) are not prevented, so also restrict internal traffic at the network level if you need that protection.

#### Blocked requests

| Category | Example | Reason |
|---------|-----|------|
| Loopback | `http://127.0.0.1/`, `http://localhost/` | Prevents access to local services |
| Private networks | `http://10.0.1.5/`, `http://192.168.1.1/` | Prevents access to internal networks |
| Link-local | `http://169.254.169.254/` | Protects cloud metadata endpoints (AWS IMDSv1, GCP, and so on) |
| Non-standard ports | `http://example.com:3306/` | Prevents connections to ports of internal services such as databases |
| URLs with credentials | `http://user:pass@example.com/` | Prevents leaking credentials embedded in the URL |
| Unresolvable hosts | `http://nonexistent.internal/` | Rejects hosts that do not exist |

#### Allowed requests

| Category | Example |
|---------|-----|
| External domains (public IP) | `https://api.example.com/webhook` |
| Standard ports (80, 443, 8080) | `https://api.example.com:443/` |
| URLs of your own site | `https://mysite.example.com/wp-json/...` (the IP address is not checked; the port of the site URL is also allowed) |

Use the `http_request_host_is_external` filter to allow an internal host, and the `http_allowed_safe_ports` filter to change the allowed ports.

#### When a request is blocked

When validation fails, WordPress returns `WP_Error('http_request_failed', 'A valid URL was not provided.')`. HttpClient converts it to a `ConnectionException` and throws it.

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;

try {
    $response = $http->safe()->get('http://169.254.169.254/latest/meta-data/');
} catch (ConnectionException $e) {
    // "A valid URL was not provided."
    $e->getMessage();
}
```

Redirect targets are validated in the same way. For example, indirect SSRF through `https://evil.com/redirect` (→ `http://127.0.0.1/admin`) is also blocked.

### Two ways to enable it

There are two ways to enable SSRF protection.

#### The `safe()` fluent method

A fluent method of `HttpClient` that enables SSRF protection ad hoc. It follows the same immutable pattern as `asJson()` and `asForm()` and returns a new instance.

```php
$http = new HttpClient();

// Send a safe request to a URL entered by the user
$response = $http->safe()->get($userProvidedUrl);

// Combine with other fluent methods
$response = $http
    ->safe()
    ->withHeaders(['Authorization' => 'Bearer ' . $token])
    ->timeout(10)
    ->asJson()
    ->post($userProvidedApiUrl, ['json' => $data]);
```

Note that `safe()` returns an `HttpClient` instance, so a later `withOptions(['reject_unsafe_urls' => false])` can disable the protection. It suits ad hoc use, when you want a single request to be safe.

#### The `SafeHttpClient` class

A dedicated subclass of `HttpClient`. Its constructor sets `reject_unsafe_urls => true`, and it overrides `withOptions()` so that the option cannot be disabled.

```php
use WPPack\Component\HttpClient\SafeHttpClient;

$client = new SafeHttpClient();

// reject_unsafe_urls is always enabled
$response = $client->get($userProvidedUrl);

// Passing false to withOptions() is forced back to true internally (tamper-proof)
$client2 = $client->withOptions(['reject_unsafe_urls' => false]);
// → reject_unsafe_urls stays true

// Fluent method chains keep the SafeHttpClient type
$configured = $client->timeout(30)->asJson();
// → $configured is a SafeHttpClient instance
```

### Differences from `HttpClient`

| | `HttpClient` | `HttpClient::safe()` | `SafeHttpClient` |
|---|---|---|---|
| URL validation | None | Validated with `wp_http_validate_url()` | Validated with `wp_http_validate_url()` |
| Connections to private IPs | Allowed | **Blocked** | **Blocked** |
| Port restriction (80/443/8080 only) | None | **Yes** | **Yes** |
| Redirect target validation | None | **Yes** | **Yes** |
| Can be disabled with `withOptions()` | — | Yes | **No** (tamper-proof) |
| Type after fluent chaining | `HttpClient` | `HttpClient` | `SafeHttpClient` |
| Type-level enforcement with DI | — | — | Can be injected as the `SafeHttpClient` type |
| WordPress equivalent | `wp_remote_request()` | Equivalent to `wp_safe_remote_request()` | Equivalent to `wp_safe_remote_request()` |

### Which one to use

| Case | Recommended | Reason |
|--------|------|------|
| Webhook handlers | `SafeHttpClient` | The URL always comes from users. DI enforces safety at the type level |
| OAuth callback verification | `SafeHttpClient` | The redirect target can be controlled from outside |
| URL previews in the admin | `SafeHttpClient` | Prevents access to internal networks even with administrator input |
| One-off checks of user-entered URLs | `safe()` | Ad hoc use for a single request |
| Integration with your own API | `HttpClient` | The URL is hard-coded and trusted |
| Third-party APIs (fixed URL) | `HttpClient` | The endpoint is known and fixed. No SSRF risk |

### Injecting SafeHttpClient with DI

`HttpClientServiceProvider` registers `SafeHttpClient` in the DI container. Injecting it through a constructor type hint is enough to guarantee at the type level that the service handles its URLs safely.

```php
use WPPack\Component\HttpClient\SafeHttpClient;

class WebhookHandler
{
    public function __construct(private SafeHttpClient $http) {}

    public function handle(string $url, array $payload): void
    {
        // reject_unsafe_urls is always enabled — developers cannot disable it by mistake
        $this->http->asJson()->post($url, ['json' => $payload]);
    }
}
```

## Named Hook attributes

→ See the [Hook component documentation](../hook/http-client.md).

## Quick reference

### Request methods

```php
$http->get($url, $options);
$http->post($url, $options);
$http->put($url, $options);
$http->patch($url, $options);
$http->delete($url, $options);
$http->head($url, $options);
```

### Request options

```php
$http->withHeaders(['X-Custom' => 'value'])
     ->withBasicAuth($user, $pass)
     ->timeout(30)
     ->baseUri('https://api.example.com')
     ->query(['param' => 'value'])
     ->asJson()                                // or asForm()
     ->safe()                                  // enable SSRF protection
     ->withOptions(['redirection' => 0]);      // wp_remote_request() arguments
```

### Response methods

```php
// Fluent API
$response->body();          // raw response string
$response->json();          // decoded JSON
$response->status();        // status code
$response->headers();       // all headers
$response->header('name');  // a single header
$response->successful();    // whether it is 2xx
$response->failed();        // whether it is 4xx or 5xx
$response->clientError();   // whether it is 4xx
$response->serverError();   // whether it is 5xx
$response->throw();         // throws on an error response

// PSR-7 compatible
$response->getStatusCode();
$response->getBody()->getContents();
$response->getHeaderLine('Content-Type');
$response->getHeaders();
```

### Main classes

| Class | Description |
|-------|------|
| `HttpClient` | PSR-18 compliant HTTP client (implements `ClientInterface`) |
| `SafeHttpClient` | HttpClient subclass that enforces SSRF protection |
| `Request` | PSR-7 `RequestInterface` implementation |
| `Response` | PSR-7 `ResponseInterface` implementation plus fluent helpers |
| `Uri` | PSR-7 `UriInterface` implementation |
| `Stream` | PSR-7 `StreamInterface` implementation |
| `RequestFactory` | Implementation of the PSR-17 request, stream, and URI factories |
| `Exception\ExceptionInterface` | Common interface of the exceptions in this component |
| `Exception\RequestException` | HTTP error exception |
| `Exception\ConnectionException` | Network error exception |
| `DependencyInjection\HttpClientServiceProvider` | Registers the services in the DI container |

## When to use

**Good fit:**
- Plugins and themes that integrate with external APIs
- Integration with third-party libraries that support PSR-18
- Authenticated API requests

**Consider alternatives for:**
- Simple one-off HTTP requests (when `wp_remote_get()` is enough)

## Dependencies

### Required
- `psr/http-client` — PSR-18 interfaces
- `psr/http-message` — PSR-7 interfaces
- `psr/http-factory` — PSR-17 interfaces

### Recommended
- **Cache component** — response caching
