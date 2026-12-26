# クエリの作成と実行

[English](../../../components/query/queries.md) | 日本語

条件以外の指定、クエリの実行、結果の扱い方を説明します。例の `$query` は `QueryFactory` です。条件の書き方は[条件の指定](conditions.md)を参照してください。

## 件数と開始位置を指定する

```php
// 21 件目から 30 件目を取得する
$query->posts('product')
    ->setMaxResults(10)
    ->setFirstResult(20)
    ->get();
```

| メソッド | 説明 | 投稿の引数 | ユーザー、タームの引数 |
|---|---|---|---|
| `setMaxResults(int $limit)` | 取得する件数の上限 | `posts_per_page` | `number` |
| `setFirstResult(int $offset)` | 先頭から除外する件数 | `offset` | `offset` |

ページ番号で取得する場合は、`arg('paged', 2)` を使用します。

## 並べ替える

```php
use WPPack\Component\Query\Enum\Order;

$query->posts('product')
    ->orderBy('m.price:numeric', Order::Asc)
    ->addOrderBy('date', Order::Desc)
    ->get();
```

- `orderBy()` は並べ替えの条件を置き換え、`addOrderBy()` は追加します。
- メタデータの値で並べ替えるには、条件式と同じく `m.` とヒントを使用します。
- 方向は、`Order` または大文字の文字列（`'ASC'`、`'DESC'`）で指定します。ほかの文字列では `\ValueError` がスローされます。
- 方向を省略すると、投稿では降順、ユーザーとタームでは昇順になります。

投稿のクエリでは、`WP_Query` の `orderby` に指定する配列も渡せます。

```php
$query->posts('product')
    ->orderBy(['date' => 'DESC', 'title' => 'ASC'])
    ->get();
```

## クエリの種類ごとの指定

### 投稿

| メソッド | 説明 |
|---|---|
| `search('keyword')` | キーワードで検索する（`s`） |
| `after('2024-01-01')` | 指定した日付より後（`date_query`） |
| `before('2024-12-31')` | 指定した日付より前（`date_query`） |
| `date(['year' => 2024])` | `date_query` の条件を配列で追加する |
| `noMetaCache()` | メタデータを事前に読み込まない（`update_post_meta_cache`） |
| `noTermCache()` | タームを事前に読み込まない（`update_post_term_cache`） |
| `withoutCount()` | 全体の件数を数えない（`no_found_rows`）。結果の `total` と `totalPages` は `0` になる |

### ユーザー

| メソッド | 説明 |
|---|---|
| `search('tanaka')` | 部分一致で検索する（`search` に `*tanaka*` を指定） |
| `hasPublishedPosts()` | 公開中の投稿があるユーザーに限定する。`hasPublishedPosts('product')` のように、投稿タイプを指定できる |

### ターム

| メソッド | 説明 |
|---|---|
| `search('news')` | 名前などで検索する（`search`） |
| `hideEmpty()` | 投稿のないタームを除外する（`hide_empty`） |
| `childOf(10)` | 指定したタームの子孫に限定する（`child_of`） |

### その他の引数

対応するメソッドがない引数は、`arg()` で WordPress のクエリに直接渡します。

```php
$query->posts('product')
    ->arg('ignore_sticky_posts', true)
    ->get();
```

## クエリを実行する

| メソッド | 戻り値 |
|---|---|
| `get()` | [結果のオブジェクト](#結果を使用する) |
| `first()` | 最初の 1 件（`WP_Post`、`WP_User`、`WP_Term`）。ない場合は `null` |
| `getIds()` | ID のリスト |
| `count()` | 件数。投稿のオブジェクトは作成しない |
| `exists()` | 1 件以上あるかどうか |
| `toArray()` | WordPress のクエリに渡す引数の配列。クエリは実行しない（デバッグ用） |

> [!NOTE]
> クエリは、実行するたびに新しく作成してください。`first()`、`getIds()`、`count()`、`exists()` は、取得する件数などの引数を変更します。同じオブジェクトで続けて実行すると、たとえば `first()` の後の `getIds()` は 1 件しか返しません。

## 結果を使用する

`get()` が返すオブジェクトは、`foreach` で繰り返し処理できます。

```php
$result = $query->posts('product')->setMaxResults(10)->get();

foreach ($result as $post) {
    echo $post->post_title;
}

echo $result->total;
```

| メソッド、プロパティ | 説明 | 投稿、ユーザー | ターム |
|---|---|---|---|
| `all()` | 結果のリスト | ○ | ○ |
| `first()` | 最初の 1 件、または `null` | ○ | ○ |
| `ids()` | ID のリスト | ○ | ○ |
| `isEmpty()` | 結果が空かどうか | ○ | ○ |
| `count()` | 取得した件数 | ○ | ○ |
| `total` | 条件に一致した全体の件数 | ○ | ○ |
| `totalPages` | 全体のページ数 | ○ | — |
| `currentPage` | 現在のページ番号（`paged` 引数の値）。`setFirstResult()` では変わらない | ○ | — |
| `hasNextPage()` | 次のページがあるかどうか | ○ | — |

元の WordPress のクエリは、`wpQuery()`（投稿）、`wpUserQuery()`（ユーザー）、`wpTermQuery()`（ターム）で取得できます。
