# OEmbed named hook attributes

English | [日本語](../../ja/components/hook/oembed.md)

Attributes for the hooks of oEmbed (providers, requests and embed HTML). The namespace is `WPPack\Component\Hook\Attribute\OEmbed\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[OembedProvidersFilter]` | `oembed_providers` | Add or change oEmbed providers |
| `#[OembedFetchUrlFilter]` | `oembed_fetch_url` | Change the oEmbed request URL |
| `#[PreOembedResultFilter]` | `pre_oembed_result` | Return a result without sending the request |
| `#[OembedTtlFilter]` | `oembed_ttl` | Change the lifetime of the oEmbed cache |
| `#[OembedResultFilter]` | `oembed_result` | Change the HTML of the oEmbed response |
| `#[EmbedOembedHtmlFilter]` | `embed_oembed_html` | Change the cached oEmbed HTML before output |
| `#[OembedDataparseFilter]` | `oembed_dataparse` | Change the HTML built from the oEmbed response |
| `#[OembedDiscoveryLinksFilter]` | `oembed_discovery_links` | Change the oEmbed discovery links in the `<head>` of the site |
| `#[OembedResponseDataFilter]` | `oembed_response_data` | Change the data of the oEmbed response that the site returns |
| `#[EmbedDefaultsFilter]` | `embed_defaults` | Change the default size of embeds |

## Example

```php
use WPPack\Component\Hook\Attribute\OEmbed\Filter\EmbedOembedHtmlFilter;
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedDiscoveryLinksFilter;
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedFetchUrlFilter;
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedProvidersFilter;
use WPPack\Component\Hook\Attribute\OEmbed\Filter\OembedResultFilter;

final class EmbedSubscriber
{
    #[OembedProvidersFilter]
    public function addProvider(array $providers): array
    {
        // The value is [endpoint, whether the key is a regular expression]
        $providers['#https?://(?:www\.)?customvideo\.com/watch/([^/]+)#i'] = [
            'https://customvideo.com/oembed',
            true,
        ];

        return $providers;
    }

    #[OembedFetchUrlFilter]
    public function addApiKey(string $provider, string $url, array $args): string
    {
        return str_contains($provider, 'customvideo.com')
            ? add_query_arg('api_key', get_option('customvideo_api_key'), $provider)
            : $provider;
    }

    #[OembedResultFilter]
    public function addLazyLoading(string|false $html, string $url, array $args): string|false
    {
        return $html ? str_replace('<iframe', '<iframe loading="lazy"', $html) : $html;
    }

    #[EmbedOembedHtmlFilter]
    public function wrap(string $html, string $url, array $attr, ?int $postId): string
    {
        return '<div class="embed">' . $html . '</div>';
    }

    // Disable discovery
    #[OembedDiscoveryLinksFilter]
    public function disableDiscovery(string $output): string
    {
        return '';
    }
}
```
