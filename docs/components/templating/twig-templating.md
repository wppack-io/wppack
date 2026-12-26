# Twig

English | [日本語](../../ja/components/templating/twig-templating.md)

Renders Twig templates through `TemplateRendererInterface`. You can use it together with [PHP templates](php-templates.md).

## Installation

```bash
composer require wppack/twig-templating
```

## Render a template

Create a `Twig\Environment` with `TwigEnvironmentFactory` and pass it to `TwigRenderer`.

```php
use WPPack\Component\Templating\Bridge\Twig\Extension\WordPressExtension;
use WPPack\Component\Templating\Bridge\Twig\TwigEnvironmentFactory;
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;

$factory = new TwigEnvironmentFactory(
    paths: [get_template_directory() . '/templates'],
    extensions: [new WordPressExtension()],
);

$renderer = new TwigRenderer($factory->create());

$html = $renderer->render('pages/about', ['title' => 'About Us']); // pages/about.html.twig
```

If the template name does not end with `.twig`, `.html.twig` is appended.

| Template name | File |
|---|---|
| `pages/about` | `pages/about.html.twig` |
| `pages/about.twig` | `pages/about.twig` |
| `pages/about.html.twig` | `pages/about.html.twig` |

## Use WordPress functions

`WordPressExtension` adds these functions and filters to templates.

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

### Functions

`wp_head()`, `wp_footer()`, `body_class()` and `language_attributes()` return the output of the WordPress function of the same name. They take no arguments.

### Filters

| Filter | Calls | Example |
|---|---|---|
| `esc_html` | `Escaper::html()` | `{{ title\|esc_html }}` |
| `esc_attr` | `Escaper::attr()` | `{{ value\|esc_attr }}` |
| `esc_url` | `Escaper::url()` | `{{ url\|esc_url }}` |
| `esc_js` | `Escaper::js()` | `{{ name\|esc_js }}` |
| `esc_textarea` | `Escaper::textarea()` | `{{ text\|esc_textarea }}` |
| `wp_kses_post` | `Sanitizer::ksesPost()` | `{{ content\|wp_kses_post }}` |

You can pass another instance of [`Escaper`](../escaper/README.md) and [`Sanitizer`](../sanitizer/README.md) to the constructor of `WordPressExtension`.

## Set the Twig options

`options` takes the options of `Twig\Environment`.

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
```

The factory sets defaults for these options. `options` overrides them.

| Option | Default | Description |
|---|---|---|
| `autoescape` | `'html'` | Escapes the output automatically |
| `strict_variables` | `true` | Throws an exception for an undefined variable |

## Register in the DI container

Add `TwigTemplatingServiceProvider`. To use PHP templates as well, add it after `TemplatingServiceProvider`, because it checks for `PhpRenderer` when it registers its services.

```php
use WPPack\Component\Templating\Bridge\Twig\DependencyInjection\TwigTemplatingServiceProvider;
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;

$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
$builder->addServiceProvider(new TwigTemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));
```

The renderer behind `TemplateRendererInterface` depends on what is registered.

| `TemplatingServiceProvider` | `useChainRenderer` | `TemplateRendererInterface` |
|---|---|---|
| Added | `true` | `ChainRenderer` (`PhpRenderer`, then `TwigRenderer`) |
| Added | `false` | `TwigRenderer` |
| Not added | (no effect) | `TwigRenderer` |

| Argument | Default | Description |
|---|---|---|
| `paths` | `[]` | Directories to search for templates |
| `twigOptions` | `[]` | [Twig options](#set-the-twig-options) |
| `useChainRenderer` | `true` | Combine with `PhpRenderer` through `ChainRenderer`, if it is registered |

## Reference

### Search order

1. The directory of the child theme
2. The directory of the parent theme
3. The directories in `paths`

If a directory in `paths` does not exist, `TwigEnvironmentFactory::create()` throws a `Twig\Error\LoaderError`.

### Registered services

| Service | Description |
|---|---|
| `WordPressExtension` | The extension with the WordPress functions and filters |
| `TwigEnvironmentFactory` | The factory of `Twig\Environment` |
| `Twig\Environment` | The Twig environment created by the factory |
| `TwigRenderer` | The renderer for Twig templates |
| `ChainRenderer` | Registered only when combined with `PhpRenderer` |
| `TemplateRendererInterface` | An alias of `ChainRenderer` or `TwigRenderer` |

### Exceptions

`TwigRenderer::render()` converts the exceptions of Twig to the [exceptions of Templating](reference.md#exceptions).

| Twig exception | Thrown exception |
|---|---|
| `Twig\Error\LoaderError` | `TemplateNotFoundException` |
| `Twig\Error\RuntimeError` | `RenderingException` |
| `Twig\Error\SyntaxError` | `RenderingException` |
