# PostType

[English](../../../components/post-type/README.md) | 日本語

WordPress の投稿とそのメタデータを操作するリポジトリを提供するコンポーネントです。WordPress の関数が返す `WP_Error` は例外に、`false` は `null` に変換されるため、戻り値の型が明確になります。

> [!NOTE]
> 投稿タイプやメタフィールドを定義する機能はありません。投稿タイプの登録には WordPress の `register_post_type()` を、メタフィールドの登録には `register_post_meta()` を使用してください。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 投稿を作成する | このページの[最初の投稿を作成する](#最初の投稿を作成する) |
| 投稿とメタデータを取得、更新、削除する | このページの[投稿を操作する](#投稿を操作する)、[メタデータを操作する](#メタデータを操作する) |
| 失敗した場合の処理を実装する | このページの[例外を処理する](#例外を処理する) |
| メソッドと戻り値を調べる | このページの[メソッド](#メソッド) |
| 投稿の保存や削除のフックを使用する | [PostType Named Hook アトリビュート](../hook/post-type.md) |
| 複雑な条件で投稿を検索する | [Query](../query/README.md) |

## インストール

```bash
composer require wppack/post-type
```

## 最初の投稿を作成する

投稿を作成し、メタデータを保存する例です。コンストラクタでは `PostRepositoryInterface` を受け取ります。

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

## 投稿を操作する

```php
use WPPack\Component\PostType\PostRepository;

$repository = new PostRepository();

// 取得
$post = $repository->find($postId);              // WP_Post|null
$posts = $repository->findAll(['post_status' => 'publish']);

// 作成、更新、削除
$newId = $repository->insert(['post_title' => 'New Post', 'post_status' => 'draft']);
$repository->update(['ID' => $newId, 'post_title' => 'Updated Title']);
$repository->delete($newId, force: true);

// ゴミ箱への移動と復元
$repository->trash($postId);
$repository->untrash($postId);
```

> [!NOTE]
> `findAll()` は引数をそのまま `get_posts()` に渡します。取得件数を指定しない場合は、最大 5 件です。すべての投稿を取得するには `'posts_per_page' => -1` を指定してください。`WP_Post` 以外の結果は取り除かれるため、`'fields' => 'ids'` を指定すると空の配列になります。

## メタデータを操作する

```php
$repository->addMeta($postId, 'custom_key', 'value');
$value = $repository->getMeta($postId, 'custom_key', single: true);
$repository->updateMeta($postId, 'custom_key', 'new_value');
$repository->deleteMeta($postId, 'custom_key');

// メタデータの値が一致する投稿の ID を取得する
$foundId = $repository->findOneByMeta('_wp_attached_file', '2024/01/photo.jpg', 'attachment');
```

## 例外を処理する

`insert()` と `update()` は、失敗すると `PostException` をスローします。`PostException` は `RuntimeException` を継承し、`WPPack\Component\PostType\Exception\ExceptionInterface` を実装しています。元の `WP_Error` のコードとメッセージは、`getWpErrorCodes()` と `getWpErrorMessages()` で取得できます。

## メソッド

| メソッド | WordPress 関数 | 戻り値 |
|---|---|---|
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
