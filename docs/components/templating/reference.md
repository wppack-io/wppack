# Templating reference

English | [日本語](../../ja/components/templating/reference.md)

The search order, the rendering flow, and lists of the classes and exceptions. See [Templating](README.md) for usage.

## Template lookup

`PhpRenderer` finds the template files with `TemplateLocator`.

1. `locate_template()` of WordPress (child theme, parent theme, `wp-includes/theme-compat/`). Skipped until WordPress has loaded this function
2. The directories in `paths`, in the order they were added

With a [variant](php-templates.md#use-variants), these files are tried from left to right.

| Template name | Variant | Files |
|---|---|---|
| `partials/card` | None | `partials/card.php` |
| `partials/card` | `featured` | `partials/card-featured.php`, `partials/card.php` |

Step 1 tries all the files, and step 2 follows only if none was found. A `partials/card.php` in the theme therefore takes precedence over a `partials/card-featured.php` in a directory of `paths`.

You can also use `TemplateLocator` on its own.

```php
use WPPack\Component\Templating\TemplateLocator;

$locator = new TemplateLocator([
    get_template_directory() . '/templates',
    __DIR__ . '/fallback-templates',
]);

// Returns the path of the file, or null if it is not found
$file = $locator->locate('partials/card');
$file = $locator->locate('partials/card', 'featured'); // With a variant

// Add a directory
$locator->addPath('/additional/path');
```

A template name or variant that contains `..` or a NULL byte throws an `\InvalidArgumentException`.

## Rendering flow of PhpRenderer

```mermaid
flowchart TB
    locate["Find the file with TemplateLocator"]
    context["Create the TemplateContext ($view)"]
    include["Extract the values, include the file and capture its output"]
    layout{"Layout set?"}
    section["Store the output as the content section<br/>and find the layout file"]
    result["Return the HTML"]
    locate --> context --> include --> layout
    layout -->|"Yes"| section --> include
    layout -->|"No"| result
```

## Classes

| Class | Description |
|---|---|
| `TemplateRendererInterface` | The common interface of the renderers (`render()`, `exists()`, `supports()`) |
| `PhpRenderer` | The renderer for PHP templates |
| `TemplateContext` | The `$view` of the templates |
| `TemplateLocator` | Finds the template files |
| `ChainRenderer` | Combines several renderers |
| `TemplatePart` | A wrapper of `get_template_part()` |
| `Bridge\Twig\TwigRenderer` | The renderer for [Twig](twig-templating.md) templates (`wppack/twig-templating`) |

## Registered services

`TemplatingServiceProvider` registers these services.

| Service | Description |
|---|---|
| `Escaper` | [Escapes the output](../escaper/README.md). Not added if it is already registered |
| `TemplateLocator` | Uses the directories of `paths` |
| `PhpRenderer` | Uses the two services above |
| `TemplateRendererInterface` | An alias of `PhpRenderer` |

## Exceptions

These exceptions extend `\RuntimeException` and implement `ExceptionInterface`. The namespace is `WPPack\Component\Templating\Exception`.

| Exception | Condition |
|---|---|
| `TemplateNotFoundException` | The template or layout was not found |
| `RenderingException` | A circular layout reference, templates nested more than 20 levels deep, a value that cannot be converted to a string, a section started inside another section or ended without a start |
