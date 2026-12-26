# Safe requests

English | [日本語](../../ja/components/http-client/safe-requests.md)

How to refuse connections to internal networks when you send requests to URLs entered by users, such as webhook targets.

If URLs are not validated, a URL chosen by an attacker can make the server connect to internal networks or local services. This attack is called SSRF (Server-Side Request Forgery). For example, with `http://169.254.169.254/latest/meta-data/` as a webhook URL, an attacker may be able to read the metadata of an EC2 instance, such as the temporary credentials of an IAM role.

## Choosing a client

| Target | Use |
|---|---|
| URLs set in the code, such as your own or third-party APIs | `HttpClient` |
| URLs always set by users or external parties, such as webhooks, OAuth callbacks and URL previews in the admin | `SafeHttpClient` |
| A single request to a URL entered by a user | `HttpClient::safe()` |

They differ as follows.

| | `HttpClient` | `HttpClient::safe()` | `SafeHttpClient` |
|---|---|---|---|
| Validates the URL and redirect targets | No | Yes | Yes |
| Can be disabled with `withOptions()` | — | Yes | No |
| Type returned by the configuration methods | `HttpClient` | `HttpClient` | `SafeHttpClient` |
| Equivalent WordPress function | `wp_remote_request()` | `wp_safe_remote_request()` | `wp_safe_remote_request()` |

## SafeHttpClient

With the type `SafeHttpClient`, the requests of a class are always validated. `HttpClientServiceProvider` registers `SafeHttpClient` in the DI container.

```php
use WPPack\Component\HttpClient\SafeHttpClient;

final class WebhookSender
{
    public function __construct(
        private readonly SafeHttpClient $http,
    ) {}

    public function send(string $url, array $payload): void
    {
        $this->http->asJson()->post($url, ['json' => $payload]);
    }
}
```

Even with `withOptions(['reject_unsafe_urls' => false])`, the value stays `true`.

## safe()

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();

$response = $http
    ->safe()
    ->timeout(10)
    ->asJson()
    ->post($userProvidedUrl, ['json' => $data]);
```

`safe()` returns an `HttpClient`, so a later `withOptions(['reject_unsafe_urls' => false])` disables the validation.

## What is validated

`wp_http_validate_url()` of WordPress validates the URL before the request is sent. The host name is resolved through DNS and the IP address is checked, so a domain that resolves to an internal IP address is refused too. Redirect targets are validated in the same way.

These URLs are refused.

| Type | Example |
|---|---|
| Loopback | `http://127.0.0.1/`, `http://localhost/` |
| Private networks | `http://10.0.1.5/`, `http://192.168.1.1/` |
| Link-local, such as cloud metadata | `http://169.254.169.254/` |
| Ports other than 80, 443 and 8080 | `http://example.com:3306/` |
| URLs with credentials | `http://user:pass@example.com/` |
| Hosts that cannot be resolved through DNS | `http://nonexistent.internal/` |

The host of your own site is allowed without checking its IP address. The port of the site URL is allowed too.

To allow an internal host, use the `http_request_host_is_external` filter. To change the allowed ports, use the `http_allowed_safe_ports` filter.

> [!WARNING]
> Only IPv4 addresses are checked. The name is resolved again for the connection, so attacks that change the DNS response between the check and the connection (DNS rebinding) are not prevented. If you need protection against them, also restrict internal traffic at the network level.

## When a request is refused

A `ConnectionException` is thrown.

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;

try {
    $response = $http->safe()->get('http://169.254.169.254/latest/meta-data/');
} catch (ConnectionException $e) {
    $e->getMessage(); // A valid URL was not provided.
}
```
