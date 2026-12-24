# PostgreSQL での変換

[English](../../../../components/database/translation/postgresql.md) | 日本語

PostgreSQL に固有の変換と制限を説明します。Aurora PostgreSQL（Data API）と Aurora DSQL にも適用されます。関数と文の一覧は、[関数の変換](functions.md)と[文の変換](statements.md)を参照してください。

## 制限事項

### 例外がスローされるもの

`UnsupportedFeatureException` がスローされます。

- 全文検索（`MATCH ... AGAINST`）
- 複数のテーブルを同時に更新する `UPDATE`
- `ON` と `SET` の両方にプレースホルダがあり、順序を維持できない `UPDATE`
- `WEEK()` のモード 2・6・7、`YEARWEEK()` のモード 4〜7、`DATE_FORMAT()` の `%V` と `%X`

### SQL エラーになるもの

変換されずに実行され、エラーになります。

- 日付・日時の列と数値の比較（`post_date > 20231231`）
- `LOCK IN SHARE MODE`
- `TIMEDIFF()`、`SHA1()`（`GET_LOCK()` などのロック名に使用する `SHA1()` を除く）
- 行番号の採番と階層の探索以外の目的で使用するユーザー変数（`@a := 1`）
- 列の型に合わない値の保存。MySQL は値を変換して保存します。
- JSON ではない値に対する `JSON_SET()`。MySQL は値を変更しません。

### 結果が MySQL と異なるもの

| 対象 | PostgreSQL での結果 |
|---|---|
| `=`、`IN`、`ORDER BY`、`GROUP BY`、ユニークキー | 大文字と小文字を区別する。`LIKE` と `REGEXP` は区別しない |
| `NULL` の並び順 | 昇順では最後になる（MySQL では最初） |
| `UPDATE t SET a = a + 1, b = a` の `b` | 更新前の `a` になる（MySQL では更新後） |
| `UPDATE` の件数 | 値が変わらなかった行も含む |
| `REPLACE` と `ON DUPLICATE KEY UPDATE` で更新した行の件数 | 1 と数える（MySQL では 2） |
| 複数のテーブルから削除する `DELETE` の件数 | 最後のテーブルの件数のみ |
| `FOR UPDATE` と `LEFT JOIN` の併用 | 最初のテーブルの行のみをロックする |
| `CRC32()` | MySQL と異なる値になる。同じ文字列には同じ値を返す |
| `LAST_INSERT_ID(expr)` | トランザクションを取り消すと、値も失われる |
| ユーザー変数による行番号 | `ORDER BY` の順に採番する。MySQL では、読み取った順になる場合がある |
| ユーザー変数による階層の探索 | すべての子孫を返す。MySQL では、親より先に読み取った子孫が含まれない |
| `"publish"` のような二重引用符の文字列 | `$wpdb` では文字列、`Connection` とスキーマを変更する文では識別子として扱う |
| `Connection` で渡した数値と、文字列の列の比較 | 文字列として比較される。`$wpdb->prepare()` の `%d` は数値として比較される |
| `CREATE TABLE ... LIKE` で複製したインデックスの名前 | PostgreSQL が決定する |

`JSON_VALID()` には PostgreSQL 16 以降が必要です。`JSON_VALID()`、`LAST_INSERT_ID(expr)`、`PROCESSLIST` は、Aurora DSQL の実環境では未確認です。

## 値の保存形式

PostgreSQL が保存できない値は、別の値に置き換えて保存し、取得時に元の値に戻します。PostgreSQL に直接接続するほかのクライアントからは、保存形式のまま見えます。

| 値 | 保存形式 |
|---|---|
| ゼロ日付 `0000-00-00 00:00:00` | `0001-01-01 00:00:00` |
| 文字列に含まれる NUL バイト | `U+FDD0` と `0` |
| 文字列に含まれる `U+FDD0` | `U+FDD0` と `1` |

- NUL バイトは、PHP が `private` または `protected` のプロパティを持つオブジェクトをシリアライズした値に含まれます。
- `LENGTH()` は、保存形式の長さを返します。
- `BYTEA` の列に、NUL バイトを含む値を文字列として書き込むと、元の値に戻りません。`UNHEX()` を使用してください。
- Aurora PostgreSQL（Data API）では、ゼロ日付は元の値に戻されず、`0001-01-01 00:00:00` のまま返されます。

## 識別子の大文字と小文字

PostgreSQL は、引用符のない識別子を小文字として扱います。WordPress は `ID` を引用符なしで使用するため、大文字を含む識別子には二重引用符を付加します。

```sql
-- MySQL
SELECT * FROM wp_posts WHERE ID = 1

-- PostgreSQL
SELECT * FROM wp_posts WHERE "ID" = 1
```

## 値のエスケープ

SQL に含まれる文字列は、MySQL の規則で解釈され、値を変えずにエンジンの構文に変換されます。

```sql
-- MySQL（値は c:\dir\ と it's）
SELECT 'c:\\dir\\', 'it\'s'

-- PostgreSQL（変換後）
SELECT E'c:\\dir\\', 'it''s'

-- SQLite（変換後）。\ を含む値は 16 進数で書く
SELECT CAST(x'633a5c6469725c' AS TEXT), 'it''s'
```

> [!WARNING]
> 値のエスケープには、`$wpdb->prepare()` または `esc_sql()` を使用してください。`pg_escape_string()` など、エンジン側の規則でエスケープした値を使用すると、SQL インジェクションの原因になります。

引用符または `?` を含むコメントと、`#`、`/*! ... */` のコメントは、変換時に除去されます。

## 条件と数値

MySQL は条件と数値を区別しませんが、PostgreSQL は区別します。次のように変換されます。

| MySQL | PostgreSQL |
|-------|------------|
| `WHERE n`、`NOT n`、`IF(n, ...)` | `n::text ~ '...'`（0 でない数値で始まるかを正規表現で調べる） |
| `SUM(status = 'publish')` | `SUM((status = 'publish')::int)` |
| `meta_value > 9`、`SUM(meta_value)` | 文字列の先頭にある数値（なければ 0）で計算する |
| `posts.ID = meta.meta_value`、`ID IN (SELECT meta_value ...)` | `meta_value` を相手のカラムの型（整数、小数、日時）で読む |
| `COALESCE(MAX(meta_value), 0)`、`IF(a = '', '', b - 1)` | 文字列と数値が混ざる選択は、どちらも文字列にする |
| `DATE_FORMAT(d, '%H.%i') >= 9.3` | `TO_CHAR(d, 'HH24.MI')::numeric >= 9.3`（`WP_Date_Query` の時刻） |

`LIKE` は `ILIKE` に変換されます。日付や数値の列にも使用できるように、左辺は `::text` で文字列に変換されます。

## `ON DUPLICATE KEY UPDATE`

`ON CONFLICT` に変換されます。

```sql
-- MySQL（WordPress の upsert はキーのカラムも更新する）
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON DUPLICATE KEY UPDATE option_name = VALUES(option_name), option_value = VALUES(option_value)

-- PostgreSQL（変換後）
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON CONFLICT ("option_name") DO UPDATE SET option_name = excluded.option_name, option_value = excluded.option_value
  RETURNING "wp_options"."option_id" AS "_wppack_insert_id"
```

PostgreSQL では、対象のユニークキーを 1 つ指定する必要があります。テーブルの定義を参照し、`INSERT` で値を指定した列のみで構成されるユニークキーを選択します。候補が複数ある場合は、更新の対象でないキー、主キーの順に優先します。ユニークキーがないテーブルでは、通常の `INSERT` になります。

テーブルの定義は、プロセスの終了までキャッシュされます。常駐するプロセスで、ほかのプロセスがスキーマを変更する可能性がある場合は、`invalidateConstraintCache()` を呼び出してください。

## 追加した行の ID

`INSERT` と `REPLACE` には `RETURNING` が付加され、その値が `$wpdb->insert_id` と `lastInsertId()` で返されます。ID を指定して追加した場合は指定した値、ID のないテーブルでは `0` になります。

## プラグインの SQL への対応

MySQL では動作し、PostgreSQL では動作しない書き方のうち、次のものに対応しています。

| MySQL | PostgreSQL | 使用するプラグインの例 |
|-------|------------|------------------------|
| `p.id`（カラムは `ID`） | `p."ID"`。結果のカラム名は書かれたとおり | bbPress、Ninja Forms、WooCommerce |
| `meta_key = "_key"` | `meta_key = '_key'` | Elementor、Yoast SEO、WPForms |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` / `KEY_COLUMN_USAGE` / `TABLE_CONSTRAINTS` / `REFERENTIAL_CONSTRAINTS` / `VIEWS` / `ENGINES` / `USER_PRIVILEGES` | MySQL と同じカラムを持つサブクエリ。`TABLE_SCHEMA` はデータベース名 | All in One SEO、Wordfence、LiteSpeed Cache |
| `(SELECT @n := 0)` と `@n := @n + 1` | `ROW_NUMBER() OVER (...)`。ほかの列のあとやサブクエリの中でもよい。番号は `ORDER BY` の順に振る | Yoast SEO、All in One SEO、Rank Math、SEOPress のサイトマップ |
| `(SELECT @pv := 5)` と `FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id))` | `WITH RECURSIVE` で子孫を集める | wpDiscuz |
| `WITH RECURSIVE` | そのまま | |
| `a INNER JOIN b WHERE ...` | `a INNER JOIN b ON 1=1 WHERE ...` | WooCommerce |
| `SELECT COUNT(a) ... FOR UPDATE` | 行をロックするサブクエリの件数 | WooCommerce のクーポン |
| `GET_LOCK(SHA1(name), n)` | `PG_TRY_ADVISORY_LOCK(HASHTEXT(name))` | The Events Calendar |
| `SHOW TRIGGERS`、`SHOW FUNCTION STATUS` など | 空の結果 | UpdraftPlus |
| `SELECT COUNT(*)`（別名なし） | `COUNT(*) AS "COUNT(*)"`。`$row['COUNT(*)']` で取得できる。63 バイトを超える式とプレースホルダーを含む式には付けない | LearnPress、GiveWP |
| `INSERT` で省いた、デフォルトのない `NOT NULL` カラム | 型ごとの値（`0`、`''`、ゼロ日付）を補う。MySQL の非 strict モードと同じ | Smash Balloon |
| `commentmeta m JOIN comments c USING(comment_id)` | `ON m."comment_id" = c."comment_ID"` | Akismet |
| `users AS user`、`codes AS do` | `users AS "user"`、`codes AS "do"` | Tutor LMS、Paid Memberships Pro |
| `SELECT a.*, COUNT(*) ... GROUP BY b` | グループの 1 行の値 | Tutor LMS、WPvivid |
| `CONVERT_TZ(d, '+00:00', @@global.time_zone)` | `d AT TIME ZONE ... AT TIME ZONE ...` | Paid Memberships Pro |
| `SUM(total)`（`total` は文字列） | 先頭の数値を取得して合計 | Paid Memberships Pro |
| `COUNT(DISTINCT a, b)` | `COUNT(DISTINCT (a, b))`。NULL を含む行は数えない | Smash Balloon |
| `option_value < UNIX_TIMESTAMP()`、`SUBSTRING_INDEX(...) + 0` | 先頭の数値を取得して比較・計算 | WP-Optimize、ProfilePress |
| `JSON_SET(...)`、`COALESCE(JSON_EXTRACT(...), 0)` | `JSONB_SET(...)`、数値として読む | Forminator |
| `JSON_EXTRACT(args, '$.n') = 1`、`... = 'red'` | `= TO_JSONB(1)`、`= TO_JSONB('red'::text)` | Action Scheduler |
| `INSERT(s, pos, len, t)`、`SET a = (@i := @i + 1) ORDER BY b` | `OVERLAY(...)`、`ROW_NUMBER()` | Photo Gallery |
| `IS_USED_LOCK(name)` | `pg_locks` を読む | MainWP、Duplicator |
| サブクエリの中の `HAVING total > 0`（`total` は別名）、`GROUP BY` されないカラム | 外側の `SELECT` と同じように書き換える | WP ERP、Facebook for WooCommerce、Download Monitor |
| `GROUP BY` した行の相関サブクエリが、グループにしていない外側のカラムを読む | `(ARRAY_AGG(...))[1]` で包む | Dokan、WP ERP |
| `GROUP BY form_id`（テーブルのカラムでもあり、別名でもある） | テーブルのカラムとしてグループにする。MySQL と PostgreSQL の解釈に合わせる | Formidable Forms |
| `meta_value + 0.00`、`a.meta_value - b.meta_value`、`COALESCE(NULLIF(meta_value, ''), 0) + 0` | 先頭の数値を取得して計算 | WP-PostRatings、LifterLMS、WP Travel Engine |
| `meta_value < NOW()`、`meta_value >= UNIX_TIMESTAMP(NOW() - INTERVAL 1 DAY)` | 日時の書式の文字列として比較する（日時でない値はゼロ日付）、または先頭の数値で比較する | Event Tickets、Defender |
| `JSON_VALID()`、`JSON_CONTAINS()`、`JSON_OBJECTAGG()` | `PG_INPUT_IS_VALID(..., 'jsonb')`、`@>`、`JSONB_OBJECT_AGG()` | Advanced Database Cleaner、FiboSearch、CartFlows |
| `MAX(p.ID IS NOT NULL)`、`CASE ... ELSE (LENGTH(a) > 0) END` | 条件を 0 / 1 の数にする。文字列の結果と並ぶときは文字列にする | WP Recipe Maker、FooGallery |
| `GROUP BY type WITH ROLLUP` | `GROUP BY ROLLUP (type)`。`ORDER BY` がなければ、合計の行を MySQL と同じ位置に並べる | Defender |
| `order.order_id`、`SELECT start, end`、`DISTINCT` と `ORDER BY year` | 引用符で囲む。`DISTINCT` の並び替えに別名を使える | Dokan、WP ERP、Statify |
| `FROM a AS m, b AS posts` の `posts.id` | カンマで並べたテーブルの別名も解決する | Product Feed PRO |
| プラグインのテーブルの `id`（カラムは `ID`） | `"ID"` | Download Monitor |
| `CHAR(n)` カラムの値 | 読むときに末尾の空白を除く（MySQL と同じ） | LifterLMS |
| `flag = ''`（`flag` は数値） | `flag = 0` | wpDataTables |
| `COALESCE(NULLIF(uid, 0), ip)`（数値と文字列のカラム） | どちらも文字列にする | Download Manager |
| `SUBSTRING_INDEX(...) IN (SELECT ID ...)` | 先頭の数値を読んで比較する | WP Travel Engine |
| `COALESCE((SELECT m.meta_value ...), u.user_registered)` | どちらも文字列にする | LifterLMS |
| `meta_value AS order_id` を選ぶサブクエリの `order_id = orders.ID`、`expiry_date <= 1` | 型の分からないカラムを先頭の数値で読む | LifterLMS、Cart Abandonment Recovery |
| `COUNT(*) + 1`、`(a = b)`、`1.5`、`NULL`（別名なし） | 書かれたとおりの列名を付ける | Breeze、myCRED |
| `SHOW GLOBAL STATUS`、`@@hostname`、`@@port`、`information_schema.COLLATION_CHARACTER_SET_APPLICABILITY` | 実行中のスレッドは 1 と答える。サーバーのアドレスとポート。`utf8mb4` の照合順序 | Contextual Related Posts、WP Staging、WP Activity Log、Real Cookie Banner |
| `UPDATE t SET n = LAST_INSERT_ID(n + 1)` のあと `SELECT LAST_INSERT_ID()` | 値をセッションの設定 `wppack.last_insert_id` に持つ。あとの `INSERT` が ID を作れば、そちらを返す | Slimstat、Forminator |
| `REPLACE(type, 'a', 1)` | 数値を文字列にして置き換える | Quiz and Survey Master |
| `JSON_REMOVE(doc, '$[0]', '$.a')` | `(doc::jsonb #- '{0}' #- '{a}')::text` | Hummingbird |
| `FROM ((SELECT ...) AS a, (SELECT ...) AS b)` | 括弧を除去する | Hummingbird |
| `... LEFT JOIN ... FOR UPDATE` | `FOR UPDATE OF` 最初のテーブル。LEFT JOIN で欠けうる行はロックしない | Featured Image from URL |
| `information_schema.PROCESSLIST`、`SHOW PROCESSLIST` | `pg_stat_activity` のこのデータベースへの接続 | Backup Migration |
| `VALUES (NULLIF(?, ''))`（日時や数値のカラム） | カラムの型に変換する | Easy MCP AI |
| `SELECT @n := 0` のあとの `UPDATE t SET t.pos = (@n := @n + 1) ... ORDER BY FIELD(ID, ...)` | 値のみを返す。`ROW_NUMBER()`。プレースホルダの順序は保つ | Enhanced Media Library |
| `p.id`（カラムは `ID`）と `meta_value` の比較 | 大文字と小文字を区別せずにカラムの型を探す | Featured Image from URL |
| `CRC32(s)` | `MD5` から作る 32 ビットの数。同じ文字列なら同じ値だが、MySQL の `CRC32` とは値が違う | Advanced Database Cleaner |
