# PostType Component

[English](../../../components/post-type/README.md) | 日本語

**Package:** `wppack/post-type`
**Namespace:** `WPPack\Component\PostType\`
**Category:** Content

PostType コンポーネントは、WordPress の投稿とそのメタデータを操作する Repository を提供します。WordPress の関数が返す `WP_Error` は例外に、`false` は `null` に変換されるため、戻り値の型が明確になります。

> [!NOTE]
> 投稿タイプやメタフィールドを定義する機能はありません。投稿タイプの登録には WordPress の `register_post_type()` を、メタフィールドの登録には `register_post_meta()` を使ってください。

## インストール

```bash
composer require wppack/post-type
```

## 基本コンセプト

### Before（従来の WordPress）

```php
$result = wp_insert_post(['post_title' => 'New Post', 'post_status' => 'draft'], true);
if (is_wp_error($result)) {
    error_log($result->get_error_message());

    return;
}

update_post_meta($result, 'price', 29.99);
```

### After（WPPack）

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

`PostRepositoryInterface` / `PostRepository` は、WordPress 投稿の CRUD 操作とメタデータ操作を提供します。

```php
use WPPack\Component\PostType\PostRepository;
use WPPack\Component\PostType\PostRepositoryInterface;

$repository = new PostRepository();

// 投稿の取得
$post = $repository->find($postId);              // WP_Post|null
$posts = $repository->findAll(['post_status' => 'publish']);

// 投稿の作成・更新・削除
$newId = $repository->insert(['post_title' => 'New Post', 'post_status' => 'draft']);
$repository->update(['ID' => $newId, 'post_title' => 'Updated Title']);
$repository->delete($newId, force: true);

// ゴミ箱操作
$repository->trash($postId);
$repository->untrash($postId);

// メタデータ操作
$repository->addMeta($postId, 'custom_key', 'value');
$value = $repository->getMeta($postId, 'custom_key', single: true);
$repository->updateMeta($postId, 'custom_key', 'new_value');
$repository->deleteMeta($postId, 'custom_key');

// メタキーによる投稿検索
$foundId = $repository->findOneByMeta('_wp_attached_file', '2024/01/photo.jpg', 'attachment');
```

### メソッド一覧

| メソッド | WordPress 関数 | 戻り値 |
|---------|---------------|--------|
| `find(int $postId)` | `get_post()` | `?\WP_Post` |
| `findAll(array $args = [])` | `get_posts()` | `list<\WP_Post>` |
| `insert(array $data)` | `wp_insert_post()` | `int`（失敗時は `PostException`） |
| `update(array $data)` | `wp_update_post()` | `int`（失敗時は `PostException`） |
| `delete(int $postId, bool $force = false)` | `wp_delete_post()` | `?\WP_Post` |
| `trash(int $postId)` | `wp_trash_post()` | `?\WP_Post` |
| `untrash(int $postId)` | `wp_untrash_post()` | `?\WP_Post` |
| `getMeta(int $postId, string $key = '', bool $single = false)` | `get_post_meta()` | `mixed` |
| `addMeta(int $postId, string $key, mixed $value, bool $unique = false)` | `add_post_meta()` | `?int`（メタ ID） |
| `updateMeta(int $postId, string $key, mixed $value, mixed $previousValue = '')` | `update_post_meta()` | `int\|bool` |
| `deleteMeta(int $postId, string $key, mixed $value = '')` | `delete_post_meta()` | `bool` |
| `findOneByMeta(string $metaKey, string $metaValue, string $postType = 'any', string $postStatus = 'any')` | `get_posts()` | `?int`（投稿 ID） |

> [!NOTE]
> `findAll()` は引数をそのまま `get_posts()` に渡します。取得件数の指定がなければ最大 5 件です。すべての投稿を取得するには `'posts_per_page' => -1` を指定してください。`WP_Post` 以外の結果は取り除かれるため、`'fields' => 'ids'` を指定すると空の配列になります。

### 例外

`PostException` は `RuntimeException` を継承し、`WPPack\Component\PostType\Exception\ExceptionInterface` を実装します。元の `WP_Error` のコードとメッセージは、`getWpErrorCodes()` と `getWpErrorMessages()` で取得できます。

## Hook アトリビュート

→ 投稿の保存や削除のフックには、[Hook コンポーネント — PostType](../hook/post-type.md) のアトリビュートを使えます。

## 依存関係

### 必須
- なし（WordPress の投稿 API のみで動作）

### 推奨
- **Hook Component** — Named Hook アトリビュート用
- **Query Component** — 複雑な条件での投稿の検索
