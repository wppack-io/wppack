# プラグイン比較: SQLite Database Integration / PG4WP

[English](../../../components/database/plugin-comparison.md) | 日本語

WordPress を MySQL 以外のデータベースで実行する、次の 2 つのプラグインとの比較です。2026 年 12 月に同じ SQL とプラグインを実行し、その結果を比べました。

| | SQLite Database Integration | PG4WP | WPPack |
|---|---|---|---|
| 比較したバージョン | 3.2.1 | 2025 年 5 月 6 日のコミット（`ea843d1`） | `1.x` ブランチ |
| データベース | SQLite 3.37 以降 | PostgreSQL | SQLite、PostgreSQL、Aurora DSQL |
| 動作条件 | WordPress 6.4 以上、PHP 7.2 以上 | WordPress 6.5.3 まで | WordPress 7.2 以上、PHP 8.2 以上 |
| 変換の方法 | MySQL の文法を解析する独自のパーサー | 正規表現による置換 | [`phpmyadmin/sql-parser`](https://github.com/phpmyadmin/sql-parser) による解析 |
| 値の受け渡し | SQL に埋め込む | SQL に埋め込む | プリペアドステートメント |
| ライセンス | GPL-2.0 以降 | GPL-2.0 | MIT |

PG4WP は、WordPress 7.2 では接続に失敗します。以下の結果は、WordPress 6.5.3 で測定したものです。ほかは WordPress 7.2 で測定しました。

## SQL の互換性

MySQL 8.4 で同じ結果になるかを確認する SQL を実行し、一致した件数を数えました。

| | SQLite Database Integration | PG4WP | WPPack（SQLite） | WPPack（PostgreSQL） |
|---|---:|---:|---:|---:|
| プラグインが実行する SQL（200 件） | 147 | 11 | 200 | 200 |
| 型、比較、日付などの規則（41 件） | 24 | 1 | 41 | 41 |

- これらの SQL は WPPack のテストに含まれ、WPPack の開発に使用しています。そのため、WPPack に有利な結果になります。
- テスト用のテーブルを作成できない場合は、そのテーブルを使用する SQL も一致しないものとして数えています。PG4WP の件数が少ない主な理由です。

WPPack でのプラグインごとの動作は、[動作を確認したプラグイン](tested-plugins.md)を参照してください。

## 対応の一覧

- ✅: MySQL と同じ結果になる
- △: 一部の書き方だけが動作する、または結果が異なる
- —: 使用できない

### 関数

| MySQL の関数 | SQLite Database Integration | PG4WP | WPPack（SQLite） | WPPack（PostgreSQL） |
|---|:---:|:---:|:---:|:---:|
| `NOW()` | ✅ | ✅ | ✅ | ✅ |
| `CURDATE()` | ✅ | — | ✅ | ✅ |
| `CURTIME()` | — | — | ✅ | ✅ |
| `UNIX_TIMESTAMP()` | ✅ | △ カラムのみ | ✅ | ✅ |
| `FROM_UNIXTIME()`、`UTC_TIMESTAMP()` | ✅ | — | ✅ | ✅ |
| `DATE_ADD()`、`DATE_SUB()` | △ 月末 | △ カラムのみ | ✅ | ✅ |
| `DATE_FORMAT()` | △ `%s`、`%M` など | — | ✅ | △ `%V`、`%X` |
| `YEAR()`、`MONTH()`、`DAY()` | ✅ | ✅ | ✅ | ✅ |
| `HOUR()`、`MINUTE()`、`SECOND()` | ✅ | — | ✅ | ✅ |
| `DAYOFWEEK()`、`WEEKDAY()`、`DATEDIFF()` | ✅ | — | ✅ | ✅ |
| `WEEK()` | △ モード 0 | — | ✅ | ✅ |
| `TIMESTAMPDIFF()`、`CONVERT_TZ()`、`LAST_DAY()`、`SEC_TO_TIME()` | — | — | ✅ | ✅ |
| `STR_TO_DATE()` | — | — | ✅ | ✅ |
| `EXTRACT()`、`TO_DAYS()` | — | — | — | ✅ |
| `CONCAT()`、`CONCAT_WS()` | ✅ | △ `NULL` | ✅ | ✅ |
| `LEFT()` / `RIGHT()` | ✅ / — | ✅ | ✅ | ✅ |
| `SUBSTRING()`、`CHAR_LENGTH()` | ✅ | ✅ | ✅ | ✅ |
| `LENGTH()` | △ 文字数を返す | △ 文字数を返す | ✅ | ✅ |
| `LOWER()` の別名 `LCASE()`、`UPPER()` の別名 `UCASE()` | △ | — | ✅ | ✅ |
| `LOCATE()` | △ 大文字と小文字を区別 | — | ✅ | △ 大文字と小文字を区別 |
| `LPAD()`、`RPAD()` | — | ✅ | ✅ | ✅ |
| `REPEAT()`、`ASCII()` | — | ✅ | — | ✅ |
| `SUBSTRING_INDEX()`、`FIND_IN_SET()`、`ELT()` | — | — | ✅ | ✅ |
| `IF()`、`FIELD()` | ✅ | ✅ | ✅ | ✅ |
| `IFNULL()`、`ISNULL()` | ✅ | — | ✅ | ✅ |
| `GREATEST()`、`LEAST()` | △ `NULL` | △ `NULL` | ✅ | ✅ |
| `CAST()`、`CONVERT()` | ✅ | △ 数値でない文字列 | ✅ | ✅ |
| `GROUP_CONCAT()` | △ `DISTINCT` と `SEPARATOR` の併用 | △ `SEPARATOR` | ✅ | ✅ |
| `REGEXP` | ✅ | △ 大文字と小文字を区別 | ✅ | ✅ |
| `REGEXP_REPLACE()`、`REGEXP_SUBSTR()` | ✅ | — | ✅ | ✅ |
| `RAND()` | ✅ | ✅ | ✅ | ✅ |
| `LOG()` | △ 2 引数 | △ 1 引数 | ✅ | ✅ |
| `MD5()` | ✅ | ✅ | ✅ | ✅ |
| `SHA1()` | — | — | ✅ | — |
| `SHA2()` | — | — | ✅ | ✅ |
| `HEX()`、`UNHEX()`、`INET_ATON()` | ✅ | — | ✅ | ✅ |
| `JSON_EXTRACT()` | ✅ | — | ✅ | ✅ |
| `JSON_CONTAINS()` | — | — | ✅ | ✅ |
| `JSON_UNQUOTE()`、`UUID()` | — | — | — | ✅ |
| `CRC32()` | — | — | ✅ | △ MySQL と異なる値 |
| `FOUND_ROWS()` | ✅ | ✅ | ✅ | ✅ |
| `LAST_INSERT_ID()`、`CONNECTION_ID()` | — | — | ✅ | ✅ |
| `GET_LOCK()`、`RELEASE_LOCK()` | △ ロックしない | — | ✅ | ✅ |
| `IS_FREE_LOCK()` | — | — | ✅ | ✅ |

### データの取得と変更

| MySQL の構文 | SQLite Database Integration | PG4WP | WPPack（SQLite） | WPPack（PostgreSQL） |
|---|:---:|:---:|:---:|:---:|
| `INSERT IGNORE`、`REPLACE` | ✅ | △ 行は書き込まれるが、エラーになる | ✅ | ✅ |
| `INSERT ... SET` | ✅ | — | ✅ | ✅ |
| `ON DUPLICATE KEY UPDATE` | ✅ | △ カラムの値を使う式 | ✅ | ✅ |
| `LIMIT offset, count` | ✅ | △ | ✅ | ✅ |
| `UPDATE` / `DELETE` の `LIMIT` | ✅ | △ `ORDER BY` との併用 | ✅ | ✅ |
| `DELETE` / `UPDATE` の `JOIN` | ✅ | — | ✅ | ✅ |
| `SQL_CALC_FOUND_ROWS` | ✅ | ✅ | ✅ | ✅ |
| `FROM DUAL`、インデックスヒント | ✅ | — | ✅ | ✅ |
| 大文字と小文字を区別しない `LIKE` | ✅ | ✅ | ✅ | ✅ |
| `LIKE BINARY` | ✅ | — | ✅ | ✅ |
| `COLLATE` | — | — | ✅ | ✅ |
| `GROUP BY` のない `HAVING` | ✅ | — | ✅ | ✅ |
| 空の `IN ()` | — | ✅ | ✅ | ✅ |
| 文字列の列と数値の比較 | ✅ | — | ✅ | ✅ |
| ゼロ日付（`0000-00-00`） | ✅ | △ 検索できない | ✅ | ✅ |
| `<=>` | — | — | ✅ | ✅ |
| `LOW_PRIORITY` | — | — | ✅ | ✅ |
| `WITH`（CTE） | ✅ | — | ✅ | ✅ |
| ユーザー変数（`SET @x`、`SELECT @x`） | ✅ | — | ✅ | — |
| `START TRANSACTION`、`SAVEPOINT` | ✅ | — | ✅ | ✅ |
| 厳格な `sql_mode` | ✅ | — | — | — |
| 全文検索（`MATCH ... AGAINST`） | — | — | — | — |

### テーブルの作成と変更

| MySQL の構文 | SQLite Database Integration | PG4WP | WPPack（SQLite） | WPPack（PostgreSQL） |
|---|:---:|:---:|:---:|:---:|
| WordPress の `CREATE TABLE` | ✅ | ✅ | ✅ | ✅ |
| `ENGINE=...`、`DOUBLE`、`COMMENT` を含む `CREATE TABLE` | ✅ | — | ✅ | ✅ |
| `FOREIGN KEY`、`CHECK` | ✅ | ✅ | ✅ | ✅ |
| `ON UPDATE CURRENT_TIMESTAMP` | ✅ | — | ✅ | ✅ |
| 生成カラム | △ 値が `NULL` になる | — | △ 値が `NULL` になる | ✅ |
| `ALTER TABLE` の `ADD` / `CHANGE` / `MODIFY` / `DROP COLUMN` | ✅ | △ | ✅ | ✅ |
| `ALTER TABLE ... SET DEFAULT`、`RENAME COLUMN` | — | ✅ | ✅ | ✅ |
| `RENAME TABLE` | — | — | ✅ | ✅ |
| `CREATE TABLE ... LIKE` | — | — | ✅ | ✅ |
| `CREATE TABLE ... AS SELECT` | — | ✅ | ✅ | ✅ |
| `CREATE VIEW` | — | — | ✅ | ✅ |
| `TRUNCATE TABLE` | ✅ | — | ✅ | ✅ |

### `SHOW` と `information_schema`

| MySQL の構文 | SQLite Database Integration | PG4WP | WPPack（SQLite） | WPPack（PostgreSQL） |
|---|:---:|:---:|:---:|:---:|
| `SHOW TABLES` | ✅ | △ | ✅ | ✅ |
| `SHOW COLUMNS`、`DESCRIBE` | ✅ | △ PostgreSQL の型名を返す | ✅ | ✅ |
| `SHOW CREATE TABLE`、`SHOW INDEX` | ✅ | — | ✅ | ✅ |
| `SHOW TABLE STATUS` | ✅ | △ 値が不足する | ✅ | ✅ |
| `SHOW VARIABLES` | △ 空の結果 | ✅ | ✅ | ✅ |
| `SHOW DATABASES`、`SHOW GRANTS` | ✅ | — | ✅ | ✅ |
| `SHOW PROCESSLIST`、`SHOW ENGINES` | — | — | ✅ | ✅ |
| `CHECK` / `ANALYZE` / `REPAIR TABLE` | ✅ | — | ✅ | ✅ |
| `information_schema` の `TABLES`、`COLUMNS`、`STATISTICS` | ✅ | — | ✅ | ✅ |

## 機能の違い

| | SQLite Database Integration | PG4WP | WPPack |
|---|---|---|---|
| 導入 | WordPress の管理画面 | ファイルの配置 | Composer と `db.php` の配置 |
| 接続先の設定 | 定数 | 定数 | DSN（環境変数または定数） |
| 読み書き分離 | — | — | [対応](operations.md) |
| WordPress と関係なく使用できる API | — | — | [`Connection` と `Driver`](reference.md) |
