# Escaper

English | [日本語](../../ja/components/escaper/README.md)

Escapes values for the place where they are output, such as HTML, attributes and URLs. It provides WordPress functions such as `esc_html()` as methods of a class, so you can inject it from the DI container.

To sanitize input, use [Sanitizer](../sanitizer/README.md).

## Where to start

| Goal | Page |
|---|---|
| Escape values | [Escape values](#escape-values) on this page |
| Find the method for an output context | [Methods](#methods) on this page |
| Choose between `Escaper` and `Sanitizer` for URLs | [URLs](#urls) on this page |
| Use the hooks of the escaping functions | [Escaper named hook attributes](../hook/escaper.md) |

## Installation

```bash
composer require wppack/escaper
```

## Escape values

```php
use WPPack\Component\Escaper\Escaper;

$escaper = new Escaper();

echo '<p>' . $escaper->html($title) . '</p>';
echo '<input value="' . $escaper->attr($value) . '">';
echo '<a href="' . $escaper->url($url) . '">Link</a>';
echo '<script>var name = "' . $escaper->js($name) . '";</script>';
echo '<textarea>' . $escaper->textarea($text) . '</textarea>';
```

`escape()` takes the output context as a string.

```php
$escaper->escape($value, 'attr');
```

## Methods

| Method | WordPress function | Use | Processing |
|---|---|---|---|
| `html($value)` | `esc_html()` | Text in HTML | Converts `&`, `<`, `>`, `"` and `'` to HTML entities |
| `attr($value)` | `esc_attr()` | HTML attribute values | Converts the same characters as `html()` |
| `url($value)` | `esc_url()` | URLs in `href` and `src` | Checks the scheme of the URL and converts `&` and others to HTML entities |
| `js($value)` | `esc_js()` | String literals in inline JavaScript | Escapes `'` and line breaks, removes backslashes, and converts `&`, `<`, `>` and `"` to HTML entities |
| `textarea($value)` | `esc_textarea()` | The content of `<textarea>` | Converts the same characters as `html()`, including those of existing HTML entities |
| `escape($value, $strategy = 'html')` | None | Selecting a method above by name | Calls the method `html`, `attr`, `url`, `js` or `textarea`. Any other value throws an `\InvalidArgumentException` |

Examples of the results:

| Call | Result |
|---|---|
| `html('<script>alert("XSS")</script>')` | `&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;` |
| `attr('" onclick="alert(1)')` | `&quot; onclick=&quot;alert(1)` |
| `url('http://example.com/?a=1&b=2')` | `http://example.com/?a=1&#038;b=2` |
| `js('He said "hello"')` | `He said &quot;hello&quot;` |
| `textarea('&lt;b&gt; <b>')` | `&amp;lt;b&amp;gt; &lt;b&gt;` |

## URLs

Use `Escaper::url()` for URLs in HTML output, and `Sanitizer::url()` for any other use.

| Method | WordPress function | Use | Result for `http://example.com/?a=1&b=2` |
|---|---|---|---|
| `Escaper::url()` | `esc_url()` | Output in HTML | `http://example.com/?a=1&#038;b=2` |
| `Sanitizer::url()` | `esc_url_raw()` | Saving to the database, redirects, API requests | `http://example.com/?a=1&b=2` |
