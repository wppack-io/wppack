# Comment Named Hook アトリビュート

[English](../../../components/hook/comment.md) | 日本語

コメントのフック（承認、投稿、編集、削除）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Comment\Action` と `WPPack\Component\Hook\Attribute\Comment\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[CommentPostAction]` | `comment_post` | コメントがデータベースに保存された直後に処理を実行する |
| `#[WpInsertCommentAction]` | `wp_insert_comment` | `wp_insert_comment()` でコメントが挿入された後に処理を実行する |
| `#[TransitionCommentStatusAction]` | `transition_comment_status` | コメントのステータス（承認、スパム、ゴミ箱など）の変更時に処理を実行する |
| `#[EditCommentAction]` | `edit_comment` | コメントの更新後に処理を実行する |
| `#[DeleteCommentAction]` | `delete_comment` | コメントがデータベースから削除される直前に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[PreCommentApprovedFilter]` | `pre_comment_approved` | コメントの承認状態を決定する |

## 使用上の補足

`delete_comment` は、コメント ID を文字列で渡します。

## 例

```php
use WPPack\Component\Hook\Attribute\Comment\Action\CommentPostAction;
use WPPack\Component\Hook\Attribute\Comment\Action\DeleteCommentAction;
use WPPack\Component\Hook\Attribute\Comment\Action\EditCommentAction;
use WPPack\Component\Hook\Attribute\Comment\Action\TransitionCommentStatusAction;
use WPPack\Component\Hook\Attribute\Comment\Action\WpInsertCommentAction;
use WPPack\Component\Hook\Attribute\Comment\Filter\PreCommentApprovedFilter;

final class CommentSubscriber
{
    // 承認済みのコメントが 3 件以上あるメールアドレスは自動的に承認する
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
