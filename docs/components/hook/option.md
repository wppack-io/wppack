# Option named hook attributes

English | [日本語](../../ja/components/hook/option.md)

> Recommended location for subscribers that use named hooks: `src/Option/Subscriber/`

The Hook component provides named hook attributes for the WordPress option hooks.

## Option read hooks

### #[PreOptionFilter]

Intercepts an option value before it is read from the database.

**WordPress hook:** `pre_option_{$option}`

```php
use WPPack\Component\Hook\Attribute\Option\Filter\PreOptionFilter;

class OptionInterceptor
{
    #[PreOptionFilter('blogname', priority: 10)]
    public function filterSiteName(mixed $preValue): mixed
    {
        // Returning a value short-circuits the database lookup
        if (defined('SITE_NAME_OVERRIDE')) {
            return SITE_NAME_OVERRIDE;
        }

        // Returning false continues with the normal database lookup
        return false;
    }
}
```

### #[OptionFilter]

Filters an option value after it is read from the database.

**WordPress hook:** `option_{$option}`

```php
use WPPack\Component\Hook\Attribute\Option\Filter\OptionFilter;

class OptionProcessor
{
    #[OptionFilter('blogdescription', priority: 10)]
    public function filterDescription(mixed $value): mixed
    {
        if (empty($value)) {
            return 'Default site description';
        }

        return $value;
    }
}
```

### #[DefaultOptionFilter]

Provides a default value for an option that does not exist in the database.

**WordPress hook:** `default_option_{$option}`

```php
use WPPack\Component\Hook\Attribute\Option\Filter\DefaultOptionFilter;

class OptionDefaults
{
    #[DefaultOptionFilter('my_plugin_settings', priority: 10)]
    public function provideDefaults(mixed $default, string $option, bool $passedDefault): mixed
    {
        if (!$passedDefault) {
            return [
                'version' => '1.0.0',
                'enabled' => true,
                'features' => ['basic'],
            ];
        }

        return $default;
    }
}
```

## Option write hooks

### #[PreUpdateOptionFilter]

Validates or changes an option value before it is saved.

**WordPress hook:** `pre_update_option_{$option}`

```php
use WPPack\Component\Hook\Attribute\Option\Filter\PreUpdateOptionFilter;

class OptionValidator
{
    #[PreUpdateOptionFilter('my_plugin_settings', priority: 10)]
    public function validateBeforeSave(mixed $value, mixed $oldValue, string $option): mixed
    {
        // Sanitize the values
        if (is_array($value)) {
            $value['api_key'] = sanitize_text_field($value['api_key'] ?? '');
            $value['max_retries'] = max(1, min(10, (int) ($value['max_retries'] ?? 3)));
        }

        return $value;
    }
}
```

### #[UpdateOptionAction]

Runs an action after an option is updated.

**WordPress hook:** `update_option_{$option}`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Option\Action\UpdateOptionAction;

class OptionChangeHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[UpdateOptionAction('my_plugin_settings', priority: 10)]
    public function onSettingsUpdated(mixed $oldValue, mixed $newValue, string $option): void
    {
        // Clear the cache
        wp_cache_flush_group('my_plugin');

        // Log the change
        $this->logger->info('Settings updated', [
            'option' => $option,
            'changed_by' => get_current_user_id(),
        ]);
    }
}
```

### #[AddOptionAction]

Runs an action when an option is created for the first time.

**WordPress hook:** `add_option_{$option}`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Option\Action\AddOptionAction;

class OptionCreationHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[AddOptionAction('my_plugin_settings', priority: 10)]
    public function onSettingsCreated(string $option, mixed $value): void
    {
        $this->logger->info('Plugin settings initialized', [
            'option' => $option,
        ]);
    }
}
```

### #[DeleteOptionAction]

Runs an action when an option is deleted.

**WordPress hook:** `delete_option_{$option}`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Option\Action\DeleteOptionAction;

class OptionDeletionHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[DeleteOptionAction('my_plugin_settings', priority: 10)]
    public function onSettingsDeleted(string $option): void
    {
        // Clean up related data
        delete_transient('my_plugin_cache');
        $this->logger->info('Plugin settings deleted');
    }
}
```

## Site option hooks (multisite)

```php
use WPPack\Component\Hook\Attribute\Option\Filter\PreSiteOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Filter\SiteOptionFilter;
use WPPack\Component\Hook\Attribute\Option\Action\UpdateSiteOptionAction;

class NetworkOptionHandler
{
    #[PreSiteOptionFilter('network_settings', priority: 10)]
    public function filterNetworkOption(mixed $preValue): mixed
    {
        // Short-circuit the network option lookup
        return false;
    }

    #[SiteOptionFilter('network_settings', priority: 10)]
    public function processNetworkOption(mixed $value): mixed
    {
        return $value;
    }

    #[UpdateSiteOptionAction('network_settings', priority: 10)]
    public function onNetworkSettingsUpdated(string $option, mixed $newValue, mixed $oldValue, int $networkId): void
    {
        // Apply to all sites in the network
    }
}
```

## Quick reference

```php
// Option read
#[PreOptionFilter('option_name', priority: 10)]      // Before the database read
#[OptionFilter('option_name', priority: 10)]         // After the database read
#[DefaultOptionFilter('option_name', priority: 10)]  // Default value provider

// Option write
#[PreUpdateOptionFilter('option_name', priority: 10)]  // Before saving (validation)
#[UpdateOptionAction('option_name', priority: 10)]     // After an update
#[AddOptionAction('option_name', priority: 10)]        // After the first creation
#[DeleteOptionAction('option_name', priority: 10)]     // After deletion

// Multisite (site options)
#[PreSiteOptionFilter('option_name', priority: 10)]    // Before a site option is read
#[SiteOptionFilter('option_name', priority: 10)]       // After a site option is read
#[UpdateSiteOptionAction('option_name', priority: 10)] // After a site option is updated
```
