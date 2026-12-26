# OEmbed

English | [日本語](../../ja/components/oembed/README.md)

Registers and manages oEmbed providers in one place. The oEmbed feature of WordPress turns the URLs of registered providers into embeds.

## Where to start

| Goal | Page |
|---|---|
| Define providers in a class and register them | [Registering your first providers](#registering-your-first-providers) on this page |
| Register providers without defining a class | [Registering directly](#registering-directly) on this page |
| Look up the methods | [OEmbedProviderRegistry methods](#oembedproviderregistry-methods) on this page |
| Change the HTML or the requests of embeds | [OEmbed named hook attributes](../hook/oembed.md) |

## Installation

```bash
composer require wppack/oembed
```

## Registering your first providers

### 1. Define the providers

Implement `OEmbedProviderInterface` and return a list of `OEmbedProviderDefinition` objects.

```php
use WPPack\Component\OEmbed\OEmbedProviderDefinition;
use WPPack\Component\OEmbed\OEmbedProviderInterface;

final class CustomProviders implements OEmbedProviderInterface
{
    public function getProviders(): array
    {
        return [
            // Wildcard
            new OEmbedProviderDefinition('https://example.com/videos/*', 'https://example.com/oembed'),
            // Regular expression
            new OEmbedProviderDefinition('#https?://custom\.site/.*#i', 'https://custom.site/oembed', regex: true),
        ];
    }
}
```

| `OEmbedProviderDefinition` argument | Type | Default | Description |
|---|---|---|---|
| `format` | `string` | (required) | Pattern of the URLs to handle |
| `endpoint` | `string` | (required) | URL of the oEmbed endpoint |
| `regex` | `bool` | `false` | Whether `format` is a regular expression |

### 2. Register them

Add the provider with `addProvider()`, and call `register()` on the `init` hook. The DI container does not collect providers automatically.

```php
use WPPack\Component\OEmbed\OEmbedProviderRegistry;

$registry = new OEmbedProviderRegistry();
$registry->addProvider(new CustomProviders());

add_action('init', $registry->register(...));
```

## Registering directly

You can also register definitions with `addDefinition()`, without defining a class. This example uses an attribute of [Hook](../hook/README.md) (`wppack/hook`) to run on the `init` hook.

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

## OEmbedProviderRegistry methods

| Method | Returns | Description |
|---|---|---|
| `addProvider(OEmbedProviderInterface $provider)` | `void` | Add a provider |
| `register()` | `void` | Register the definitions of all providers |
| `addDefinition(string $format, string $endpoint, bool $regex = false)` | `void` | Register one definition |
| `unregister(string $format)` | `void` | Unregister a definition |
| `hasProvider(string $format)` | `bool` | Whether the definition is registered |
| `all()` | `list<OEmbedProviderDefinition>` | Get the registered definitions |

`hasProvider()` and `all()` cover only the definitions registered with this `OEmbedProviderRegistry`. The default providers of WordPress are not included. `unregister()` can also unregister default providers.

## Relationship with the oEmbed feature of WordPress

- Providers are registered with `wp_oembed_add_provider()` and unregistered with `wp_oembed_remove_provider()`.
- The default providers registered in WordPress (YouTube, Vimeo and others) keep working.
- The oEmbed cache (post meta `_oembed_*`) uses the standard WordPress mechanism.
