# Shortcode component

English | [日本語](../../ja/components/shortcode/README.md)

**Package:** `wppack/shortcode`
**Namespace:** `WPPack\Component\Shortcode\`
**Category:** HTTP

The Shortcode component provides a modern, object-oriented way to develop WordPress shortcodes, with attribute-based configuration and dependency injection support.

## Installation

```bash
composer require wppack/shortcode
```

## Features

- **Object-oriented shortcode development** - clear structure through class-based definitions
- **Attribute-based configuration** - metadata defined with `#[AsShortcode]`
- **Dependency injection support** - inject services and repositories
- **Named Hook Attributes** - type-safe binding of shortcode-related hooks (provided by the Hook component)

## Basic concept

### Before (plain WordPress)

```php
add_shortcode('gallery', 'my_gallery_shortcode');

function my_gallery_shortcode($atts, $content = null) {
    $atts = shortcode_atts([
        'ids' => '',
        'columns' => 3,
        'size' => 'thumbnail',
    ], $atts);

    $ids = explode(',', $atts['ids']);
    $columns = intval($atts['columns']);

    $output = '<div class="gallery columns-' . $columns . '">';

    foreach ($ids as $id) {
        $image = wp_get_attachment_image($id, $atts['size']);
        $output .= '<div class="gallery-item">' . $image . '</div>';
    }

    $output .= '</div>';
    return $output;
}
```

### After (WPPack)

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'gallery', description: 'Display an image gallery')]
class GalleryShortcode extends AbstractShortcode
{
    protected function configureAttributes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'ids' => '',
            'columns' => '3',
            'size' => 'thumbnail',
        ]);
    }

    public function render(array $atts, string $content): string
    {
        $ids = array_filter(explode(',', $atts['ids']));
        $columns = max(1, (int) $atts['columns']);

        $output = '<div class="gallery columns-' . $columns . '">';

        foreach ($ids as $id) {
            $image = wp_get_attachment_image((int) $id, $atts['size']);
            $output .= '<div class="gallery-item">' . $image . '</div>';
        }

        $output .= '</div>';

        return $output;
    }
}
```

## Quick start

### Basic shortcode

Override `configureAttributes()` to define default values and validation declaratively. `render()` receives the resolved attributes. Attributes that are not defined in `configureAttributes()` are removed. If you do not override it, the attributes written in the post are passed as is. `shortcode_atts()` is also called internally, so the `shortcode_atts_{shortcode}` filter keeps working.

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
            'new_tab' => 'false',
        ]);
        $resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);
        $resolver->setAllowedValues('size', ['small', 'medium', 'large']);
    }

    public function render(array $atts, string $content): string
    {
        $target = $atts['new_tab'] === 'true'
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

Usage:
```
[button url="https://example.com" style="primary" size="large" new_tab="true"]Click Me[/button]
```

### Type conversion and validation

Shortcode attributes are passed as strings. When you give `setAllowedTypes()` exactly one of `'int'`, `'float'`, or `'bool'`, strings are converted to that type. For `'bool'`, `true`, `1`, and `yes` become `true`.

```php
protected function configureAttributes(OptionsResolver $resolver): void
{
    $resolver->setDefaults([
        'count' => 5,
        'show_date' => false,
    ]);
    $resolver->setAllowedTypes('count', 'int');
    $resolver->setAllowedTypes('show_date', 'bool');
}
```

> [!WARNING]
> If a post contains a value that `setAllowedValues()` does not allow, `Symfony\Component\OptionsResolver\Exception\InvalidOptionsException` is thrown. `ShortcodeRegistry` does not catch it. To keep a typo in a post from breaking the page, use `setNormalizer()` instead of `setAllowedValues()` and replace invalid values with the default. `setRequired()` cannot be used, because the component resolves the options without any attributes internally to get the default values.

### Shortcode with dependency injection

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'recent_posts', description: 'Display recent posts')]
class RecentPostsShortcode extends AbstractShortcode
{
    public function __construct(
        private PostRepository $postRepository,
    ) {
        parent::__construct();
    }

    protected function configureAttributes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'count' => '5',
            'category' => '',
        ]);
    }

    public function render(array $atts, string $content): string
    {
        $posts = $this->postRepository->getRecent(
            count: (int) $atts['count'],
            category: $atts['category'] ?: null,
        );

        $html = '<ul class="recent-posts">';
        foreach ($posts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a></li>',
                get_permalink($post),
                esc_html($post->post_title),
            );
        }
        $html .= '</ul>';

        return $html;
    }
}
```

If you define a constructor, always call `parent::__construct()`. The parent constructor reads the shortcode name from `#[AsShortcode]`. Without the call, registration fails with an error.

## Registering shortcodes

### ShortcodeRegistry

Use `ShortcodeRegistry` to register shortcodes with WordPress.

```php
use WPPack\Component\Shortcode\ShortcodeRegistry;

$registry = new ShortcodeRegistry();

// Register instances resolved by DI
$registry->register(new ButtonShortcode());
$registry->register(new RecentPostsShortcode($postRepository));

// Unregister a shortcode
$registry->unregister('button');
```

### DI container integration

```php
add_action('init', function () use ($container) {
    $registry = $container->get(ShortcodeRegistry::class);

    $registry->register($container->get(ButtonShortcode::class));
    $registry->register($container->get(RecentPostsShortcode::class));
    $registry->register($container->get(GalleryShortcode::class));
});
```

## Named Hook attributes

→ See the [Hook component documentation](../hook/shortcode.md).

## When to use this component

**Good fit:**
- Content-rich sites that need reusable components
- Theme development with flexible content blocks
- Plugin development with user-facing content

**Consider alternatives for:**
- New projects that target only Gutenberg blocks
- Simple content without dynamic elements

## Placement in plugins and themes

When you create shortcode classes in a plugin or theme, we recommend the following directory structure.

```
src/
└── Shortcode/
    ├── ButtonShortcode.php
    ├── GalleryShortcode.php
    └── MapShortcode.php
```

> For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).

## Dependencies

### Required
- **OptionsResolver component** - attribute resolution and type casting
