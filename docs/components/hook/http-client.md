# HttpClient named hook attributes

English | [日本語](../../ja/components/hook/http-client.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/HttpClient/Subscriber/`

### HTTP request hooks

```php
#[PreHttpRequestFilter(priority: 10)]              // Short-circuit the request
#[HttpRequestArgsFilter(priority: 10)]              // Change the request arguments
#[HttpRequestTimeoutFilter(priority: 10)]           // Set the request timeout
#[HttpRequestRedirectCountFilter(priority: 10)]     // Limit the number of redirects
```

### HTTP response hooks

```php
#[HttpResponseFilter(priority: 10)]                 // Process the response
#[HttpApiDebugAction(priority: 10)]                  // Debug HTTP transactions
```

### Transport hooks

```php
#[HttpApiCurlFilter(priority: 10)]                   // Set cURL options
#[HttpApiTransportsFilter(priority: 10)]             // Select the transports (deprecated in WordPress 6.4)
```

### SSL and security

```php
#[HttpRequestHostIsExternalFilter(priority: 10)]     // Decide whether a host is external
#[HttpsSslVerifyFilter(priority: 10)]                // SSL verification
#[HttpsLocalSslVerifyFilter(priority: 10)]           // SSL verification for local requests
#[HttpLocalRequestFilter(priority: 10)]              // Decide whether a request is local
```

`#[HttpApiDebugAction]` is in the `WPPack\Component\Hook\Attribute\HttpClient\Action` namespace. All others are in the `WPPack\Component\Hook\Attribute\HttpClient\Filter` namespace.

> WordPress core does not fire `http_request_redirect_count` or `http_local_request`. To change the redirect limit, use `#[Filter('http_request_redirection_count')]`.

### Example: request interceptor

```php
use WPPack\Component\Hook\Attribute\HttpClient\Filter\PreHttpRequestFilter;
use WPPack\Component\Hook\Attribute\HttpClient\Filter\HttpResponseFilter;

class HttpRequestHandler
{
    #[PreHttpRequestFilter(priority: 10)]
    public function handleRequest($preempt, array $parsedArgs, string $url)
    {
        // Check the cache
        if ($this->shouldCache($url, $parsedArgs)) {
            $cached = $this->cache->get($url, $parsedArgs);
            if ($cached !== false) {
                return $cached;
            }
        }

        return $preempt;
    }

    #[HttpResponseFilter(priority: 10)]
    public function processResponse(array $response, array $parsedArgs, string $url): array
    {
        // Cache successful responses
        if ($response['response']['code'] === 200) {
            if ($this->isCacheable($parsedArgs, $response)) {
                $this->cacheResponse($url, $parsedArgs, $response);
            }
        }

        return $response;
    }
}
```
