# PostType component

English | [日本語](../../ja/components/post-type/README.md)

**Package:** `wppack/post-type`
**Namespace:** `WPPack\Component\PostType\`
**Category:** Content

The PostType component provides a repository for WordPress posts and their metadata. It converts the `WP_Error` that WordPress functions return to an exception, and `false` to `null`, so return types are clear.

> [!NOTE]
> The component has no feature to define post types or meta fields. Use `register_post_type()` of WordPress to register post types, and `register_post_meta()` to register meta fields.

## Installation

```bash
composer require wppack/post-type
```

## Basic concepts

### Before (traditional WordPress)

```php
$result = wp_insert_post(['post_title' => 'New Post', 'post_status' => 'draft'], true);
if (is_wp_error($result)) {
    error_log($result->get_error_message());

    return;
}

update_post_meta($result, 'price', 29.99);
```

### After (WPPack)

```php
use WPPack\Component\PostType\Exception\PostException;
use WPPack\Component\PostType\PostRepositoryInterface;

final class ProductImporter
{
    public function __construct(
        private readonly PostRepositoryInterface $posts,
    ) {}

    /** @throws PostException */
    public function import(string $title, float $price): int
    {
        $id = $this->posts->insert([
            'post_type' => 'product',
            'post_title' => $title,
            'post_status' => 'draft',
        ]);
        $this->posts->updateMeta($id, 'price', $price);

        return $id;
    }
}
```

## Repository

`PostRepositoryInterface` / `PostRepository` provide CRUD and metadata operations for WordPress posts.

```php
use WPPack\Component\PostType\PostRepository;
use WPPack\Component\PostType\PostRepositoryInterface;

$repository = new PostRepository();

// Get posts
$post = $repository->find($postId);              // WP_Post|null
$posts = $repository->findAll(['post_status' => 'publish']);

// Create, update, and delete posts
$newId = $repository->insert(['post_title' => 'New Post', 'post_status' => 'draft']);
$repository->update(['ID' => $newId, 'post_title' => 'Updated Title']);
$repository->delete($newId, force: true);

// Trash
$repository->trash($postId);
$repository->untrash($postId);

// Metadata
$repository->addMeta($postId, 'custom_key', 'value');
$value = $repository->getMeta($postId, 'custom_key', single: true);
$repository->updateMeta($postId, 'custom_key', 'new_value');
$repository->deleteMeta($postId, 'custom_key');

// Find a post by meta key
$foundId = $repository->findOneByMeta('_wp_attached_file', '2024/01/photo.jpg', 'attachment');
```

### Methods

| Method | WordPress function | Return value |
|---------|---------------|--------|
| `find(int $postId)` | `get_post()` | `?\WP_Post` |
| `findAll(array $args = [])` | `get_posts()` | `list<\WP_Post>` |
| `insert(array $data)` | `wp_insert_post()` | `int` (`PostException` on failure) |
| `update(array $data)` | `wp_update_post()` | `int` (`PostException` on failure) |
| `delete(int $postId, bool $force = false)` | `wp_delete_post()` | `?\WP_Post` |
| `trash(int $postId)` | `wp_trash_post()` | `?\WP_Post` |
| `untrash(int $postId)` | `wp_untrash_post()` | `?\WP_Post` |
| `getMeta(int $postId, string $key = '', bool $single = false)` | `get_post_meta()` | `mixed` |
| `addMeta(int $postId, string $key, mixed $value, bool $unique = false)` | `add_post_meta()` | `?int` (meta ID) |
| `updateMeta(int $postId, string $key, mixed $value, mixed $previousValue = '')` | `update_post_meta()` | `int\|bool` |
| `deleteMeta(int $postId, string $key, mixed $value = '')` | `delete_post_meta()` | `bool` |
| `findOneByMeta(string $metaKey, string $metaValue, string $postType = 'any', string $postStatus = 'any')` | `get_posts()` | `?int` (post ID) |

> [!NOTE]
> `findAll()` passes its arguments to `get_posts()` as they are. Unless you specify a number, it returns at most 5 posts. To get all posts, specify `'posts_per_page' => -1`. Results other than `WP_Post` are removed, so `'fields' => 'ids'` gives an empty array.

### Exceptions

`PostException` extends `RuntimeException` and implements `WPPack\Component\PostType\Exception\ExceptionInterface`. `getWpErrorCodes()` and `getWpErrorMessages()` return the codes and messages of the original `WP_Error`.

## Hook attributes

→ For hooks such as saving and deleting posts, use the attributes in [Hook component — PostType](../hook/post-type.md).

## Dependencies

### Required
- None (works with the WordPress post API only)

### Recommended
- **Hook component** — for the Named Hook attributes
- **Query component** — to find posts by complex conditions
