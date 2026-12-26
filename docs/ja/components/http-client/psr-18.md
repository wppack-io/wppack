# PSR-18

[English](../../../components/http-client/psr-18.md) | 日本語

`HttpClient` は PSR-18 の `ClientInterface` を実装しています。PSR-18 に対応したライブラリに渡したり、特定のクライアントに依存しないクラスを作成したりできます。

## ライブラリに渡す

```php
use WPPack\Component\HttpClient\HttpClient;

$sdk = new SomeExternalSdk(client: new HttpClient());
```

## PSR のインターフェースで送信する

```php
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

final class ExternalApiService
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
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

        return json_decode((string) $response->getBody(), true);
    }
}
```

`sendRequest()` は、4xx と 5xx のレスポンスでは例外をスローしません。ネットワークエラーの場合だけ、`ConnectionException` をスローします。

## DI コンテナに登録する

`HttpClientServiceProvider` は、`ClientInterface` を `HttpClient` の別名として登録します。`RequestFactoryInterface` は登録しないため、使用する場合は追加してください。

```php
use Psr\Http\Message\RequestFactoryInterface;
use WPPack\Component\HttpClient\DependencyInjection\HttpClientServiceProvider;
use WPPack\Component\HttpClient\RequestFactory;

$builder->addServiceProvider(new HttpClientServiceProvider());
$builder->register(RequestFactory::class);
$builder->setAlias(RequestFactoryInterface::class, RequestFactory::class);
```

## インターフェースと実装

| PSR | インターフェース | 実装 |
|---|---|---|
| PSR-7 | `RequestInterface` | `Request` |
| PSR-7 | `ResponseInterface` | `Response` |
| PSR-7 | `UriInterface` | `Uri` |
| PSR-7 | `StreamInterface` | `Stream` |
| PSR-17 | `RequestFactoryInterface`, `StreamFactoryInterface`, `UriFactoryInterface` | `RequestFactory` |
| PSR-18 | `ClientInterface` | `HttpClient` |
