# `$wpdb` の置き換え

[English](../../../components/database/wpdb.md) | 日本語

[`db.php` ドロップイン](engines/README.md#導入)を導入すると、`$wpdb` は `WPPackWpdb` に置き換わります。既存のプラグインのコードを変更する必要はありません。このページでは、標準の `wpdb` と同じ動作、異なる動作を説明します。

## 標準と同じ動作

- `prepare()` は標準の実装を使用し、同じ文字列を返します。結果をほかの SQL に連結する、キャッシュのキーに使用するといったコードも、そのまま動作します。
- 結果の値は、文字列または `NULL` です。
- 失敗すると `false` を返し、`$wpdb->last_error` にメッセージを設定します。
- `insert()`、`update()`、`delete()`、`replace()` には、プレフィックスを含むテーブル名を指定します。

```php
$wpdb->insert($wpdb->posts, ['post_title' => 'Hello']);
$wpdb->insert($wpdb->prefix . 'analytics', ['url' => '/about']);
```

## 標準と異なる動作

| 項目 | 動作 |
|---|---|
| 値の送信 | SQL に含まれる文字列の値を取り出し、プリペアドステートメントで送信する |
| `insert()` などの `query` フィルター | 実行されない |
| `insert()` などの後の `$wpdb->last_query` | 値の代わりに `?` を含む SQL になる |
| `$wpdb->last_params` | 送信した値を保持する（標準の `wpdb` にはない） |
| `$wpdb->set_charset()` | 何も行わない。文字コードは接続時に設定される |
| SQL を変換できない場合の `last_error` | `[Translation]` で始まるメッセージになる |
| `SELECT FOUND_ROWS()` | MySQL 以外では、末尾の `LIMIT` を除いたクエリの行数を数える |

## 値の取り出し

`query()` は、`SELECT`、`INSERT`、`REPLACE`、`UPDATE`、`DELETE` の文字列の値を SQL から取り出します。

```
prepare() の結果  UPDATE t SET name = 'O\'Brien' WHERE id = 1
送信される SQL    UPDATE t SET name = ? WHERE id = 1   値: ["O'Brien"]
```

| 値の位置 | 送信方法 |
|---|---|
| 比較（`=`、`LIKE` など）の右辺、`IN (...)`、`VALUES (...)`、`SET` の文字列 | SQL とは別に送信する |
| 数値、空文字列、関数の引数、`BETWEEN` の範囲、`SELECT` の列、`GROUP BY` 以降、式の一部 | SQL に残す |

次の場合は、すべての値を SQL に残します。SQL に残した値は `prepare()` によってエスケープされています。

- SQL に `?` が直接含まれている
- ユーザー変数（`@n`）を使用している
- 取り出す値が 30,000 個を超える

## クエリの記録

`SAVEQUERIES` の記録、ロガー、イベントには、`?` を含む SQL が渡されます。`SAVEQUERIES` では、`$wpdb->queries[n][4]` の `params` と `interpolated_sql` に、値と、値を埋め込んだ SQL も記録されます。

`$wpdb->last_query` には、標準と同じく値を含む SQL が設定されます（`insert()` などを除く）。
