# Taxonomy

[English](../../../components/taxonomy/README.md) | 日本語

WordPress のタームとそのメタデータ、オブジェクト（投稿など）との関係を操作するリポジトリを提供するコンポーネントです。WordPress の関数が返す `WP_Error` は例外に変換されます。

> [!NOTE]
> タクソノミーを登録する機能はありません。登録には WordPress の `register_taxonomy()` を使用してください。

## 目的別の案内

| 目的 | ページ |
|---|---|
| タームを作成し、投稿に設定する | このページの[最初のタームを作成する](#最初のタームを作成する) |
| タームを検索、更新、削除する | このページの[タームを操作する](#タームを操作する) |
| タームのメタデータを操作する | このページの[メタデータを操作する](#メタデータを操作する) |
| 投稿のタームを追加、解除する | このページの[オブジェクトとの関係を操作する](#オブジェクトとの関係を操作する) |
| 失敗した場合の処理を実装する | このページの[例外を処理する](#例外を処理する) |
| タームの作成やクエリのフックを使用する | [Taxonomy Named Hook アトリビュート](../hook/taxonomy.md) |

## インストール

```bash
composer require wppack/taxonomy
```

## 最初のタームを作成する

カテゴリーを作成し、メタデータを保存して、投稿に設定する例です。

```php
use WPPack\Component\Taxonomy\TermRepository;

$repository = new TermRepository();

$result = $repository->insert('New Category', 'category', ['slug' => 'new-cat']);
$termId = $result['term_id'];

$repository->addMeta($termId, 'brand_logo', '', unique: true);
$repository->setObjectTerms($postId, [$termId], 'category');
```

DI コンテナを使用する場合は、`TermRepositoryInterface` を型宣言に使用します。

## タームを操作する

```php
// 取得
$terms = $repository->findAll(['taxonomy' => 'category']);  // list<WP_Term>
$term = $repository->find($termId, 'category');             // WP_Term|null
$term = $repository->findBySlug('my-term', 'category');
$term = $repository->findByName('My Term', 'category');
$termId = $repository->exists('My Term', 'category');       // int|null

// 作成、更新、削除
$result = $repository->insert('New Category', 'category');  // ['term_id' => ..., 'term_taxonomy_id' => ...]
$repository->update($termId, 'category', ['name' => 'Updated Name']);
$repository->delete($termId, 'category');                   // bool
```

- `exists()` のタクソノミー名を省略すると、すべてのタクソノミーからタームを検索します。
- `findAll()` は `WP_Term` だけを返します。`'fields' => 'ids'` などを指定すると空の配列になります。

## メタデータを操作する

```php
$repository->addMeta($termId, 'custom_key', 'value');
$value = $repository->getMeta($termId, 'custom_key', single: true);
$repository->updateMeta($termId, 'custom_key', 'new_value');
$repository->deleteMeta($termId, 'custom_key');
```

## オブジェクトとの関係を操作する

```php
$repository->setObjectTerms($postId, [$termId1, $termId2], 'category');
$repository->addObjectTerms($postId, [$termId3], 'category');
$repository->removeObjectTerms($postId, [$termId1], 'category');
$terms = $repository->getObjectTerms($postId, 'category');  // list<WP_Term>
```

- `setObjectTerms()` と `addObjectTerms()` は、term taxonomy ID のリストを返します。
- `getObjectTerms()` は `WP_Term` だけを返します。`'fields' => 'ids'` などを指定すると空の配列になります。

## 例外を処理する

WordPress が `WP_Error` を返した場合の動作は、メソッドによって異なります。

| メソッド | 動作 |
|---|---|
| `findAll()`、`insert()`、`update()`、`addMeta()`、`updateMeta()`、`setObjectTerms()`、`addObjectTerms()`、`removeObjectTerms()`、`getObjectTerms()` | `TermException` をスローする |
| `find()`、`findBySlug()`、`findByName()` | `null` を返す |
| `delete()` | `false` を返す |

`TermException` は `RuntimeException` を継承し、`WPPack\Component\Taxonomy\Exception\ExceptionInterface` を実装しています。元の `WP_Error` のコードとメッセージは、`getWpErrorCodes()` と `getWpErrorMessages()` で取得できます。
