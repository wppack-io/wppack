# Comment named hook attributes

English | [日本語](../../ja/components/hook/comment.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Comment/Subscriber/`

### Comment approval hooks

#### #[PreCommentApprovedFilter]

**WordPress hook:** `pre_comment_approved`

A filter that decides the approval status of a comment. Use it for spam detection or automatic approval.

```php
use WPPack\Component\Hook\Attribute\Comment\Filter\PreCommentApprovedFilter;

class CommentModerator
{
    #[PreCommentApprovedFilter]
    public function moderateComment(int|string $approved, array $commentdata): int|string
    {
        // Approve comments automatically from email addresses that were approved before
        $previousCount = get_comments([
            'author_email' => $commentdata['comment_author_email'],
            'status' => 'approve',
            'count' => true,
        ]);

        if ($previousCount >= 3) {
            return 1;
        }

        // Mark the comment as spam when it contains a spam word
        $spamWords = ['buy now', 'free money', 'click here'];
        $content = strtolower($commentdata['comment_content']);

        foreach ($spamWords as $word) {
            if (str_contains($content, $word)) {
                return 'spam';
            }
        }

        return $approved;
    }
}
```

### Comment submission hooks

#### #[CommentPostAction]

**WordPress hook:** `comment_post`

An action that runs right after a comment is saved to the database. Use it to send notifications or add metadata.

```php
use WPPack\Component\Hook\Attribute\Comment\Action\CommentPostAction;

class CommentNotifier
{
    #[CommentPostAction]
    public function onCommentPost(int $commentId, int|string $approved, array $commentdata): void
    {
        $comment = get_comment($commentId);
        if (!$comment) {
            return;
        }

        // Notify the post author
        $post = get_post($comment->comment_post_ID);
        if ($post && $post->post_author) {
            $author = get_userdata($post->post_author);
            wp_mail(
                $author->user_email,
                sprintf(__('New comment on "%s"', 'wppack'), $post->post_title),
                sprintf(__('%s left a new comment.', 'wppack'), $comment->comment_author)
            );
        }

        // Notify the author of the parent comment about the reply
        if ($comment->comment_parent) {
            $parent = get_comment($comment->comment_parent);
            if ($parent && $parent->comment_author_email) {
                wp_mail(
                    $parent->comment_author_email,
                    __('New reply to your comment', 'wppack'),
                    sprintf(__('%s replied to your comment.', 'wppack'), $comment->comment_author)
                );
            }
        }
    }
}
```

#### #[WpInsertCommentAction]

**WordPress hook:** `wp_insert_comment`

An action that runs when `wp_insert_comment()` inserts a comment. It receives the comment object as an argument.

```php
use WPPack\Component\Hook\Attribute\Comment\Action\WpInsertCommentAction;

class CommentStatisticsUpdater
{
    #[WpInsertCommentAction]
    public function onInsertComment(int $commentId, \WP_Comment $comment): void
    {
        // Update the comment statistics
        $postId = $comment->comment_post_ID;
        $count = wp_count_comments($postId);
        update_post_meta($postId, '_approved_comment_count', $count->approved);

        // Record the date of the latest comment
        update_post_meta($postId, '_last_comment_date', $comment->comment_date);
    }
}
```

### Comment status hooks

#### #[TransitionCommentStatusAction]

**WordPress hook:** `transition_comment_status`

An action that runs when the status of a comment changes. Use it to track transitions such as approval, spam, and trash.

```php
use WPPack\Component\Hook\Attribute\Comment\Action\TransitionCommentStatusAction;

class CommentStatusHandler
{
    #[TransitionCommentStatusAction]
    public function onStatusChange(string $newStatus, string $oldStatus, \WP_Comment $comment): void
    {
        // Notify the comment author on approval
        if ($newStatus === 'approved' && $oldStatus !== 'approved') {
            wp_mail(
                $comment->comment_author_email,
                __('Your comment has been approved', 'wppack'),
                sprintf(
                    __('Your comment on "%s" has been approved and is now visible.', 'wppack'),
                    get_the_title($comment->comment_post_ID)
                )
            );
        }

        // Record the details when marked as spam
        if ($newStatus === 'spam') {
            update_comment_meta($comment->comment_ID, '_marked_spam_at', current_time('mysql'));
            update_comment_meta($comment->comment_ID, '_previous_status', $oldStatus);
        }

        // Update the comment count cache
        clean_post_cache($comment->comment_post_ID);
    }
}
```

### Comment edit hooks

#### #[EditCommentAction]

**WordPress hook:** `edit_comment`

An action that runs when a comment is updated. Use it to track the edit history, for example.

```php
use WPPack\Component\Hook\Attribute\Comment\Action\EditCommentAction;

class CommentEditTracker
{
    #[EditCommentAction]
    public function onEditComment(int|string $commentId, array $data): void
    {
        // Record the edit history
        $editHistory = get_comment_meta($commentId, '_edit_history', true) ?: [];
        $editHistory[] = [
            'edited_by' => get_current_user_id(),
            'edited_at' => current_time('mysql'),
        ];
        update_comment_meta($commentId, '_edit_history', $editHistory);

        // Update the edit count
        $editCount = count($editHistory);
        update_comment_meta($commentId, '_edit_count', $editCount);
    }
}
```

### Comment deletion hooks

#### #[DeleteCommentAction]

**WordPress hook:** `delete_comment`

An action that runs right before a comment is deleted from the database. The comment ID is passed as a string.

```php
use WPPack\Component\Hook\Attribute\Comment\Action\DeleteCommentAction;

class CommentDeletionHandler
{
    #[DeleteCommentAction]
    public function onDeleteComment(string $commentId, \WP_Comment $comment): void
    {
        // Record the deletion date on the post
        update_post_meta($comment->comment_post_ID, '_last_comment_deleted_at', current_time('mysql'));
    }
}
```

## Quick reference

| Attribute | WordPress hook | Kind | Description |
|---|---|---|---|
| `#[PreCommentApprovedFilter]` | `pre_comment_approved` | Filter | Decide the approval status of a comment |
| `#[CommentPostAction]` | `comment_post` | Action | Run after a comment is submitted |
| `#[WpInsertCommentAction]` | `wp_insert_comment` | Action | Run after a comment is inserted |
| `#[TransitionCommentStatusAction]` | `transition_comment_status` | Action | Run when the status of a comment changes |
| `#[EditCommentAction]` | `edit_comment` | Action | Run after a comment is edited |
| `#[DeleteCommentAction]` | `delete_comment` | Action | Run before a comment is deleted |

All attributes support the `priority` parameter (default: `10`). For hooks without a dedicated attribute, such as `comment_text` and `comment_form_default_fields`, use the generic `#[Filter]` / `#[Action]`.
