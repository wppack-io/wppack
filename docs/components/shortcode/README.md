# Shortcode

English | [日本語](../../ja/components/shortcode/README.md)

Creates WordPress shortcodes as classes. `#[AsShortcode]` sets the name, and `configureAttributes()` defines the default values, types and allowed values of the attributes.

## Where to start

| Goal | Page |
|---|---|
| Create a shortcode | [Create the first shortcode](#create-the-first-shortcode) on this page |
| Convert the types of attributes, validate values | [Defining attributes](#defining-attributes) on this page |
| Inject other classes, register from a DI container | [Using a DI container](#using-a-di-container) on this page |
| Register shortcode-related hooks with attributes | [Shortcode in Hook](../hook/shortcode.md) |

## Installation

```bash
composer require wppack/shortcode
```

## Create the first shortcode

### 1. Define the class

Extend `AbstractShortcode` and return the HTML from `render()`.

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'button', description: 'Styled button shortcode')]
class ButtonShortcode extends AbstractShortcode
{
    protected function configureAttributes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'url' => '#',
            'style' => 'primary',
            'size' => 'medium',
            'new_tab' => false,
        ]);
        $resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);
        $resolver->setAllowedValues('size', ['small', 'medium', 'large']);
        $resolver->setAllowedTypes('new_tab', 'bool');
    }

    public function render(array $atts, string $content): string
    {
        $target = $atts['new_tab']
            ? ' target="_blank" rel="noopener noreferrer"'
            : '';

        return sprintf(
            '<a href="%s" class="btn btn-%s btn-%s"%s>%s</a>',
            esc_url($atts['url']),
            esc_attr($atts['style']),
            esc_attr($atts['size']),
            $target,
            esc_html($content),
        );
    }
}
```

### 2. Register it with WordPress

```php
use WPPack\Component\Shortcode\ShortcodeRegistry;

add_action('init', static function (): void {
    $registry = new ShortcodeRegistry();
    $registry->register(new ButtonShortcode());
});
```

To remove the registration, call `$registry->unregister('button')`.

### 3. Use it in a post

```
[button url="https://example.com" style="primary" size="large" new_tab="true"]Click Me[/button]
```

## Defining attributes

`render()` receives the attributes resolved by the definition in `configureAttributes()`.

- Attributes that are not defined are removed.
- If a post contains a value that is not allowed, the default value of that attribute is used.
- `shortcode_atts()` is also called internally, so the `shortcode_atts_{shortcode}` filter works.

If you do not override `configureAttributes()`, the attributes written in the post are passed as they are.

### Converting types

Attributes written in a post are strings. When you pass exactly one of `'int'`, `'float'` or `'bool'` as a string to `setAllowedTypes()`, they are converted to that type. For `'bool'`, `true`, `1` and `yes` become `true`, and any other string becomes `false`.

```php
protected function configureAttributes(OptionsResolver $resolver): void
{
    $resolver->setDefaults([
        'count' => 5,
        'show_date' => false,
    ]);
    $resolver->setAllowedTypes('count', 'int');
    $resolver->setAllowedValues('count', [5, '5', 10, '10']);
    $resolver->setAllowedTypes('show_date', 'bool');
}
```

`setAllowedValues()` checks the value before the type conversion. For an attribute that is converted, also list the string values, as for `count` in this example.

> [!WARNING]
> `setRequired()` cannot be used, because the options are resolved internally without any attributes to get the default values.

## Using a DI container

The constructor can receive services. If you define a constructor, always call `parent::__construct()`. The parent constructor reads the shortcode name from `#[AsShortcode]`. Without the call, registration fails with an error.

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'recent_posts', description: 'Display recent posts')]
class RecentPostsShortcode extends AbstractShortcode
{
    public function __construct(
        private readonly PostRepository $postRepository,
    ) {
        parent::__construct();
    }

    protected function configureAttributes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'count' => 5,
            'category' => '',
        ]);
        $resolver->setAllowedTypes('count', 'int');
    }

    public function render(array $atts, string $content): string
    {
        $posts = $this->postRepository->getRecent(
            count: $atts['count'],
            category: $atts['category'] ?: null,
        );

        $html = '<ul class="recent-posts">';
        foreach ($posts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a></li>',
                esc_url(get_permalink($post)),
                esc_html($post->post_title),
            );
        }

        return $html . '</ul>';
    }
}
```

Get the shortcodes from the container and register them.

```php
use WPPack\Component\Shortcode\ShortcodeRegistry;

add_action('init', static function () use ($container): void {
    $registry = $container->get(ShortcodeRegistry::class);

    $registry->register($container->get(ButtonShortcode::class));
    $registry->register($container->get(RecentPostsShortcode::class));
});
```

In a plugin or theme, we recommend placing the shortcode classes in `src/Shortcode/`. For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).
