# PostType Named Hook アトリビュート

[English](../../../components/hook/post-type.md) | 日本語

投稿のフック（保存、削除、ステータスの変更）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\PostType\Action` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SavePostAction(?string $postType = null)]` | `save_post`、`save_post_{postType}` | 投稿の保存後に処理を実行する |
| `#[DeletePostAction]` | `delete_post` | 投稿の削除時に処理を実行する |
| `#[TransitionPostStatusAction]` | `transition_post_status` | 投稿のステータスの変更時に処理を実行する |

## 使用上の補足

`postType` を指定すると、その投稿タイプに限定したフック `save_post_{postType}` に登録されます。

## 例

```php
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\TransitionPostStatusAction;

final class PostSubscriber
{
    // すべての投稿タイプ
    #[SavePostAction]
    public function saveCustomField(int $postId, \WP_Post $post, bool $update): void
    {
        if (wp_is_post_autosave($postId) || wp_is_post_revision($postId)) {
            return;
        }

        if (isset($_POST['custom_field'])) {
            update_post_meta($postId, 'custom_field', sanitize_text_field($_POST['custom_field']));
        }
    }

    // 投稿タイプ product のみ
    #[SavePostAction(postType: 'product')]
    public function savePrice(int $postId, \WP_Post $post, bool $update): void
    {
        if (isset($_POST['price'])) {
            update_post_meta($postId, 'price', (float) $_POST['price']);
        }
    }

    #[DeletePostAction]
    public function clearCache(int $postId, \WP_Post $post): void
    {
        delete_transient("post_data_{$postId}");
    }

    #[TransitionPostStatusAction]
    public function recordPublication(string $newStatus, string $oldStatus, \WP_Post $post): void
    {
        if ($newStatus === 'publish' && $oldStatus !== 'publish') {
            update_post_meta($post->ID, '_first_published_at', current_time('mysql'));
        }
    }
}
```
