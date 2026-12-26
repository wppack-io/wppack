# Option named hook attributes

English | [日本語](../../ja/components/hook/option.md)

Attributes for the hooks of options (reading, saving and site options). The namespaces are `WPPack\Component\Hook\Attribute\Option\Action` and `WPPack\Component\Hook\Attribute\Option\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[UpdateOptionAction(string $name)]` | `update_option_{name}` | Run after an option is updated |
| `#[AddOptionAction(string $name)]` | `add_option_{name}` | Run after an option is created for the first time |
| `#[DeleteOptionAction(string $name)]` | `delete_option_{name}` | Run after an option is deleted |
| `#[UpdateSiteOptionAction(string $name)]` | `update_site_option_{name}` | Run after a site option is updated |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[PreOptionFilter(string $name)]` | `pre_option_{name}` | Return a value before the option is read from the database |
| `#[OptionFilter(string $name)]` | `option_{name}` | Change the value read from the database |
| `#[DefaultOptionFilter(string $name)]` | `default_option_{name}` | Return the default value of an option that is not in the database |
| `#[PreUpdateOptionFilter(string $name)]` | `pre_update_option_{name}` | Validate or change a value before it is saved |
| `#[PreSiteOptionFilter(string $name)]` | `pre_site_option_{name}` | Return a value before a site option is read |
| `#[SiteOptionFilter(string $name)]` | `site_option_{name}` | Change the value of a site option after it is read |

## Notes

`name` is the name of the option. With `#[PreOptionFilter]` and `#[PreSiteOptionFilter]`, returning `false` continues with the normal read from the database, and any other value is used as the result.

## Example

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Option\Action\AddOptionAction;
use WPPack\Component\Hook\Attribute\Option\Action\DeleteOptionAction;
use WPPack\Component\Hook\Attribute\Option\Action\UpdateOptionAction;
use WPPack\Component\Hook\Attribute\Option\Action\UpdateSiteOptionAction;
use WPPack\Component\Hook\Attribute\Option\Filter\DefaultOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\OptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\PreOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\PreSiteOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\PreUpdateOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\SiteOptionFilter;

final class OptionSubscriber
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[PreOptionFilter('blogname')]
    public function overrideSiteName(mixed $preValue): mixed
    {
        return defined('SITE_NAME_OVERRIDE') ? SITE_NAME_OVERRIDE : $preValue;
    }

    #[OptionFilter('blogdescription')]
    public function fillDescription(mixed $value): mixed
    {
        return $value ?: 'Default site description';
    }

    // $passedDefault is true if a default value was passed to get_option()
    #[DefaultOptionFilter('my_plugin_settings')]
    public function provideDefaults(mixed $default, string $option, bool $passedDefault): mixed
    {
        return $passedDefault ? $default : ['enabled' => true, 'max_retries' => 3];
    }

    #[PreUpdateOptionFilter('my_plugin_settings')]
    public function sanitizeSettings(mixed $value, mixed $oldValue, string $option): mixed
    {
        if (is_array($value)) {
            $value['max_retries'] = max(1, min(10, (int) ($value['max_retries'] ?? 3)));
        }

        return $value;
    }

    #[UpdateOptionAction('my_plugin_settings')]
    public function onUpdated(mixed $oldValue, mixed $newValue, string $option): void
    {
        wp_cache_flush_group('my_plugin');
        $this->logger->info('Settings updated', ['option' => $option, 'changed_by' => get_current_user_id()]);
    }

    #[AddOptionAction('my_plugin_settings')]
    public function onAdded(string $option, mixed $value): void
    {
        $this->logger->info('Settings initialized', ['option' => $option]);
    }

    #[DeleteOptionAction('my_plugin_settings')]
    public function onDeleted(string $option): void
    {
        delete_transient('my_plugin_cache');
    }

    #[PreSiteOptionFilter('network_settings')]
    public function overrideNetworkSettings(mixed $preValue): mixed
    {
        return $preValue;
    }

    #[SiteOptionFilter('network_settings')]
    public function filterNetworkSettings(mixed $value): mixed
    {
        return $value;
    }

    #[UpdateSiteOptionAction('network_settings')]
    public function onNetworkSettingsUpdated(string $option, mixed $newValue, mixed $oldValue, int $networkId): void
    {
        $this->logger->info('Network settings updated', ['network_id' => $networkId]);
    }
}
```
