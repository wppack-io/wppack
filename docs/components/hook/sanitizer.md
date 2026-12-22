# Sanitizer named hook attributes

English | [日本語](../../ja/components/hook/sanitizer.md)

> Recommended location for subscribers that use named hooks: `src/Sanitizer/Subscriber/`

## Meta sanitization hooks

### `#[SanitizePostMetaFilter]`

**WordPress hook:** `sanitize_post_meta_{$meta_key}`

Applies sanitization when post meta is saved.

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizePostMetaFilter;
use WPPack\Component\Sanitizer\Sanitizer;

final class PostMetaSanitizer
{
    public function __construct(private readonly Sanitizer $sanitizer) {}

    #[SanitizePostMetaFilter(metaKey: 'price')]
    public function sanitizePrice(mixed $metaValue, string $metaKey, string $objectType): float
    {
        return (float) $metaValue;
    }

    #[SanitizePostMetaFilter(metaKey: 'email')]
    public function sanitizeEmail(mixed $metaValue, string $metaKey, string $objectType): string
    {
        return $this->sanitizer->email((string) $metaValue);
    }
}
```

### `#[SanitizeCommentMetaFilter]`

**WordPress hook:** `sanitize_comment_meta_{$meta_key}`

Applies sanitization when comment meta is saved.

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeCommentMetaFilter;

final class CommentMetaSanitizer
{
    #[SanitizeCommentMetaFilter(metaKey: 'rating')]
    public function sanitizeRating(mixed $metaValue, string $metaKey, string $objectType): int
    {
        return max(1, min(5, (int) $metaValue));
    }
}
```

### `#[SanitizeTermMetaFilter]`

**WordPress hook:** `sanitize_term_meta_{$meta_key}`

Applies sanitization when term meta is saved.

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeTermMetaFilter;
use WPPack\Component\Sanitizer\Sanitizer;

final class TermMetaSanitizer
{
    #[SanitizeTermMetaFilter(metaKey: 'color')]
    public function sanitizeColor(mixed $metaValue, string $metaKey, string $objectType): string
    {
        return (new Sanitizer())->hexColor((string) $metaValue);
    }
}
```

### `#[SanitizeUserMetaFilter]`

**WordPress hook:** `sanitize_user_meta_{$meta_key}`

Applies sanitization when user meta is saved.

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeUserMetaFilter;
use WPPack\Component\Sanitizer\Sanitizer;

final class UserMetaSanitizer
{
    #[SanitizeUserMetaFilter(metaKey: 'nickname')]
    public function sanitizeNickname(mixed $metaValue, string $metaKey, string $objectType): string
    {
        return (new Sanitizer())->text((string) $metaValue);
    }
}
```

## Field sanitization hooks

### `#[SanitizeTextFieldFilter]`

**WordPress hook:** `sanitize_text_field`

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeTextFieldFilter;

final class TextFieldSanitizer
{
    #[SanitizeTextFieldFilter(priority: 10)]
    public function sanitizeTextField(string $filtered, mixed $str): string
    {
        // Additional sanitization
        return trim($filtered);
    }
}
```

### `#[SanitizeTitleFilter]`

**WordPress hook:** `sanitize_title`

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeTitleFilter;

final class TitleSanitizer
{
    #[SanitizeTitleFilter(priority: 10)]
    public function sanitizeTitle(string $title, string $rawTitle, string $context): string
    {
        // Support Japanese slugs
        if (preg_match('/[\x{3000}-\x{9FFF}]/u', $rawTitle)) {
            return urlencode($rawTitle);
        }

        return $title;
    }
}
```

### `#[SanitizeFileNameFilter]`

**WordPress hook:** `sanitize_file_name`

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeFileNameFilter;

final class FileNameSanitizer
{
    #[SanitizeFileNameFilter(priority: 10)]
    public function sanitizeFileName(string $filename, string $filenameRaw): string
    {
        // Convert file names to lowercase
        return strtolower($filename);
    }
}
```

### `#[SanitizeEmailFilter]`

**WordPress hook:** `sanitize_email`

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeEmailFilter;

final class EmailSanitizer
{
    #[SanitizeEmailFilter(priority: 10)]
    public function sanitizeEmail(string $sanitizedEmail, string $email, ?string $message): string
    {
        return strtolower($sanitizedEmail);
    }
}
```

### `#[SanitizeKeyFilter]`

**WordPress hook:** `sanitize_key`

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeKeyFilter;

final class KeySanitizer
{
    #[SanitizeKeyFilter(priority: 10)]
    public function sanitizeKey(string $sanitizedKey, mixed $rawKey): string
    {
        return $sanitizedKey;
    }
}
```

## Other hooks

### `#[PreInsertTermFilter]`

**WordPress hook:** `pre_insert_term`

A filter that runs before a term is inserted.

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\PreInsertTermFilter;

final class TermValidator
{
    #[PreInsertTermFilter(priority: 10)]
    public function validateTerm(string $term, string $taxonomy): string
    {
        return trim($term);
    }
}
```

### `#[PreUserLoginFilter]`

**WordPress hook:** `pre_user_login`

A filter that runs before a user login name is saved.

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\PreUserLoginFilter;

final class UserLoginSanitizer
{
    #[PreUserLoginFilter(priority: 10)]
    public function sanitizeLogin(string $userLogin): string
    {
        return strtolower($userLogin);
    }
}
```

## Quick reference

| Attribute | WordPress hook | Description |
|-----------|---------------|------|
| `#[SanitizePostMetaFilter(metaKey: 'key')]` | `sanitize_post_meta_{$meta_key}` | Sanitize post meta |
| `#[SanitizeCommentMetaFilter(metaKey: 'key')]` | `sanitize_comment_meta_{$meta_key}` | Sanitize comment meta |
| `#[SanitizeTermMetaFilter(metaKey: 'key')]` | `sanitize_term_meta_{$meta_key}` | Sanitize term meta |
| `#[SanitizeUserMetaFilter(metaKey: 'key')]` | `sanitize_user_meta_{$meta_key}` | Sanitize user meta |
| `#[SanitizeTextFieldFilter(priority: 10)]` | `sanitize_text_field` | Sanitize text fields |
| `#[SanitizeTitleFilter(priority: 10)]` | `sanitize_title` | Sanitize titles |
| `#[SanitizeFileNameFilter(priority: 10)]` | `sanitize_file_name` | Sanitize file names |
| `#[SanitizeEmailFilter(priority: 10)]` | `sanitize_email` | Sanitize email addresses |
| `#[SanitizeKeyFilter(priority: 10)]` | `sanitize_key` | Sanitize key strings |
| `#[PreInsertTermFilter(priority: 10)]` | `pre_insert_term` | Filter a term before it is inserted |
| `#[PreUserLoginFilter(priority: 10)]` | `pre_user_login` | Filter a user login name |
