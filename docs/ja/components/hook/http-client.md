# HttpClient Named Hook アトリビュート

[English](../../../components/hook/http-client.md) | 日本語

WordPress の HTTP API のフック（リクエスト、レスポンス、SSL の検証）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\HttpClient\Action` と `WPPack\Component\Hook\Attribute\HttpClient\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[HttpApiDebugAction]` | `http_api_debug` | HTTP 通信をデバッグする |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[PreHttpRequestFilter]` | `pre_http_request` | リクエストを送信せずに応答を返す |
| `#[HttpRequestArgsFilter]` | `http_request_args` | リクエストの引数を変更する |
| `#[HttpRequestTimeoutFilter]` | `http_request_timeout` | リクエストのタイムアウトを変更する |
| `#[HttpRequestRedirectCountFilter]` | `http_request_redirection_count` | リダイレクトの最大回数を変更する |
| `#[HttpResponseFilter]` | `http_response` | レスポンスを変更する |
| `#[HttpApiCurlFilter]` | `http_api_curl` | cURL のオプションを設定する |
| `#[HttpApiTransportsFilter]` | `http_api_transports` | トランスポートを選択する（WordPress 6.4 で非推奨） |
| `#[HttpRequestHostIsExternalFilter]` | `http_request_host_is_external` | 外部のホストかどうかを判定する |
| `#[HttpsSslVerifyFilter]` | `https_ssl_verify` | SSL 証明書を検証するかどうかを変更する |
| `#[HttpsLocalSslVerifyFilter]` | `https_local_ssl_verify` | サイト自身へのリクエストで SSL 証明書を検証するかどうかを変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\HttpClient\Filter\HttpResponseFilter;
use WPPack\Component\Hook\Attribute\HttpClient\Filter\PreHttpRequestFilter;

// API へのリクエストのレスポンスを 1 時間キャッシュする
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
