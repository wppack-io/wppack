# 条件の指定

[English](../../../components/query/conditions.md) | 日本語

`where()`、`andWhere()`、`orWhere()` に渡す条件式の書き方を説明します。例の `$query` は `QueryFactory` です。

## 条件式

```text
<prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

| 要素 | 説明 | 例 |
|---|---|---|
| `prefix` | 条件の対象 | `p`、`m`、`t` |
| `key` | フィールド名、メタキー、またはタクソノミー名 | `status`、`price`、`category` |
| `hint` | メタデータでは値の型、タクソノミーではタームの指定方法 | `m.price:numeric`、`t.category:slug` |
| `operator` | 演算子 | `=`、`<=`、`IN` |
| `placeholder` | `setParameter()` で指定する値の名前 | `:price` |

### プレフィックス

使用できるプレフィックスは、クエリの種類によって異なります。

| 対象 | 投稿 | ユーザー | ターム |
|---|---|---|---|
| 標準フィールド | `p`、`post` | `u`、`user` | `t`、`term` |
| メタデータ | `m`、`meta` | `m`、`meta` | `m`、`meta` |
| タクソノミー | `t`、`tax`、`taxonomy` | — | — |

`t` は、投稿のクエリではタクソノミー、タームのクエリでは標準フィールドを表します。

## 値を指定する

プレースホルダの値は、`setParameter()` で 1 つずつ、または `setParameters()` でまとめて指定します。

```php
$query->posts('product')
    ->where('m.price:numeric BETWEEN :range')
    ->andWhere('p.status = :status')
    ->setParameters([
        'range' => [100, 500],
        'status' => 'publish',
    ])
    ->get();
```

`EXISTS` と `NOT EXISTS` には、プレースホルダを付けません。

```php
$query->posts('product')
    ->where('m.thumbnail EXISTS')
    ->andWhere('m.deleted_at NOT EXISTS')
    ->get();
```

## 標準フィールド

標準フィールドの条件は、WordPress のクエリの引数に変換されます。表にないフィールドや演算子を使用すると、クエリの実行時に `\InvalidArgumentException` がスローされます。

### 投稿

| フィールド | 演算子 | WordPress の引数 |
|---|---|---|
| `p.type` | `=`、`IN` | `post_type` |
| `p.status` | `=`、`IN` | `post_status` |
| `p.author` | `=`、`IN`、`NOT IN` | `author`、`author__in`、`author__not_in` |
| `p.id` | `=`、`IN`、`NOT IN` | `p`、`post__in`、`post__not_in` |
| `p.parent` | `=`、`IN` | `post_parent`、`post_parent__in` |

```php
$query->posts('product')
    ->where('p.status IN :statuses')
    ->andWhere('p.author IN :authors')
    ->andWhere('p.id NOT IN :excluded')
    ->setParameter('statuses', ['publish', 'draft'])
    ->setParameter('authors', [5, 10])
    ->setParameter('excluded', [99])
    ->get();
```

### ユーザー

| フィールド | 演算子 | WordPress の引数 |
|---|---|---|
| `u.role` | `=`、`IN`、`NOT IN` | `role`、`role__in`、`role__not_in` |
| `u.id` | `=`、`IN`、`NOT IN` | `include`（`=`、`IN`）、`exclude` |

### ターム

| フィールド | 演算子 | WordPress の引数 |
|---|---|---|
| `t.taxonomy` | `=`、`IN` | `taxonomy` |
| `t.id` | `=`、`IN`、`NOT IN` | `include`（`=`、`IN`）、`exclude` |
| `t.slug` | `=`、`IN` | `slug` |
| `t.parent` | `=` | `parent` |

## メタデータ

`m.` に続けてメタキーを指定します。ヒントは、`numeric`、`date` など、値を比較するときの型です。省略すると、WordPress のデフォルト（`CHAR`）で比較します。

```php
$query->posts('product')
    ->where('m.featured = :featured')
    ->andWhere('m.price:numeric <= :price')
    ->setParameter('featured', true)
    ->setParameter('price', 100)
    ->get();
```

演算子は、`=`、`!=`、`>`、`>=`、`<`、`<=`、`LIKE`、`NOT LIKE`、`IN`、`NOT IN`、`BETWEEN`、`NOT BETWEEN`、`EXISTS`、`NOT EXISTS`、`REGEXP`、`NOT REGEXP` を使用できます。

## タクソノミー

投稿のクエリでは、`t.` に続けてタクソノミー名を指定します。ヒントは、タームの指定方法（`term_id`、`slug`、`name`、`term_taxonomy_id`）です。省略すると `term_id` になります。

```php
$query->posts('product')
    ->where('t.category IN :categories')
    ->andWhere('t.post_tag:slug IN :tags')
    ->setParameter('categories', [1, 2])
    ->setParameter('tags', ['sale'])
    ->get();
```

演算子は、`IN`、`NOT IN`、`AND`、`EXISTS`、`NOT EXISTS` を使用できます。ターム 1 つを指定する場合も、`=` ではなく `IN` を使用してください。ほかの演算子は、エラーにならずに WordPress へそのまま渡されますが、WordPress は解釈しません。

## 条件を組み合わせる

### AND

`where()` と `andWhere()` で追加した条件は、すべて AND で結合されます。`where()` を再度呼び出しても、前の条件は置き換えられません。

### OR

`orWhere()` で追加した条件どうしが、OR で結合されます。`where()` と `andWhere()` で追加した条件とは、AND で結合されます。

```php
// status = 'active' AND (featured = 1 OR on_sale = 1)
$query->posts('product')
    ->where('m.status = :status')
    ->orWhere('m.featured = :featured')
    ->orWhere('m.on_sale = :on_sale')
    ->setParameters(['status' => 'active', 'featured' => true, 'on_sale' => true])
    ->get();
```

### 1 つの式に複数の条件を記述する

1 つの式の中で、`AND`、`OR`、括弧を使用できます。`AND` は `OR` より優先されます。

```php
$query->posts('product')
    ->where('m.status = :status AND (m.featured = :featured OR m.on_sale = :on_sale)')
    ->setParameters(['status' => 'active', 'featured' => true, 'on_sale' => true])
    ->get();
```

### Closure でグループを作成する

`andWhere()` と `orWhere()` には、Closure も渡せます。OR のグループを作成するには、Closure の中のすべての条件を `orWhere()` で追加します。

```php
use WPPack\Component\Query\Condition\ConditionGroup;

// category = 1 AND (post_tag = 'sale' OR post_tag = 'clearance')
$query->posts('product')
    ->where('t.category IN :categories')
    ->andWhere(function (ConditionGroup $group): void {
        $group->orWhere('t.post_tag:slug IN :sale')
              ->orWhere('t.post_tag:slug IN :clearance');
    })
    ->setParameter('categories', [1])
    ->setParameter('sale', ['sale'])
    ->setParameter('clearance', ['clearance'])
    ->get();
```

### OR で結合できない条件

WordPress のクエリの引数では表現できないため、次の条件は OR で結合できません。

| 条件 | 結果 |
|---|---|
| 標準フィールド（`p.`、`u.`、タームのクエリの `t.`） | `\InvalidArgumentException` がスローされる |
| 1 つの式の中の、メタデータとタクソノミー（`m.a = :a OR t.b IN :b`） | `\InvalidArgumentException` がスローされる |
| 別々の `orWhere()` で追加した、メタデータとタクソノミー | メタデータの条件とタクソノミーの条件が AND で結合される |
