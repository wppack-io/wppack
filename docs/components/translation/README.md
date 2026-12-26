# Translation

English | [日本語](../../ja/components/translation/README.md)

Gets translated strings. It provides functions such as `__()` and `_n()` as methods of a class, so you set the text domain in one place and can inject the class from the DI container.

## Where to start

| Goal | Page |
|---|---|
| Get translated strings | [Translate strings](#translate-strings) on this page |
| Collect the strings in one class | [Define a translator class](#define-a-translator-class) on this page |
| Load the translation files | [Load translations with Kernel](../kernel/plugins-and-themes.md#loading-translations) |
| Use the hooks for translations and the locale | [Translation named hook attributes](../hook/translation.md) |

## Installation

```bash
composer require wppack/translation
```

## Translate strings

Pass the text domain to `Translator`.

```php
use WPPack\Component\Translation\Translator;

$translator = new Translator('my-plugin');

$text = $translator->translate('Hello');

// Choose the singular or plural form for the number
$text = sprintf($translator->plural('%d comment', '%d comments', $count), $count);

// Use a different translation of the same word depending on the context
$text = $translator->translateWithContext('Post', 'verb');

// Escape the translated string for HTML
$html = $translator->escHtml('Save & Continue');
```

| Method | WordPress function | Description |
|---|---|---|
| `translate($text)` | `__()` | Returns the translation |
| `echo($text)` | `_e()` | Outputs the translation |
| `plural($single, $plural, $count)` | `_n()` | Returns the translation for the number |
| `translateWithContext($text, $context)` | `_x()` | Returns the translation for the context |
| `pluralWithContext($single, $plural, $count, $context)` | `_nx()` | Returns the translation for the number and the context |
| `escHtml($text)` | `esc_html__()` | Returns the translation escaped for HTML |
| `escAttr($text)` | `esc_attr__()` | Returns the translation escaped for HTML attributes |

## Define a translator class

Extend `Translator` to define the strings as methods. Set the text domain with the `#[TextDomain]` attribute of [Kernel](../kernel/README.md) (`wppack/kernel`).

```php
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Translation\Translator;

#[TextDomain(domain: 'my-shop')]
final class ShopTranslator extends Translator
{
    public function productCount(int $count): string
    {
        return sprintf(
            $this->plural('%s product', '%s products', $count),
            number_format_i18n($count),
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

You can also pass it to the constructor. If both are given, the argument is used. If neither is given, a `\LogicException` is thrown. `$translator->domain` returns the text domain.

> [!NOTE]
> `#[TextDomain]` on a `Translator` does not load the translation files. To load them, [add `#[TextDomain]` to the plugin class](../kernel/plugins-and-themes.md#loading-translations) as well.

### Use it in a template

```php
<?php $t = $container->get(ShopTranslator::class); ?>
<div class="product">
    <h2><?php echo $t->escHtml('Featured Products'); ?></h2>
    <p><?php echo esc_html($t->productCount($total)); ?></p>

    <button type="button">
        <?php echo esc_html($t->addToCart()); ?>
    </button>
</div>
```

### Use it in a service

Receive the translator class in the constructor.

```php
use WPPack\Component\Hook\Attribute\Admin\Action\AdminNoticesAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class ShopAdmin
{
    public function __construct(
        private readonly ShopTranslator $translator,
    ) {}

    #[AdminNoticesAction]
    public function showNotice(): void
    {
        printf(
            '<div class="notice notice-success"><p>%s</p></div>',
            $this->translator->escHtml('Shop settings updated.'),
        );
    }
}
```
