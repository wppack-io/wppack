# Templating component

English | [日本語](../../ja/components/templating/README.md)

**Package:** `wppack/templating`
**Namespace:** `WPPack\Component\Templating\`
**Category:** Presentation

The Templating component is an engine for rendering PHP templates. It provides layout inheritance, sections, escaping helpers, and partial includes, and its design follows the patterns of Plates and Symfony PhpEngine. It is abstracted behind an engine-agnostic interface (`TemplateRendererInterface`) and can be combined with the [Twig bridge](twig-templating.md).

## Installation

```bash
composer require wppack/templating
```

## Features

- **PHP template engine** — `PhpRenderer` renders templates with `include` + `ob_start()`
- **Escaping** — `$view->e()` gives safe output in templates (delegates to `wppack/escaper`). Direct output such as `<?= $title ?>` is not escaped automatically
- **Layout inheritance** — Define the template structure with `$view->layout()` / `$view->section()`, following the Plates pattern
- **Sections** — Capture content blocks with `$view->start()` / `$view->stop()`
- **Partial includes** — Reuse template parts with `$view->include()`
- **Template lookup** — `TemplateLocator` searches the WordPress theme directories and custom paths
- **Full WordPress compatibility** — Call `get_header()`, `the_content()`, and so on directly in templates
- **Multiple engines** — `ChainRenderer` lets `PhpRenderer` and `TwigRenderer` work side by side
- **DI integration** — Register the services with `TemplatingServiceProvider`

## Basic concepts

### Before (traditional WordPress)

```php
<?php get_header(); ?>
<div class="content">
    <h1><?php echo esc_html(get_the_title()); ?></h1>
    <div class="meta">
        By <?php echo esc_html(get_the_author()); ?>
        on <?php echo esc_html(get_the_date()); ?>
    </div>
    <div class="content">
        <?php echo wp_kses_post(get_the_content()); ?>
    </div>
</div>
<?php get_footer(); ?>
```

### After (WPPack)

```php
use WPPack\Component\Templating\PhpRenderer;

$renderer = $container->get(PhpRenderer::class);

echo $renderer->render('content/single', [
    'title' => get_the_title(),
    'author' => get_the_author(),
    'date' => get_the_date(),
    'content' => get_the_content(),
]);
```

Template file (`content/single.php`):

```php
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
    <div class="meta">
        By <?= $view->e($author) ?> on <?= $view->e($date) ?>
    </div>
    <div class="content"><?= $view->raw($content) ?></div>
</article>
```

## Quick start

### Basic use of PhpRenderer

```php
use WPPack\Component\Templating\PhpRenderer;

// Create a renderer with the template search paths
$renderer = new PhpRenderer([
    get_template_directory() . '/templates',
]);

// Render a template
$html = $renderer->render('partials/card', [
    'title' => 'Hello World',
    'body' => 'This is a card.',
]);

// Output directly
$renderer->display('partials/card', ['title' => 'Hello']);

// Check whether a template exists
if ($renderer->exists('partials/card')) {
    // ...
}
```

## Template variables and escaping

Inside a template, `$view` refers to a `TemplateContext` instance. The keys of the context array are extracted as variables. A key named `view` does not overwrite `$view`; it is ignored.

### Escaped output with `$view->e()`

```php
<!-- HTML escaping (default) -->
<h1><?= $view->e($title) ?></h1>

<!-- Attribute escaping -->
<input value="<?= $view->e($value, 'attr') ?>">

<!-- URL escaping -->
<a href="<?= $view->e($url, 'url') ?>">Link</a>

<!-- JavaScript escaping -->
<script>var name = '<?= $view->e($name, 'js') ?>';</script>

<!-- Textarea escaping -->
<textarea><?= $view->e($text, 'textarea') ?></textarea>
```

Any other strategy name throws `\InvalidArgumentException`.

`$view->e()` accepts `mixed`:

| Type | Conversion |
|---|---|
| `null` | `''` (empty string) |
| `string` | As is |
| `int` / `float` | `(string)` cast |
| `bool` | `true→'1'`, `false→''` |
| `Stringable` | `(string)` cast |
| `array` / non-`Stringable` object | `RenderingException` |

### Unescaped output with `$view->raw()`

Use this to output content that is already escaped or trusted. It accepts the same types as `$view->e()`:

```php
<div class="content"><?= $view->raw($trustedHtml) ?></div>
```

## Layout inheritance

Declare a layout with `$view->layout()`, following the Plates pattern. The output of the child template is injected as the `content` section. The layout receives the same context variables as the child template.

### Layout template (`layouts/base.php`)

```php
<html>
<head>
    <title><?= $view->e($title ?? 'My Site') ?></title>
</head>
<body>
    <?= $view->section('content') ?>
</body>
</html>
```

### Child template (`pages/about.php`)

```php
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
    <p><?= $view->e($description) ?></p>
</article>
```

Rendered result:

```html
<html>
<head>
    <title>About Us</title>
</head>
<body>
    <article>
        <h1>About Us</h1>
        <p>We are a team of developers.</p>
    </article>
</body>
</html>
```

### Nested layouts

A layout can inherit from another layout:

```php
<!-- layouts/two-column.php -->
<?php $view->layout('layouts/base'); ?>
<div class="main"><?= $view->section('content') ?></div>
<div class="sidebar"><?= $view->section('sidebar', 'Default sidebar') ?></div>
```

## Defining sections

Capture a named section with `$view->start()` / `$view->stop()` and insert it anywhere in the layout. Sections cannot be nested (calling `start()` while a section is open throws `RenderingException`).

```php
<?php $view->layout('layouts/two-column'); ?>

<?php $view->start('sidebar'); ?>
<nav>
    <ul>
        <li><a href="/">Home</a></li>
        <li><a href="/about">About</a></li>
    </ul>
</nav>
<?php $view->stop(); ?>

<article>
    <h1><?= $view->e($title) ?></h1>
    <p><?= $view->e($content) ?></p>
</article>
```

Default value of a section:

```php
<!-- Fallback when the section is not defined -->
<?= $view->section('sidebar', '<p>No sidebar content.</p>') ?>
```

## Partial includes

`$view->include()` includes another template. The included template has its own `TemplateContext` and can access only the context variables passed to it. The third argument takes a variant (the second argument for `$view->layout()`).

```php
<!-- Post list page -->
<div class="cards">
    <?php foreach ($posts as $post): ?>
        <?= $view->include('partials/card', [
            'title' => $post->title,
            'body' => $post->excerpt,
        ]) ?>
    <?php endforeach; ?>
</div>
```

Partial template (`partials/card.php`):

```php
<div class="card">
    <h3><?= $view->e($title) ?></h3>
    <p><?= $view->e($body) ?></p>
</div>
```

## Template lookup (TemplateLocator)

`TemplateLocator` resolves a template name to the path of a `.php` file. `PhpRenderer` uses it internally.

### Search order

1. **WordPress `locate_template()`** — child theme → parent theme → `wp-includes/theme-compat/`. Skipped while WordPress has not loaded this function yet
2. **Custom paths** — searched in registration order

All candidate files are tried in step 1 first, and step 2 runs only when none of them is found. A `partials/card.php` in the theme therefore takes precedence over a `partials/card-featured.php` in a custom path.

### Resolving template names

| Template name | variant | Candidate files |
|---|---|---|
| `partials/card` | `''` | `partials/card.php` |
| `partials/card` | `'featured'` | `partials/card-featured.php` → `partials/card.php` |
| `layouts/base` | `''` | `layouts/base.php` |

```php
use WPPack\Component\Templating\TemplateLocator;

$locator = new TemplateLocator([
    get_template_directory() . '/templates',
    __DIR__ . '/fallback-templates',
]);

// Get the file path (null if not found)
$file = $locator->locate('partials/card');
$file = $locator->locate('partials/card', 'featured'); // with a variant

// Add a path
$locator->addPath('/additional/path');
```

A template name or variant that contains `..` or a NULL byte throws `\InvalidArgumentException`.

## TemplatePart (get_template_part wrapper)

Wraps the WordPress `get_template_part()` function and adds output capturing.

```php
use WPPack\Component\Templating\TemplatePart;

// Output directly (same as get_template_part())
TemplatePart::render('template-parts/content', 'post');

// Pass data
TemplatePart::render('template-parts/content', 'post', [
    'show_thumbnail' => true,
]);

// Get the output as a string
$html = TemplatePart::capture('template-parts/card', 'product', [
    'product' => $product,
]);
```

## WordPress compatibility

Because PhpRenderer uses `include` + `ob_start()`, you can call WordPress template functions directly in templates.

```php
<?php get_header(); ?>

<?php if (have_posts()): while (have_posts()): the_post(); ?>
    <article>
        <h2><?= $view->e(get_the_title()) ?></h2>
        <?php the_content(); ?>
    </article>
<?php endwhile; endif; ?>

<?php dynamic_sidebar('main-sidebar'); ?>
<?php get_footer(); ?>
```

### Which one to use

| WordPress function | WPPack equivalent | Notes |
|---|---|---|
| `get_header()` / `get_footer()` | `$view->layout()` | Can be replaced by layout inheritance. Calling them directly also works |
| `get_template_part()` | `$view->include()` | `$view` is available because the template goes through the PhpRenderer pipeline |
| `get_sidebar()` / `dynamic_sidebar()` | Call as is | Captured by output buffering |
| `the_content()` / `the_title()` | Call as is | Direct output is captured by output buffering |
| `have_posts()` / `the_post()` | Call as is | The WordPress loop works unchanged |
| `wp_head()` / `wp_footer()` | Call as is | Call them in the layout |

### Using both styles together

**Style A: WordPress native** (for migrating an existing theme)

```php
<?php get_header(); ?>
<article><?= $view->e($title) ?></article>
<?php get_footer(); ?>
```

**Style B: layout inheritance** (for a modern design)

```php
<?php $view->layout('layouts/base'); ?>
<article><?= $view->e($title) ?></article>
```

Both work inside PhpRenderer, so you can migrate step by step.

## ChainRenderer (multiple engines)

`ChainRenderer` combines several template engines and dispatches between them with the `supports()` method.

```php
use WPPack\Component\Templating\Bridge\Twig\TwigRenderer;
use WPPack\Component\Templating\ChainRenderer;
use WPPack\Component\Templating\PhpRenderer;

$chain = new ChainRenderer([
    new PhpRenderer(['/templates']),
    new TwigRenderer($twig), // $twig is a Twig\Environment
]);

// Delegates to the first renderer whose supports() returns true
$html = $chain->render('pages/about', ['title' => 'About']);
```

If no renderer supports the template, `TemplateNotFoundException` is thrown. You can add renderers later with `addRenderer()`.

`TwigRenderer` is provided by the `wppack/twig-templating` package. See [TwigTemplating bridge](twig-templating.md) for details.

## DI integration

`TemplatingServiceProvider` registers PhpRenderer in the DI container.

```php
use WPPack\Component\Templating\DependencyInjection\TemplatingServiceProvider;
use WPPack\Component\Templating\PhpRenderer;
use WPPack\Component\Templating\TemplateRendererInterface;

$builder->addServiceProvider(new TemplatingServiceProvider(
    paths: [
        get_template_directory() . '/templates',
    ],
));

// Get it from the container
$renderer = $container->get(PhpRenderer::class);

// It is also available through the interface
$renderer = $container->get(TemplateRendererInterface::class);
```

### Registered services

| Service | Description |
|---------|------|
| `Escaper` | Output escaping (skipped if already registered) |
| `TemplateLocator` | Template lookup (receives the `paths` argument) |
| `PhpRenderer` | PHP template engine (autowired) |
| `TemplateRendererInterface` | Alias of PhpRenderer |

### Adding Twig

When you register `TwigTemplatingServiceProvider` after `TemplatingServiceProvider`, `TwigRenderer` is registered and the `TemplateRendererInterface` alias switches to `ChainRenderer` (`PhpRenderer` + `TwigRenderer`). Code that injects `TemplateRendererInterface` does not need to change.

## Testing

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

## Architecture

```
TemplateRendererInterface         ← engine-agnostic contract
├── PhpRenderer                   ← PHP template engine
│   ├── TemplateLocator           ← template lookup (locate_template + custom paths)
│   ├── TemplateContext           ← $view in templates (e, raw, layout, section, start, stop, include)
│   └── Escaper                   ← output escaping (wppack/escaper)
├── ChainRenderer                 ← delegates to multiple engines
└── TwigRenderer                  ← Twig bridge (wppack/twig-templating)

TemplatePart                      ← WordPress get_template_part() wrapper
```

### Rendering flow

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    n1["PhpRenderer::render()"]
    n2["TemplateLocator::locate() resolves the file path"]
    n1 --> n2
    n3["Create TemplateContext (with Escaper + PhpRenderer)"]
    n2 --> n3
    n4["Pass TemplateContext as the $view variable"]
    n3 --> n4
    n5["extract() expands the context variables"]
    n4 --> n5
    n6["ob_start() → include $file → ob_get_clean()"]
    n5 --> n6
    n7["If layoutTemplate is set, render the layouts repeatedly"]
    n6 --> n7
    n8["Return the result"]
    n7 --> n8
```

## Named Hook attributes

→ See the [Hook component documentation](../hook/templating.md).

## Exceptions

| Exception | Description |
|-----|------|
| `TemplateNotFoundException` | The template file is not found |
| `RenderingException` | An error during rendering (circular layout detected, nesting deeper than 20 levels, type conversion error, and so on) |

Both are in the `WPPack\Component\Templating\Exception\` namespace, extend `\RuntimeException`, and implement `ExceptionInterface`.

## Dependencies

### Required
- **wppack/escaper** — output escaping

### Recommended
- **wppack/dependency-injection** — DI container integration
- **wppack/hook** — Named Hook attributes
- **wppack/twig-templating** — Twig templates
