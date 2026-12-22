# HttpClient Named Hook アトリビュート

[English](../../../components/hook/http-client.md) | 日本語

## Named Hook アトリビュート

> Named Hook を使用するサブスクライバーの推奨配置先: `src/HttpClient/Subscriber/`

### HTTP リクエストフック

```php
#[PreHttpRequestFilter(priority: 10)]              // リクエストのショートサーキット
#[HttpRequestArgsFilter(priority: 10)]              // リクエスト引数の変更
#[HttpRequestTimeoutFilter(priority: 10)]           // リクエストタイムアウトの設定
#[HttpRequestRedirectCountFilter(priority: 10)]     // リダイレクト回数の制限
```

### HTTP レスポンスフック

```php
#[HttpResponseFilter(priority: 10)]                 // レスポンスの処理
#[HttpApiDebugAction(priority: 10)]                  // HTTP トランザクションのデバッグ
```

### トランスポートフック

```php
#[HttpApiCurlFilter(priority: 10)]                   // cURL オプションの設定
#[HttpApiTransportsFilter(priority: 10)]             // トランスポートの選択（WordPress 6.4 で非推奨）
```

### SSL/セキュリティ

```php
#[HttpRequestHostIsExternalFilter(priority: 10)]     // 外部ホストの判定
#[HttpsSslVerifyFilter(priority: 10)]                // SSL 検証
#[HttpsLocalSslVerifyFilter(priority: 10)]           // ローカル SSL 検証
#[HttpLocalRequestFilter(priority: 10)]              // ローカルリクエストの判定
```

`#[HttpApiDebugAction]` は `WPPack\Component\Hook\Attribute\HttpClient\Action`、それ以外は `WPPack\Component\Hook\Attribute\HttpClient\Filter` 名前空間にあります。

> WordPress コアは `http_request_redirect_count` と `http_local_request` を発火しません。リダイレクト回数の上限を変更するには `#[Filter('http_request_redirection_count')]` を使います。

### 使用例：リクエストインターセプター

```php
use WPPack\Component\Hook\Attribute\HttpClient\Filter\PreHttpRequestFilter;
use WPPack\Component\Hook\Attribute\HttpClient\Filter\HttpResponseFilter;

class HttpRequestHandler
{
    #[PreHttpRequestFilter(priority: 10)]
    public function handleRequest($preempt, array $parsedArgs, string $url)
    {
        // キャッシュの確認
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
        // 成功レスポンスをキャッシュ
        if ($response['response']['code'] === 200) {
            if ($this->isCacheable($parsedArgs, $response)) {
                $this->cacheResponse($url, $parsedArgs, $response);
            }
        }

        return $response;
    }
}
```
