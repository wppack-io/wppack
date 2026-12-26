# Query リファレンス

[English](../../../components/query/reference.md) | 日本語

式の文法、変換結果、Enum、例外の一覧です。使い方は [Query](README.md) を参照してください。

## クラス

`QueryFactory` の各メソッドは、次のクラスを返します。

| メソッド | ビルダー | `get()` の戻り値 |
|---|---|---|
| `posts()` | `Builder\PostQueryBuilder` | `Result\PostQueryResult` |
| `users()` | `Builder\UserQueryBuilder` | `Result\UserQueryResult` |
| `terms()` | `Builder\TermQueryBuilder` | `Result\TermQueryResult` |

## 式の文法

```text
expression = or_expr
or_expr    = and_expr ( 'OR' and_expr )*
and_expr   = primary ( 'AND' primary )*
primary    = '(' expression ')' | condition
condition  = <prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

## WordPress の引数への変換

条件は、対象ごとに別々の引数に変換されます。`meta_query` と `tax_query` は、WordPress が AND で結合します。

```php
$query->posts('product')
    ->where('p.status = :status')
    ->andWhere('m.price:numeric <= :price')
    ->orWhere('m.featured = :featured')
    ->orWhere('m.on_sale = :on_sale')
    ->setParameters(['status' => 'publish', 'price' => 100, 'featured' => true, 'on_sale' => true])
    ->toArray();

// [
//     'post_type' => 'product',
//     'post_status' => 'publish',
//     'meta_query' => [
//         'relation' => 'AND',
//         ['key' => 'price', 'value' => 100, 'compare' => '<=', 'type' => 'NUMERIC'],
//         [
//             'relation' => 'OR',
//             ['key' => 'featured', 'value' => true, 'compare' => '='],
//             ['key' => 'on_sale', 'value' => true, 'compare' => '='],
//         ],
//     ],
// ]
```

## Enum

名前空間は `WPPack\Component\Query\Enum` です。`Order` は `orderBy()` と `addOrderBy()` に直接渡せます。ほかの Enum は、`->value` で文字列に変換して使用します。

| Enum | 値 |
|---|---|
| `Order` | `ASC`、`DESC` |
| `PostStatus` | `publish`、`draft`、`pending`、`private`、`trash`、`auto-draft`、`inherit`、`future`、`any` |
| `MetaCompare` | [メタデータの演算子](conditions.md#メタデータ) |
| `MetaType` | `NUMERIC`、`BINARY`、`CHAR`、`DATE`、`DATETIME`、`DECIMAL`、`SIGNED`、`TIME`、`UNSIGNED` |
| `TaxField` | `term_id`、`name`、`slug`、`term_taxonomy_id` |
| `TaxOperator` | `IN`、`NOT IN`、`AND`、`EXISTS`、`NOT EXISTS` |

```php
use WPPack\Component\Query\Enum\PostStatus;

$query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', PostStatus::Publish->value)
    ->get();
```

## 例外

| 例外 | 原因 | スローするメソッド |
|---|---|---|
| `\InvalidArgumentException` | 式の構文、プレフィックス、演算子の誤り。標準フィールドを OR で結合した場合 | `where()`、`andWhere()`、`orWhere()`、`orderBy()`、`addOrderBy()` |
| `\InvalidArgumentException` | プレースホルダの値が未指定。標準フィールドの名前または演算子が非対応 | クエリを実行するメソッド、`toArray()` |
| `\ValueError` | 並べ替えの方向が `ASC`、`DESC` ではない | `orderBy()`、`addOrderBy()` |
