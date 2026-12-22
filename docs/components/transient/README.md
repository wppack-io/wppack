# Transient component

English | [日本語](../../ja/components/transient/README.md)

**Package:** `wppack/transient`
**Namespace:** `WPPack\Component\Transient\`
**Category:** Data

A type-safe wrapper for the WordPress Transient API (`get_transient()` / `set_transient()`). It provides `TransientManager` for a single site and `SiteTransientManager` for multisite.

> [!NOTE]
> When an object cache drop-in (`object-cache.php`) is active, WordPress delegates Transient API calls to the object cache internally. Installing a drop-in for Redis / Valkey or another backend is enough to store transients in the object cache instead of the database.

## Installation

```bash
composer require wppack/transient
```

## Differences from the Cache component

| | Cache | Transient |
|---|-------|----------|
| **Backend** | WordPress Object Cache API | WordPress Transient API |
| **WordPress API** | `wp_cache_get()` / `wp_cache_set()` | `get_transient()` / `set_transient()` |
| **Persistence** | Depends on the drop-in (in-request memory by default) | The database by default. Delegated to the object cache when there is a drop-in |
| **Expiration** | Optional (default 0 = no expiration) | Optional (0 = no expiration; always setting one is recommended) |
| **Groups** | Supports cache groups | No groups |
| **Use** | Caching frequently accessed data | Storing temporary data with an expiration |

## Basic concepts

### Before (traditional WordPress)

```php
// Traditional WordPress - not type-safe
$data = get_transient('api_response');
if ($data === false) {
    $response = wp_remote_get('https://api.example.com/data');
    $data = json_decode(wp_remote_retrieve_body($response), true);
    set_transient('api_response', $data, HOUR_IN_SECONDS);
}
```

### After (WPPack)

```php
use WPPack\Component\Transient\TransientManager;
use WPPack\Component\HttpClient\HttpClient;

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

## TransientManager

The class for the transients of a single site.

### Methods

| Method | Description |
|---------|------|
| `get(string $transient): mixed` | Get a transient value. `false` if not found |
| `set(string $transient, mixed $value, int $expiration = 0): bool` | Store a value |
| `delete(string $transient): bool` | Delete a transient |

### Basic operations

```php
use WPPack\Component\Transient\TransientManager;

$transient = new TransientManager();

// Store data (expires in 1 hour)
$transient->set('api_response', $data, HOUR_IN_SECONDS);

// Retrieve data
$data = $transient->get('api_response');

// Delete
$transient->delete('api_response');
```

## SiteTransientManager

The class for the network-wide transients of a multisite.

### Methods

| Method | Description |
|---------|------|
| `get(string $transient): mixed` | Get a site transient value. `false` if not found |
| `set(string $transient, mixed $value, int $expiration = 0): bool` | Store a value |
| `delete(string $transient): bool` | Delete a site transient |

### Basic operations

```php
use WPPack\Component\Transient\SiteTransientManager;

$siteTransient = new SiteTransientManager();

// Network-wide transient
$siteTransient->set('network_status', $status, DAY_IN_SECONDS);
$status = $siteTransient->get('network_status');
$siteTransient->delete('network_status');
```

## Hook attributes

→ See [Hook component — Transient](../hook/transient.md) for details.

## Main classes

| Class | Description |
|-------|------|
| `TransientManager` | Wrapper for the WordPress Transient API |
| `SiteTransientManager` | Wrapper for the WordPress Site Transient API (multisite) |
