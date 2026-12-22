# Sanitizer component

English | [日本語](../../ja/components/sanitizer/README.md)

**Package:** `wppack/sanitizer`
**Namespace:** `WPPack\Component\Sanitizer\`
**Category:** Presentation

A component that wraps the WordPress sanitization functions in a type-safe way. Use the Named Hook attributes of the Hook component for sanitization-related WordPress hooks.

It handles input sanitization. For output escaping, see the [Escaper component](../escaper/README.md).

## Installation

```bash
composer require wppack/sanitizer
```

## Basic concept

### Before (plain WordPress)

```php
// Call each sanitization function directly
$title = sanitize_text_field($_POST['title'] ?? '');
$content = wp_kses_post($_POST['content'] ?? '');
$email = sanitize_email($_POST['email'] ?? '');
$url = esc_url_raw($_POST['url'] ?? '');
$filename = sanitize_file_name($_POST['filename'] ?? '');
```

### After (WPPack)

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = $container->get(Sanitizer::class);

$title = $sanitizer->text($_POST['title'] ?? '');
$content = $sanitizer->ksesPost($_POST['content'] ?? '');
$email = $sanitizer->email($_POST['email'] ?? '');
$url = $sanitizer->url($_POST['url'] ?? '');
$filename = $sanitizer->filename($_POST['filename'] ?? '');
```

## Sanitizer class

A service class that wraps the WordPress sanitization functions in a type-safe way.

```php
use WPPack\Component\Sanitizer\Sanitizer;

$sanitizer = new Sanitizer();

// Text - wraps sanitize_text_field()
$sanitizer->text('  Hello <script>alert("XSS")</script>  ');  // "Hello"

// Textarea - wraps sanitize_textarea_field()
$sanitizer->textarea("line1\nline2<script>XSS</script>");  // "line1\nline2"

// KSES (posts) - wraps wp_kses_post()
$sanitizer->ksesPost('<p>Hello</p><script>alert("XSS")</script>');  // '<p>Hello</p>alert("XSS")'

// KSES (custom) - wraps wp_kses()
$sanitizer->kses('<p>Hello</p>', ['p' => []]);  // "<p>Hello</p>"
$sanitizer->kses('<p>Hello</p>', 'strip');       // "Hello"

// Strip all tags - wraps wp_strip_all_tags()
$sanitizer->stripTags('<p>Hello</p>');  // "Hello"

// Email - wraps sanitize_email()
$sanitizer->email('john (doe)@example.com');  // "johndoe@example.com"

// URL - wraps esc_url_raw() (for database storage and redirects)
$sanitizer->url('http://example.com/<script>');  // "http://example.com/script"

// File name - wraps sanitize_file_name()
$sanitizer->filename('my file (1).pdf');  // "my-file-1.pdf"

// Key - wraps sanitize_key()
$sanitizer->key('My_Option-KEY!');  // "my_option-key"

// Title - wraps sanitize_title()
$sanitizer->title('Hello World!');  // "hello-world"

// Slug - wraps sanitize_title_with_dashes()
$sanitizer->slug('Hello World!');  // "hello-world"

// HTML class - wraps sanitize_html_class()
$sanitizer->htmlClass('my-class!@#');  // "my-class"

// Username - wraps sanitize_user()
$sanitizer->user('john doe!');        // "john doe!"
$sanitizer->user('john doe!', true);  // "john doe" (only ASCII letters, digits, and some symbols)

// MIME type - wraps sanitize_mime_type()
$sanitizer->mimeType('image/png');  // "image/png"

// Hex color - wraps sanitize_hex_color()
$sanitizer->hexColor('#ff0000');  // "#ff0000"
$sanitizer->hexColor('invalid');  // ""
```

### Sanitizer methods

| Method | WordPress API | Behavior |
|---------|--------------|-------------|
| `text(string): string` | `sanitize_text_field()` | Removes HTML tags, checks UTF-8, and removes extra whitespace (single line) |
| `textarea(string): string` | `sanitize_textarea_field()` | Same as `text()` but keeps line breaks (for multi-line input) |
| `ksesPost(string): string` | `wp_kses_post()` | Keeps only HTML tags that are safe for post content (removes tags such as `<script>` and `<form>`; the content of the tags remains) |
| `kses(string, string\|array): string` | `wp_kses()` | Keeps only the allowed tags. The second argument is a context string or an array of tags |
| `stripTags(string): string` | `wp_strip_all_tags()` | Removes all HTML tags (including the content of `<script>` and `<style>`) |
| `email(string): string` | `sanitize_email()` | Removes characters that are invalid in an email address |
| `url(string): string` | `esc_url_raw()` | Checks the URL scheme and removes invalid characters (no HTML entity conversion) |
| `filename(string): string` | `sanitize_file_name()` | Removes special characters and converts spaces to dashes |
| `key(string): string` | `sanitize_key()` | Limits to lowercase letters, digits, dashes, and underscores |
| `title(string): string` | `sanitize_title()` | Removes accents (`é` → `e`) and converts to a lowercase, dash-separated string |
| `slug(string): string` | `sanitize_title_with_dashes()` | Converts to a lowercase, dash-separated string. Accented characters are percent-encoded, not converted |
| `htmlClass(string): string` | `sanitize_html_class()` | Limits to A-Z, a-z, 0-9, underscores, and dashes |
| `user(string, bool): string` | `sanitize_user()` | Removes HTML tags and other characters that are invalid in a username. If the second argument (strict, default `false`) is `true`, only ASCII letters, digits, spaces, and `_.-@` are kept |
| `mimeType(string): string` | `sanitize_mime_type()` | Removes characters other than letters, digits, and `-+*./` (does not check the format) |
| `hexColor(string): string` | `sanitize_hex_color()` | Checks the `#RRGGBB` or `#RGB` format. Returns an empty string if invalid |

### Difference between `url()` and `Escaper::url()`

| Method | WordPress API | HTML entity conversion | Use for |
|---------|--------------|---------------------|------|
| `Sanitizer::url()` | `esc_url_raw()` | No | Database storage, redirects, API requests |
| `Escaper::url()` | `esc_url()` | Yes (`&` → `&#038;`) | HTML output (`href`, `src` attributes) |

```php
$url = 'http://example.com/?a=1&b=2';

// Use the sanitizer when storing in the database (raw URL string)
$sanitizer->url($url);  // "http://example.com/?a=1&b=2"

// Use the escaper for HTML output (with HTML entity conversion)
$escaper->url($url);    // "http://example.com/?a=1&#038;b=2"
```

## Hook attributes

→ For details, see [Hook component — Sanitizer](../hook/sanitizer.md).

## WordPress integration

The Sanitizer component calls the WordPress sanitization functions directly, so the returned values have the WordPress filter hooks applied. For example, `$sanitizer->text()` calls `sanitize_text_field()` internally, so callbacks registered on the `sanitize_text_field` filter are applied automatically.

To use Named Hook Attributes, the Hook component must parse the attributes.

## Dependencies

### Required
None — uses the WordPress sanitization functions as they are

### Recommended
- **Hook component** — attribute-based hook registration
