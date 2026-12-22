# WPPack OEmbed

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=oembed)](https://codecov.io/github/wppack-io/wppack)

oEmbed for WordPress. Registers and manages oEmbed providers in one place.

## Installation

```bash
composer require wppack/oembed
```

## Usage

### OEmbedProviderInterface

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;
use WPPack\Component\OEmbed\OEmbedProviderInterface;
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

class MyOEmbedProviders implements OEmbedProviderInterface
{
    public function getProviders(): array
    {
        return [
            new OEmbedProviderDefinition('https://example.com/*', 'https://example.com/oembed'),
            new OEmbedProviderDefinition('#https?://custom\.site/.*#i', 'https://custom.site/oembed', regex: true),
        ];
    }
}

$registry = new OEmbedProviderRegistry();
$registry->addProvider(new MyOEmbedProviders());
add_action('init', $registry->register(...));
```

### OEmbedProviderRegistry (Direct Usage)

```php
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

$registry = new OEmbedProviderRegistry();
$registry->addDefinition('https://example.com/*', 'https://example.com/oembed');
$registry->addDefinition('#https?://custom\.site/.*#i', 'https://custom.site/oembed', regex: true);
$registry->unregister('https://example.com/*');
```

### Named Hook Attributes

Provided by `wppack/hook`:

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedProvidersFilter;
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedResultFilter;

final class VideoEmbedCustomizer
{
    #[OembedProvidersFilter]
    public function addProvider(array $providers): array
    {
        $providers['#https?://example\.com/videos/([0-9]+)#i'] = [
            'https://example.com/oembed',
            true,
        ];

        return $providers;
    }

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

**Filter Attributes:**
- `#[OembedProvidersFilter]` — `oembed_providers`
- `#[OembedFetchUrlFilter]` — `oembed_fetch_url`
- `#[PreOembedResultFilter]` — `pre_oembed_result`
- `#[OembedTtlFilter]` — `oembed_ttl`
- `#[OembedResultFilter]` — `oembed_result`
- `#[EmbedOembedHtmlFilter]` — `embed_oembed_html`
- `#[OembedDataparseFilter]` — `oembed_dataparse`
- `#[OembedDiscoveryLinksFilter]` — `oembed_discovery_links`
- `#[OembedResponseDataFilter]` — `oembed_response_data`
- `#[EmbedDefaultsFilter]` — `embed_defaults`

## Documentation

See [docs/components/oembed/](../../../docs/components/oembed/) for details.

## License

MIT
