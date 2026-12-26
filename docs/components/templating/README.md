# Templating

English | [日本語](../../ja/components/templating/README.md)

Generates HTML from template files and the values you pass to them. PHP templates can extend a layout, include partials and escape output. [Twig](twig-templating.md) templates are also supported.

```mermaid
flowchart LR
    code["Caller"] -->|"template name and values"| renderer["TemplateRendererInterface"]
    renderer --> php["PhpRenderer<br/>(.php)"]
    renderer --> twig["TwigRenderer<br/>(.html.twig)"]
    php --> html["HTML"]
    twig --> html
```

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Render your first template](#render-your-first-template) on this page |
| Use escaping, layouts and partials | [PHP templates](php-templates.md) |
| Use Twig templates | [Twig](twig-templating.md) |
| Use it from the DI container | [Register in the DI container](#register-in-the-di-container) on this page |
| Get the output of `get_template_part()` as a string | [Capture a template part](#capture-a-template-part) on this page |
| Use the hooks for the content and the title | [Templating named hook attributes](../hook/templating.md) |
| Look up the search order, the classes and the exceptions | [Reference](reference.md) |

## Installation

```bash
composer require wppack/templating
```

## Render your first template

### 1. Create the template

The values you pass are available as variables. Escape every value you output with `$view->e()`.

```php
<!-- templates/partials/card.php -->
<div class="card">
    <h3><?= $view->e($title) ?></h3>
    <p><?= $view->e($body) ?></p>
</div>
```

### 2. Generate the HTML

Pass the directories that contain the templates to `PhpRenderer`. The template name is the path relative to the directory, without the extension.

```php
use WPPack\Component\Templating\PhpRenderer;

$renderer = new PhpRenderer([
    get_template_directory() . '/templates',
]);

// Get a string
$html = $renderer->render('partials/card', [
    'title' => 'Hello World',
    'body' => 'This is a card.',
]);

// Output it directly
$renderer->display('partials/card', ['title' => 'Hello World', 'body' => 'This is a card.']);

// Check whether the template exists
if ($renderer->exists('partials/card')) {
    // ...
}
```

If the template is not found, a `TemplateNotFoundException` is thrown.

## Register in the DI container

Add `TemplatingServiceProvider` to get the `PhpRenderer` as `TemplateRendererInterface`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;
use WPPack\Component\Templating\TemplateRendererInterface;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [get_template_directory() . '/templates'],
));

$container = $builder->compile();
$renderer = $container->get(TemplateRendererInterface::class);
```

If your constructors use the type `TemplateRendererInterface`, you can [add Twig](twig-templating.md#register-in-the-di-container) later without changing the calling code.

## Combine several engines

`ChainRenderer` asks its renderers in the given order and uses the first one that supports the template.

```php
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;
use WPPack\Component\Templating\ChainRenderer;
use WPPack\Component\Templating\PhpRenderer;

$chain = new ChainRenderer([
    new PhpRenderer([get_template_directory() . '/templates']),
    new TwigRenderer($twig), // $twig is a Twig\Environment
]);

// PhpRenderer if there is a pages/about.php, otherwise TwigRenderer
$html = $chain->render('pages/about', ['title' => 'About']);
```

`addRenderer()` adds a renderer later. If no renderer supports the template, a `TemplateNotFoundException` is thrown.

## Capture a template part

`TemplatePart` calls `get_template_part()` of WordPress. `capture()` returns the output as a string.

```php
use WPPack\Component\Templating\TemplatePart;

// Output it directly (the same as get_template_part())
TemplatePart::render('template-parts/content', 'post');

// Pass values to the template
TemplatePart::render('template-parts/content', 'post', [
    'show_thumbnail' => true,
]);

// Get the output as a string
$html = TemplatePart::capture('template-parts/card', 'product', [
    'product' => $product,
]);
```

## Testing

Point the renderer at a directory of test templates and check the generated HTML.

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Templating\PhpRenderer;

final class TemplateTest extends TestCase
{
    private PhpRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new PhpRenderer([
            __DIR__ . '/Fixtures/templates',
        ]);
    }

    public function testRendersTemplateWithData(): void
    {
        $html = $this->renderer->render('simple', [
            'title' => 'Test Title',
        ]);

        self::assertStringContainsString('Test Title', $html);
    }

    public function testEscapesOutput(): void
    {
        $html = $this->renderer->render('simple', [
            'title' => '<script>alert("xss")</script>',
        ]);

        self::assertStringNotContainsString('<script>', $html);
    }

    public function testRendersWithLayout(): void
    {
        $html = $this->renderer->render('with-layout', [
            'title' => 'Page Title',
        ]);

        self::assertStringContainsString('<html><body>', $html);
        self::assertStringContainsString('Page Title', $html);
    }
}
```
