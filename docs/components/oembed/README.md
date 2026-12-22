# OEmbed component

English | [日本語](../../ja/components/oembed/README.md)

**Package:** `wppack/oembed`
**Namespace:** `WPPack\Component\OEmbed\`
**Category:** Content

A component that wraps the WordPress oEmbed API in modern PHP and registers and manages oEmbed providers in one place. To use the WordPress hooks related to oEmbed, use the Named Hook attributes of the Hook component.

## Installation

```bash
composer require wppack/oembed
```

To use the Named Hook attributes, you also need `wppack/hook`.

## Basic concepts

### Before (traditional WordPress)

```php
// Traditional WordPress - procedural and scattered
add_action('init', function() {
    wp_oembed_add_provider(
        'https://example.com/videos/*',
        'https://example.com/oembed',
        false
    );
    wp_oembed_add_provider(
        '#https?://custom\.site/.*#i',
        'https://custom.site/oembed',
        true
    );
});

add_filter('oembed_result', function ($html, $url, $args) {
    if (str_contains($url, 'youtube.com')) {
        $html = '<div class="video-wrapper">' . $html . '</div>';
    }
    return $html;
}, 10, 3);
```

### After (WPPack)

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;
use WPPack\Component\OEmbed\OEmbedProviderInterface;
use WPPack\Component\OEmbed\OEmbedProviderRegistry;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedResultFilter;

class MyOEmbedProviders implements OEmbedProviderInterface
{
    public function getProviders(): array
    {
        return [
            new OEmbedProviderDefinition('https://example.com/videos/*', 'https://example.com/oembed'),
            new OEmbedProviderDefinition('#https?://custom\.site/.*#i', 'https://custom.site/oembed', regex: true),
        ];
    }
}

$registry = new OEmbedProviderRegistry();
$registry->addProvider(new MyOEmbedProviders());
add_action('init', $registry->register(...));

#[AsHookSubscriber]
final class VideoEmbedCustomizer
{
    #[OembedResultFilter]
    public function wrapYouTube(string|false $html, string $url, string|array $args): string|false
    {
        if (!$html || !str_contains($url, 'youtube.com')) {
            return $html;
        }

        return '<div class="video-wrapper">' . $html . '</div>';
    }
}
```

## Main classes

| Class | Description |
|--------|------|
| `OEmbedProviderDefinition` | oEmbed provider definition (value object) |
| `OEmbedProviderInterface` | Interface that provides providers |
| `OEmbedProviderRegistry` | Registers and manages providers |

## OEmbedProviderInterface

An interface for keeping provider definitions in a class. Pass the implementing class to `OEmbedProviderRegistry::addProvider()`. The DI container does not collect it automatically.

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;
use WPPack\Component\OEmbed\OEmbedProviderInterface;

class CustomProviders implements OEmbedProviderInterface
{
    public function getProviders(): array
    {
        return [
            new OEmbedProviderDefinition('https://example.com/*', 'https://example.com/oembed'),
            new OEmbedProviderDefinition('#https?://custom\.site/.*#i', 'https://custom.site/oembed', regex: true),
        ];
    }
}
```

## OEmbedProviderRegistry

A registry that registers and manages providers.

### Bulk registration with providers

Add providers with `addProvider()`, and register them all with `register()`. Call `register()` on the `init` hook.

```php
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

$registry = new OEmbedProviderRegistry();
$registry->addProvider(new CustomProviders());

add_action('init', $registry->register(...)); // Calls wp_oembed_add_provider()
```

### Direct registration

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

#[AsHookSubscriber]
class OEmbedManager
{
    public function __construct(
        private readonly OEmbedProviderRegistry $registry,
    ) {}

    #[InitAction]
    public function registerProviders(): void
    {
        $this->registry->addDefinition(
            'https://example.com/*',
            'https://example.com/oembed',
        );

        $this->registry->addDefinition(
            '#https?://custom\.site/.*#i',
            'https://custom.site/oembed',
            regex: true,
        );
    }
}
```

### API reference

```php
$registry->addProvider(OEmbedProviderInterface $provider): void
$registry->register(): void                          // Registers all definitions of the providers
$registry->addDefinition(string $format, string $endpoint, bool $regex = false): void
$registry->unregister(string $format): void
$registry->hasProvider(string $format): bool
$registry->all(): array           // list<OEmbedProviderDefinition>
```

`hasProvider()` and `all()` cover only the providers registered with this `OEmbedProviderRegistry`. They do not include the default providers of WordPress core. `unregister()` can also unregister default providers.

## OEmbedProviderDefinition

A value object that represents the definition of an oEmbed provider.

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;

// Wildcard pattern
$wildcard = new OEmbedProviderDefinition(
    format: 'https://example.com/*',
    endpoint: 'https://example.com/oembed',
);

// Regular expression pattern
$regex = new OEmbedProviderDefinition(
    format: '#https?://custom\.site/.*#i',
    endpoint: 'https://custom.site/oembed',
    regex: true,
);
```

## Hook attributes

→ See [Hook component — OEmbed](../hook/oembed.md) for details.

## WordPress integration

- Stays compatible with the **WordPress oEmbed API** (`wp_oembed_add_provider`, etc.)
- The **default providers** registered in WordPress core (YouTube, Vimeo, etc.) keep working
- The **oEmbed cache** (`_oembed_*` post meta) uses the standard WordPress mechanism

## Dependencies

### Required
- **None** - works with the WordPress oEmbed API only

### Recommended
- **Hook component** - for the Named Hook attributes
