# Transient named hook attributes

English | [日本語](../../ja/components/hook/transient.md)

> Recommended location for subscribers that use named hooks: `src/Transient/Subscriber/`

The Hook component provides named hook attributes for the WordPress transient hooks.

## Transient read hooks

### #[PreTransientFilter]

Intercepts a transient value before it is read from the database.

**WordPress hook:** `pre_transient_{$transient}`

```php
use WPPack\Component\Hook\Attribute\Transient\Filter\PreTransientFilter;

class TransientInterceptor
{
    #[PreTransientFilter('external_api_data', priority: 10)]
    public function interceptApiData(mixed $preValue): mixed
    {
        // Check the in-memory cache first
        if (isset($this->memoryCache['external_api_data'])) {
            return $this->memoryCache['external_api_data'];
        }

        // Returning false continues with the normal transient lookup
        return false;
    }
}
```

### #[TransientFilter]

Filters a transient value after it is read from the database.

**WordPress hook:** `transient_{$transient}`

```php
use WPPack\Component\Hook\Attribute\Transient\Filter\TransientFilter;

class TransientProcessor
{
    #[TransientFilter('cached_products', priority: 10)]
    public function processProducts(mixed $value): mixed
    {
        if (is_array($value)) {
            // Exclude discontinued products
            return array_filter($value, fn($p) => $p['status'] !== 'discontinued');
        }

        return $value;
    }
}
```

## Transient write hooks

### #[PreSetTransientFilter]

Validates or changes a transient value before it is saved.

**WordPress hook:** `pre_set_transient_{$transient}`

```php
use WPPack\Component\Hook\Attribute\Transient\Filter\PreSetTransientFilter;

class TransientValidator
{
    #[PreSetTransientFilter('api_cache', priority: 10)]
    public function validateBeforeSave(mixed $value, int $expiration, string $transient): mixed
    {
        // Ensure the required structure
        if (is_array($value) && !isset($value['cached_at'])) {
            $value['cached_at'] = time();
        }

        return $value;
    }
}
```

### #[TransientTimeoutFilter]

Changes the expiration of a transient.

**WordPress hook:** `expiration_of_transient_{$transient}`

```php
use WPPack\Component\Hook\Attribute\Transient\Filter\TransientTimeoutFilter;

class TransientTimeoutManager
{
    #[TransientTimeoutFilter('heavy_computation', priority: 10)]
    public function adjustTimeout(int $expiration, mixed $value, string $transient): int
    {
        // Extend the cache time during off-peak hours
        $hour = (int) date('G');
        if ($hour >= 0 && $hour <= 6) {
            return $expiration * 2;
        }

        return $expiration;
    }
}
```

### #[SetTransientAction]

Runs an action after a transient is saved.

**WordPress hook:** `set_transient_{$transient}`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Transient\Action\SetTransientAction;

class TransientMonitor
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[SetTransientAction('api_cache', priority: 10)]
    public function onApiCacheSet(mixed $value, int $expiration, string $transient): void
    {
        $this->logger->debug('API cache updated', [
            'transient' => $transient,
            'expiration' => $expiration,
            'size' => strlen(maybe_serialize($value)),
        ]);
    }
}
```

### #[DeletedTransientAction]

Runs an action after a transient is deleted.

**WordPress hook:** `deleted_transient`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Transient\Action\DeletedTransientAction;

class TransientCleanupHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[DeletedTransientAction(priority: 10)]
    public function onTransientDeleted(string $transient): void
    {
        $this->logger->info('Transient deleted', [
            'transient' => $transient,
        ]);
    }
}
```

## Site transient hooks (multisite)

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreSiteTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\SiteTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Action\SetSiteTransientAction;

class NetworkCacheHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[PreSiteTransientFilter('update_plugins', priority: 10)]
    public function interceptPluginUpdates(mixed $preValue): mixed
    {
        // Custom plugin update logic
        return false;
    }

    #[SiteTransientFilter('update_themes', priority: 10)]
    public function filterThemeUpdates(mixed $value): mixed
    {
        // Filter the theme update data
        return $value;
    }

    #[SetSiteTransientAction('update_core', priority: 10)]
    public function onCoreUpdateCached(mixed $value, int $expiration): void
    {
        $this->logger->info('Core update transient refreshed');
    }
}
```

## Quick reference

```php
// Transient read
#[PreTransientFilter('name', priority: 10)]      // Before a transient is read
#[TransientFilter('name', priority: 10)]          // After a transient is read

// Transient write
#[PreSetTransientFilter('name', priority: 10)]    // Before a transient is saved
#[TransientTimeoutFilter('name', priority: 10)]   // Change the expiration
#[SetTransientAction('name', priority: 10)]       // After a transient is saved
#[DeletedTransientAction(priority: 10)]           // After a transient is deleted

// Site transients (multisite)
#[PreSiteTransientFilter('name', priority: 10)]   // Before a site transient is read
#[SiteTransientFilter('name', priority: 10)]      // After a site transient is read
#[SetSiteTransientAction('name', priority: 10)]   // After a site transient is saved
```
