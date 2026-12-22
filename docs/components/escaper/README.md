# Escaper component

English | [日本語](../../ja/components/escaper/README.md)

**Package:** `wppack/escaper`
**Namespace:** `WPPack\Component\Escaper\`
**Category:** Presentation

A component that wraps the WordPress output escaping functions in a type-safe way. Use the Named Hook attributes of the Hook component for escaping-related WordPress hooks.

It handles output escaping. For input sanitization, see the [Sanitizer component](../sanitizer/README.md).

## Installation

```bash
composer require wppack/escaper
```

## Basic concept

Provides escaping at output time, following the WordPress security principle "sanitize input, escape output".

### Before (plain WordPress)

```php
// Call each escaping function directly
echo '<p>' . esc_html($title) . '</p>';
echo '<input value="' . esc_attr($value) . '">';
echo '<a href="' . esc_url($url) . '">Link</a>';
echo '<script>var name = "' . esc_js($name) . '";</script>';
```

### After (WPPack)

```php
use WPPack\Component\Escaper\Escaper;

$escaper = $container->get(Escaper::class);

echo '<p>' . $escaper->html($title) . '</p>';
echo '<input value="' . $escaper->attr($value) . '">';
echo '<a href="' . $escaper->url($url) . '">Link</a>';
echo '<script>var name = "' . $escaper->js($name) . '";</script>';
```

## Escaper class

A service class that wraps the WordPress output escaping functions in a type-safe way.

```php
use WPPack\Component\Escaper\Escaper;

$escaper = new Escaper();

// HTML - wraps esc_html()
$escaper->html('<script>alert("XSS")</script>');
// "&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;"

// HTML attribute - wraps esc_attr()
$escaper->attr('" onclick="alert(1)');
// "&quot; onclick=&quot;alert(1)"

// URL - wraps esc_url() (for HTML output)
$escaper->url('http://example.com/?a=1&b=2');
// "http://example.com/?a=1&#038;b=2"

// JavaScript - wraps esc_js()
$escaper->js("He said \"hello\"");
// "He said &quot;hello&quot;"

// textarea - wraps esc_textarea()
$escaper->textarea('&lt;b&gt; <b>');
// "&amp;lt;b&amp;gt; &lt;b&gt;"

// Specify the strategy as a string
$escaper->escape($value, 'attr');
```

### Escaper methods

| Method | WordPress API | Behavior |
|---------|--------------|-------------|
| `html(string): string` | `esc_html()` | Converts `&`, `<`, `>`, `"`, `'` to HTML entities. Use for HTML text content |
| `attr(string): string` | `esc_attr()` | Converts `&`, `<`, `>`, `"`, `'` to HTML entities. Use for HTML attribute values |
| `url(string): string` | `esc_url()` | Checks the URL scheme and converts HTML entities (`&` → `&#038;`). Use for `href` and `src` attributes |
| `js(string): string` | `esc_js()` | Escapes single quotes, backslashes, and line breaks, and converts `&`, `<`, `>`, `"` to HTML entities. Use for string literals in inline JavaScript |
| `textarea(string): string` | `esc_textarea()` | Same as `html()`, but also converts existing HTML entities again. Use for the content of `<textarea>` |
| `escape(string, string): string` | — | Calls the method for the strategy given in the second argument (`html`, `attr`, `url`, `js`, `textarea`; default `html`). Throws `\InvalidArgumentException` for any other value |

### Difference between `Escaper::url()` and `Sanitizer::url()`

| Method | WordPress API | HTML entity conversion | Use for |
|---------|--------------|---------------------|------|
| `Escaper::url()` | `esc_url()` | Yes (`&` → `&#038;`) | HTML output (`href`, `src` attributes) |
| `Sanitizer::url()` | `esc_url_raw()` | No | Database storage, redirects, API requests |

```php
$url = 'http://example.com/?a=1&b=2';

// Use the escaper for HTML output (with HTML entity conversion)
$escaper->url($url);    // "http://example.com/?a=1&#038;b=2"

// Use the sanitizer when storing in the database (raw URL string)
$sanitizer->url($url);  // "http://example.com/?a=1&b=2"
```

## Hook attributes

→ For details, see [Hook component — Escaper](../hook/escaper.md).

## Dependencies

### Required
None — uses the WordPress escaping functions as they are

### Recommended
- **Hook component** — attribute-based hook registration
