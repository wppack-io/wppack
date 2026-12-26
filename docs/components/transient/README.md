# Transient

English | [日本語](../../ja/components/transient/README.md)

Stores temporary data with an expiration. It provides the Transient API of WordPress (`get_transient()`, `set_transient()` and so on) as methods of classes, which a DI container can inject.

| Class | Works with |
|---|---|
| `TransientManager` | The transients of the current site |
| `SiteTransientManager` | The network-wide transients |

## Where to start

| Goal | Page |
|---|---|
| Store, get and delete transients | [Work with transients](#work-with-transients) on this page |
| Keep the response of an external API for a while | [Store an API response](#store-an-api-response) on this page |
| Work with the network-wide transients of a multisite | [Work with network-wide transients](#work-with-network-wide-transients) on this page |
| Decide between Transient and Cache | [Differences from the Cache component](#differences-from-the-cache-component) on this page |
| Use the hooks that run when transients are read or stored | [Transient named hook attributes](../hook/transient.md) |

## Installation

```bash
composer require wppack/transient
```

## Work with transients

```php
use WPPack\Component\Transient\TransientManager;

$transient = new TransientManager();

// Store a value (expires in 1 hour)
$transient->set('api_response', $data, HOUR_IN_SECONDS);

// Get a value. Returns false if it is not found
$data = $transient->get('api_response');

// Delete it
$transient->delete('api_response');
```

| Method | Description |
|---|---|
| `get(string $transient): mixed` | Get a value. `false` if it is not found |
| `set(string $transient, mixed $value, int $expiration = 0): bool` | Store a value. `$expiration` is the lifetime in seconds |
| `delete(string $transient): bool` | Delete a transient |

With `0` as `$expiration`, the transient does not expire. Always setting an expiration is recommended.

## Store an API response

This class returns the stored response if there is one, and otherwise calls the API and stores the result. It sends the HTTP request with [HttpClient](../http-client/README.md) (`wppack/http-client`).

```php
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Transient\TransientManager;

final class ApiClient
{
    public function __construct(
        private readonly TransientManager $transient,
        private readonly HttpClient $http,
    ) {}

    public function getData(): array
    {
        $cached = $this->transient->get('api_response');

        if ($cached !== false) {
            return $cached;
        }

        $response = $this->http->get('https://api.example.com/data');
        $data = json_decode((string) $response->getBody(), true);

        $this->transient->set('api_response', $data, HOUR_IN_SECONDS);

        return $data;
    }
}
```

## Work with network-wide transients

`SiteTransientManager` works with the transients shared by the whole network of a multisite. It has the same methods as `TransientManager`.

```php
use WPPack\Component\Transient\SiteTransientManager;

$siteTransient = new SiteTransientManager();

$siteTransient->set('network_status', $status, DAY_IN_SECONDS);
$status = $siteTransient->get('network_status');
$siteTransient->delete('network_status');
```

## Differences from the Cache component

| | [Cache](../cache/README.md) | Transient |
|---|---|---|
| Use | Caching frequently accessed data | Storing temporary data with an expiration |
| WordPress API | `wp_cache_get()`, `wp_cache_set()` | `get_transient()`, `set_transient()` |
| Stored in | The drop-in (without one, memory during the request) | The database, or the object cache with a drop-in |
| Groups | Supported | Not supported |

When an object cache drop-in (`object-cache.php`) is active, WordPress stores transients in the object cache instead of the database. Installing a drop-in for Redis / Valkey or another backend is enough to change where they are stored, without changes to the code.
