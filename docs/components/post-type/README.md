# PostType

English | [日本語](../../ja/components/post-type/README.md)

Provides a repository for WordPress posts and their metadata. It converts the `WP_Error` that WordPress functions return to an exception, and `false` to `null`, so return types are clear.

> [!NOTE]
> The component cannot define post types or meta fields. Use `register_post_type()` of WordPress to register post types, and `register_post_meta()` to register meta fields.

## Where to start

| Goal | Page |
|---|---|
| Create a post | [Creating your first post](#creating-your-first-post) on this page |
| Get, update and delete posts and metadata | [Working with posts](#working-with-posts) and [Working with metadata](#working-with-metadata) on this page |
| Handle failures | [Handling exceptions](#handling-exceptions) on this page |
| Look up methods and return values | [Methods](#methods) on this page |
| Use the hooks for saving and deleting posts | [PostType named hook attributes](../hook/post-type.md) |
| Search posts with complex conditions | [Query](../query/README.md) |

## Installation

```bash
composer require wppack/post-type
```

## Creating your first post

This example creates a post and saves metadata. The constructor receives a `PostRepositoryInterface`.

```php
use WPPack\Component\PostType\Exception\PostException;
use WPPack\Component\PostType\PostRepository;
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

$importer = new ProductImporter(new PostRepository());
$postId = $importer->import('New Product', 29.99);
```

## Working with posts

```php
use WPPack\Component\PostType\PostRepository;

$repository = new PostRepository();

// Get
$post = $repository->find($postId);              // WP_Post|null
$posts = $repository->findAll(['post_status' => 'publish']);

// Create, update, delete
$newId = $repository->insert(['post_title' => 'New Post', 'post_status' => 'draft']);
$repository->update(['ID' => $newId, 'post_title' => 'Updated Title']);
$repository->delete($newId, force: true);

// Move to the trash and restore
$repository->trash($postId);
$repository->untrash($postId);
```

> [!NOTE]
> `findAll()` passes its argument to `get_posts()` as is. If no limit is given, it returns up to 5 posts. To get all posts, pass `'posts_per_page' => -1`. Results other than `WP_Post` are removed, so `'fields' => 'ids'` gives an empty array.

## Working with metadata

```php
$repository->addMeta($postId, 'custom_key', 'value');
$value = $repository->getMeta($postId, 'custom_key', single: true);
$repository->updateMeta($postId, 'custom_key', 'new_value');
$repository->deleteMeta($postId, 'custom_key');

// Get the ID of a post by a metadata value
$foundId = $repository->findOneByMeta('_wp_attached_file', '2024/01/photo.jpg', 'attachment');
```

## Handling exceptions

`insert()` and `update()` throw a `PostException` on failure. `PostException` extends `RuntimeException` and implements `WPPack\Component\PostType\Exception\ExceptionInterface`. `getWpErrorCodes()` and `getWpErrorMessages()` return the codes and messages of the original `WP_Error`.

## Methods

| Method | WordPress function | Returns |
|---|---|---|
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
