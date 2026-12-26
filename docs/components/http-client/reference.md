# HttpClient reference

English | [日本語](../../ja/components/http-client/reference.md)

The classes and methods. For how to use them, see [HttpClient](README.md).

## HttpClient

`WPPack\Component\HttpClient\HttpClient`

### Configuration

All of them return a new instance.

| Method | Description |
|---|---|
| `withHeaders(array $headers)` | Add headers |
| `withBasicAuth(string $user, string $password)` | Set basic authentication |
| `timeout(int $seconds)` | Set the timeout in seconds |
| `baseUri(string $baseUri)` | Set the base URI |
| `query(array $params)` | Add query parameters |
| `asJson()` | Send data as JSON. Sets `Content-Type` and `Accept` to `application/json` |
| `asForm()` | Send data as a form |
| `safe()` | [Validate the URL](safe-requests.md) |
| `withOptions(array $options)` | Add arguments of `wp_remote_request()` |

### Sending

| Method | Returns |
|---|---|
| `get(string $url, array $options = [])` | `Response` |
| `post(string $url, array $options = [])` | `Response` |
| `put(string $url, array $options = [])` | `Response` |
| `patch(string $url, array $options = [])` | `Response` |
| `delete(string $url, array $options = [])` | `Response` |
| `head(string $url, array $options = [])` | `Response` |
| `sendRequest(RequestInterface $request)` | `ResponseInterface` |

## Response

`WPPack\Component\HttpClient\Response`

| Method | Returns | Description |
|---|---|---|
| `status()` | `int` | Status code |
| `body()` | `string` | Response body |
| `json()` | `array` | Array decoded from JSON |
| `headers()` | `array<string, list<string>>` | All headers |
| `header(string $name)` | `?string` | First value of the given header |
| `successful()` | `bool` | Whether it is 2xx |
| `failed()` | `bool` | Whether it is 4xx or 5xx |
| `clientError()` | `bool` | Whether it is 4xx |
| `serverError()` | `bool` | Whether it is 5xx |
| `throw(?RequestInterface $request = null)` | `self` | Throw a `RequestException` for 4xx or 5xx |

The methods of `ResponseInterface` of PSR-7, such as `getStatusCode()`, `getBody()` and `getHeaderLine()`, are available too.

## Classes

| Class | Description |
|---|---|
| `HttpClient` | HTTP client |
| `SafeHttpClient` | HTTP client that always validates the URL |
| `Request` | PSR-7 request |
| `Response` | PSR-7 response |
| `Uri` | PSR-7 URI |
| `Stream` | PSR-7 stream |
| `RequestFactory` | PSR-17 factory for requests, streams and URIs |
| `Exception\ExceptionInterface` | Common interface of the exceptions in this component |
| `Exception\RequestException` | 4xx or 5xx response. `response` holds the response |
| `Exception\ConnectionException` | Network error |
| `DependencyInjection\HttpClientServiceProvider` | Registers `HttpClient`, `SafeHttpClient` and `ClientInterface` in the DI container |
