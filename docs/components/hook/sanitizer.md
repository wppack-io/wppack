# Sanitizer named hook attributes

English | [日本語](../../ja/components/hook/sanitizer.md)

Attributes for the hooks of sanitization (metadata, input values, term names and login names). The namespace is `WPPack\Component\Hook\Attribute\Sanitizer\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SanitizePostMetaFilter(string $metaKey)]` | `sanitize_post_meta_{metaKey}` | Sanitize post meta when it is saved |
| `#[SanitizeCommentMetaFilter(string $metaKey)]` | `sanitize_comment_meta_{metaKey}` | Sanitize comment meta when it is saved |
| `#[SanitizeTermMetaFilter(string $metaKey)]` | `sanitize_term_meta_{metaKey}` | Sanitize term meta when it is saved |
| `#[SanitizeUserMetaFilter(string $metaKey)]` | `sanitize_user_meta_{metaKey}` | Sanitize user meta when it is saved |
| `#[SanitizeTextFieldFilter]` | `sanitize_text_field` | Change the result of `sanitize_text_field()` |
| `#[SanitizeTitleFilter]` | `sanitize_title` | Change the result of `sanitize_title()` |
| `#[SanitizeFileNameFilter]` | `sanitize_file_name` | Change the result of `sanitize_file_name()` |
| `#[SanitizeEmailFilter]` | `sanitize_email` | Change the result of `sanitize_email()` |
| `#[SanitizeKeyFilter]` | `sanitize_key` | Change the result of `sanitize_key()` |
| `#[PreInsertTermFilter]` | `pre_insert_term` | Change a term name before it is inserted |
| `#[PreUserLoginFilter]` | `pre_user_login` | Change a user login name before it is saved |

## Notes

`metaKey` is the key of the metadata.

## Example

```php
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\PreInsertTermFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\PreUserLoginFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeCommentMetaFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeEmailFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeFileNameFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeKeyFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizePostMetaFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeTermMetaFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeTextFieldFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeTitleFilter;
use WPPack\Component\Hook\Attribute\Sanitizer\Filter\SanitizeUserMetaFilter;
use WPPack\Component\Sanitizer\Sanitizer;

final class SanitizerSubscriber
{
    public function __construct(
        private readonly Sanitizer $sanitizer,
    ) {}

    #[SanitizePostMetaFilter('price')]
    public function sanitizePrice(mixed $value, string $metaKey, string $objectType): float
    {
        return (float) $value;
    }

    #[SanitizeCommentMetaFilter('rating')]
    public function sanitizeRating(mixed $value, string $metaKey, string $objectType): int
    {
        return max(1, min(5, (int) $value));
    }

    #[SanitizeTermMetaFilter('color')]
    public function sanitizeColor(mixed $value, string $metaKey, string $objectType): string
    {
        return $this->sanitizer->hexColor((string) $value);
    }

    #[SanitizeUserMetaFilter('nickname')]
    public function sanitizeNickname(mixed $value, string $metaKey, string $objectType): string
    {
        return $this->sanitizer->text((string) $value);
    }

    #[SanitizeTextFieldFilter]
    public function filterTextField(string $filtered, mixed $str): string
    {
        return $filtered;
    }

    #[SanitizeTitleFilter]
    public function filterTitle(string $title, string $rawTitle, string $context): string
    {
        return $title;
    }

    #[SanitizeFileNameFilter]
    public function lowercaseFileName(string $filename, string $filenameRaw): string
    {
        return strtolower($filename);
    }

    #[SanitizeEmailFilter]
    public function lowercaseEmail(string $sanitizedEmail, string $email, ?string $message): string
    {
        return strtolower($sanitizedEmail);
    }

    #[SanitizeKeyFilter]
    public function filterKey(string $sanitizedKey, mixed $rawKey): string
    {
        return $sanitizedKey;
    }

    #[PreInsertTermFilter]
    public function trimTermName(string|\WP_Error $term, string $taxonomy): string|\WP_Error
    {
        return is_string($term) ? trim($term) : $term;
    }

    #[PreUserLoginFilter]
    public function lowercaseLogin(string $userLogin): string
    {
        return strtolower($userLogin);
    }
}
```
