# Translation component

English | [日本語](../../ja/components/translation/README.md)

**Package:** `wppack/translation`
**Namespace:** `WPPack\Component\Translation\`
**Category:** Presentation

A type-safe, object-oriented wrapper for the WordPress internationalization (i18n) functions.

## Installation

```bash
composer require wppack/translation
```

## Basic concepts

### Before (traditional WordPress)

```php
add_action('init', function() {
    load_plugin_textdomain('my-plugin', false, dirname(plugin_basename(__FILE__)) . '/languages/');
});

echo __('Welcome to My Plugin', 'my-plugin');
echo sprintf(__('Hello, %s', 'my-plugin'), $name);
echo sprintf(
    _n('%d comment', '%d comments', $count, 'my-plugin'),
    $count
);
echo _x('Post', 'verb', 'my-plugin');
```

### After (WPPack)

```php
use WPPack\Component\Translation\Translator;
use WPPack\Component\Kernel\Attribute\TextDomain;

#[TextDomain(domain: 'my-plugin')]
class MyPluginTranslator extends Translator
{
    public function welcome(): string
    {
        return $this->translate('Welcome to My Plugin');
    }

    public function hello(string $name): string
    {
        return sprintf($this->translate('Hello, %s'), $name);
    }

    public function commentCount(int $count): string
    {
        return sprintf(
            $this->plural('%d comment', '%d comments', $count),
            $count
        );
    }

    public function postVerb(): string
    {
        return $this->translateWithContext('Post', 'verb');
    }
}
```

## Text domain attribute

Declare the text domain with the `#[TextDomain]` attribute of the Kernel component (`wppack/kernel`). Its effect depends on the class it is placed on.

- `Translator` subclass: the value of `domain` is used as the text domain without passing it to the constructor. Translation files are not loaded
- Plugin class (an implementation of `PluginInterface`): the Kernel calls `load_plugin_textdomain()` before the plugin's `boot()`. This does not affect the domain of `Translator`

```php
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Translation\Translator;

#[TextDomain(domain: 'my-plugin')]
class PluginTranslator extends Translator {}

#[TextDomain(domain: 'my-plugin', path: 'languages')]
class MyPlugin extends AbstractPlugin { /* ... */ }
```

- `domain`: text domain name
- `path`: path of the language files, relative to the plugin directory. The default is `languages`. `Translator` does not use it

## Translator class

`Translator` is not abstract. You can instantiate it directly or extend it. The domain comes from the constructor argument first, then from `#[TextDomain]`, and is available as `$translator->domain`. If neither is given, `\LogicException` is thrown.

### Direct use

```php
use WPPack\Component\Translation\Translator;

$translator = new Translator('my-plugin');
$text = $translator->translate('Hello');
```

### Use in a subclass

```php
#[TextDomain(domain: 'my-shop')]
final class ShopTranslator extends Translator
{
    public function addToCart(): string
    {
        return $this->translate('Add to Cart');
    }
}
```

### translate() — wrapper for __()

```php
$text = $translator->translate('Hello');
```

### echo() — wrapper for _e()

```php
$translator->echo('Hello');
```

### plural() — wrapper for _n()

```php
$text = $translator->plural('One item', '%d items', $count);
```

### translateWithContext() — wrapper for _x()

```php
$text = $translator->translateWithContext('Post', 'verb');
```

### pluralWithContext() — wrapper for _nx()

```php
$text = $translator->pluralWithContext('One item', '%d items', $count, 'cart items');
```

### escHtml() — wrapper for esc_html__()

```php
$safe = $translator->escHtml('User input here');
```

### escAttr() — wrapper for esc_attr__()

```php
$safe = $translator->escAttr('Title text');
```

## Named Hook attributes

→ See the [Hook component documentation](../hook/translation.md).

## Practical examples

### Translation class for a plugin

```php
<?php
declare(strict_types=1);

namespace MyPlugin\Translation;

use WPPack\Component\Translation\Translator;
use WPPack\Component\Kernel\Attribute\TextDomain;

#[TextDomain(domain: 'my-shop')]
final class ShopTranslator extends Translator
{
    public function productCount(int $count): string
    {
        return sprintf(
            $this->plural('%s product', '%s products', $count),
            number_format_i18n($count)
        );
    }

    public function price(float $amount): string
    {
        return sprintf($this->translate('Price: %s'), number_format_i18n($amount, 2));
    }

    public function addToCart(): string
    {
        return $this->translate('Add to Cart');
    }

    public function outOfStock(): string
    {
        return $this->translate('Out of Stock');
    }

    public function orderStatus(string $status): string
    {
        return match ($status) {
            'pending' => $this->translate('Pending'),
            'processing' => $this->translate('Processing'),
            'completed' => $this->translate('Completed'),
            'cancelled' => $this->translate('Cancelled'),
            default => $this->translate('Unknown'),
        };
    }
}
```

### Use in templates

```php
<?php
$t = $container->get(ShopTranslator::class);
?>
<div class="product">
    <h2><?php echo esc_html($t->translate('Featured Products')); ?></h2>
    <p><?php echo esc_html($t->productCount($total)); ?></p>

    <button type="button">
        <?php echo esc_html($t->addToCart()); ?>
    </button>
</div>
```

### Use with Named Hook attributes

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
class ShopAdmin
{
    public function __construct(
        private ShopTranslator $translator,
    ) {}

    #[InitAction]
    public function addAdminNotice(): void
    {
        $message = $this->translator->translate('Shop settings updated.');
        // ...
    }
}
```

## Mapping to WordPress functions

| Translator method | WordPress function |
|---|---|
| `translate()` | `__()` |
| `echo()` | `_e()` |
| `plural()` | `_n()` |
| `translateWithContext()` | `_x()` |
| `pluralWithContext()` | `_nx()` |
| `escHtml()` | `esc_html__()` |
| `escAttr()` | `esc_attr__()` |

## When to use this component

**Good fit:**
- Keeping the text domain in one place
- Collecting translation calls in a class
- Integrating with the DI container

**Consider an alternative:**
- Simple plugins with only a few translations (use the WordPress functions directly)

## Dependencies

### Required
- None (only PHP 8.2 or later and WordPress 7.2 or later)

### Optional
- **Kernel component** — required to use the `#[TextDomain]` attribute
- **Hook component** — required only to use Named Hook attributes
- **DependencyInjection component** — for injecting Translator
