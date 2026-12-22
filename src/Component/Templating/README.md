# WPPack Templating

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=templating)](https://codecov.io/github/wppack-io/wppack)

Template engine for WordPress. Renders PHP templates with layout inheritance, sections, escaping helpers, and partial includes, behind an engine-agnostic interface. For Twig templates, install `wppack/twig-templating`.

## Installation

```bash
composer require wppack/templating
```

## Usage

### Basic Rendering

```php
use WPPack\Component\Templating\PhpRenderer;

$renderer = new PhpRenderer([
    get_template_directory() . '/templates',
]);

$html = $renderer->render('partials/card', [
    'title' => 'Hello World',
    'body' => 'Card content.',
]);
```

### Template File (`partials/card.php`)

```php
<div class="card">
    <h3><?= $view->e($title) ?></h3>
    <p><?= $view->e($body) ?></p>
</div>
```

### Layout Inheritance

Layout template (`layouts/base.php`):

```php
<html>
<body>
    <?= $view->section('content') ?>
</body>
</html>
```

Child template (`pages/about.php`):

```php
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
</article>
```

### Sections

```php
<?php $view->layout('layouts/two-column'); ?>

<?php $view->start('sidebar'); ?>
<nav>Sidebar content</nav>
<?php $view->stop(); ?>

<article><?= $view->e($title) ?></article>
```

### Partial Includes

```php
<?= $view->include('partials/card', ['title' => 'Card', 'body' => 'Content']) ?>
```

### Escaping

Output is not escaped automatically. Use `$view->e()`:

```php
<?= $view->e($title) ?>                <!-- HTML escape (default) -->
<?= $view->e($value, 'attr') ?>        <!-- Attribute escape -->
<?= $view->e($url, 'url') ?>           <!-- URL escape -->
<?= $view->e($name, 'js') ?>           <!-- JavaScript escape -->
<?= $view->raw($trustedHtml) ?>        <!-- No escaping -->
```

### Template Locator

```php
use WPPack\Component\Templating\TemplateLocator;

$locator = new TemplateLocator(['/templates', '/fallback']);
$file = $locator->locate('partials/card');            // partials/card.php
$file = $locator->locate('partials/card', 'featured'); // partials/card-featured.php → card.php
```

### Chain Renderer

```php
use WPPack\Component\Templating\ChainRenderer;
use WPPack\Component\Templating\PhpRenderer;

$chain = new ChainRenderer([
    new PhpRenderer(['/templates']),
]);

$html = $chain->render('pages/about', ['title' => 'About']);
```

### TemplatePart (WordPress)

```php
use WPPack\Component\Templating\TemplatePart;

TemplatePart::render('template-parts/content', 'post', ['show_thumbnail' => true]);
$html = TemplatePart::capture('template-parts/card', 'product');
```

### DI Integration

```php
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;

$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
```

### Testing

```php
$renderer = new PhpRenderer([__DIR__ . '/Fixtures/templates']);

$html = $renderer->render('simple', ['title' => 'Test']);
self::assertStringContainsString('Test', $html);
```

## API Reference

| Class | Description |
|-------|-------------|
| `TemplateRendererInterface` | Engine-agnostic contract (`render`, `exists`, `supports`) |
| `PhpRenderer` | PHP template engine with layouts, sections, escaping |
| `ChainRenderer` | Delegates to first supporting renderer |
| `TemplateLocator` | Template file resolution (WP themes + custom paths) |
| `TemplateContext` | The `$view` object in templates (`e`, `raw`, `layout`, `section`, `start`, `stop`, `include`) |
| `TemplatePart` | `get_template_part()` wrapper with `capture()` |
| `TemplatingServiceProvider` | DI registration |

## Documentation

See [docs/components/templating/](../../../docs/components/templating/) for details.

## License

MIT
