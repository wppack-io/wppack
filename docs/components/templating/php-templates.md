# PHP templates

English | [日本語](../../ja/components/templating/php-templates.md)

How to write templates for `PhpRenderer`. See [Templating](README.md) for how to create the renderer.

Inside a template, the methods of `$view` provide these features.

| Feature | Method |
|---|---|
| [Escaping](#output-values) | `e()`, `raw()` |
| [Layouts](#use-a-layout) | `layout()`, `section()` |
| [Sections](#define-sections) | `start()`, `stop()` |
| [Partials](#include-partials) | `include()` |

## Output values

The keys of the array passed to `render()` become the variable names. The key `view` is ignored and does not overwrite `$view`.

### Escape the output

`$view->e()` escapes a value for the place where it is output. Direct output such as `<?= $title ?>` is not escaped.

```php
<!-- HTML (default) -->
<h1><?= $view->e($title) ?></h1>

<!-- Attribute -->
<input value="<?= $view->e($value, 'attr') ?>">

<!-- URL -->
<a href="<?= $view->e($url, 'url') ?>">Link</a>

<!-- JavaScript -->
<script>var name = '<?= $view->e($name, 'js') ?>';</script>

<!-- textarea -->
<textarea><?= $view->e($text, 'textarea') ?></textarea>
```

Any other strategy throws an `\InvalidArgumentException`. See [Escaper](../escaper/README.md) for what each strategy does.

### Output without escaping

Use `$view->raw()` for HTML that is already escaped or that you trust.

```php
<div class="content"><?= $view->raw($trustedHtml) ?></div>
```

### Conversion of values

`e()` and `raw()` convert values to strings as follows.

| Type | Result |
|---|---|
| `null` | Empty string |
| `string` | Unchanged |
| `int`, `float`, `Stringable` | Cast with `(string)` |
| `bool` | `'1'` for `true`, an empty string for `false` |
| Array, object that is not `Stringable` | A `RenderingException` is thrown |

## Use a layout

A layout holds the HTML that pages share. It outputs the page itself with `$view->section('content')`.

```php
<!-- layouts/base.php -->
<html>
<head>
    <title><?= $view->e($title ?? 'My Site') ?></title>
</head>
<body>
    <?= $view->section('content') ?>
</body>
</html>
```

The template of a page sets its layout with `$view->layout()`.

```php
<!-- pages/about.php -->
<?php $view->layout('layouts/base'); ?>
<article>
    <h1><?= $view->e($title) ?></h1>
    <p><?= $view->e($description) ?></p>
</article>
```

Rendering `pages/about` gives this result. The layout receives the same values as the page.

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

### Nest layouts

A layout can set another layout. The second argument of `section()` is the HTML that is output if the section is not defined.

```php
<!-- layouts/two-column.php -->
<?php $view->layout('layouts/base'); ?>
<div class="main"><?= $view->section('content') ?></div>
<div class="sidebar"><?= $view->section('sidebar', '<p>No sidebar content.</p>') ?></div>
```

A circular layout reference throws a `RenderingException`.

## Define sections

The part between `$view->start()` and `$view->stop()` is stored as a named section, which the layout can output anywhere.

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

Sections cannot be nested. Calling `start()` inside a section throws a `RenderingException`.

## Include partials

`$view->include()` returns the HTML of another template. The included template can use only the values passed in the second argument.

```php
<div class="cards">
    <?php foreach ($posts as $post): ?>
        <?= $view->include('partials/card', [
            'title' => $post->post_title,
            'body' => $post->post_excerpt,
        ]) ?>
    <?php endforeach; ?>
</div>
```

## Use variants

With a variant, `{template}-{variant}.php` is preferred. If that file does not exist, `{template}.php` is used.

| Call | Argument |
|---|---|
| `$renderer->render()`, `$renderer->display()`, `$view->include()` | Third |
| `$renderer->exists()`, `$view->layout()` | Second |

```php
// partials/card-featured.php, or else partials/card.php
$renderer->render('partials/card', ['title' => 'Hello'], 'featured');
```

## Use WordPress functions

Templates can call the template functions of WordPress as usual. The return value of `render()` includes the output of functions that echo.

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

You can use a layout instead of `get_header()` and `get_footer()`. A theme can use both styles.

| WordPress function | In a template |
|---|---|
| `get_header()`, `get_footer()` | Call them, or use `$view->layout()` instead |
| `get_template_part()` | Call it, or use `$view->include()` instead. `$view` is available only in templates loaded with `include()` |
| `wp_head()`, `wp_footer()` | Call them in the layout |
| `get_sidebar()`, `dynamic_sidebar()`, `the_content()`, `the_title()`, `have_posts()`, `the_post()` | Call them |
