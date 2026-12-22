# Translation Component

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=translation)](https://codecov.io/github/wppack-io/wppack)

Internationalization for WordPress. Wraps the WordPress i18n functions in a type-safe, object-oriented manner.

## Installation

```bash
composer require wppack/translation
```

## Usage

```php
use WPPack\Component\Translation\Translator;

$translator = new Translator('my-plugin');

$translator->translate('Welcome');                           // __()
$translator->plural('%d comment', '%d comments', $count);    // _n()
$translator->translateWithContext('Post', 'verb');           // _x()
$translator->escHtml('Settings');                            // esc_html__()
```

The translation files themselves are loaded by WordPress or by [`wppack/kernel`](../Kernel/).

## Documentation

See [docs/components/translation/README.md](../../../docs/components/translation/README.md) for details.
