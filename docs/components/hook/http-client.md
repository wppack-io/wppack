# HttpClient named hook attributes

English | [日本語](../../ja/components/hook/http-client.md)

Attributes for the hooks of the WordPress HTTP API (requests, responses and SSL verification). The namespaces are `WPPack\Component\Hook\Attribute\HttpClient\Action` and `WPPack\Component\Hook\Attribute\HttpClient\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[HttpApiDebugAction]` | `http_api_debug` | Debug HTTP transactions |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[PreHttpRequestFilter]` | `pre_http_request` | Return a response without sending the request |
| `#[HttpRequestArgsFilter]` | `http_request_args` | Change the request arguments |
| `#[HttpRequestTimeoutFilter]` | `http_request_timeout` | Change the request timeout |
| `#[HttpRequestRedirectCountFilter]` | `http_request_redirection_count` | Change the maximum number of redirects |
| `#[HttpResponseFilter]` | `http_response` | Change the response |
| `#[HttpApiCurlFilter]` | `http_api_curl` | Set cURL options |
| `#[HttpApiTransportsFilter]` | `http_api_transports` | Select the transports (deprecated in WordPress 6.4) |
| `#[HttpRequestHostIsExternalFilter]` | `http_request_host_is_external` | Decide whether a host is external |
| `#[HttpsSslVerifyFilter]` | `https_ssl_verify` | Change whether SSL certificates are verified |
| `#[HttpsLocalSslVerifyFilter]` | `https_local_ssl_verify` | Change whether SSL certificates are verified for local requests |

## Example

```php
use WPPack\Component\Hook\Attribute\HttpClient\Filter\HttpResponseFilter;
use WPPack\Component\Hook\Attribute\HttpClient\Filter\PreHttpRequestFilter;

// Cache the responses of requests to an API for one hour
final class HttpCacheSubscriber
{
    #[PreHttpRequestFilter]
    public function useCachedResponse(
        false|array|\WP_Error $preempt,
        array $parsedArgs,
        string $url,
    ): false|array|\WP_Error {
        $cached = $this->isCacheable($parsedArgs, $url) ? get_transient('http_' . md5($url)) : false;

        return $cached === false ? $preempt : $cached;
    }

    #[HttpResponseFilter]
    public function cacheResponse(array $response, array $parsedArgs, string $url): array
    {
        if ($this->isCacheable($parsedArgs, $url) && $response['response']['code'] === 200) {
            set_transient('http_' . md5($url), $response, HOUR_IN_SECONDS);
        }

        return $response;
    }

    private function isCacheable(array $parsedArgs, string $url): bool
    {
        return $parsedArgs['method'] === 'GET' && str_starts_with($url, 'https://api.example.com/');
    }
}
```
