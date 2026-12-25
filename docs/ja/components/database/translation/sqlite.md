# SQLite での変換

[English](../../../../components/database/translation/sqlite.md) | 日本語

SQLite に固有の変換と制限を説明します。関数と文の一覧は、[関数の変換](functions.md)と[文の変換](statements.md)を参照してください。

## MySQL に合わせた動作

型や比較の規則が MySQL と異なる箇所は、結果が一致するように変換されます。

| MySQL | SQLite |
|-------|--------|
| `meta_value > 9`、`meta_value IN (1, 2)`、`meta_value BETWEEN 1 AND 5` | 文字列のカラムを `CAST(col AS NUMERIC)` にして数として比較する |
| `meta_value < NOW()`、`post_date >= DATE_SUB(...)` | 文字列のカラムを `_WPPACK_DATETIME(col)` にして日時として比較する |
| `post_date > 20231231`、`d BETWEEN 230101 AND 20231231235959`（日付・日時のカラム） | 数値を日時（`'2023-12-31 00:00:00'`）に変換し、`_WPPACK_DATETIME(col)` と日時として比較する。`0` はゼロ日付。日付にならない数値とは、カラムを `20231231235959` の形の数にして比較する |
| `x + INTERVAL n unit` | `DATE_ADD(x, INTERVAL n unit)`。文字列リテラル・引用符付きの識別子・コメントの中は書き換えない |
| `DELETE a, b FROM a JOIN b ...` | 対象の行を一時テーブルに集めてから各テーブルを `DELETE` する。ドライバーがセーブポイントの中で 1 つの文として実行し、失敗すればすべて戻す。一時テーブルは必ず削除する。影響行数は MySQL と同じく全テーブルで削除した行の合計 |
| `flag = 'abc'`（`flag` は数値） | 文字列を数値に変換して比較する |
| `p.id`（カラムは `ID`）、`COUNT(*)`、`(a = b)` | 結果のカラム名を MySQL と同じく書かれたとおりにする |
| `a / b`、`a DIV b`、`a MOD b` | `a * 1.0 / b`、整数の割り算、`%` |
| `!a`、`a && b`、`a \|\| b`、`a <=> b` | `NOT a`、`AND`、`OR`、`IS` |
| `@@sql_mode` などのシステム変数 | 値のリテラル |
| `INSERT` で省いた、デフォルトのない `NOT NULL` カラム | 型ごとの値（`0`、`''`、ゼロ日付）を補う |
| `AUTO_INCREMENT` カラムへの `0` / `'0'` | `NULL`（新しい ID を作成する） |
| NUL バイトやバックスラッシュを含む文字列（シリアライズしたオブジェクトなど） | `CAST(x'...' AS TEXT)` |
| `INSERT` / `REPLACE` | `RETURNING` で作った ID を返す（SQLite 3.35 以降） |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` など | `sqlite_master` と `pragma_*` から作るサブクエリ |

- **結果の値**: MySQL と同じく文字列で返されます。`NULL` は `NULL` のままです。
- **`LIKE`**: SQLite にはエスケープ文字の既定値がないため、`ESCAPE` を付加します。
- **トランザクション中の失敗**: MySQL と同じく、失敗した文のみが取り消され、トランザクションは継続します。ディスクの空き容量の不足などで SQLite がトランザクション全体を取り消した場合は、その旨が例外に含まれ、後の `COMMIT` は失敗します。

## 制限事項

### 例外がスローされるもの

`UnsupportedFeatureException` がスローされます。

- 全文検索（`MATCH ... AGAINST`）
- 点（`POINT`）以外の空間関数
- 複数のテーブルを同時に更新する `UPDATE`
- `WITH ROLLUP`。ただし、`GROUP BY` の式が 1 つで、`HAVING`、`ORDER BY`、`LIMIT` がない場合は変換されます。

### SQL エラーになるもの

変換されずに実行され、エラーになります。

- `JSON_UNQUOTE()`、`EXTRACT(unit FROM d)`、`UUID()`、`TO_DAYS()`、`REPEAT()`、`CONV()`、`ASCII()`、`SLEEP()`
- `LOCK IN SHARE MODE`、`XOR`
- `SELECT` の列での `COLLATE` と別名の併用（`SELECT a COLLATE utf8mb4_bin AS x`）

### 結果が MySQL と異なるもの

| 対象 | SQLite での結果 |
|---|---|
| 文字列の `=` と `ORDER BY` | 大文字と小文字を区別しないのは ASCII の英字のみ |
| `NOW()` などの現在時刻 | UTC |
| `RAND(n)` | 0〜1 の小数。同じ `n` からは同じ値が得られるが、MySQL の値とは異なる |
| `JSON_EXTRACT()` | 文字列が引用符なしで返される |
| `CREATE TEMPORARY TABLE` | 通常のテーブルが作成され、接続の終了後も残る（`CREATE TEMPORARY TABLE ... SELECT` は一時テーブルになる） |
| 生成カラム | 通常のカラムが作成され、値は `NULL` になる |
| `Connection` で渡した数値と、文字列の列の比較 | 文字列として比較される。`$wpdb->prepare()` の `%d` は数値として比較される |

数値として比較するために型を変換した列では、インデックスは使用されません。

### 必要な SQLite のバージョン

| 機能 | バージョン |
|---|---|
| `INSERT` で追加した行の ID、`DROP COLUMN` | 3.35 以降 |
| `GROUP_CONCAT(... ORDER BY ...)` | 3.44 以降 |

## 登録される関数

PHP で実装し、SQLite に登録される関数です。`_WPPACK_` で始まる関数は、変換で内部的に使用されます。

| UDF | 引数 | 用途 |
|-----|------|------|
| `REGEXP(pattern, value)` | 2 | `preg_match` による正規表現マッチ |
| `CONCAT(a, b, ...)` | 可変 | 文字列連結（NULL → 空文字。トランスレータは `\|\|` に変換するので、直接呼んだときだけ使う） |
| `CONCAT_WS(sep, a, b, ...)` | 可変 | セパレータ付き連結（`NULL` の値は除外し、`NULL` のセパレータなら `NULL`） |
| `CHAR_LENGTH(value)` | 1 | `mb_strlen` によるマルチバイト文字数（トランスレータは `LENGTH()` に変換するので、直接呼んだときだけ使う） |
| `FIELD(search, val1, val2, ...)` | 可変 | 値リスト内の位置（1始まり、0=不一致）。トランスレータは `CASE` に変換するので、直接呼んだときだけ使う |
| `MD5(value)` | 1 | `md5()` ハッシュ |
| `LOG(x)` / `LOG(b, x)` | 可変 | 自然対数 / 底指定対数 |
| `UNHEX(hex)` | 1 | 16進文字列 → バイナリ（`hex2bin`） |
| `FROM_BASE64(str)` | 1 | Base64 デコード |
| `TO_BASE64(str)` | 1 | Base64 エンコード |
| `INET_ATON(ip)` | 1 | IP アドレス → 整数 |
| `INET_NTOA(num)` | 1 | 整数 → IP アドレス |
| `REGEXP_REPLACE` / `REGEXP_SUBSTR` / `REGEXP_INSTR` / `REGEXP_LIKE` | 2〜6 | 正規表現による置換と検索。引数は MySQL 8 と同じ |
| `REVERSE(s)` | 1 | 文字列を逆順にする |
| `CRC32(s)` | 1 | MySQL と同じ値 |
| `STR_TO_DATE(s, fmt)` | 2 | MySQL の書式で日付と時刻を読み取る |
| `ST_GeomFromText(s)` / `ST_PointFromText(s)` / `ST_AsText(p)` / `ST_X(p)` / `ST_Y(p)` | 1 | 点の作成と読み取り。点は `POINT(x y)` という文字列で保存する。`ST_` のない名前にも対応 |
| `GET_LOCK(name, timeout)` | 2 | `_wppack_locks` テーブルで名前付きロック（再入可能） |
| `RELEASE_LOCK(name)` | 1 | `_wppack_locks` テーブルからロック解放 |
| `IS_FREE_LOCK(name)` | 1 | `_wppack_locks` テーブルでロック空きチェック |
| `IS_USED_LOCK(name)` / `CONNECTION_ID()` | 1 / 0 | ロックを持つ接続の ID / この接続の ID |
| `LAST_INSERT_ID([expr])` | 0〜1 | 最後に作った ID。`expr` を与えるとその値を保持して返す |
| `SHA1(s)` / `SHA(s)` / `SHA2(s, n)` | 1〜2 | ハッシュ |
| `CONVERT_TZ(d, from, to)` | 3 | `+09:00` などのオフセットと IANA 名のタイムゾーン変換 |
| `TIMESTAMPDIFF(unit, a, b)` | 3 | MySQL と同じ単位の差（月は日と時刻を見て丸める） |
| `DATEDIFF(a, b)` | 2 | 日の差 |
| `_WPPACK_TIMEDIFF(a, b)` | 2 | `TIMEDIFF()`。時刻の差を `26:30:05` の形式で返す |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | 1〜2 | MySQL の週のモード 0〜7 |
| `DATE_FORMAT(d, fmt)` | 2 | MySQL の書式 |
| `SUBSTRING_INDEX(s, d, n)` | 3 | 負の `n` にも対応 |
| `FIND_IN_SET(x, csv)` / `LOCATE(sub, s [, pos])` | 2〜3 | 大文字と小文字を区別しない |
| `STRCMP` / `FORMAT` / `ELT` / `TRUNCATE` | 可変 | MySQL と同じ |
| `LN` / `LOG2` / `LOG10` | 1 | 対数 |
| `JSON_CONTAINS(doc, val [, path])` | 2〜3 | MySQL と同じ包含判定 |
| `_WPPACK_GROUP_CONCAT(v, sep, distinct)` | 集約 | `GROUP_CONCAT` の変換先。`ORDER BY` は SQLite 3.44 以降の集約内 `ORDER BY` で渡す |
| `JSON_OBJECTAGG(k, v)` | 集約 | MySQL の書き方の JSON オブジェクト |
| `_WPPACK_JSON(json)` | 1 | JSON を MySQL の書き方（キーの順、`, ` と `: `）に変換する |
| `_WPPACK_DATETIME(v [, 'date'\|'time'])` | 1〜2 | `CAST(... AS DATETIME)` と日時の比較の変換先。日時でない値は `NULL` |
| `_WPPACK_DATE_ADD(d, n, unit, sign, keepsDate)` | 5 | `DATE_ADD` / `DATE_SUB` / `+ INTERVAL` の変換先 |
| `_WPPACK_INSERT(s, pos, len, t)` | 4 | MySQL の文字列関数 `INSERT()` |
| `_WPPACK_NUMBER(v, isInteger)` | 2 | 文字列の先頭にある数値を取り出す |
| `_WPPACK_TRIM(x, s, side)` | 3 | `TRIM(LEADING / TRAILING / BOTH x FROM s)` の変換先 |
| `_WPPACK_RAND(n)` | 1 | `RAND(n)` の変換先 |
| `_WPPACK_SET_VARIABLE(name, v)` / `_WPPACK_VARIABLE(name)` | 2 / 1 | ユーザー変数（`@x`）の代入と参照。値は接続ごとに保持される |
| `_WPPACK_NEXT_ID(table, create)` | 2 | 主キー以外の列の `AUTO_INCREMENT` の値を作る |
| `_WPPACK_CONSTRAINTS(create)` | 1 | `information_schema` の制約の一覧を作る |
