# OEmbed named hook attributes

English | [日本語](../../ja/components/hook/oembed.md)

> Recommended location for subscribers that use named hooks: `src/OEmbed/Subscriber/`

## #[OembedProvidersFilter(priority?: int = 10)]

**WordPress hook:** `oembed_providers`

Adds or changes oEmbed providers.

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedProvidersFilter;

final class CustomProviderRegistrar
{
    #[OembedProvidersFilter]
    public function registerProviders(array $providers): array
    {
        // Add a custom video platform
        $providers['#https?://(?:www\.)?customvideo\.com/watch/([^/]+)#i'] = [
            'https://customvideo.com/oembed',
            true,
        ];

        // Remove a provider that is not needed
        unset($providers['https://www.example.com/*']);

        return $providers;
    }
}
```

## #[OembedFetchUrlFilter(priority?: int = 10)]

**WordPress hook:** `oembed_fetch_url`

Changes the oEmbed request URL.

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedFetchUrlFilter;

final class OEmbedRequestCustomizer
{
    #[OembedFetchUrlFilter]
    public function addApiKey(string $provider, string $url, array $args): string
    {
        if (str_contains($provider, 'customvideo.com')) {
            $provider = add_query_arg('api_key', get_option('customvideo_api_key'), $provider);
        }

        return $provider;
    }
}
```

## #[OembedResultFilter(priority?: int = 10)]

**WordPress hook:** `oembed_result`

Processes the oEmbed response HTML.

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedResultFilter;

final class OEmbedResponseProcessor
{
    #[OembedResultFilter]
    public function addLazyLoading(string|false $html, string $url, array $args): string|false
    {
        if (!$html) {
            return $html;
        }

        // Add lazy loading to the iframe
        return str_replace('<iframe', '<iframe loading="lazy"', $html);
    }
}
```

## #[EmbedOembedHtmlFilter(priority?: int = 10)]

**WordPress hook:** `embed_oembed_html`

Filters the cached oEmbed HTML before output.

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\EmbedOembedHtmlFilter;

final class EmbedDisplayFilter
{
    #[EmbedOembedHtmlFilter]
    public function wrapWithContainer(string $html, string $url, array $attr, ?int $postId): string
    {
        $provider = match (true) {
            str_contains($url, 'youtube.com') => 'youtube',
            str_contains($url, 'vimeo.com') => 'vimeo',
            default => 'generic',
        };

        return sprintf('<div class="embed--%s">%s</div>', esc_attr($provider), $html);
    }
}
```

## #[OembedDiscoveryLinksFilter(priority?: int = 10)]

**WordPress hook:** `oembed_discovery_links`

Customizes the oEmbed discovery links that are output in the site's `<head>`.

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedDiscoveryLinksFilter;

final class DiscoveryLinksCustomizer
{
    #[OembedDiscoveryLinksFilter]
    public function disableDiscovery(string $output): string
    {
        // Disable oEmbed discovery
        return '';
    }
}
```

## Quick reference

```php
// Provider management
#[OembedProvidersFilter(priority?: int = 10)]

// Request
#[OembedFetchUrlFilter(priority?: int = 10)]
#[PreOembedResultFilter(priority?: int = 10)]
#[OembedTtlFilter(priority?: int = 10)]

// Response processing
#[OembedResultFilter(priority?: int = 10)]
#[EmbedOembedHtmlFilter(priority?: int = 10)]
#[OembedDataparseFilter(priority?: int = 10)]

// Discovery
#[OembedDiscoveryLinksFilter(priority?: int = 10)]
#[OembedResponseDataFilter(priority?: int = 10)]

// Display
#[EmbedDefaultsFilter(priority?: int = 10)]
#[EmbedHandlersFilter(priority?: int = 10)]    // embed_handlers (not fired by core)

// Other
#[OembedWhitelistFilter(priority?: int = 10)]  // oembed_whitelist (not fired by core)
```

> [!NOTE]
> WordPress core does not fire `embed_handlers` or `oembed_whitelist`. Methods with `EmbedHandlersFilter` or `OembedWhitelistFilter` run only if other code fires these hooks.
