# Sanitizer Named Hook アトリビュート

[English](../../../components/hook/sanitizer.md) | 日本語

サニタイズのフック（メタデータ、入力値、ターム名、ログイン名）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Sanitizer\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SanitizePostMetaFilter(string $metaKey)]` | `sanitize_post_meta_{metaKey}` | 投稿メタの保存時に値をサニタイズする |
| `#[SanitizeCommentMetaFilter(string $metaKey)]` | `sanitize_comment_meta_{metaKey}` | コメントメタの保存時に値をサニタイズする |
| `#[SanitizeTermMetaFilter(string $metaKey)]` | `sanitize_term_meta_{metaKey}` | タームメタの保存時に値をサニタイズする |
| `#[SanitizeUserMetaFilter(string $metaKey)]` | `sanitize_user_meta_{metaKey}` | ユーザーメタの保存時に値をサニタイズする |
| `#[SanitizeTextFieldFilter]` | `sanitize_text_field` | `sanitize_text_field()` の結果を変更する |
| `#[SanitizeTitleFilter]` | `sanitize_title` | `sanitize_title()` の結果を変更する |
| `#[SanitizeFileNameFilter]` | `sanitize_file_name` | `sanitize_file_name()` の結果を変更する |
| `#[SanitizeEmailFilter]` | `sanitize_email` | `sanitize_email()` の結果を変更する |
| `#[SanitizeKeyFilter]` | `sanitize_key` | `sanitize_key()` の結果を変更する |
| `#[PreInsertTermFilter]` | `pre_insert_term` | 挿入前にターム名を変更する |
| `#[PreUserLoginFilter]` | `pre_user_login` | 保存前にユーザーのログイン名を変更する |

## 使用上の補足

`metaKey` にはメタデータのキーを指定します。

## 例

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
