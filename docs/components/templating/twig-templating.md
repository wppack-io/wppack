# TwigTemplating bridge

English | [日本語](../../ja/components/templating/twig-templating.md)

**Package:** `wppack/twig-templating`
**Namespace:** `WPPack\Component\Templating\Bridge\Twig\`
**Category:** Presentation

This bridge package integrates the Twig template engine into the WPPack Templating component. It implements `TemplateRendererInterface` and can work alongside `PhpRenderer` through `ChainRenderer`.

## Installation

```bash
composer require wppack/twig-templating
```

## Basic usage

### TwigRenderer

```php
use WPPack\Component\Templating\Bridge\Twig\TwigEnvironmentFactory;
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;
use WPPack\Component\Templating\Bridge\Twig\Extension\WordPressExtension;

// Create a Twig\Environment with the factory
$factory = new TwigEnvironmentFactory(
    paths: [get_template_directory() . '/templates'],
    extensions: [new WordPressExtension()],
);

$renderer = new TwigRenderer($factory->create());

// Render a template (the .html.twig extension is added automatically)
$html = $renderer->render('pages/about', ['title' => 'About Us']);

// Check whether a template exists
if ($renderer->exists('pages/about')) {
    // ...
}
```

### Resolving template names

| Template name | Resolved name |
|---|---|
| `pages/about` | `pages/about.html.twig` |
| `pages/about.twig` | `pages/about.twig` (as is) |
| `pages/about.html.twig` | `pages/about.html.twig` (as is) |

### Using it alongside PhpRenderer

With `ChainRenderer`, PHP templates and Twig templates can be used side by side:

```php
use WPPack\Component\Templating\ChainRenderer;
use WPPack\Component\Templating\PhpRenderer;

$chain = new ChainRenderer([
    new PhpRenderer(['/templates']),
    $twigRenderer,
]);

// Delegates to PhpRenderer if a .php file exists, otherwise to TwigRenderer
$html = $chain->render('pages/about', ['title' => 'About']);
```

## TwigEnvironmentFactory

A factory that creates a `Twig\Environment` with suitable settings.

```php
use WPPack\Component\Templating\Bridge\Twig\Extension\WordPressExtension;
use WPPack\Component\Templating\Bridge\Twig\TwigEnvironmentFactory;

$factory = new TwigEnvironmentFactory(
    paths: ['/custom/templates'],
    options: [
        'debug' => true,
        'cache' => '/tmp/twig-cache',
    ],
    extensions: [new WordPressExtension()],
);

$twig = $factory->create();
```

### Default options

| Option | Default | Description |
|---|---|---|
| `autoescape` | `'html'` | Automatic escaping strategy |
| `strict_variables` | `true` | Throws an exception for undefined variables |

`options` accepts the options of `Twig\Environment`. The same key overrides the default.

### Template search paths

Templates are searched in this order:

1. Child theme directory (`get_stylesheet_directory()`)
2. Parent theme directory (`get_template_directory()`)
3. Custom paths given in `$paths`

If `$paths` contains a directory that does not exist, `create()` throws `Twig\Error\LoaderError`.

## WordPressExtension

Provides WordPress escaping functions and template functions as Twig filters and functions.

### Filters

| Filter | Delegates to | Example |
|---------|--------|------|
| `esc_html` | `Escaper::html()` | `{{ title\|esc_html }}` |
| `esc_attr` | `Escaper::attr()` | `{{ value\|esc_attr }}` |
| `esc_url` | `Escaper::url()` | `{{ url\|esc_url }}` |
| `esc_js` | `Escaper::js()` | `{{ name\|esc_js }}` |
| `esc_textarea` | `Escaper::textarea()` | `{{ text\|esc_textarea }}` |
| `wp_kses_post` | `Sanitizer::ksesPost()` | `{{ content\|wp_kses_post }}` |

You can replace `Escaper` (`wppack/escaper`) and `Sanitizer` (`wppack/sanitizer`) through the constructor. If omitted, default instances are used.

### Functions

| Function | WordPress function | Example |
|------|---------------|------|
| `wp_head` | `wp_head()` | `{{ wp_head() }}` |
| `wp_footer` | `wp_footer()` | `{{ wp_footer() }}` |
| `body_class` | `body_class()` | `{{ body_class() }}` |
| `language_attributes` | `language_attributes()` | `{{ language_attributes() }}` |

### Template example

```twig
<!DOCTYPE html>
<html {{ language_attributes() }}>
<head>
    {{ wp_head() }}
</head>
<body {{ body_class() }}>
    {% block content %}{% endblock %}
    {{ wp_footer() }}
</body>
</html>
```

## DI integration

### TwigTemplatingServiceProvider

```php
use WPPack\Component\Templating\Bridge\Twig\DependencyInjection\TwigTemplatingServiceProvider;
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;

// PhpRenderer + TwigRenderer (combined with ChainRenderer)
$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
$builder->addServiceProvider(new TwigTemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));

// TwigRenderer only
$builder->addServiceProvider(new TwigTemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
```

`TwigTemplatingServiceProvider` checks for `PhpRenderer` at registration time, so register it after `TemplatingServiceProvider`.

| Parameter | Default | Description |
|---|---|---|
| `paths` | `[]` | Template search paths |
| `twigOptions` | `[]` | Twig options passed to `TwigEnvironmentFactory` |
| `useChainRenderer` | `true` | Combines the renderers with `ChainRenderer` when `PhpRenderer` is registered |

### Registered services

| Service | Description |
|---------|------|
| `WordPressExtension` | Twig extension with WordPress filters and functions |
| `TwigEnvironmentFactory` | `Twig\Environment` factory |
| `Twig\Environment` | Twig environment (created by the factory) |
| `TwigRenderer` | Twig template renderer |
| `ChainRenderer` | Combines PhpRenderer + TwigRenderer (when PhpRenderer is registered and `useChainRenderer: true`) |
| `TemplateRendererInterface` | Alias of ChainRenderer or TwigRenderer |

### Behavior by configuration

| TemplatingServiceProvider | TwigTemplatingServiceProvider | TemplateRendererInterface |
|---|---|---|
| Registered | Registered | → `ChainRenderer` (PhpRenderer + TwigRenderer) |
| Not registered | Registered | → `TwigRenderer` |
| Registered | `useChainRenderer: false` | → `TwigRenderer` |

## Exception mapping

| Twig exception | WPPack exception |
|-----------|------------|
| `Twig\Error\LoaderError` | `TemplateNotFoundException` |
| `Twig\Error\RuntimeError` | `RenderingException` |
| `Twig\Error\SyntaxError` | `RenderingException` |

## Dependencies

### Required
- **wppack/templating** ^1.0 — template renderer interface
- **twig/twig** ^3.0 — Twig template engine
- **wppack/escaper** ^1.0 — wrapper for the WordPress escaping functions (used by WordPressExtension)
- **wppack/sanitizer** ^1.0 — the `wp_kses_post` filter delegates to it (used by WordPressExtension)

### Recommended
- **wppack/dependency-injection** — DI container integration
