# OEmbed

[English](../../../components/oembed/README.md) | 日本語

oEmbed プロバイダーをまとめて登録、管理するコンポーネントです。登録したプロバイダーの URL は、WordPress の oEmbed の機能で埋め込みに変換されます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| プロバイダーをクラスで定義し、登録する | このページの[最初のプロバイダーを登録する](#最初のプロバイダーを登録する) |
| クラスを定義せずに登録する | このページの[直接登録する](#直接登録する) |
| メソッドを調べる | このページの[OEmbedProviderRegistry のメソッド](#oembedproviderregistry-のメソッド) |
| 埋め込みの HTML やリクエストを変更する | [OEmbed Named Hook アトリビュート](../hook/oembed.md) |

## インストール

```bash
composer require wppack/oembed
```

## 最初のプロバイダーを登録する

### 1. プロバイダーを定義する

`OEmbedProviderInterface` を実装し、`OEmbedProviderDefinition` のリストを返します。

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;
use WPPack\Component\OEmbed\OEmbedProviderInterface;

final class CustomProviders implements OEmbedProviderInterface
{
    public function getProviders(): array
    {
        return [
            // ワイルドカード
            new OEmbedProviderDefinition('https://example.com/videos/*', 'https://example.com/oembed'),
            // 正規表現
            new OEmbedProviderDefinition('#https?://custom\.site/.*#i', 'https://custom.site/oembed', regex: true),
        ];
    }
}
```

| `OEmbedProviderDefinition` の引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `format` | `string` | （必須） | 対象の URL のパターン |
| `endpoint` | `string` | （必須） | oEmbed のエンドポイントの URL |
| `regex` | `bool` | `false` | `format` を正規表現として扱うかどうか |

### 2. 登録する

`addProvider()` でプロバイダーを追加し、`init` フックで `register()` を呼び出します。DI コンテナによるプロバイダーの自動収集は行われません。

```php
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

$registry = new OEmbedProviderRegistry();
$registry->addProvider(new CustomProviders());

add_action('init', $registry->register(...));
```

## 直接登録する

クラスを定義せずに、`addDefinition()` で登録することもできます。次の例では、[Hook](../hook/README.md)（`wppack/hook`）のアトリビュートで `init` フックに登録します。

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

#[AsHookSubscriber]
final class OEmbedManager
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

## OEmbedProviderRegistry のメソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `addProvider(OEmbedProviderInterface $provider)` | `void` | プロバイダーを追加する |
| `register()` | `void` | プロバイダーの定義をまとめて登録する |
| `addDefinition(string $format, string $endpoint, bool $regex = false)` | `void` | 定義を 1 つ登録する |
| `unregister(string $format)` | `void` | 登録を解除する |
| `hasProvider(string $format)` | `bool` | 定義が登録されているかどうか |
| `all()` | `list<OEmbedProviderDefinition>` | 登録済みの定義を返す |

`hasProvider()` と `all()` の対象は、この `OEmbedProviderRegistry` で登録した定義だけです。WordPress のデフォルトのプロバイダーは含みません。`unregister()` は、デフォルトのプロバイダーの登録も解除できます。

## WordPress の oEmbed との関係

- 登録には `wp_oembed_add_provider()` を、解除には `wp_oembed_remove_provider()` を使用します。
- WordPress に登録済みのデフォルトのプロバイダー（YouTube、Vimeo など）は、そのまま使用できます。
- oEmbed のキャッシュ（投稿メタ `_oembed_*`）には、WordPress の標準の仕組みを使用します。
