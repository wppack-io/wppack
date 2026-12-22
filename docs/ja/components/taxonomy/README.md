# Taxonomy コンポーネント

[English](../../../components/taxonomy/README.md) | 日本語

**パッケージ:** `wppack/taxonomy`
**名前空間:** `WPPack\Component\Taxonomy\`
**Category:** Content

WordPress のタームとそのメタデータ、オブジェクトとの関係を操作する Repository を提供するコンポーネントです。WordPress の関数が返す `WP_Error` は例外に変換されます。

> [!NOTE]
> タクソノミーを登録する機能はありません。登録には WordPress の `register_taxonomy()` を使ってください。

## インストール

```bash
composer require wppack/taxonomy
```

フックのアトリビュートを使う場合は、`wppack/hook` も必要です。

## 基本コンセプト

### Before（従来の WordPress）

```php
// Traditional WordPress - procedural taxonomy registration
add_action('init', function() {
    register_taxonomy('product_category', 'product', [
        'labels' => [
            'name' => 'Product Categories',
            'singular_name' => 'Product Category',
        ],
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
    ]);
});

add_action('create_product_category', function($term_id) {
    add_term_meta($term_id, 'brand_logo', '', true);
});

add_action('pre_get_terms', function($query) {
    if (in_array('product_category', (array) $query->query_vars['taxonomy'], true)) {
        $query->query_vars['orderby'] = 'name';
    }
});
```

### After（WPPack）

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\CreateTermAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\PreGetTermsAction;
use WPPack\Component\Taxonomy\TermRepositoryInterface;

#[AsHookSubscriber]
class ProductTaxonomy
{
    public function __construct(
        private readonly TermRepositoryInterface $terms,
    ) {}

    #[InitAction]
    public function register(): void
    {
        register_taxonomy('product_category', ['product'], [
            'labels' => [
                'name' => __('Product Categories', 'my-plugin'),
                'singular_name' => __('Product Category', 'my-plugin'),
            ],
            'hierarchical' => true,
            'public' => true,
            'show_in_rest' => true,
        ]);
    }

    #[CreateTermAction(taxonomy: 'product_category')]
    public function setupCategory(int $termId): void
    {
        $this->terms->addMeta($termId, 'brand_logo', '', unique: true);
    }

    #[PreGetTermsAction]
    public function orderCategories(\WP_Term_Query $query): void
    {
        if (in_array('product_category', (array) $query->query_vars['taxonomy'], true)) {
            $query->query_vars['orderby'] = 'name';
        }
    }
}
```

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — Taxonomy](../hook/taxonomy.md) を参照してください。

## Repository

`TermRepositoryInterface` / `TermRepository` は、WordPress タームの CRUD 操作、メタデータ操作、オブジェクト-ターム関係操作を提供します。

```php
use WPPack\Component\Taxonomy\TermRepository;
use WPPack\Component\Taxonomy\TermRepositoryInterface;

$repository = new TermRepository();

// タームの取得
$terms = $repository->findAll(['taxonomy' => 'category']);  // list<WP_Term>
$term = $repository->find($termId, 'category');   // WP_Term|null
$term = $repository->findBySlug('my-term', 'category');
$term = $repository->findByName('My Term', 'category');
$termId = $repository->exists('My Term', 'category');  // int|null

// タームの作成・更新・削除
$result = $repository->insert('New Category', 'category', ['slug' => 'new-cat']);  // ['term_id' => ..., 'term_taxonomy_id' => ...]
$repository->update($termId, 'category', ['name' => 'Updated Name']);
$repository->delete($termId, 'category');  // bool

// メタデータ操作
$repository->addMeta($termId, 'custom_key', 'value');
$value = $repository->getMeta($termId, 'custom_key', single: true);
$repository->updateMeta($termId, 'custom_key', 'new_value');
$repository->deleteMeta($termId, 'custom_key');

// オブジェクト-ターム関係操作
$repository->setObjectTerms($postId, [$termId1, $termId2], 'category');
$repository->addObjectTerms($postId, [$termId3], 'category');
$repository->removeObjectTerms($postId, [$termId1], 'category');
$terms = $repository->getObjectTerms($postId, 'category');  // list<WP_Term>
```

- `exists()` にはタクソノミー名を渡してください。省略すると、タームが存在しても `null` を返します。
- `findAll()` と `getObjectTerms()` は `WP_Term` だけを返します。`'fields' => 'ids'` などを指定すると空の配列になります。
- `setObjectTerms()` と `addObjectTerms()` は、term taxonomy ID のリストを返します。

### 例外

`findAll()`、`insert()`、`update()`、`addMeta()`、`updateMeta()` と、オブジェクト-ターム関係の操作は、WordPress が `WP_Error` を返すと `TermException` を投げます。`find()`、`findBySlug()`、`findByName()` は `null` を、`delete()` は `false` を返します。

`TermException` は `RuntimeException` を継承し、`WPPack\Component\Taxonomy\Exception\ExceptionInterface` を実装します。元の `WP_Error` のコードとメッセージは、`getWpErrorCodes()` と `getWpErrorMessages()` で取得できます。

## 依存関係

### 必須
- なし（WordPress のターム API のみで動作）

### 推奨
- **Hook コンポーネント** - Named Hook アトリビュート用
