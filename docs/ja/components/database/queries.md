# クエリの実行

[English](../../../components/database/queries.md) | 日本語

`DatabaseManager` による SQL の実行方法を説明します。

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();
```

## 行を取得する

| メソッド | 戻り値 | 行がない場合 |
|---|---|---|
| `fetchAllAssociative($sql, $params)` | すべての行（連想配列のリスト） | `[]` |
| `fetchAssociative($sql, $params)` | 最初の 1 行（連想配列） | `null` |
| `fetchOne($sql, $params)` | 1 つの値 | `null` |
| `fetchFirstColumn($sql, $params)` | 最初の列の値のリスト | `[]` |

```php
$row = $db->fetchAssociative(
    "SELECT * FROM {$db->prefix()}analytics WHERE id = %d",
    [$id],
);

$count = (int) $db->fetchOne(
    "SELECT COUNT(*) FROM {$db->prefix()}analytics WHERE status = %s",
    ['active'],
);
```

`executeQuery()` は `Result` オブジェクトを返します。結果は、上記と同名のメソッドで取り出します。

## 行を追加・更新・削除する

```php
$db->insert('analytics', ['url' => '/about', 'status' => 'active']);
$id = $db->lastInsertId();

$db->update('analytics', ['status' => 'archived'], ['id' => $id]);
$db->delete('analytics', ['id' => $id]);
```

- テーブル名には、プレフィックスを除いた名前を指定します。プレフィックスは自動的に付加されます。
- 戻り値は、影響を受けた行数です。

条件が複雑な場合は、`executeStatement()` で SQL を実行します。

```php
$affected = $db->executeStatement(
    "UPDATE {$db->prefix()}analytics SET view_count = view_count + 1 WHERE url = %s",
    ['/about'],
);
```

`executeStatement()` で追加した行の ID は、`$db->getConnection()->lastInsertId()` で取得します。`$db->lastInsertId()` は `insert()` にのみ対応しています。

## 値を渡す

値は SQL に連結せず、2 番目の引数で渡します。値は SQL とは別にデータベースへ送信されるため、SQL インジェクションを防止できます。

```php
// WordPress の形式
$db->fetchAllAssociative("SELECT * FROM {$db->posts} WHERE post_status = %s", ['publish']);

// ? の形式
$db->fetchAllAssociative("SELECT * FROM {$db->posts} WHERE post_status = ?", ['publish']);
```

- 1 つのクエリで `%s` などと `?` を併用すると、`InvalidArgumentException` がスローされます。
- 値は PHP の型のまま渡されます。`%d` に文字列を渡しても、整数には変換されません。
- テーブル名や列名は値として渡せません。`quoteIdentifier()` を使用してください。`%i` は `prepare()` でのみ使用できます。

```php
$column = $db->quoteIdentifier($columnName);
$db->fetchFirstColumn("SELECT {$column} FROM {$db->prefix()}analytics");
```

## テーブル名を取得する

| 対象 | 取得方法 | 例 |
|---|---|---|
| 独自のテーブル | `$db->prefix() . 'analytics'` | `wp_analytics` |
| ネットワーク共通の独自のテーブル | `$db->basePrefix() . 'analytics'` | `wp_analytics` |
| WordPress のテーブル | `$db->posts`、`$db->postmeta`、`$db->options` など | `wp_posts` |

WordPress のテーブル名は、`$wpdb` と同様のプロパティで取得できます。次の 2 つは名前が異なります。

| `$wpdb` | `DatabaseManager` |
|---|---|
| `$wpdb->term_taxonomy` | `$db->termTaxonomy` |
| `$wpdb->term_relationships` | `$db->termRelationships` |

マルチサイトでは、`switch_to_blog()` で切り替えたサイトのテーブル名が返されます。`$db->users` と `$db->usermeta` は、常にネットワーク共通のテーブル名を返します。

```php
switch_to_blog(2);
$db->posts; // wp_2_posts
restore_current_blog();
$db->posts; // wp_posts
```

## トランザクション

```php
$db->beginTransaction();

try {
    $db->insert('orders', ['product_id' => 1, 'quantity' => 3]);
    $db->executeStatement(
        "UPDATE {$db->prefix()}inventory SET stock = stock - %d WHERE product_id = %d",
        [3, 1],
    );
    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();
    throw $e;
}
```

`transactional()` を使用すると、確定と取り消しが自動的に行われます。

```php
use WPPack\Component\Database\Connection;

$db->getConnection()->transactional(function (Connection $connection) use ($db): void {
    $connection->executeStatement("INSERT INTO {$db->prefix()}orders (product_id) VALUES (?)", [1]);
});
```

> [!IMPORTANT]
> Aurora DSQL では、ほかのトランザクションと競合した場合に `transactional()` がコールバックを再実行します。メールの送信など、データベース以外の処理はコールバックの外で行ってください。

トランザクションの中で `transactional()` を呼び出すと、コールバックは外側のトランザクションの一部として実行されます。確定と取り消しは、外側の呼び出し元が行います。

## エラーを処理する

クエリに失敗すると、`QueryException` がスローされます。

```php
use WPPack\Component\Database\Exception\QueryException;

try {
    $db->fetchAllAssociative('SELECT * FROM no_such_table');
} catch (QueryException $e) {
    $e->query;   // 実行したクエリ
    $e->dbError; // データベースのエラーメッセージ
}
```

コンポーネントのすべての例外を処理する場合は、`ExceptionInterface` を捕捉します。例外クラスの名前空間は `WPPack\Component\Database\Exception\` です。

| 例外 | 原因 | 再試行 |
|---|---|---|
| `QueryException` | クエリの失敗 | 原因による |
| `TranslationException` | SQL を対象のエンジン向けに変換できない | 不可 |
| `ParserFailureException` | SQL を解析できない（`TranslationException` の一種） | 不可 |
| `UnsupportedFeatureException` | 対象のエンジンが対応していない機能（`TranslationException` の一種） | 不可 |
| `ConnectionException` | 接続の失敗、DSN の不備 | 通常は不可 |
| `UnsupportedSchemeException` | DSN のスキームに対応するパッケージまたは PHP 拡張がない | 不可 |

`QueryException` の元の例外は、`getPrevious()` で取得できます。Data API では、次の例外によって再試行の可否を判定できます。

| 元の例外 | 原因 | 対処 |
|---|---|---|
| `DriverThrottledException` | API の呼び出し回数の超過 | 待機してから再試行する |
| `DriverTimeoutException` | タイムアウト | 冪等なクエリであれば再試行する |
| `CredentialsExpiredException` | 認証情報の期限切れ | 認証情報を更新してから再試行する |
| `DriverException` | その他の失敗。`driverErrno` にエラー番号を保持する | 原因による |

`insert()`、`update()`、`delete()` は `$wpdb` を使用するため、元の例外は設定されません。

## `$wpdb` を使用する

| メソッド | 内容 |
|---|---|
| `$db->wpdb()` | `$wpdb` を返す |
| `$db->prepare($sql, ...$args)` | 値を埋め込んだ SQL を返す（`$wpdb->prepare()` と同じ） |
| `$db->charsetCollate()` | テーブルの作成に使用する文字セットと照合順序を返す |
| `$db->lastError()` | 最後のエラーメッセージを返す |

`executeQuery()`、`executeStatement()`、`fetch*()` では、WordPress の `query` フィルターは実行されません。`SAVEQUERIES` が有効な場合、クエリは `$wpdb->queries` に記録されます。

## エンジンを判定する

```php
if (in_array($db->engine, ['mysql', 'mariadb'], true)) {
    // MySQL / MariaDB のみの処理
}
```

値は `mysql`、`mariadb`、`sqlite`、`pgsql`、`dsql` のいずれかです。
