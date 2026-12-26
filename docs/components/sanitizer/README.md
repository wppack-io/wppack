# Sanitizer

English | [日本語](../../ja/components/sanitizer/README.md)

Removes invalid characters and HTML tags from input. It provides WordPress functions such as `sanitize_text_field()` as methods of a class, so you can inject it from the DI container.

To escape output, use [Escaper](../escaper/README.md).

## Where to start

| Goal | Page |
|---|---|
| Sanitize input | [Sanitize values](#sanitize-values) on this page |
| Find the method for a kind of value | [Methods](#methods) on this page |
| Choose between `Escaper` and `Sanitizer` for URLs | [URLs](../escaper/README.md#urls) on the Escaper page |
| Use the sanitization hooks | [Sanitizer named hook attributes](../hook/sanitizer.md) |

## Installation

```bash
composer require wppack/sanitizer
```

## Sanitize values

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

$title = $sanitizer->text($_POST['title'] ?? '');
$content = $sanitizer->ksesPost($_POST['content'] ?? '');
$email = $sanitizer->email($_POST['email'] ?? '');
$url = $sanitizer->url($_POST['url'] ?? '');
$filename = $sanitizer->filename($_POST['filename'] ?? '');
```

Each method calls the WordPress function, so filters such as `sanitize_text_field` are applied as well.

## Methods

### Text and HTML

| Method | WordPress function | Processing |
|---|---|---|
| `text($value)` | `sanitize_text_field()` | Removes HTML tags, invalid UTF-8, line breaks and extra whitespace |
| `textarea($value)` | `sanitize_textarea_field()` | Does the same as `text()` but keeps line breaks |
| `ksesPost($value)` | `wp_kses_post()` | Keeps only the HTML tags allowed in post content. Tags such as `<script>` and `<form>` are removed, but their content remains |
| `kses($value, $allowedHtml)` | `wp_kses()` | Keeps only the given HTML tags. `$allowedHtml` is an array of tags or the name of a context (`'post'`, `'strip'` and others) |
| `stripTags($value)` | `wp_strip_all_tags()` | Removes all HTML tags, and `<script>` and `<style>` together with their content |

### Values with a fixed format

| Method | WordPress function | Processing |
|---|---|---|
| `email($value)` | `sanitize_email()` | Removes characters that are not allowed in an email address |
| `url($value)` | `esc_url_raw()` | Checks the scheme of the URL and removes characters that are not allowed. Does not convert to HTML entities |
| `filename($value)` | `sanitize_file_name()` | Removes special characters and converts spaces to hyphens |
| `mimeType($value)` | `sanitize_mime_type()` | Removes all characters except letters, digits and `-+*./`. Does not check the format |
| `hexColor($value)` | `sanitize_hex_color()` | Returns a value in the format `#RRGGBB` or `#RGB`, and an empty string for anything else |

### Identifiers

| Method | WordPress function | Processing |
|---|---|---|
| `key($value)` | `sanitize_key()` | Converts to lowercase and keeps only letters, digits, hyphens and underscores |
| `title($value)` | `sanitize_title()` | Converts to lowercase words separated by hyphens. Accents are removed (`é` becomes `e`) |
| `slug($value)` | `sanitize_title_with_dashes()` | Converts to lowercase words separated by hyphens. Accented characters are percent-encoded |
| `htmlClass($value)` | `sanitize_html_class()` | Keeps only letters, digits, underscores and hyphens |
| `user($value, $strict = false)` | `sanitize_user()` | Removes HTML tags and other characters that are not allowed in a user name. If `$strict` is `true`, keeps only ASCII letters, digits, spaces and `_.-@` |

### Examples

| Call | Result |
|---|---|
| `text('  Hello <script>alert("XSS")</script>  ')` | `Hello` |
| `textarea("line1\nline2<script>XSS</script>")` | `"line1\nline2"` |
| `ksesPost('<p>Hello</p><script>alert("XSS")</script>')` | `<p>Hello</p>alert("XSS")` |
| `kses('<p>Hello</p>', ['p' => []])` | `<p>Hello</p>` |
| `kses('<p>Hello</p>', 'strip')` | `Hello` |
| `stripTags('<p>Hello</p>')` | `Hello` |
| `email('john (doe)@example.com')` | `johndoe@example.com` |
| `url('http://example.com/<script>')` | `http://example.com/script` |
| `filename('my file (1).pdf')` | `my-file-1.pdf` |
| `mimeType('image/png')` | `image/png` |
| `hexColor('#ff0000')` | `#ff0000` |
| `hexColor('invalid')` | Empty string |
| `key('My_Option-KEY!')` | `my_option-key` |
| `title('Hello World!')` | `hello-world` |
| `slug('Hello World!')` | `hello-world` |
| `htmlClass('my-class!@#')` | `my-class` |
| `user('john doe!')` | `john doe!` |
| `user('john doe!', true)` | `john doe` |
