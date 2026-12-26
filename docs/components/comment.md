# Comment

English | [日本語](../ja/components/comment.md)

A component for WordPress comments.

> [!WARNING]
> This package has no classes yet. The WordPress hooks related to comments are available through the attributes of the [Hook](hook/README.md) component (`wppack/hook`).

## Installation

```bash
composer require wppack/hook
```

## Using the comment hooks

This example changes the comment text, decides the approval status and runs code after a comment is posted. `comment_text` has no attribute of its own, so the generic `#[Filter]` is used.

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Comment\Action\CommentPostAction;
use WPPack\Component\Hook\Attribute\Comment\Filter\PreCommentApprovedFilter;
use WPPack\Component\Hook\Attribute\Filter;

#[AsHookSubscriber]
final class CommentHandler
{
    #[Filter('comment_text')]
    public function filterCommentText(string $commentText, ?\WP_Comment $comment = null): string
    {
        return str_replace('WPPack', '<strong>WPPack</strong>', $commentText);
    }

    #[PreCommentApprovedFilter]
    public function moderateComment(int|string|\WP_Error $approved, array $commentdata): int|string|\WP_Error
    {
        if (str_contains($commentdata['comment_content'], 'spam')) {
            return 'spam';
        }

        return $approved;
    }

    #[CommentPostAction]
    public function afterCommentPost(int $commentId, int|string $approved, array $commentdata): void
    {
        // Send a notification
    }
}
```

For how to register the class, see [Hook](hook/README.md#register-your-first-hook). For the list of attributes, see [Comment named hook attributes](hook/comment.md).
