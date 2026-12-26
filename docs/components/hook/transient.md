# Transient named hook attributes

English | [日本語](../../ja/components/hook/transient.md)

Attributes for the hooks of transients (reading, saving and site transients). The namespaces are `WPPack\Component\Hook\Attribute\Transient\Action` and `WPPack\Component\Hook\Attribute\Transient\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SetTransientAction(string $name)]` | `set_transient_{name}` | Run after a transient is saved |
| `#[DeletedTransientAction]` | `deleted_transient` | Run after a transient is deleted |
| `#[SetSiteTransientAction(string $name)]` | `set_site_transient_{name}` | Run after a site transient is saved |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[PreTransientFilter(string $name)]` | `pre_transient_{name}` | Return a value before a transient is read |
| `#[TransientFilter(string $name)]` | `transient_{name}` | Change the value of a transient after it is read |
| `#[PreSetTransientFilter(string $name)]` | `pre_set_transient_{name}` | Validate or change a value before it is saved |
| `#[TransientTimeoutFilter(string $name)]` | `expiration_of_transient_{name}` | Change the expiration of a transient |
| `#[PreSiteTransientFilter(string $name)]` | `pre_site_transient_{name}` | Return a value before a site transient is read |
| `#[SiteTransientFilter(string $name)]` | `site_transient_{name}` | Change the value of a site transient after it is read |

## Notes

`name` is the name of the transient. With `#[PreTransientFilter]` and `#[PreSiteTransientFilter]`, returning `false` continues with the normal read, and any other value is used as the result.

## Example

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Transient\Action\DeletedTransientAction;
use WPPack\Component\Hook\Attribute\Transient\Action\SetSiteTransientAction;
use WPPack\Component\Hook\Attribute\Transient\Action\SetTransientAction;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreSetTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreSiteTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\PreTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\SiteTransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\TransientFilter;
use WPPack\Component\Hook\Attribute\Transient\Filter\TransientTimeoutFilter;

final class TransientSubscriber
{
    /** @var array<string, mixed> */
    private array $memory = [];

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[PreTransientFilter('api_cache')]
    public function useMemory(mixed $preValue): mixed
    {
        return $this->memory['api_cache'] ?? $preValue;
    }

    #[TransientFilter('cached_products')]
    public function removeDiscontinued(mixed $value): mixed
    {
        return is_array($value)
            ? array_filter($value, static fn(array $product): bool => $product['status'] !== 'discontinued')
            : $value;
    }

    #[PreSetTransientFilter('api_cache')]
    public function addTimestamp(mixed $value, int $expiration, string $transient): mixed
    {
        return is_array($value) ? $value + ['cached_at' => time()] : $value;
    }

    #[TransientTimeoutFilter('heavy_computation')]
    public function extendExpiration(int $expiration, mixed $value, string $transient): int
    {
        return $expiration * 2;
    }

    #[SetTransientAction('api_cache')]
    public function onSaved(mixed $value, int $expiration, string $transient): void
    {
        $this->memory[$transient] = $value;
    }

    #[DeletedTransientAction]
    public function onDeleted(string $transient): void
    {
        unset($this->memory[$transient]);
    }

    #[PreSiteTransientFilter('update_plugins')]
    public function overridePluginUpdates(mixed $preValue): mixed
    {
        return $preValue;
    }

    #[SiteTransientFilter('update_themes')]
    public function filterThemeUpdates(mixed $value): mixed
    {
        return $value;
    }

    #[SetSiteTransientAction('update_core')]
    public function onCoreUpdateSaved(mixed $value, int $expiration): void
    {
        $this->logger->info('Core update transient refreshed');
    }
}
```
