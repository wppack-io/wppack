# PSR-18

English | [日本語](../../ja/components/http-client/psr-18.md)

`HttpClient` implements `ClientInterface` of PSR-18. You can pass it to libraries that support PSR-18, or write classes that do not depend on a particular client.

## Passing it to a library

```php
use WPPack\Component\HttpClient\HttpClient;

$sdk = new SomeExternalSdk(client: new HttpClient());
```

## Sending with the PSR interfaces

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

`sendRequest()` does not throw for 4xx and 5xx responses. It throws a `ConnectionException` only for network errors.

## Registering in a DI container

`HttpClientServiceProvider` registers `ClientInterface` as an alias of `HttpClient`. It does not register `RequestFactoryInterface`, so add it if you use it.

```php
use Psr\Http\Message\RequestFactoryInterface;
use WPPack\Component\HttpClient\DependencyInjection\HttpClientServiceProvider;
use WPPack\Component\HttpClient\RequestFactory;

$builder->addServiceProvider(new HttpClientServiceProvider());
$builder->register(RequestFactory::class);
$builder->setAlias(RequestFactoryInterface::class, RequestFactory::class);
```

## Interfaces and implementations

| PSR | Interface | Implementation |
|---|---|---|
| PSR-7 | `RequestInterface` | `Request` |
| PSR-7 | `ResponseInterface` | `Response` |
| PSR-7 | `UriInterface` | `Uri` |
| PSR-7 | `StreamInterface` | `Stream` |
| PSR-17 | `RequestFactoryInterface`, `StreamFactoryInterface`, `UriFactoryInterface` | `RequestFactory` |
| PSR-18 | `ClientInterface` | `HttpClient` |
