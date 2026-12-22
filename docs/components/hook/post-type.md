# PostType named hook attributes

English | [日本語](../../ja/components/hook/post-type.md)

> Recommended location for subscribers that use named hooks: `src/PostType/Subscriber/`

## Post save hooks

### #[SavePostAction]

**WordPress hook:** `save_post` / `save_post_{post_type}`

If you specify the `postType` parameter, the hook `save_post_{post_type}`, which is limited to that post type, is used.

```php
use WPPack\Component\Hook\Attribute\PostType\Action\SavePostAction;

class PostSaveHandler
{
    // All post types
    #[SavePostAction]
    public function onSavePost(int $postId, \WP_Post $post, bool $update): void
    {
        if (wp_is_post_autosave($postId) || wp_is_post_revision($postId)) {
            return;
        }

        // Save custom metadata
        if (isset($_POST['custom_field'])) {
            update_post_meta($postId, 'custom_field', sanitize_text_field($_POST['custom_field']));
        }
    }

    // Limited to a specific post type
    #[SavePostAction(postType: 'product')]
    public function onSaveProduct(int $postId, \WP_Post $post, bool $update): void
    {
        // Save the product information
        if (isset($_POST['price'])) {
            update_post_meta($postId, 'price', floatval($_POST['price']));
        }
    }
}
```

## Post deletion hooks

### #[DeletePostAction]

**WordPress hook:** `delete_post`

```php
use WPPack\Component\Hook\Attribute\PostType\Action\DeletePostAction;

class PostDeleteHandler
{
    #[DeletePostAction]
    public function onDeletePost(int $postId, \WP_Post $post): void
    {
        // Clean up related data
        delete_post_meta($postId, 'custom_field');
    }
}
```

## Post status change hooks

### #[TransitionPostStatusAction]

**WordPress hook:** `transition_post_status`

```php
use WPPack\Component\Hook\Attribute\PostType\Action\TransitionPostStatusAction;

class PostStatusHandler
{
    #[TransitionPostStatusAction]
    public function onStatusChange(string $newStatus, string $oldStatus, \WP_Post $post): void
    {
        // Send a notification on publish
        if ($newStatus === 'publish' && $oldStatus !== 'publish') {
            $this->notifySubscribers($post);
        }

        // Clear the cache on unpublish
        if ($oldStatus === 'publish' && $newStatus !== 'publish') {
            $this->clearCache($post);
        }
    }
}
```

## Quick reference

```php
// Post save
#[SavePostAction(postType?: string = null, priority?: int = 10)]  // When a post is saved (postType limits it to a post type)

// Post deletion
#[DeletePostAction(priority?: int = 10)]                          // When a post is deleted

// Status change
#[TransitionPostStatusAction(priority?: int = 10)]                // When the post status changes
```
