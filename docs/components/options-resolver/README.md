# OptionsResolver component

English | [日本語](../../ja/components/options-resolver/README.md)

**Package:** `wppack/options-resolver`
**Namespace:** `WPPack\Component\OptionsResolver\`
**Category:** Utility

The OptionsResolver component extends Symfony OptionsResolver for WordPress. When you give `setAllowedTypes()` a single type, it casts strings to that type automatically. This gives you type-safe options where every value arrives as a string, such as WordPress shortcode attributes.

## Installation

```bash
composer require wppack/options-resolver
```

## Features

- **Compatible with Symfony OptionsResolver** - All Symfony features work as they are
- **Automatic casting by type** - `'int'`, `'float'`, or `'bool'` in `setAllowedTypes()` converts the value automatically
- **Integration with the Shortcode component** - Declarative attribute definitions with `configureAttributes()`

## Basic concepts

### Before (traditional WordPress)

```php
// Manual handling inside the shortcode
function my_shortcode($atts) {
    $atts = shortcode_atts([
        'count' => 5,
        'enabled' => 'true',
    ], $atts);

    // Everything arrives as a string → manual cast
    $count = (int) $atts['count'];
    $enabled = $atts['enabled'] === 'true';

    // No validation
}
```

### After (WPPack)

```php
use WPPack\Component\OptionsResolver\OptionsResolver;

$resolver = new OptionsResolver();
$resolver->setDefaults([
    'count' => 5,
    'enabled' => false,
    'style' => 'primary',
]);
$resolver->setAllowedTypes('count', 'int');     // string → int, cast automatically
$resolver->setAllowedTypes('enabled', 'bool');  // string → bool, cast automatically
$resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);

$resolved = $resolver->resolve(['count' => '10', 'enabled' => 'yes', 'style' => 'danger']);
// ['count' => 10, 'enabled' => true, 'style' => 'danger']
```

## Basic usage

### Defaults and validation

All features of Symfony OptionsResolver work as they are.

```php
use WPPack\Component\OptionsResolver\OptionsResolver;

$resolver = new OptionsResolver();

// Default values
$resolver->setDefaults([
    'title' => '',
    'style' => 'primary',
    'max_items' => '10',
]);

// Required option
$resolver->setRequired('title');

// Allowed values
$resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);

// Custom normalizer
$resolver->addNormalizer('title', static fn($resolver, $value) => trim($value));

$resolved = $resolver->resolve(['title' => ' Hello ', 'style' => 'danger']);
// ['title' => 'Hello', 'style' => 'danger', 'max_items' => '10']
```

### Automatic casting by type

When you give `setAllowedTypes()` a single castable type, it registers a normalizer that casts strings automatically.

```php
$resolver = new OptionsResolver();
$resolver->setDefaults([
    'count' => 5,
    'ratio' => 1.0,
    'enabled' => false,
]);

$resolver->setAllowedTypes('count', 'int');     // '10' → 10
$resolver->setAllowedTypes('ratio', 'float');   // '3.14' → 3.14
$resolver->setAllowedTypes('enabled', 'bool');  // 'true' → true

$resolved = $resolver->resolve([
    'count' => '10',
    'ratio' => '3.14',
    'enabled' => 'yes',
]);
// ['count' => 10, 'ratio' => 3.14, 'enabled' => true]
```

#### Casting rules

| Type | Conversion |
|-------|------|
| `'int'` | `(int)` cast |
| `'float'` | `(float)` cast |
| `'bool'` | `'true'`/`'1'`/`'yes'` (case-insensitive) → `true`, anything else → `false` |

#### When no automatic cast happens

- Types given as an array: `setAllowedTypes('count', ['int', 'string'])`
- Strings other than `'int'`, `'float'`, and `'bool'`. Aliases such as `'integer'` and `'boolean'`, and `'int|string'`, are not cast either
- The `'string'` type: `setAllowedTypes('title', 'string')`
- Values that already have the target type: an `int` value stays as it is

### Combining with your own normalizers

Normalizers run in the order in which they are registered. If you call `setAllowedTypes()` before `addNormalizer()`, the automatic cast runs before your own normalizer. `setNormalizer()` replaces the registered normalizers, so calling it after `setAllowedTypes()` also removes the automatic cast.

```php
$resolver = new OptionsResolver();
$resolver->setDefaults(['count' => 0]);
$resolver->setAllowedTypes('count', 'int');

// User normalizer: receives the value after the automatic cast
$resolver->addNormalizer('count', static fn($resolver, $value) => max(1, $value));

$resolved = $resolver->resolve(['count' => '0']);
// Automatic cast: '0' → 0, user normalizer: max(1, 0) → 1
// ['count' => 1]
```

## Integration with the Shortcode component

The `configureAttributes()` method of the `wppack/shortcode` component lets you define attributes declaratively.

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'recent_posts', description: 'Display recent posts')]
class RecentPostsShortcode extends AbstractShortcode
{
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
        // $atts['count'] arrives as an int
        $posts = get_posts(['numberposts' => $atts['count']]);
        // ...
    }
}
```

See the [Shortcode documentation](../shortcode/README.md) for details.

## How it works

When `setAllowedTypes()` receives a single castable type, it does the following:

1. Passes `['string', $type]` to `parent::setAllowedTypes()` (allows the string input of WordPress)
2. Registers the casting normalizer with `addNormalizer()`

Symfony OptionsResolver runs type validation first and normalizers second. Because `'string'` is also an allowed type, string input passes the validation, and the normalizer then casts it to the target type.

## Main classes

| Class | Description |
|-------|------|
| `OptionsResolver` | OptionsResolver for WordPress that extends Symfony OptionsResolver |

## Dependencies

### Required
- **symfony/options-resolver** `^7.0 || ^8.0` - Symfony OptionsResolver
