# Comment named hook attributes

English | [日本語](../../ja/components/hook/comment.md)

Attributes for the hooks of comments (approval, submission, editing and deletion). The namespaces are `WPPack\Component\Hook\Attribute\Comment\Action` and `WPPack\Component\Hook\Attribute\Comment\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[CommentPostAction]` | `comment_post` | Run right after a submitted comment is saved to the database |
| `#[WpInsertCommentAction]` | `wp_insert_comment` | Run after `wp_insert_comment()` inserts a comment |
| `#[TransitionCommentStatusAction]` | `transition_comment_status` | Run when the status of a comment changes (approval, spam, trash and so on) |
| `#[EditCommentAction]` | `edit_comment` | Run after a comment is updated |
| `#[DeleteCommentAction]` | `delete_comment` | Run right before a comment is deleted from the database |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[PreCommentApprovedFilter]` | `pre_comment_approved` | Decide the approval status of a comment |

## Notes

`delete_comment` passes the comment ID as a string.

## Example

```php
use WPPack\Component\Hook\Attribute\Comment\Action\CommentPostAction;
use WPPack\Component\Hook\Attribute\Comment\Action\DeleteCommentAction;
use WPPack\Component\Hook\Attribute\Comment\Action\EditCommentAction;
use WPPack\Component\Hook\Attribute\Comment\Action\TransitionCommentStatusAction;
use WPPack\Component\Hook\Attribute\Comment\Action\WpInsertCommentAction;
use WPPack\Component\Hook\Attribute\Comment\Filter\PreCommentApprovedFilter;

final class CommentSubscriber
{
    // Approve comments from addresses with at least three approved comments
    #[PreCommentApprovedFilter]
    public function approveKnownAuthors(int|string|\WP_Error $approved, array $commentdata): int|string|\WP_Error
    {
        $approvedCount = get_comments([
            'author_email' => $commentdata['comment_author_email'],
            'status' => 'approve',
            'count' => true,
        ]);

        return $approvedCount >= 3 ? 1 : $approved;
    }

    #[CommentPostAction]
    public function notifyPostAuthor(int $commentId, int|string $approved, array $commentdata): void
    {
        $post = get_post($commentdata['comment_post_ID']);
        $author = $post ? get_userdata($post->post_author) : false;

        if ($author) {
            wp_mail(
                $author->user_email,
                sprintf(__('New comment on "%s"', 'my-plugin'), $post->post_title),
                sprintf(__('%s left a new comment.', 'my-plugin'), $commentdata['comment_author']),
            );
        }
    }

    #[WpInsertCommentAction]
    public function recordLastComment(int $commentId, \WP_Comment $comment): void
    {
        update_post_meta($comment->comment_post_ID, '_last_comment_date', $comment->comment_date);
    }

    #[TransitionCommentStatusAction]
    public function recordSpam(string $newStatus, string $oldStatus, \WP_Comment $comment): void
    {
        if ($newStatus === 'spam') {
            update_comment_meta($comment->comment_ID, '_marked_spam_at', current_time('mysql'));
            update_comment_meta($comment->comment_ID, '_previous_status', $oldStatus);
        }
    }

    #[EditCommentAction]
    public function recordEdit(int|string $commentId, array $data): void
    {
        $history = get_comment_meta($commentId, '_edit_history', true) ?: [];
        $history[] = ['edited_by' => get_current_user_id(), 'edited_at' => current_time('mysql')];
        update_comment_meta($commentId, '_edit_history', $history);
    }

    #[DeleteCommentAction]
    public function recordDeletion(string $commentId, \WP_Comment $comment): void
    {
        update_post_meta($comment->comment_post_ID, '_last_comment_deleted_at', current_time('mysql'));
    }
}
```
