# WPPack Sanitizer

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=sanitizer)](https://codecov.io/github/wppack-io/wppack)

Data sanitization for WordPress.

## Installation

```bash
composer require wppack/sanitizer
```

## Usage

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$sanitizer->text($input);      // sanitize_text_field()
$sanitizer->email($input);     // sanitize_email()
$sanitizer->ksesPost($input);  // wp_kses_post()
```

## Documentation

See [docs/components/sanitizer/](../../../docs/components/sanitizer/) for full documentation.

## License

MIT
