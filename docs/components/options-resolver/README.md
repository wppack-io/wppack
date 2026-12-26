# OptionsResolver

English | [日本語](../../ja/components/options-resolver/README.md)

Applies defaults to options passed as an array, validates them and converts their types. It extends the [OptionsResolver of Symfony](https://symfony.com/doc/current/components/options_resolver.html), so all of its features are available.

Even if every value arrives as a string, like the attributes of a shortcode, it is converted to the type you set.

## Where to start

| Goal | Page |
|---|---|
| Set the defaults and types of options | [Define options](#define-options) on this page |
| Look up how types are converted | [Automatic type conversion](#automatic-type-conversion) on this page |
| Process the converted values further | [Add your own conversion](#add-your-own-conversion) on this page |
| Define the attributes of a shortcode | [Shortcode](../shortcode/README.md) |

## Installation

```bash
composer require wppack/options-resolver
```

## Define options

```php
use WPPack\Component\OptionsResolver\OptionsResolver;

$resolver = new OptionsResolver();

// Defaults
$resolver->setDefaults([
    'count' => 5,
    'enabled' => false,
    'style' => 'primary',
]);

// Required options
$resolver->setRequired('title');

// Types. Strings are converted automatically
$resolver->setAllowedTypes('count', 'int');
$resolver->setAllowedTypes('enabled', 'bool');

// Allowed values
$resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);

$options = $resolver->resolve([
    'title' => 'Hello',
    'count' => '10',
    'enabled' => 'yes',
]);
// ['count' => 10, 'enabled' => true, 'style' => 'primary', 'title' => 'Hello']
```

## Automatic type conversion

If you pass exactly one of these types to `setAllowedTypes()`, string values are converted.

| Type | Conversion |
|---|---|
| `'int'` | Cast with `(int)` |
| `'float'` | Cast with `(float)` |
| `'bool'` | `true` for `'true'`, `'1'` and `'yes'` in any case, `false` for anything else |

Values are not converted in these cases:

- The types are given as an array, such as `['int', 'string']`
- The type is not in the table above. This includes `'string'`, aliases such as `'integer'` and `'boolean'`, and `'int|string'`
- The value already has the type

The conversion is registered as a normalizer of the Symfony OptionsResolver. Types are validated before the normalizers run, so strings are allowed as well for the types that are converted.

## Add your own conversion

`addNormalizer()` adds a function that converts the value. Normalizers run in the order in which they were added. If you add yours after `setAllowedTypes()`, it receives the value with the converted type.

```php
use WPPack\Component\OptionsResolver\OptionsResolver;

$resolver = new OptionsResolver();
$resolver->setDefaults(['count' => 0]);
$resolver->setAllowedTypes('count', 'int');
$resolver->addNormalizer('count', static fn($resolver, $value) => max(1, $value));

$options = $resolver->resolve(['count' => '0']); // '0' → 0 (type conversion) → 1 (max)
// ['count' => 1]
```

`setNormalizer()` replaces the normalizers that are already registered. If you call it after `setAllowedTypes()`, types are no longer converted automatically.
