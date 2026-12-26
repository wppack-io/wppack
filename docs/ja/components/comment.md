# Comment

[English](../../components/comment.md) | 日本語

WordPress のコメントのためのコンポーネントです。

> [!WARNING]
> このパッケージには、まだクラスがありません。コメントに関する WordPress のフックは、[Hook](hook/README.md) コンポーネント（`wppack/hook`）のアトリビュートで使用できます。

## インストール

```bash
composer require wppack/hook
```

## コメントのフックを使用する

コメントの本文の変更、承認状態の決定、投稿後の処理を行う例です。`comment_text` には専用のアトリビュートがないため、汎用の `#[Filter]` を使用します。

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
        // 通知を送信する
    }
}
```

登録方法は [Hook](hook/README.md#最初のフックを登録する) を、アトリビュートの一覧は [Comment Named Hook アトリビュート](hook/comment.md) を参照してください。
