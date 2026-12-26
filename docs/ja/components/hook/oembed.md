# OEmbed Named Hook アトリビュート

[English](../../../components/hook/oembed.md) | 日本語

oEmbed のフック（プロバイダー、リクエスト、埋め込みの HTML）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\OEmbed\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[OembedProvidersFilter]` | `oembed_providers` | oEmbed プロバイダーを追加、変更する |
| `#[OembedFetchUrlFilter]` | `oembed_fetch_url` | oEmbed のリクエスト URL を変更する |
| `#[PreOembedResultFilter]` | `pre_oembed_result` | リクエストを送信せずに結果を返す |
| `#[OembedTtlFilter]` | `oembed_ttl` | oEmbed のキャッシュの有効期間を変更する |
| `#[OembedResultFilter]` | `oembed_result` | oEmbed レスポンスの HTML を変更する |
| `#[EmbedOembedHtmlFilter]` | `embed_oembed_html` | キャッシュされた oEmbed の HTML を出力前に変更する |
| `#[OembedDataparseFilter]` | `oembed_dataparse` | oEmbed レスポンスから生成した HTML を変更する |
| `#[OembedDiscoveryLinksFilter]` | `oembed_discovery_links` | サイトの `<head>` に出力する oEmbed のディスカバリーリンクを変更する |
| `#[OembedResponseDataFilter]` | `oembed_response_data` | サイトが返す oEmbed レスポンスのデータを変更する |
| `#[EmbedDefaultsFilter]` | `embed_defaults` | 埋め込みのデフォルトのサイズを変更する |

## 例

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
        // 値は [エンドポイント, キーが正規表現かどうか]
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

    // ディスカバリーを無効にする
    #[OembedDiscoveryLinksFilter]
    public function disableDiscovery(string $output): string
    {
        return '';
    }
}
```
