# WPPack Escaper

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=escaper)](https://codecov.io/github/wppack-io/wppack)

Output escaping for WordPress.

## Installation

```bash
composer require wppack/escaper
```

## Usage

```php
use WPPack\Component\Escaper\Escaper;

$escaper = new Escaper();

$escaper->html('<b>text</b>');              // esc_html()
$escaper->attr('a "quoted" value');         // esc_attr()
$escaper->url('https://example.com/?a=b');  // esc_url()
```

## Documentation

See [docs/components/escaper/](../../../docs/components/escaper/) for full documentation.

## License

MIT
