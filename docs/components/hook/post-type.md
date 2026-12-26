# PostType named hook attributes

English | [日本語](../../ja/components/hook/post-type.md)

Attributes for the hooks of posts (saving, deletion and status changes). The namespace is `WPPack\Component\Hook\Attribute\PostType\Action`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SavePostAction(?string $postType = null)]` | `save_post`, `save_post_{postType}` | Run after a post is saved |
| `#[DeletePostAction]` | `delete_post` | Run when a post is deleted |
| `#[TransitionPostStatusAction]` | `transition_post_status` | Run when the post status changes |

## Notes

If you specify `postType`, the method is registered with `save_post_{postType}`, the hook limited to that post type.

## Example

```php
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;
use WPPack\Component\Hook\Attribute\PostType\Action\TransitionPostStatusAction;

final class PostSubscriber
{
    // All post types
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

    // Only the post type product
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
