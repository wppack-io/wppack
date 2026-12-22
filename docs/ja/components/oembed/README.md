# OEmbed コンポーネント

[English](../../../components/oembed/README.md) | 日本語

**パッケージ:** `wppack/oembed`
**名前空間:** `WPPack\Component\OEmbed\`
**Category:** Content

WordPress oEmbed API をモダンな PHP でラップし、oEmbed プロバイダーをまとめて登録・管理するコンポーネントです。oEmbed 関連の WordPress フックは、Hook コンポーネントの Named Hook アトリビュートで利用します。

## インストール

```bash
composer require wppack/oembed
```

Named Hook アトリビュートを使う場合は、`wppack/hook` も必要です。

## 基本コンセプト

### Before（従来の WordPress）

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

### After（WPPack）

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

## 主要クラス

| クラス | 説明 |
|--------|------|
| `OEmbedProviderDefinition` | oEmbed プロバイダー定義（値オブジェクト） |
| `OEmbedProviderInterface` | プロバイダーを提供するインターフェース |
| `OEmbedProviderRegistry` | プロバイダーの登録・管理 |

## OEmbedProviderInterface

プロバイダーの定義をクラスにまとめるためのインターフェースです。実装したクラスは `OEmbedProviderRegistry::addProvider()` に渡します。DI コンテナによる自動収集は行われません。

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

プロバイダーの登録・管理を行うレジストリです。

### プロバイダー経由の一括登録

`addProvider()` でプロバイダーを追加し、`register()` で一括登録します。`register()` は `init` フックで呼び出してください。

```php
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

$registry = new OEmbedProviderRegistry();
$registry->addProvider(new CustomProviders());

add_action('init', $registry->register(...)); // wp_oembed_add_provider() が呼ばれる
```

### 直接登録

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

### API リファレンス

```php
$registry->addProvider(OEmbedProviderInterface $provider): void
$registry->register(): void                          // プロバイダーの定義を一括登録
$registry->addDefinition(string $format, string $endpoint, bool $regex = false): void
$registry->unregister(string $format): void
$registry->hasProvider(string $format): bool
$registry->all(): array           // list<OEmbedProviderDefinition>
```

`hasProvider()` と `all()` が返すのは、この `OEmbedProviderRegistry` で登録したプロバイダーだけです。WordPress コアのデフォルトプロバイダーは含みません。`unregister()` はデフォルトプロバイダーの登録も解除できます。

## OEmbedProviderDefinition

oEmbed プロバイダーの定義を表す値オブジェクトです。

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;

// ワイルドカードパターン
$wildcard = new OEmbedProviderDefinition(
    format: 'https://example.com/*',
    endpoint: 'https://example.com/oembed',
);

// 正規表現パターン
$regex = new OEmbedProviderDefinition(
    format: '#https?://custom\.site/.*#i',
    endpoint: 'https://custom.site/oembed',
    regex: true,
);
```

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — OEmbed](../hook/oembed.md) を参照してください。

## WordPress 統合

- **WordPress oEmbed API**（`wp_oembed_add_provider` 等）との互換性を維持
- WordPress コアに登録済みの**デフォルトプロバイダー**（YouTube、Vimeo 等）をそのまま利用可能
- **oEmbed キャッシュ**（`_oembed_*` post meta）は WordPress 標準の仕組みを使用

## 依存関係

### 必須
- **なし** - WordPress oEmbed API のみで動作

### 推奨
- **Hook コンポーネント** - Named Hook アトリビュート用
