# 関数の変換

[English](../../../../components/database/translation/functions.md) | 日本語

MySQL の関数が、SQLite と PostgreSQL でどのように変換されるかの一覧です。Aurora DSQL では、名前付きロックを除き、PostgreSQL と同じ変換を行います。

「UDF」は、PHP で実装し、SQLite に登録した関数です（[一覧](sqlite.md#登録される関数)）。

## 日付と時刻

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `NOW()` | `datetime('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)` |
| `CURDATE()` | `date('now')` | `CURRENT_DATE` |
| `CURTIME()` | `time('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)` |
| `UNIX_TIMESTAMP([d])` | `strftime('%s','now')`。引数があれば `CAST(strftime('%s', d) AS INTEGER)` | `FLOOR(EXTRACT(EPOCH FROM NOW()))::bigint`。引数があれば `NOW()` の代わりに `d::timestamptz` |
| `UTC_TIMESTAMP` / `UTC_TIMESTAMP()` | `datetime('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')` |
| `UTC_DATE()` | `date('now')` | `(NOW() AT TIME ZONE 'UTC')::date` |
| `UTC_TIME()` | `time('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')::time(0)` |
| `FROM_UNIXTIME(t [, fmt])` | `datetime(CAST(t AS NUMERIC), 'unixepoch')`。書式があれば `DATE_FORMAT` の UDF | `TO_TIMESTAMP(t)::timestamp`。書式があれば `TO_CHAR` |
| `DATE_ADD(d, INTERVAL n unit)`、`d + INTERVAL n unit` | UDF `_WPPACK_DATE_ADD`（月末の丸め、日付だけの値は日付のまま） | `d + n * INTERVAL '1 unit'` |
| `DATE_SUB(d, INTERVAL n unit)`、`ADDDATE` / `SUBDATE` | UDF `_WPPACK_DATE_ADD` | `d - n * INTERVAL '1 unit'` |
| `DATE_FORMAT(d, fmt)` | UDF（MySQL の全書式） | `TO_CHAR(d, fmt)` |
| `DATEDIFF(d1, d2)` | UDF（日の差の整数） | `d1::date - d2::date` |
| `LOCALTIME()` / `LOCALTIMESTAMP()` | `datetime('now')`（括弧なしも同じ） | `NOW()` と同じ。括弧なしの `LOCALTIME` は変換しないので、PostgreSQL では時刻だけになる |
| `STR_TO_DATE(s, fmt)` | UDF | `to_date(s, fmt)` / `to_timestamp(s, fmt)::timestamp` |
| `DAYNAME(d)` | `CASE CAST(strftime('%w', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMDay')` |
| `MONTHNAME(d)` | `CASE CAST(strftime('%m', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMMonth')` |
| `QUARTER(d)` | `(CAST(strftime('%m', d) AS INTEGER) - 1) / 3 + 1` | `EXTRACT(QUARTER FROM d)` |
| `LAST_DAY(d)` | `date(d, 'start of month', '+1 month', '-1 day')` | `(DATE_TRUNC('month', d) + INTERVAL '1 month - 1 day')::date` |
| `MAKEDATE(y, doy)` | `date(y \|\| '-01-01', (doy - 1) \|\| ' days')` | `MAKE_DATE(y, 1, 1) + doy - 1` |
| `PERIOD_ADD(p, n)` | 整数月演算 | 整数月演算 |
| `PERIOD_DIFF(p1, p2)` | 整数月演算 | 整数月演算 |
| `TIME_TO_SEC(t)` | substring 分解 | `EXTRACT(EPOCH FROM t::interval)::int` |
| `SEC_TO_TIME(n)` | `printf('%02d:%02d:%02d', ...)` | `to_char(n * interval '1 second', 'HH24:MI:SS')` |
| `TIMESTAMPDIFF(unit, a, b)` | UDF | `EXTRACT(EPOCH ...)` か `AGE()` の計算式 |
| `TIMEDIFF(a, b)` | UDF | `TO_CHAR(ABS(EXTRACT(EPOCH FROM a - b)) * INTERVAL '1 second', 'HH24:MI:SS')`。負の差には `-` を付ける |
| `CONVERT_TZ(d, from, to)` | UDF | `d::timestamp AT TIME ZONE from AT TIME ZONE to` |
| `MONTH(d)` | `CAST(strftime('%m', d) AS INTEGER)` | `EXTRACT(MONTH FROM d)` |
| `YEAR(d)` | `CAST(strftime('%Y', d) AS INTEGER)` | `EXTRACT(YEAR FROM d)` |
| `DAY(d)` | `CAST(strftime('%d', d) AS INTEGER)` | `EXTRACT(DAY FROM d)` |
| `HOUR(d)` | `CAST(strftime('%H', d) AS INTEGER)` | `EXTRACT(HOUR FROM d)` |
| `MINUTE(d)` | `CAST(strftime('%M', d) AS INTEGER)` | `EXTRACT(MINUTE FROM d)` |
| `SECOND(d)` | `CAST(strftime('%S', d) AS INTEGER)` | `FLOOR(EXTRACT(SECOND FROM d))` |
| `DAYOFWEEK(d)` | `CAST(strftime('%w', d) AS INTEGER) + 1` | `EXTRACT(DOW FROM d) + 1` |
| `DAYOFYEAR(d)` | `CAST(strftime('%j', d) AS INTEGER)` | `EXTRACT(DOY FROM d)` |
| `WEEKDAY(d)` | `(CAST(strftime('%w', d) AS INTEGER) + 6) % 7` | `EXTRACT(ISODOW FROM d) - 1` |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | UDF（MySQL の全モード） | モードごとの計算式（モード 3 は `EXTRACT(WEEK FROM d)`）。`WEEK` のモード 2・6・7 と `YEARWEEK` のモード 4〜7 は **UnsupportedFeatureException** |

## 文字列

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `CONCAT(a, b, ...)` | `(a \|\| b \|\| ...)`（どれかが `NULL` なら `NULL`） | `a::text \|\| b::text`（どれかが `NULL` なら `NULL`） |
| `CONCAT_WS(sep, a, b)` | UDF（`NULL` の値は除外する） | そのまま |
| `LEFT(s, n)` | `SUBSTR(s, 1, n)` | `SUBSTRING(s::text FROM 1 FOR n)` |
| `RIGHT(s, n)` | `SUBSTR(s, -n)` | `RIGHT(s::text, n)` |
| `SUBSTRING(s, p, n)` | `SUBSTR(s, p, n)` | `SUBSTRING(s::text FROM p FOR n)`（`p` が負なら末尾から数える） |
| `CHAR_LENGTH(s)` | `LENGTH(s)`（文字数） | `LENGTH(s)` |
| `MID(s, p, n)` | `SUBSTR(s, p, n)` | `SUBSTRING` と同じ |
| `LOCATE(sub, str [, pos])` | UDF（大文字と小文字を区別しない） | `POSITION(sub IN str)` |
| `LCASE(s)` / `UCASE(s)` | `lower(s)` / `upper(s)` | 同左 |
| `SUBSTRING_INDEX(s, d, n)` | UDF（負の `n` にも対応） | `ARRAY_TO_STRING((STRING_TO_ARRAY(s, d))[1:n], d)`。負の `n` にも対応 |
| `FIND_IN_SET(x, csv)` | UDF（大文字と小文字を区別しない） | `COALESCE(array_position(string_to_array(csv, ','), x::text), 0)` |
| `SPACE(n)` | `replace(hex(zeroblob(n)), '00', ' ')` | `repeat(' ', n)` |
| `LPAD(s, n, pad)` | zeroblob ベース emulation | そのまま (native `lpad`) |
| `RPAD(s, n, pad)` | zeroblob ベース emulation | そのまま (native `rpad`) |
| `CONVERT(x USING charset)` | inner expr のみ (no-op) | `(expr)::text` |
| `LENGTH(s)` | `length(CAST(s AS BLOB))`（バイト数） | `OCTET_LENGTH(s)`（MySQL と同じくバイト数） |

## 比較と条件

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `IFNULL(a, b)` | そのまま | `COALESCE(a, b)` |
| `GREATEST(a, b)` | `MAX(a, b)` | `GREATEST(a, b)`（どれかが `NULL` なら `NULL`） |
| `LEAST(a, b)` | `MIN(a, b)` | `LEAST(a, b)`（どれかが `NULL` なら `NULL`） |
| `ISNULL(x)` | `(x IS NULL)` | 同左 |
| `IF(cond, t, f)` | `CASE WHEN cond THEN t ELSE f END` | 同左 |
| `FIELD(val, 'a', 'b')` | `CASE WHEN val='a' THEN 1 ... END` | 同左 |
| `REGEXP` | そのまま（UDF） | `~*`（REGEXP BINARY → `~`） |
| `a <=> b` | `a IS b` | `a IS NOT DISTINCT FROM b` |
| `a / b` | `a * 1.0 / b`（整数でも小数になる） | `a * 1.0 / NULLIF(b, 0)`（整数でも小数になり、0 で割ると `NULL`） |

## 数値

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `RAND()` | `0.5 + random() / 18446744073709551616.0`。`RAND(n)` は UDF | `random()` |
| `LOG(x)` / `LOG(b, x)` | UDF の `LOG(x)` / `LOG(x) / LOG(b)` | `LN(x)` / `LOG(b::numeric, x::numeric)` |

## 集計

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `GROUP_CONCAT([DISTINCT] col ORDER BY ... SEPARATOR s)` | 集約 UDF `_WPPACK_GROUP_CONCAT(col, s, distinct ORDER BY ...)`（SQLite 3.44 以降） | `STRING_AGG(col::text, s)` |

## 型の変換

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `CAST(x AS SIGNED)` | `CAST(x AS INTEGER)`。`DATETIME` / `DATE` / `TIME` は UDF `_WPPACK_DATETIME`、`DECIMAL(n, d)` は `d` 桁に丸めた数 | 先頭にある整数を取り出す（なければ 0） |
| `CONVERT(val, type)` | `CAST(val AS type)` | 同左 |
| `CAST(x AS CHAR)` | `CAST(x AS TEXT)` | 同左 |
| `CAST(x AS BINARY)` | `CAST(x AS BLOB)` | `CAST(x AS TEXT)` |

## JSON

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `JSON_EXTRACT(col, '$.a.b')` | そのまま (SQLite json1)。JSON を返す関数の結果は MySQL の書き方（`, ` と `: `、キーの順）にそろえる | `(col::jsonb #> '{a,b}')` |

## ハッシュとエンコード

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `MD5(s)` | UDF | ネイティブ |
| `SHA2(s, n)` | UDF | `ENCODE(SHA256(...), 'hex')` など |
| `UNHEX(hex)` | UDF (`hex2bin`) | `decode(hex, 'hex')` |
| `TO_BASE64(s)` / `FROM_BASE64(s)` | UDF | `encode/decode(s, 'base64')` |
| `INET_ATON(ip)` / `INET_NTOA(n)` | UDF | `inet` 型演算 |

## 名前付きロック

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `GET_LOCK` / `RELEASE_LOCK` | UDF（`_wppack_locks` テーブル） | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| `IS_FREE_LOCK` | UDF（`_wppack_locks` テーブル） | advisory lock 取得試行+即解放 |

## システム

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `LAST_INSERT_ID([expr])` | UDF（`expr` を与えるとその値を保持する） | `LAST_INSERT_ID(expr)` が設定した値、なければ `lastval()` |
| `VERSION()` | `'10.0.0-wppack'` | `version()` |
| `DATABASE()` | `'main'` | `CURRENT_DATABASE()` |
| `FOUND_ROWS()` | WPPackWpdb でインターセプト | 同左 |
| `UUID()` | — | `GEN_RANDOM_UUID()::text` |

## 全文検索と空間関数

| MySQL | SQLite | PostgreSQL |
|---|---|---|
| `FULLTEXT MATCH AGAINST` | **UnsupportedFeatureException** | **UnsupportedFeatureException** |
| `ST_GeomFromText(s)` / `ST_AsText(p)` / `ST_X(p)` / `ST_Y(p)`（点） | UDF。点は `POINT(x y)` という文字列で保存する | 同じ。PostGIS の `geometry` 型の列があるテーブルでは変換しない |
| そのほかの `ST_*` | **UnsupportedFeatureException** | pass-through (PostGIS が前提) |

### 名前付きロックの動作

| | SQLite | PostgreSQL |
|---|--------|-----------|
| GET_LOCK | `_wppack_locks` テーブルに INSERT（UDF 内で PDO 直接操作） | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| RELEASE_LOCK | `_wppack_locks` テーブルから DELETE | `pg_advisory_unlock(hashtext(name)::bigint)` |
| IS_FREE_LOCK | `_wppack_locks` テーブルに行があるか調べる | advisory lock 取得試行 + 即解放 |
| 再入可能 | ✅（既存ロック検出で 1 を返す） | ✅（PostgreSQL ネイティブ動作） |

- SQLite では、ロックを `_wppack_locks` テーブルで管理します。
- PostgreSQL では、アドバイザリロックを使用します。ロックの有効範囲はセッションです。`GET_LOCK()` の待機時間は無視され、1 回のみ取得を試みます。
- Aurora DSQL では、ロックを `_wppack_locks` テーブルで管理します。テーブルは、最初にロックを取得するときに作成されます。`GET_LOCK()` は 1 回のみ取得を試みます。ロックは、接続を閉じたとき、または PHP の終了時に解放されます。強制終了されたプロセスのロックは、60 分で失効します。

## `LOG()` の違い

1 引数の `LOG()` は、MySQL と PostgreSQL で意味が異なるため、変換されます。

| 関数 | MySQL | PostgreSQL |
|------|-------|-----------|
| `LOG(x)` | 自然対数 (ln) | 常用対数 (log₁₀) |
| `LOG(b, x)` | 底 b の対数 | 底 b の対数 |

## `DATE_FORMAT()` の書式

PostgreSQL では、`TO_CHAR()` の書式に変換します。SQLite では、UDF が MySQL の書式をそのまま解釈します。

| MySQL | 説明 | PostgreSQL (TO_CHAR) |
|-------|------|---------------------|
| `%Y` | 4桁年 | `YYYY` |
| `%y` | 2桁年 | `YY` |
| `%m` | 月 01-12 | `MM` |
| `%c` | 月 1-12 | `FMMM` |
| `%d` | 日 01-31 | `DD` |
| `%e` | 日 1-31 | `FMDD` |
| `%H` | 時 00-23 | `HH24` |
| `%h` / `%I` | 時 01-12 | `HH12` |
| `%k` | 時 0-23 (パディングなし) | `FMHH24` |
| `%l` | 時 1-12 (パディングなし) | `FMHH12` |
| `%i` | 分 | `MI` |
| `%s` / `%S` | 秒 | `SS` |
| `%j` | 年内日数 | `DDD` |
| `%W` | 曜日名 | `FMDay` |
| `%w` | 曜日番号 0-6 (0 = 日曜) | `EXTRACT(DOW FROM d)` |
| `%p` | AM/PM | `AM` |
| `%T` | HH:MM:SS | `HH24:MI:SS` |
| `%r` | 12h HH:MM:SS AM | `HH12:MI:SS AM` |
| `%a` | 曜日略称 | `Dy` |
| `%b` | 月略称 | `Mon` |
| `%M` | 月名 | `FMMonth` |
| `%D` | 日+序数 | `FMDDth` |
| `%U` / `%u` | 週番号 (日曜始まり / 月曜始まり) | `WEEK(d, 0)` / `WEEK(d, 1)` と同じ計算式 |
| `%v` | ISO 週番号 | `IW` |
| `%x` | ISO 年 (`%v` と使う) | `IYYY` |
| `%V` / `%X` | 日曜始まりの週番号 / その年 | **UnsupportedFeatureException** |
| `%f` | マイクロ秒 | `US` |
