# Comment コンポーネント

[English](../../components/comment.md) | 日本語

**パッケージ:** `wppack/comment`
**名前空間:** `WPPack\Component\Comment\`
**Category:** Content

WordPress コメントのためのコンポーネントです。

> [!WARNING]
> このパッケージにはまだクラスがありません。コメント関連の WordPress フックは、Hook コンポーネント（`wppack/hook`）のアトリビュートで利用できます。

## インストール

コメントのフックをアトリビュートで利用するには、Hook コンポーネントをインストールします。

```bash
composer require wppack/hook
```

## 基本コンセプト

### Before（従来の WordPress）

```php
add_filter('comment_text', 'filter_comment_text', 10, 2);
function filter_comment_text(string $comment_text, ?WP_Comment $comment): string {
    return str_replace('WPPack', '<strong>WPPack</strong>', $comment_text);
}

add_filter('pre_comment_approved', 'moderate_comment', 10, 2);
function moderate_comment($approved, array $commentdata) {
    if (str_contains($commentdata['comment_content'], 'spam')) {
        return 'spam';
    }
    return $approved;
}

add_action('comment_post', 'after_comment_post', 10, 3);
function after_comment_post(int $comment_id, $approved, array $commentdata): void {
    // Send notification
}
```

### After（WPPack）

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Comment\Action\CommentPostAction;
use WPPack\Component\Hook\Attribute\Comment\Filter\PreCommentApprovedFilter;
use WPPack\Component\Hook\Attribute\Filter;

#[AsHookSubscriber]
class CommentHandler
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
        // Send notification
    }
}
```

## Hook アトリビュート

コメント関連のアトリビュートは `WPPack\Component\Hook\Attribute\Comment\` にあります。

| アトリビュート | WordPress フック |
|--------------|----------------|
| `Filter\PreCommentApprovedFilter` | `pre_comment_approved` |
| `Action\CommentPostAction` | `comment_post` |
| `Action\WpInsertCommentAction` | `wp_insert_comment` |
| `Action\EditCommentAction` | `edit_comment` |
| `Action\DeleteCommentAction` | `delete_comment` |
| `Action\TransitionCommentStatusAction` | `transition_comment_status` |

ほかのフックには、汎用の `#[Action]` / `#[Filter]` を使います。

→ 詳細は [Hook コンポーネント — Comment](./hook/comment.md) を参照してください。
