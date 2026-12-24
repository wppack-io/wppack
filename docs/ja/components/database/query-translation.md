# Query Translation Architecture

[English](../../../components/database/query-translation.md) | 日本語

WordPress は MySQL SQL を生成するため、非 MySQL エンジン（SQLite、PostgreSQL）ではクエリ変換が必要になる。本ドキュメントでは、変換手法の比較と WPPack の設計判断を記録する。

## 変換手法の比較

MySQL SQL を別エンジンの SQL に変換するアプローチは主に3つある。

### 1. UDF（ユーザー定義関数）方式

**概要:** MySQL の関数名をそのまま SQL に残し、ターゲットエンジン側に同名の関数を PHP で登録する。

```
MySQL:   SELECT NOW(), MONTH(created) FROM posts
SQLite:  SELECT NOW(), MONTH(created) FROM posts  ← SQL は変更なし
         ↑ NOW() と MONTH() は PHP 実装の UDF として登録済み
```

```php
// SQLite に NOW() を登録
$pdo->sqliteCreateFunction('NOW', fn() => gmdate('Y-m-d H:i:s'));
$pdo->sqliteCreateFunction('MONTH', fn($d) => (int) gmdate('n', strtotime($d)));
```

**利点:**
- SQL の書き換え不要。実装がシンプル
- MySQL の動作を PHP で正確にエミュレーション可能（ゼロ日付処理等）
- 変換ミスが起きない（SQL が変わらないため）

**欠点:**
- パフォーマンス: 行ごとに PHP ↔ SQLite ブリッジが発生。大量行で顕著に遅い
- SQLite 限定: PostgreSQL は `CREATE FUNCTION` に PL/pgSQL が必要で、PHP UDF は使えない
- インデックス無効: UDF は SQLite のクエリオプティマイザに認識されず、インデックスが効かない
- 構造変換不可: `DATE_ADD(d, INTERVAL 1 DAY)` のような構文変換は UDF では対応できない

**採用例:** WordPress SQLite Database Integration プラグイン（46 UDF 登録）

### 2. トークンストリーム書き換え方式

**概要:** SQL をトークンに分解し、トークン列を線形に走査しながら書き換える。構文の構造解析は行わない。

```
MySQL:   SELECT NOW(), DATE_ADD(d, INTERVAL 1 DAY) FROM posts
         ↓ Lexer → [SELECT] [NOW] [(] [)] [,] [DATE_ADD] [(] [d] [,] [INTERVAL] [1] [DAY] [)] ...
         ↓ トークン走査: NOW → datetime('now'), DATE_ADD(...) → datetime(d, '+1 day')
SQLite:  SELECT datetime('now'), datetime(d, '+1 day') FROM posts
```

```php
// QueryRewriter パターン（consume/skip/add）
while ($rw->hasMore()) {
    $token = $rw->peek();
    if ($token->keyword === 'NOW' && nextIsEmptyParens()) {
        $rw->skip(); $rw->skip(); $rw->skip(); // NOW ( )
        $rw->add("datetime('now')");
    } else {
        $rw->consume();
    }
}
```

**利点:**
- 高速: シングルパスでの変換。AST 構築オーバーヘッドなし
- 柔軟: 任意のトークンパターンに対応可能
- 元のフォーマット保持: 空白やコメントがそのまま出力に残る

**欠点:**
- 構造理解なし: 「今 WHERE 句にいるのか SELECT 句にいるのか」を自前で追跡する必要がある
- コンテキスト判定が困難: `LEFT JOIN` の `LEFT` と `LEFT(s, n)` 関数の区別にはルックアヘッドが必要
- DDL 処理に弱い: CREATE TABLE の型変換は構造的理解がないと正確にできない
- 文字列リテラル保護にトークン型チェックが必須（なければ `'NOW()'` が変換される）

**採用例:** WordPress SQLite Database Integration プラグイン（DML 変換の主方式）

### 3. AST（抽象構文木）方式

**概要:** SQL をパーサーで構文解析し、AST（抽象構文木）を構築。AST のノードを走査して変換を適用する。

```
MySQL:   SELECT NOW(), LEFT(title, 3) FROM posts WHERE id > 5 LIMIT 10, 20

         ↓ Parser → AST
         SelectStatement:
           expr: [Expression(function="NOW"), Expression(function="LEFT")]
           from: [Expression(table="posts")]
           where: [Condition(expr="id > 5")]
           limit: Limit(offset=10, rowCount=20)

         ↓ AST ルーティング: SelectStatement → translateSelect()
         ↓ 各コンポーネントの変換:
            expr[0]: NOW() → datetime('now')               ← QueryRewriter で変換
            expr[1]: LEFT(title, 3) → SUBSTR(title, 1, 3)  ← 構造変換
            limit: offset=10, rowCount=20 → LIMIT 20 OFFSET 10  ← AST から直接

SQLite:  SELECT datetime('now'), SUBSTR(title, 1, 3) FROM posts WHERE id > 5 LIMIT 20 OFFSET 10
```

**利点:**
- 構造理解: 文タイプ（SELECT/INSERT/CREATE）、LIMIT 構造、ON DUPLICATE KEY 等を正確に把握
- DDL に強い: `CreateDefinition[]` から型名・オプション・制約を個別に操作可能
- マルチエンジン対応: 同じ AST を異なるターゲット SQL に変換するパターンが明確
- 安全性: 文字列リテラルは `TokenType::String` で構造的に区別される

**欠点:**
- パーサーオーバーヘッド: 全クエリで AST 構築が発生
- 式レベルの限界: phpmyadmin/sql-parser の `Expression.expr` は文字列のまま。関数引数は AST に分解されない
- 複雑性: AST + トークン操作のハイブリッドが必要

**採用例:** WPPack Database コンポーネント

## WPPack の設計判断

### ハイブリッドアプローチ: AST + QueryRewriter

WPPack は AST とトークン操作を組み合わせたハイブリッドアプローチを採用している。

```mermaid
flowchart TB
    sql["SQL"] --> parser["Parser"]
    parser --> ast["AST（構造理解）"]
    parser --> tokens["TokensList（トークン列）"]
    ast --> routing["文タイプルーティング"]
    routing --> handler["文タイプ別ハンドラ"]
    tokens --> rewriter["QueryRewriter<br/>(consume / skip / add)"]
    handler <-->|"AST コンテキスト参照"| rewriter
    handler --> target["ターゲット SQL"]
```

**レイヤー分担:**

| レイヤー | 役割 | 使用技術 |
|---------|------|---------|
| 文ルーティング | SELECT/INSERT/CREATE 等の判定 | AST (`$stmt instanceof SelectStatement`) |
| 構造変換 | LIMIT, INSERT IGNORE, ON DUPLICATE KEY | AST 情報（`$stmt->limit`, `$stmt->options`） |
| DDL 構築 | CREATE TABLE の型変換・制約処理 | AST `CreateDefinition[]` 直接走査 |
| 式変換 | 関数リネーム、構造変換（LEFT、IF 等） | QueryRewriter トークン操作 |
| リテラル保護 | 文字列内の関数名を変換しない | `TokenType::String` 自動スキップ |
| 識別子変換 | バッククォート → ダブルクォート | QueryRewriter 自動変換（consume 時） |

### UDF を使う範囲

WPPack は、SQLite のネイティブ関数で表せる関数は AST 変換でネイティブ関数に置き換え、表せないものや MySQL と結果が変わるものだけを UDF（44 個）で補っている。

| 判断基準 | UDF で実装 | AST で変換 |
|---------|-----------|-----------|
| SQLite に同等機能がない | REGEXP (`preg_match`) | — |
| MySQL と同じ結果にするのに計算が必要 | DATE_ADD（月末の丸め）、DATE_FORMAT、WEEK | — |
| SQLite ネイティブ関数に1:1マップ可能 | — | NOW → `datetime('now')` |
| 構文構造の変換が必要 | — | IF → `CASE WHEN ... END` |
| PostgreSQL でも使いたい | — | 全関数（UDF は SQLite 限定） |

**パフォーマンス比較（概算）:**

```
UDF 方式:    SQL 解析(0) + UDF 呼び出し(行数 × 関数数 × PHP↔C ブリッジ)
AST 方式:    SQL 解析(1回) + トークン走査(1回) + 変換済み SQL 実行(ネイティブ速度)
```

SELECT で 10,000 行を返すクエリに `NOW()` がある場合:
- UDF: NOW() が 10,000 回 PHP に呼び出される
- AST: `datetime('now')` に1回変換されて SQLite がネイティブ実行

### 既存プラグインとの比較

SQLite Database Integration プラグインおよび PG4WP (PostgreSQL for WordPress) との詳細な機能比較は [plugin-comparison.md](./plugin-comparison.md) を参照。

## 変換リファレンス

### 関数変換

| MySQL | カテゴリ | SQLite | PostgreSQL |
|-------|---------|--------|------------|
| `NOW()` | 日時 | `datetime('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)` |
| `CURDATE()` | 日時 | `date('now')` | `CURRENT_DATE` |
| `CURTIME()` | 日時 | `time('now')` | `DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)` |
| `UNIX_TIMESTAMP([d])` | 日時 | `strftime('%s','now')`。引数があれば `CAST(strftime('%s', d) AS INTEGER)` | `FLOOR(EXTRACT(EPOCH FROM NOW()))::bigint`。引数があれば `NOW()` の代わりに `d::timestamptz` |
| `UTC_TIMESTAMP()` | 日時 | `datetime('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')` |
| `UTC_DATE()` | 日時 | `date('now')` | `(NOW() AT TIME ZONE 'UTC')::date` |
| `UTC_TIME()` | 日時 | `time('now')` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')::time(0)` |
| `FROM_UNIXTIME(t [, fmt])` | 日時 | `datetime(CAST(t AS NUMERIC), 'unixepoch')`。書式があれば `DATE_FORMAT` の UDF | `TO_TIMESTAMP(t)::timestamp`。書式があれば `TO_CHAR` |
| `DATE_ADD(d, INTERVAL n unit)`、`d + INTERVAL n unit` | 日時 | UDF `_WPPACK_DATE_ADD`（月末の丸め、日付だけの値は日付のまま） | `d + n * INTERVAL '1 unit'` |
| `DATE_SUB(d, INTERVAL n unit)`、`ADDDATE` / `SUBDATE` | 日時 | UDF `_WPPACK_DATE_ADD` | `d - n * INTERVAL '1 unit'` |
| `DATE_FORMAT(d, fmt)` | 日時 | UDF（MySQL の全書式） | `TO_CHAR(d, fmt)` |
| `DATEDIFF(d1, d2)` | 日時 | UDF（日の差の整数） | `d1::date - d2::date` |
| `MONTH(d)` | 抽出 | `CAST(strftime('%m', d) AS INTEGER)` | `EXTRACT(MONTH FROM d)` |
| `YEAR(d)` | 抽出 | `CAST(strftime('%Y', d) AS INTEGER)` | `EXTRACT(YEAR FROM d)` |
| `DAY(d)` | 抽出 | `CAST(strftime('%d', d) AS INTEGER)` | `EXTRACT(DAY FROM d)` |
| `HOUR(d)` | 抽出 | `CAST(strftime('%H', d) AS INTEGER)` | `EXTRACT(HOUR FROM d)` |
| `MINUTE(d)` | 抽出 | `CAST(strftime('%M', d) AS INTEGER)` | `EXTRACT(MINUTE FROM d)` |
| `SECOND(d)` | 抽出 | `CAST(strftime('%S', d) AS INTEGER)` | `FLOOR(EXTRACT(SECOND FROM d))` |
| `DAYOFWEEK(d)` | 抽出 | `CAST(strftime('%w', d) AS INTEGER) + 1` | `EXTRACT(DOW FROM d) + 1` |
| `DAYOFYEAR(d)` | 抽出 | `CAST(strftime('%j', d) AS INTEGER)` | `EXTRACT(DOY FROM d)` |
| `WEEKDAY(d)` | 抽出 | `(CAST(strftime('%w', d) AS INTEGER) + 6) % 7` | `EXTRACT(ISODOW FROM d) - 1` |
| `RAND()` | 数学 | `random()`（0〜1 の小数ではなく 64 ビットの整数。`ORDER BY RAND()` には使える） | `random()` |
| `IFNULL(a, b)` | 比較 | そのまま | `COALESCE(a, b)` |
| `IF(cond, t, f)` | 制御 | `CASE WHEN cond THEN t ELSE f END` | 同左 |
| `CAST(x AS SIGNED)` | 型 | `CAST(x AS INTEGER)`。`DATETIME` / `DATE` / `TIME` は UDF `_WPPACK_DATETIME`、`DECIMAL(n, d)` は `d` 桁に丸めた数 | 先頭にある整数を取り出す（なければ 0） |
| `CONCAT(a, b, ...)` | 文字列 | `(a \|\| b \|\| ...)`（どれかが `NULL` なら `NULL`） | `a::text \|\| b::text`（どれかが `NULL` なら `NULL`） |
| `CONCAT_WS(sep, a, b)` | 文字列 | UDF（`NULL` の値は飛ばす） | そのまま |
| `LEFT(s, n)` | 文字列 | `SUBSTR(s, 1, n)` | `SUBSTRING(s::text FROM 1 FOR n)` |
| `RIGHT(s, n)` | 文字列 | `SUBSTR(s, -n)` | `RIGHT(s::text, n)` |
| `SUBSTRING(s, p, n)` | 文字列 | `SUBSTR(s, p, n)` | `SUBSTRING(s::text FROM p FOR n)`（`p` が負なら末尾から数える） |
| `CHAR_LENGTH(s)` | 文字列 | `LENGTH(s)`（文字数） | `LENGTH(s)` |
| `MID(s, p, n)` | 文字列 | `SUBSTR(s, p, n)` | `SUBSTRING` と同じ |
| `LOCATE(sub, str [, pos])` | 文字列 | UDF（大文字と小文字を区別しない） | `POSITION(sub IN str)` |
| `LCASE(s)` / `UCASE(s)` | 文字列 | `lower(s)` / `upper(s)` | 同左 |
| `GREATEST(a, b)` | 比較 | `MAX(a, b)` | `GREATEST(a, b)`（どれかが `NULL` なら `NULL`） |
| `LEAST(a, b)` | 比較 | `MIN(a, b)` | `LEAST(a, b)`（どれかが `NULL` なら `NULL`） |
| `GROUP_CONCAT([DISTINCT] col ORDER BY ... SEPARATOR s)` | 集約 | 集約 UDF `_WPPACK_GROUP_CONCAT(col, s, distinct ORDER BY ...)`（SQLite 3.44 以降） | `STRING_AGG(col::text, s)` |
| `LAST_INSERT_ID([expr])` | システム | UDF（`expr` を与えるとその値を覚える） | `LAST_INSERT_ID(expr)` が設定した値、なければ `lastval()` |
| `VERSION()` | システム | `'10.0.0-wppack'` | `version()` |
| `DATABASE()` | システム | `'main'` | `CURRENT_DATABASE()` |
| `FOUND_ROWS()` | システム | WPPackWpdb でインターセプト | 同左 |
| `FIELD(val, 'a', 'b')` | 制御 | `CASE WHEN val='a' THEN 1 ... END` | 同左 |
| `CONVERT(val, type)` | 型 | `CAST(val AS type)` | 同左 |
| `CAST(x AS CHAR)` | 型 | `CAST(x AS TEXT)` | 同左 |
| `CAST(x AS BINARY)` | 型 | `CAST(x AS BLOB)` | `CAST(x AS TEXT)` |
| `ISNULL(x)` | 比較 | `(x IS NULL)` | 同左 |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | 抽出 | UDF（MySQL の全モード） | モードごとの計算式（モード 3 は `EXTRACT(WEEK FROM d)`）。`WEEK` のモード 2・6・7 と `YEARWEEK` のモード 4〜7 は **UnsupportedFeatureException** |
| `LOG(x)` / `LOG(b, x)` | 数学 | UDF の `LOG(x)` / `LOG(x) / LOG(b)` | `LN(x)` / `LOG(b::numeric, x::numeric)` |
| `MD5(s)` | 暗号 | UDF | ネイティブ |
| `UNHEX(hex)` | 変換 | UDF (`hex2bin`) | `decode(hex, 'hex')` |
| `TO_BASE64(s)` / `FROM_BASE64(s)` | 変換 | UDF | `encode/decode(s, 'base64')` |
| `INET_ATON(ip)` / `INET_NTOA(n)` | ネットワーク | UDF | `inet` 型演算 |
| `GET_LOCK` / `RELEASE_LOCK` | ロック | UDF（`_wppack_locks` テーブル） | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| `IS_FREE_LOCK` | ロック | UDF（`_wppack_locks` テーブル） | advisory lock 取得試行+即解放 |
| `LOCALTIME()` / `LOCALTIMESTAMP()` | 日時 | `datetime('now')`（括弧なしも同じ） | `NOW()` と同じ。括弧なしの `LOCALTIME` は変換しないので、PostgreSQL では時刻だけになる |
| `REGEXP` | 演算子 | そのまま（UDF） | `~*`（REGEXP BINARY → `~`） |
| `STR_TO_DATE(s, fmt)` | 日時 | `date(s)` / `datetime(s)`（書式は使わない。`2024-01-31` のような ISO の形以外は `NULL`） | `to_date(s, fmt)` / `to_timestamp(s, fmt)::timestamp` |
| `DAYNAME(d)` | 日時 | `CASE CAST(strftime('%w', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMDay')` |
| `MONTHNAME(d)` | 日時 | `CASE CAST(strftime('%m', d) AS INTEGER) ... END` | `TO_CHAR(d, 'FMMonth')` |
| `QUARTER(d)` | 日時 | `(CAST(strftime('%m', d) AS INTEGER) - 1) / 3 + 1` | `EXTRACT(QUARTER FROM d)` |
| `LAST_DAY(d)` | 日時 | `date(d, 'start of month', '+1 month', '-1 day')` | `(DATE_TRUNC('month', d) + INTERVAL '1 month - 1 day')::date` |
| `MAKEDATE(y, doy)` | 日時 | `date(y \|\| '-01-01', (doy - 1) \|\| ' days')` | `MAKE_DATE(y, 1, 1) + doy - 1` |
| `PERIOD_ADD(p, n)` | 日時 | 整数月演算 | 整数月演算 |
| `PERIOD_DIFF(p1, p2)` | 日時 | 整数月演算 | 整数月演算 |
| `TIME_TO_SEC(t)` | 日時 | substring 分解 | `EXTRACT(EPOCH FROM t::interval)::int` |
| `SEC_TO_TIME(n)` | 日時 | `printf('%02d:%02d:%02d', ...)` | `to_char(n * interval '1 second', 'HH24:MI:SS')` |
| `SUBSTRING_INDEX(s, d, n)` | 文字列 | UDF（負の `n` にも対応） | `ARRAY_TO_STRING((STRING_TO_ARRAY(s, d))[1:n], d)`。負の `n` にも対応 |
| `FIND_IN_SET(x, csv)` | 文字列 | UDF（大文字と小文字を区別しない） | `COALESCE(array_position(string_to_array(csv, ','), x::text), 0)` |
| `SPACE(n)` | 文字列 | `replace(hex(zeroblob(n)), '00', ' ')` | `repeat(' ', n)` |
| `LPAD(s, n, pad)` | 文字列 | zeroblob ベース emulation | そのまま (native `lpad`) |
| `RPAD(s, n, pad)` | 文字列 | zeroblob ベース emulation | そのまま (native `rpad`) |
| `CONVERT(x USING charset)` | 文字列 | inner expr のみ (no-op) | `(expr)::text` |
| `JSON_EXTRACT(col, '$.a.b')` | JSON | そのまま (SQLite json1)。JSON を返す関数の結果は MySQL の書き方（`, ` と `: `、キーの順）にそろえる | `(col::jsonb #> '{a,b}')` |
| `LENGTH(s)` | 文字列 | `length(CAST(s AS BLOB))`（バイト数） | `OCTET_LENGTH(s)`（MySQL と同じくバイト数） |
| `a <=> b` | 演算子 | `a IS b` | `a IS NOT DISTINCT FROM b` |
| `a / b` | 演算子 | `a * 1.0 / b`（整数でも小数になる） | `a * 1.0 / NULLIF(b, 0)`（整数でも小数になり、0 で割ると `NULL`） |
| `FULLTEXT MATCH AGAINST` | 全文 | **UnsupportedFeatureException** | **UnsupportedFeatureException** |
| `TIMESTAMPDIFF(unit, a, b)` | 日時 | UDF | `EXTRACT(EPOCH ...)` か `AGE()` の計算式 |
| `CONVERT_TZ(d, from, to)` | 日時 | UDF | `d::timestamp AT TIME ZONE from AT TIME ZONE to` |
| `SHA2(s, n)` | 暗号 | UDF | `ENCODE(SHA256(...), 'hex')` など |
| `UUID()` | システム | — | `GEN_RANDOM_UUID()::text` |
| `ST_*` / `GeomFromText` 等 | 空間 | **UnsupportedFeatureException** | pass-through (PostGIS が前提) |

### 文レベル変換

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `INSERT IGNORE INTO` | `INSERT OR IGNORE INTO` | `INSERT ... ON CONFLICT DO NOTHING` |
| `REPLACE INTO` | `INSERT OR REPLACE INTO`（`RETURNING` 付き） | `INSERT ... ON CONFLICT (ユニークキー) DO UPDATE SET`。指定のないカラムは `DEFAULT` に戻す |
| `VALUES(col)` (ODKU 内) | `excluded.col` | 同左 |
| `LIMIT offset, count` | `LIMIT count OFFSET offset` | `OFFSET offset LIMIT count` |
| `FOR UPDATE` | 除去 | そのまま |
| `INSERT t`、`REPLACE t`（`INTO` なし） | `INTO` を補う | 同左 |
| `START TRANSACTION` | `BEGIN` | `BEGIN` |
| `SAVEPOINT` / `RELEASE SAVEPOINT` / `ROLLBACK TO` | そのまま | 名前を小文字にして引用符で囲む（MySQL は大文字と小文字を区別しない） |
| `TRUNCATE TABLE t` | `DELETE FROM t` + sqlite_sequence リセット | `TRUNCATE ... RESTART IDENTITY` |
| `SQL_CALC_FOUND_ROWS` | 除去（WPPackWpdb でカウント保存） | 同左 |
| `UPDATE/DELETE ... [ORDER BY ...] LIMIT N` | `rowid IN (SELECT rowid ... ORDER BY ... LIMIT N)`。`LIMIT` のない `ORDER BY` は除去 | `主キー IN (SELECT 主キー ... ORDER BY ... LIMIT N)`（主キーが分からなければ `ctid`）。`LIMIT` のない `ORDER BY` は除去 |
| `LOW_PRIORITY` / `DELAYED` | 除去 | 除去 |
| `ALTER TABLE ADD INDEX` | `CREATE INDEX` | `CREATE INDEX` |
| `ALTER TABLE DROP INDEX` | `DROP INDEX IF EXISTS` | `DROP CONSTRAINT IF EXISTS` と `DROP INDEX IF EXISTS` |
| `AS 'alias'` (PgSQL) | そのまま | `AS "alias"` |
| `COUNT(*) ... ORDER BY` (PgSQL) | そのまま | `GROUP BY` も `LIMIT` もなければ ORDER BY を除去 |
| `INSERT ... SET col=val` | `INSERT ... VALUES(...)` | 同左 |
| `GROUP BY x WITH ROLLUP` | 式が 1 つなら、合計の行を `UNION ALL` で足す | `GROUP BY ROLLUP (x)` |
| `RENAME TABLE a TO b` | `ALTER TABLE a RENAME TO b`。型のキャッシュとインデックスの名前も移す | `ALTER TABLE ... RENAME TO` |
| `(SELECT ...) UNION (SELECT ...)` | 括弧を外す | そのまま |
| `SET c = (@n := @n + 1)` と `ORDER BY` | `ROW_NUMBER() OVER (ORDER BY ...)` | 同左 |
| `DELETE JOIN` | `rowid IN (SELECT ... 元の JOIN ...)`。同じテーブルの複数の別名は `WITH`、別のテーブルからの削除は一時テーブルに rowid を集めてから 1 テーブルずつ削除 | `主キー IN (SELECT ... 元の JOIN ...)`。複数テーブルからの削除は CTE |
| `UPDATE JOIN` / `UPDATE a, b` | `UPDATE ... FROM (SELECT rowid, 値 ... 元の JOIN ...)`。更新できるのは 1 テーブル | `UPDATE ... FROM (SELECT ... 元の JOIN ...)`。更新できるのは 1 テーブル |
| `CONVERT(val, type)` | `CAST(val AS type)` | 同左 |
| `COLLATE clause` | `_bin` / `_cs` は `COLLATE BINARY`、`_ci` は `COLLATE NOCASE`、ほかは除去 | 除去 |
| `@@SESSION.sql_mode` 等 | 変数名に応じたデフォルト値 | 同左 |
| `IN ()` (空) | `IN (NULL)` | 同左 |
| `LIKE` | `LIKE ... ESCAPE` | `::text ILIKE` |
| `LIKE BINARY` | `GLOB` | `::text LIKE` |
| `LOG(x)` | UDF（`LOG(x)`） | `LN(x)`（MySQL LOG = 自然対数） |
| `LOG(b, x)` | `LOG(x) / LOG(b)` | `LOG(b, x)` |
| `ON DUPLICATE KEY UPDATE` | `ON CONFLICT DO UPDATE SET`。`INSERT ... SELECT` には `WHERE true` を付ける。行の別名（`AS new`）は `excluded` | `ON CONFLICT (ユニークキー) DO UPDATE SET` |
| `SELECT DISTINCT a ... ORDER BY b` | — | `SELECT a ... GROUP BY 1 ORDER BY MIN(b)`（`DESC` なら `MAX(b)`） |
| `GROUP BY` にないカラム | そのまま | `(ARRAY_AGG(col))[1]`。`ORDER BY` では `MIN` / `MAX` |
| `GROUP BY` のない `HAVING` | `GROUP BY 1` を補う | サブクエリの外側の `WHERE` |
| `HAVING` と `ORDER BY` の式にある別名 | そのまま。`GROUP BY` の名前は、同じ名前のカラムがあっても別名を優先する | 元の式に置き換える |
| `col + 0`、`CAST(col AS SIGNED)` | そのまま | 文字列の先頭にある数値を取り出す（数値でなければ 0） |
| `'0000-00-00 00:00:00'` | そのまま（TEXT） | `'0001-01-01 00:00:00'` |
| `'datetime' ISO 8601` | `'datetime' 正規化` | そのまま |

### DDL 変換

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `BIGINT(N) UNSIGNED` | `INTEGER` | `BIGINT` |
| `INT(N)` / `INT UNSIGNED` | `INTEGER` | `INTEGER` / `BIGINT` |
| `TINYINT(N)` / `BOOLEAN` | `INTEGER` | `SMALLINT`（`TRUE` / `FALSE` は 1 / 0） |
| `YEAR` | `TEXT` | `SMALLINT` |
| `VARCHAR(N)` | `TEXT COLLATE NOCASE`（`_bin` の照合順序なら `TEXT`） | `VARCHAR(N)` |
| `TEXT` / `LONGTEXT` | `TEXT COLLATE NOCASE`（`_bin` の照合順序なら `TEXT`） | `TEXT` |
| `DATETIME(n)` / `TIMESTAMP(n)` | `TEXT` | `TIMESTAMP(n)`（省略時は 0） |
| `LONGBLOB` | `BLOB` | `BYTEA` |
| `JSON` | `TEXT` | `JSONB` |
| `ENUM(...)` | `TEXT COLLATE NOCASE` | `TEXT` |
| `FLOAT` / `DOUBLE` | `REAL` | `REAL` / `DOUBLE PRECISION` |
| `DECIMAL(N,M)` | `REAL` | `DECIMAL(N,M)` |
| `AUTO_INCREMENT` | `AUTOINCREMENT`。テーブルの `AUTO_INCREMENT=n` は `sqlite_sequence` に書く | `GENERATED BY DEFAULT AS IDENTITY` |
| `UNIQUE KEY` | `CREATE UNIQUE INDEX IF NOT EXISTS` に分離 | `UNIQUE` 制約 |
| `FOREIGN KEY` | 制約は作らない。カラムのインデックスだけを作る | 制約として残し、カラムのインデックスも作る |
| `CHECK` | 作らない | 制約として残す |
| `FULLTEXT KEY` | 通常のインデックス | 作らない |
| `CREATE TEMPORARY TABLE` / `DROP TEMPORARY TABLE` | 通常のテーブル（接続を閉じても残る） / `DROP TABLE` | 一時テーブル / `DROP TABLE pg_temp."t"` |
| `CREATE TABLE ... AS SELECT` | そのまま | `CREATE TABLE ... AS` |
| `CREATE TABLE ... LIKE` | 変換しない（SQL エラーになる） | `(LIKE ... INCLUDING ALL)` |
| `ON UPDATE CURRENT_TIMESTAMP` | SQLite トリガー生成 | PgSQL トリガー関数 + トリガー生成 |
| `ENGINE=...` / `CHARSET=...` / `COLLATE=...` | 除去 | 除去 |
| `PRIMARY KEY (col)` + `AUTOINCREMENT` | 同一行にマージ | N/A |
| `ALTER TABLE ADD COLUMN` | `NOT NULL` でデフォルトがなければ型ごとの値（`0`、`''`）をデフォルトにする | そのまま。`NOT NULL` でデフォルトがなければ、型ごとの値で既存の行を埋めてからデフォルトを外す |
| `ALTER TABLE ALTER COLUMN ... SET / DROP DEFAULT` | 無視 | そのまま |
| `ALTER TABLE DROP COLUMN` | パススルー（SQLite 3.35.0+） | パススルー |
| `ALTER TABLE MODIFY COLUMN` | 型のキャッシュだけを書き換える（動的型付け） | 型・`NOT NULL`・デフォルト値・identity のうち今と違うもの |
| `ALTER TABLE CHANGE COLUMN`（リネーム）| `RENAME COLUMN`（3.25.0+）| 型・`NOT NULL`・デフォルト値・identity のうち今と違うもの + `RENAME COLUMN` |
| `ALTER TABLE CHANGE COLUMN`（同名）| 型のキャッシュだけを書き換える | 型・`NOT NULL`・デフォルト値・identity のうち今と違うもの |
| `KEY name (col)` (インライン) | `CREATE INDEX IF NOT EXISTS` に分離 | `CREATE INDEX IF NOT EXISTS` に分離 |
| `ALTER TABLE ADD [UNIQUE] INDEX` | `CREATE [UNIQUE] INDEX` | `CREATE [UNIQUE] INDEX` |
| 1 つの `ALTER TABLE` の複数の操作 | 操作ごとの文に分ける。SQLite にない操作は `UnsupportedFeatureException` | 同左 |
| `IF NOT EXISTS` | 保持 | 保持 |
| `DEFAULT '0000-00-00 ...'` (DDL) | そのまま（TEXT） | `'0001-01-01 00:00:00'` に変換 |
| 識別子ケース | そのまま | そのまま（引用符で囲んで保持する） |
| MySQL データ型キャッシュ | `_mysql_data_types_cache` テーブル | N/A |

### エンジン固有の重要な変換仕様

#### KEY/INDEX の CREATE INDEX 分離

MySQL の `CREATE TABLE` ではインライン `KEY` を使ってインデックスを定義できるが、SQLite と PostgreSQL はこの構文をサポートしない。

```sql
-- MySQL（元の WordPress DDL）
CREATE TABLE wp_posts (
  ID bigint(20) unsigned NOT NULL auto_increment,
  post_title text NOT NULL,
  post_status varchar(20) NOT NULL,
  post_type varchar(20) NOT NULL,
  PRIMARY KEY (ID),
  KEY post_status (post_status),          -- ← MySQL 固有構文
  KEY type_status (post_type, post_status)
);

-- PostgreSQL（変換後）。SQLite では名前が "wp_posts__post_status" になる
CREATE TABLE "wp_posts" (..., PRIMARY KEY ("ID"));
CREATE INDEX IF NOT EXISTS "wp_posts_post_status" ON "wp_posts" ("post_status");
CREATE INDEX IF NOT EXISTS "wp_posts_type_status" ON "wp_posts" ("post_type", "post_status");
```

`PRIMARY KEY` はインラインに残し、通常の `KEY`/`INDEX` は `CREATE INDEX` 文に分離する。`UNIQUE KEY` は、PostgreSQL ではインラインの制約、SQLite では `CREATE UNIQUE INDEX` 文になる。

インデックス名は MySQL ではテーブルごと、PostgreSQL ではスキーマごとに一意でなければならない（WordPress では `meta_key` が 4 つのテーブルにある）。そのため PostgreSQL では `<テーブル名>_<キー名>`、SQLite では `<テーブル名>__<キー名>` という名前で作り、`SHOW INDEX` では接頭辞を外して返す。テーブル名を変えると、インデックス名も変える。SQLite は MySQL のキー名とインデックス名の対応を `_mysql_data_types_cache` に記録し、`ALTER TABLE ... DROP INDEX` と `SHOW INDEX` で使う。

MySQL のプレフィックス長 `(col(191))` は SQLite では無視される。PostgreSQL では `TEXT` のカラムなら `left(col, 191)` のインデックスになり、`VARCHAR` ならカラム全体のインデックスになる。

#### PostgreSQL の識別子ケース正規化

PostgreSQL はクォートなし識別子を**小文字に正規化**する。一方、ダブルクォート付き識別子は大文字小文字を**そのまま保持**する。

```sql
-- クォートなし: PostgreSQL は id に正規化
SELECT * FROM wp_posts WHERE ID = 1;  → 内部で id として扱う

-- ダブルクォート: そのまま保持
SELECT * FROM wp_posts WHERE "ID" = 1;  → 大文字の ID を検索
```

WordPress は `ID`（大文字）をクォートなしで使用する。DDL で `"ID"` として作成すると、クエリの `ID`（→ `id`）と一致しない。

**解決策:** DDL は識別子をそのまま保持し、クエリでは大文字を含むクォートなし識別子にダブルクォートを付ける。

```sql
CREATE TABLE "wp_posts" ("ID" BIGINT GENERATED BY DEFAULT AS IDENTITY, ...);
SELECT * FROM wp_posts WHERE "ID" = 1;
```

#### 文字列とエスケープ

プラグインが組み立てる SQL は、エンジンによらず MySQL の書き方である。`esc_sql()`（`$wpdb->_real_escape()`）は `\` を `\\` に、`'` を `\'` にする。トランスレータはリテラルを MySQL の規則で読み、値を変えずにエンジンの書き方に直す。

```sql
-- MySQL（値は c:\dir\ と it's）
SELECT 'c:\\dir\\', 'it\'s'

-- PostgreSQL（変換後）
SELECT E'c:\\dir\\', 'it''s'

-- SQLite（変換後）。\ を含む値は 16 進数で書く
SELECT CAST(x'633a5c6469725c' AS TEXT), 'it''s'
```

エンジン側の規則（`pg_escape_string()` など）で値をエスケープしてはならない。`\` で終わる値がそのまま残り、MySQL の規則ではそこで文字列が閉じないため、続く値が SQL として読まれる。

`$wpdb->prepare()` は WordPress の `wpdb` と同じ SQL の文字列を返す。`$wpdb->query()` は変換の前に同じ規則で SQL を読み、値になっている文字列（比較の相手、`IN` のリスト、代入、`VALUES`）を `?` に置き換え、ドライバのプリペアドステートメントにバインドする（`LiteralBinder`）。次のものは SQL の中に残る。

- 数値（`%d` と `%f` の値を含む）、空文字列、関数の引数の文字列
- `SELECT` の選択リストと、`GROUP BY`、`HAVING`、`ORDER BY` の中の文字列
- `?` か変数（`@a`、`@@sql_mode`）を含む文のすべての値

`$wpdb->insert()`、`update()`、`replace()`、`delete()` は値を直接バインドする。

引用符か `?` を含むコメントと、MySQL にしかない `#` と `/*! ... */` のコメントは、変換時に空白になる。

#### LIKE のエスケープ

MySQL と PostgreSQL の `LIKE` は `\` をエスケープ文字とするので、PostgreSQL には `ESCAPE` を付けない。SQLite にはエスケープ文字がないため、`ESCAPE` を付ける。既存の `ESCAPE` 句がある場合は二重に付けない。

PostgreSQL では、MySQL の既定の照合順序に合わせて大文字と小文字を区別しない `ILIKE` を使う。日付や数値のカラムにも使えるように、左辺は `::text` にする（`post_date LIKE '2024-0%'`）。

#### 条件と数値

MySQL の条件は数値であり、数値はそのまま条件になる。PostgreSQL では次のように変換する。

| MySQL | PostgreSQL |
|-------|------------|
| `WHERE n`、`NOT n`、`IF(n, ...)` | `n::text ~ '...'`（0 でない数値で始まるかを正規表現で調べる） |
| `SUM(status = 'publish')` | `SUM((status = 'publish')::int)` |
| `meta_value > 9`、`SUM(meta_value)` | 文字列の先頭にある数値（なければ 0）で計算する |
| `posts.ID = meta.meta_value`、`ID IN (SELECT meta_value ...)` | `meta_value` を相手のカラムの型（整数、小数、日時）で読む |
| `COALESCE(MAX(meta_value), 0)`、`IF(a = '', '', b - 1)` | 文字列と数値が混ざる選択は、どちらも文字列にする |
| `DATE_FORMAT(d, '%H.%i') >= 9.3` | `TO_CHAR(d, 'HH24.MI')::numeric >= 9.3`（`WP_Date_Query` の時刻） |

#### プラグインの SQL に合わせた変換

利用者の多いプラグイン 470 種類の SQL を調べ、MySQL で動いて PostgreSQL で動かなかったものに対応した。同じ形の SQL を `src/Component/Database/tests/Fixtures/plugin-queries.php` に置き、MySQL 8.4 の結果と比べている。

| MySQL | PostgreSQL | 使っているプラグインの例 |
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
| `SELECT COUNT(*)`（別名なし） | `COUNT(*) AS "COUNT(*)"`。`$row['COUNT(*)']` で読める。63 バイトを超える式とプレースホルダーを含む式には付けない | LearnPress、GiveWP |
| `INSERT` で省いた、デフォルトのない `NOT NULL` カラム | 型ごとの値（`0`、`''`、ゼロ日付）を補う。MySQL の非 strict モードと同じ | Smash Balloon |
| `commentmeta m JOIN comments c USING(comment_id)` | `ON m."comment_id" = c."comment_ID"` | Akismet |
| `users AS user`、`codes AS do` | `users AS "user"`、`codes AS "do"` | Tutor LMS、Paid Memberships Pro |
| `SELECT a.*, COUNT(*) ... GROUP BY b` | グループの 1 行の値 | Tutor LMS、WPvivid |
| `CONVERT_TZ(d, '+00:00', @@global.time_zone)` | `d AT TIME ZONE ... AT TIME ZONE ...` | Paid Memberships Pro |
| `SUM(total)`（`total` は文字列） | 先頭の数値を読んで合計 | Paid Memberships Pro |
| `COUNT(DISTINCT a, b)` | `COUNT(DISTINCT (a, b))`。NULL を含む行は数えない | Smash Balloon |
| `option_value < UNIX_TIMESTAMP()`、`SUBSTRING_INDEX(...) + 0` | 先頭の数値を読んで比較・計算 | WP-Optimize、ProfilePress |
| `JSON_SET(...)`、`COALESCE(JSON_EXTRACT(...), 0)` | `JSONB_SET(...)`、数値として読む | Forminator |
| `JSON_EXTRACT(args, '$.n') = 1`、`... = 'red'` | `= TO_JSONB(1)`、`= TO_JSONB('red'::text)` | Action Scheduler |
| `INSERT(s, pos, len, t)`、`SET a = (@i := @i + 1) ORDER BY b` | `OVERLAY(...)`、`ROW_NUMBER()` | Photo Gallery |
| `IS_USED_LOCK(name)` | `pg_locks` を読む | MainWP、Duplicator |
| サブクエリの中の `HAVING total > 0`（`total` は別名）、`GROUP BY` されないカラム | 外側の `SELECT` と同じように書き換える | WP ERP、Facebook for WooCommerce、Download Monitor |
| `GROUP BY` した行の相関サブクエリが、グループにしていない外側のカラムを読む | `(ARRAY_AGG(...))[1]` で包む | Dokan、WP ERP |
| `GROUP BY form_id`（テーブルのカラムでもあり、別名でもある） | テーブルのカラムとしてグループにする。MySQL と PostgreSQL の解釈に合わせる | Formidable Forms |
| `meta_value + 0.00`、`a.meta_value - b.meta_value`、`COALESCE(NULLIF(meta_value, ''), 0) + 0` | 先頭の数値を読んで計算 | WP-PostRatings、LifterLMS、WP Travel Engine |
| `meta_value < NOW()`、`meta_value >= UNIX_TIMESTAMP(NOW() - INTERVAL 1 DAY)` | 日時の書式の文字列として比べる（日時でない値はゼロ日付）、または先頭の数値で比べる | Event Tickets、Defender |
| `JSON_VALID()`、`JSON_CONTAINS()`、`JSON_OBJECTAGG()` | `PG_INPUT_IS_VALID(..., 'jsonb')`、`@>`、`JSONB_OBJECT_AGG()` | Advanced Database Cleaner、FiboSearch、CartFlows |
| `MAX(p.ID IS NOT NULL)`、`CASE ... ELSE (LENGTH(a) > 0) END` | 条件を 0 / 1 の数にする。文字列の結果と並ぶときは文字列にする | WP Recipe Maker、FooGallery |
| `GROUP BY type WITH ROLLUP` | `GROUP BY ROLLUP (type)`。`ORDER BY` がなければ、合計の行を MySQL と同じ位置に並べる | Defender |
| `order.order_id`、`SELECT start, end`、`DISTINCT` と `ORDER BY year` | 引用符で囲む。`DISTINCT` の並び替えに別名を使える | Dokan、WP ERP、Statify |
| `FROM a AS m, b AS posts` の `posts.id` | カンマで並べたテーブルの別名も解決する | Product Feed PRO |
| プラグインのテーブルの `id`（カラムは `ID`） | `"ID"` | Download Monitor |
| `CHAR(n)` カラムの値 | 読むときに末尾の空白を除く（MySQL と同じ） | LifterLMS |
| `flag = ''`（`flag` は数値） | `flag = 0` | wpDataTables |
| `COALESCE(NULLIF(uid, 0), ip)`（数値と文字列のカラム） | どちらも文字列にする | Download Manager |
| `SUBSTRING_INDEX(...) IN (SELECT ID ...)` | 先頭の数値を読んで比べる | WP Travel Engine |
| `COALESCE((SELECT m.meta_value ...), u.user_registered)` | どちらも文字列にする | LifterLMS |
| `meta_value AS order_id` を選ぶサブクエリの `order_id = orders.ID`、`expiry_date <= 1` | 型の分からないカラムを先頭の数値で読む | LifterLMS、Cart Abandonment Recovery |
| `COUNT(*) + 1`、`(a = b)`、`1.5`、`NULL`（別名なし） | 書かれたとおりの列名を付ける | Breeze、myCRED |
| `SHOW GLOBAL STATUS`、`@@hostname`、`@@port`、`information_schema.COLLATION_CHARACTER_SET_APPLICABILITY` | 実行中のスレッドは 1 と答える。サーバーのアドレスとポート。`utf8mb4` の照合順序 | Contextual Related Posts、WP Staging、WP Activity Log、Real Cookie Banner |
| `UPDATE t SET n = LAST_INSERT_ID(n + 1)` のあと `SELECT LAST_INSERT_ID()` | 値をセッションの設定 `wppack.last_insert_id` に持つ。あとの `INSERT` が ID を作れば、そちらを返す | Slimstat、Forminator |
| `REPLACE(type, 'a', 1)` | 数値を文字列にして置き換える | Quiz and Survey Master |
| `JSON_REMOVE(doc, '$[0]', '$.a')` | `(doc::jsonb #- '{0}' #- '{a}')::text` | Hummingbird |
| `FROM ((SELECT ...) AS a, (SELECT ...) AS b)` | 括弧を外す | Hummingbird |
| `... LEFT JOIN ... FOR UPDATE` | `FOR UPDATE OF` 最初のテーブル。LEFT JOIN で欠けうる行はロックしない | Featured Image from URL |
| `information_schema.PROCESSLIST`、`SHOW PROCESSLIST` | `pg_stat_activity` のこのデータベースへの接続 | Backup Migration |
| `VALUES (NULLIF(?, ''))`（日時や数値のカラム） | カラムの型に変換する | Easy MCP AI |
| `SELECT @n := 0` のあとの `UPDATE t SET t.pos = (@n := @n + 1) ... ORDER BY FIELD(ID, ...)` | 値だけを返す。`ROW_NUMBER()`。プレースホルダの順序は保つ | Enhanced Media Library |
| `p.id`（カラムは `ID`）と `meta_value` の比較 | 大文字と小文字を区別せずにカラムの型を探す | Featured Image from URL |
| `CRC32(s)` | `MD5` から作る 32 ビットの数。同じ文字列なら同じ値だが、MySQL の `CRC32` とは値が違う | Advanced Database Cleaner |

#### SQLite でプラグインの SQL に合わせた変換

同じフィクスチャ（`plugin-queries.php` と `mysql-results.php`）を SQLite でも実行し、MySQL 8.4 と同じ結果になることを確かめている。

| MySQL | SQLite |
|-------|--------|
| `meta_value > 9`、`meta_value IN (1, 2)`、`meta_value BETWEEN 1 AND 5` | 文字列のカラムを `CAST(col AS NUMERIC)` にして数として比べる |
| `meta_value < NOW()`、`post_date >= DATE_SUB(...)` | 文字列のカラムを `_WPPACK_DATETIME(col)` にして日時として比べる |
| `post_date > 20231231`、`d BETWEEN 230101 AND 20231231235959`（日付・日時のカラム） | 数値を日時（`'2023-12-31 00:00:00'`）に直し、`_WPPACK_DATETIME(col)` と日時として比べる。`0` はゼロ日付。日付にならない数値とは、カラムを `20231231235959` の形の数にして比べる |
| `x + INTERVAL n unit` | `DATE_ADD(x, INTERVAL n unit)`。文字列リテラル・引用符付きの識別子・コメントの中は書き換えない |
| `DELETE a, b FROM a JOIN b ...` | 対象の行を一時テーブルに集めてから各テーブルを `DELETE` する。ドライバーがセーブポイントの中で 1 つの文として実行し、失敗すればすべて戻す。一時テーブルは必ず削除する。影響行数は MySQL と同じく全テーブルで削除した行の合計 |
| `flag = 'abc'`（`flag` は数値） | 文字列を数に直して比べる |
| `p.id`（カラムは `ID`）、`COUNT(*)`、`(a = b)` | 結果のカラム名を MySQL と同じく書かれたとおりにする |
| `a / b`、`a DIV b`、`a MOD b` | `a * 1.0 / b`、整数の割り算、`%` |
| `!a`、`a && b`、`a \|\| b`、`a <=> b` | `NOT a`、`AND`、`OR`、`IS` |
| `@@sql_mode` などのシステム変数 | 値のリテラル |
| `INSERT` で省いた、デフォルトのない `NOT NULL` カラム | 型ごとの値（`0`、`''`、ゼロ日付）を補う |
| `AUTO_INCREMENT` カラムへの `0` / `'0'` | `NULL`（新しい ID を作る） |
| NUL バイトやバックスラッシュを含む文字列（シリアライズしたオブジェクトなど） | `CAST(x'...' AS TEXT)` |
| `INSERT` / `REPLACE` | `RETURNING` で作った ID を返す（SQLite 3.35 以降） |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` など | `sqlite_master` と `pragma_*` から作るサブクエリ |

結果の値は MySQL と同じく文字列で返す（`NULL` は `NULL`）。浮動小数点数はそのまま `REAL` としてバインドする。

トランザクション内の文が失敗したときは、MySQL と同じくその文だけを取り消し、トランザクションは続く（あとの `COMMIT` はそれまでの文を保存する）。SQLite 自身がトランザクション全体をロールバックしたとき（`ON CONFLICT ROLLBACK`、ディスクの空き不足など）は、失敗した文の例外にそのことを書き、あとの `COMMIT` は例外を投げる。

#### SQLite で変換できないもの

- `WITH ROLLUP` は `GROUP BY` の式が 1 つで、`HAVING`、`ORDER BY`、`LIMIT` がないときだけ変換する。それ以外は `UnsupportedFeatureException` になる
- `GROUP_CONCAT(... ORDER BY ...)` は SQLite 3.44 以降、`RETURNING` は 3.35 以降、`DROP COLUMN` は 3.35 以降が必要
- `Connection` でバインドした数値と文字列カラムの比較は、文字列としての比較になる。`$wpdb->prepare()` の `%d` は SQL の中に数値として書かれるので、数として比べる
- 数として比べるために `CAST` したカラムでは、インデックスを使わない
- 文字列の `=` と `ORDER BY` が大文字と小文字を区別しないのは ASCII の文字だけ（`COLLATE NOCASE`）
- 複数のテーブルを同時に更新する `UPDATE` は `UnsupportedFeatureException` になる
- `NOW()` などの現在時刻は UTC
- `RAND()` は 0〜1 の小数ではなく 64 ビットの整数を返す
- `STR_TO_DATE()` は書式を使わず、ISO の形でない日付は `NULL` になる
- `JSON_UNQUOTE()`、`EXTRACT(unit FROM d)`、`UUID()`、`CRC32()`、`TO_DAYS()`、`REGEXP_REPLACE()`、`SLEEP()` は変換せず、SQL エラーになる。`TIMEDIFF()` は SQLite の関数がそのまま動き、MySQL とは違う書式で返す
- `LOCK IN SHARE MODE`、`CREATE TABLE ... LIKE`、`CREATE INDEX` のプレフィックス長（`a(10)`）、`DROP INDEX i ON t` は変換せず、SQL エラーになる。インデックスの操作には `ALTER TABLE ... ADD INDEX` / `DROP INDEX` を使う
- `SELECT` の選択リストで `COLLATE` と別名を一緒に使うと（`SELECT a COLLATE utf8mb4_bin AS x`）、SQL エラーになる
- `CREATE TEMPORARY TABLE` は通常のテーブルを作る
- `JSON_EXTRACT()` は SQLite の `json_extract()` のままで、文字列は引用符なしで返す
- `FULLTEXT` の `MATCH ... AGAINST` と空間関数は `UnsupportedFeatureException` になる

#### PostgreSQL DDL のゼロ日付変換

MySQL のゼロ日付 `'0000-00-00 00:00:00'` は PostgreSQL の `TIMESTAMP` 型では無効。DDL の `DEFAULT` 句でゼロ日付が使用されている場合、`'0001-01-01 00:00:00'` に変換する。

```sql
-- MySQL DDL
post_date datetime NOT NULL DEFAULT '0000-00-00 00:00:00'

-- PostgreSQL DDL（変換後）
"post_date" TIMESTAMP(0) NOT NULL DEFAULT '0001-01-01 00:00:00'
```

DML のリテラルとバインドする値も同じように変換し、結果を読むときに `'0000-00-00 00:00:00'` へ戻す。Data API のドライバは結果を戻さない。

#### PostgreSQL LOG() の意味差異

MySQL と PostgreSQL で `LOG()` の意味が異なる:

| 関数 | MySQL | PostgreSQL |
|------|-------|-----------|
| `LOG(x)` | 自然対数 (ln) | 常用対数 (log₁₀) |
| `LOG(b, x)` | 底 b の対数 | 底 b の対数 |

1引数の `LOG(x)` は `LN(x)` に変換し、2引数の `LOG(b, x)` は引数を `numeric` にするだけで、意味は同じ。SQLite では 1 引数の `LOG(x)` を UDF で自然対数にし、2 引数は `LOG(x) / LOG(b)` に変換する。

#### ON DUPLICATE KEY UPDATE の conflict target

PostgreSQL の `ON CONFLICT DO UPDATE SET` には対象のユニークキーを 1 つ指定する（MySQL はどのキーで衝突しても更新する）。トランスレータはテーブルの定義を読み、INSERT が値を与えるカラムだけでできたユニークキーを選ぶ。候補が複数あれば、更新されないもの、次に主キーを優先する。ユニークキーがないテーブルでは、ただの `INSERT` になる。

```sql
-- MySQL（WordPress の upsert はキーのカラムも更新する）
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON DUPLICATE KEY UPDATE option_name = VALUES(option_name), option_value = VALUES(option_value)

-- PostgreSQL（変換後）
INSERT INTO wp_options (option_name, option_value) VALUES (...)
  ON CONFLICT ("option_name") DO UPDATE SET option_name = excluded.option_name, option_value = excluded.option_value
  RETURNING "wp_options"."option_id" AS "_wppack_insert_id"
```

ドライバなしで作ったトランスレータは定義を読めないので、INSERT するカラムから更新するカラムを除いたものをキーとみなす。残るカラムがなければ `ON CONFLICT DO NOTHING` になる。

定義はプロセスの間キャッシュし、トランスレータがスキーマ変更の文を変換するたびに捨てる。別のプロセスがスキーマを変えうる常駐プロセスでは `invalidateConstraintCache()` を呼ぶ。

#### insert_id

ドライバが定義を読めるテーブルへの `INSERT` と `REPLACE` には `RETURNING` を付け、ドライバがその値を `lastInsertId()` で返す。`lastval()` と違い、ID を明示した場合はその ID、ID のないテーブルでは 0 になる。`AUTO_INCREMENT` カラムの `NULL` と `0` は `DEFAULT` に置き換える。

#### 変換できないもの

- 二重引用符の文字列（`"publish"`）は `$wpdb` では文字列、`Connection` では識別子として扱う。スキーマ操作の文では `$wpdb` でも識別子になる
- `=`、`IN`、`ORDER BY`、`GROUP BY`、ユニークキーは、PostgreSQL では大文字と小文字を区別する（`LIKE` と `REGEXP` は区別しない）
- PostgreSQL の文字列のカラムには NUL バイトを保存できない。PHP は、private や protected のプロパティを持つオブジェクトをシリアライズした値に NUL バイトを書き込む。ドライバとトランスレータはこれを `U+FDD0` と `0` に置き換えて保存し、ドライバが読むときに NUL バイトに戻す（`U+FDD0` 自体は `U+FDD0` と `1` として保存する）。ほかのクライアントからは保存した形のまま見え、`LENGTH()` もその長さを数える。NUL バイトを含む値を文字列として `BYTEA` のカラムに書くと元に戻らないので、`UNHEX()` で書く
- `NULL` は、PostgreSQL の昇順では最後に、MySQL では最初に並ぶ
- カラムの型に合わない値を、MySQL は変換して保存し、PostgreSQL はエラーにする
- `UPDATE t SET a = a + 1, b = a` の `b` は、MySQL では更新後の `a`、PostgreSQL では更新前の `a` になる
- `UPDATE` の件数は、PostgreSQL では値が変わらなかった行も数える。`REPLACE` と `ON DUPLICATE KEY UPDATE` で書き換えた行は、MySQL の 2 ではなく 1 と数える
- ユーザー変数（`@a := 1`）は、行番号を数える使い方と木をたどる使い方だけを変換する
- 行番号は `ORDER BY` の順に振る。MySQL は読んだ順に番号を振るので、インデックスを使わずに並べ替えると番号が違う
- 木をたどる変数で、MySQL は親より先に読んだ子孫を見つけないが、変換したクエリはすべて見つける。開始の値をバインドすると、変数の列名は `@pv` になる。テーブルの側にプレースホルダがあると変換しない
- `TIMEDIFF()` と `SHA1()` は変換しない（`GET_LOCK()` などのロック名の `SHA1()` は外す）
- `CRC32()` の値は MySQL と違う
- `JSON_VALID()` は PostgreSQL 16 以降の `PG_INPUT_IS_VALID()` を使う。`LAST_INSERT_ID(expr)` はセッションの設定を使う。どちらも Aurora DSQL 本体では確認していない
- `LAST_INSERT_ID(expr)` の値は、トランザクションをロールバックすると消える。MySQL では残る
- `FOR UPDATE` と LEFT JOIN を合わせると、最初のテーブルの行だけをロックする
- `PROCESSLIST` は `pg_stat_activity` を読む。Aurora DSQL 本体では確認していない
- JSON でない値への `JSON_SET()` は、MySQL では値を変えず、PostgreSQL ではエラーになる
- `GET_LOCK()` は待ち時間を無視し、1 回だけ試す
- `Connection` でバインドした数値と文字列カラムの比較は、文字列としての比較になる。`$wpdb->prepare()` の `%d` は SQL の中に数値として書かれるので、数として比べる
- 日付・日時のカラムと数値の比較（`post_date > 20231231`）と `LOCK IN SHARE MODE` は変換しない。PostgreSQL ではエラーになる
- 複数のテーブルを同時に更新する `UPDATE` と、`ON` と `SET` の両方にプレースホルダがあって順序を保てない `UPDATE` は `UnsupportedFeatureException` になる
- 複数のテーブルから削除する `DELETE` の件数は、最後のテーブルの分だけになる
- `CREATE TABLE ... LIKE` で写したインデックスには PostgreSQL が名前を付ける

#### GET_LOCK / RELEASE_LOCK の実装

MySQL の名前付きロック関数を各エンジンで実装:

| | SQLite | PostgreSQL |
|---|--------|-----------|
| GET_LOCK | `_wppack_locks` テーブルに INSERT（UDF 内で PDO 直接操作） | `pg_try_advisory_lock(hashtext(name)::bigint)` |
| RELEASE_LOCK | `_wppack_locks` テーブルから DELETE | `pg_advisory_unlock(hashtext(name)::bigint)` |
| IS_FREE_LOCK | `_wppack_locks` テーブルに行があるか調べる | advisory lock 取得試行 + 即解放 |
| 再入可能 | ✅（既存ロック検出で 1 を返す） | ✅（PostgreSQL ネイティブ動作） |

**注:** WordPress 公式 SQLite Database Integration プラグインと PG4WP はいずれも GET_LOCK/RELEASE_LOCK をダミー（常に 1）で実装している。WPPack は実際のロック機構を提供する。

- **SQLite:** UDF 内から `_wppack_locks` テーブルを PDO で直接操作。`$wpdb` を経由しないため循環依存なし
- **PostgreSQL:** `hashtext()` で文字列名を bigint キーに変換し、PostgreSQL ネイティブの advisory lock を使用。セッションスコープ

### SHOW 文変換

| MySQL | SQLite | PostgreSQL |
|-------|--------|------------|
| `SHOW TABLES` | `sqlite_master`（内部テーブルを除く） | `information_schema.tables` |
| `SHOW COLUMNS FROM t` | `pragma_table_info` + キャッシュ（MySQL の型名、Key、Extra 付き） | `pg_attribute`（MySQL の型名、Key、Extra 付き） |
| `SHOW CREATE TABLE t` | `pragma_table_info` + キャッシュ | `pg_attribute`（MySQL の型名、Key、Extra 付き） |
| `SHOW INDEX FROM t` | `pragma_index_list` + キャッシュ（MySQL のキー名） | `pg_index` |
| `SHOW TABLE STATUS [LIKE]` | `sqlite_master`（MySQL 互換カラム） | `pg_class`（行数推定付き） |
| `SHOW VARIABLES` | 変数名別デフォルト値 | 変数名別デフォルト値 |
| `SHOW DATABASES` | `'main'` | `pg_database` |
| `DESCRIBE t` | `pragma_table_info` + キャッシュ（MySQL の型名、Key、Extra 付き） | `pg_attribute`（MySQL の型名、Key、Extra 付き） |

SQLite と PostgreSQL では `SHOW FIELDS`、`SHOW INDEXES` / `KEYS`、`DESC` も同じ形で返し、`LIKE` と `WHERE` の条件も適用する。結果にないカラムを条件にすると `UnsupportedFeatureException` になる。

### 無視・ダミー返却する文

| MySQL | 動作 |
|-------|------|
| `SET NAMES` / `SET SESSION` / `SET GLOBAL` | 無視（文字コードはドライバ接続 API で設定済み） |
| `LOCK TABLES` / `UNLOCK TABLES` | 無視（空配列返却） |
| `OPTIMIZE TABLE` | 無視（空配列返却） |
| `CREATE DATABASE` / `DROP DATABASE` | 無視（空配列返却） |
| `CHECK TABLE t` | ダミー成功返却（`OK` ステータス行） |
| `ANALYZE TABLE t` | ダミー成功返却（`OK` ステータス行） |
| `REPAIR TABLE t` | ダミー成功返却（`OK` ステータス行） |
| `SHOW GRANTS` | ダミー GRANT 文返却 |
| `SHOW CREATE PROCEDURE` | 空結果返却 |
| `SELECT @@SESSION.sql_mode` 等 | 変数名に応じた MySQL デフォルト値返却 |
| `information_schema.TABLES` / `COLUMNS` / `STATISTICS` など | SQLite: `sqlite_master` とキャッシュから作るサブクエリ / PgSQL: 同じカラムのサブクエリ |
| `SELECT GET_LOCK(...)` | SQLite: `_wppack_locks` テーブル UDF / PgSQL: `pg_try_advisory_lock()` |
| `SELECT RELEASE_LOCK(...)` | SQLite: `_wppack_locks` テーブル UDF / PgSQL: `pg_advisory_unlock()` |

### DATE_FORMAT 変換マップ

PostgreSQL は `TO_CHAR` の書式に変換する。SQLite は UDF が MySQL の書式をそのまま解釈する（`%U` / `%u` / `%V` / `%v` / `%X` / `%x` も `WEEK()` と同じ計算）。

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

### SQLite UDF 一覧

`SqliteDriver::registerFunctions()` で登録される PHP 実装の関数:

| UDF | 引数 | 用途 |
|-----|------|------|
| `REGEXP(pattern, value)` | 2 | `preg_match` による正規表現マッチ |
| `CONCAT(a, b, ...)` | 可変 | 文字列連結（NULL → 空文字。トランスレータは `\|\|` に変換するので、直接呼んだときだけ使う） |
| `CONCAT_WS(sep, a, b, ...)` | 可変 | セパレータ付き連結（`NULL` の値は飛ばし、`NULL` のセパレータなら `NULL`） |
| `CHAR_LENGTH(value)` | 1 | `mb_strlen` によるマルチバイト文字数（トランスレータは `LENGTH()` に変換するので、直接呼んだときだけ使う） |
| `FIELD(search, val1, val2, ...)` | 可変 | 値リスト内の位置（1始まり、0=不一致）。トランスレータは `CASE` に変換するので、直接呼んだときだけ使う |
| `MD5(value)` | 1 | `md5()` ハッシュ |
| `LOG(x)` / `LOG(b, x)` | 可変 | 自然対数 / 底指定対数 |
| `UNHEX(hex)` | 1 | 16進文字列 → バイナリ（`hex2bin`） |
| `FROM_BASE64(str)` | 1 | Base64 デコード |
| `TO_BASE64(str)` | 1 | Base64 エンコード |
| `INET_ATON(ip)` | 1 | IP アドレス → 整数 |
| `INET_NTOA(num)` | 1 | 整数 → IP アドレス |
| `GET_LOCK(name, timeout)` | 2 | `_wppack_locks` テーブルで名前付きロック（再入可能） |
| `RELEASE_LOCK(name)` | 1 | `_wppack_locks` テーブルからロック解放 |
| `IS_FREE_LOCK(name)` | 1 | `_wppack_locks` テーブルでロック空きチェック |
| `IS_USED_LOCK(name)` / `CONNECTION_ID()` | 1 / 0 | ロックを持つ接続の ID / この接続の ID |
| `LAST_INSERT_ID([expr])` | 0〜1 | 最後に作った ID。`expr` を与えるとその値を覚えて返す |
| `SHA1(s)` / `SHA(s)` / `SHA2(s, n)` | 1〜2 | ハッシュ |
| `CONVERT_TZ(d, from, to)` | 3 | `+09:00` などのオフセットと IANA 名のタイムゾーン変換 |
| `TIMESTAMPDIFF(unit, a, b)` | 3 | MySQL と同じ単位の差（月は日と時刻を見て丸める） |
| `DATEDIFF(a, b)` | 2 | 日の差 |
| `WEEK(d [, mode])` / `YEARWEEK(d [, mode])` | 1〜2 | MySQL の週のモード 0〜7 |
| `DATE_FORMAT(d, fmt)` | 2 | MySQL の書式 |
| `SUBSTRING_INDEX(s, d, n)` | 3 | 負の `n` にも対応 |
| `FIND_IN_SET(x, csv)` / `LOCATE(sub, s [, pos])` | 2〜3 | 大文字と小文字を区別しない |
| `STRCMP` / `FORMAT` / `ELT` / `TRUNCATE` | 可変 | MySQL と同じ |
| `LN` / `LOG2` / `LOG10` | 1 | 対数 |
| `JSON_CONTAINS(doc, val [, path])` | 2〜3 | MySQL と同じ包含判定 |
| `_WPPACK_GROUP_CONCAT(v, sep, distinct)` | 集約 | `GROUP_CONCAT` の変換先。`ORDER BY` は SQLite 3.44 以降の集約内 `ORDER BY` で渡す |
| `JSON_OBJECTAGG(k, v)` | 集約 | MySQL の書き方の JSON オブジェクト |
| `_WPPACK_JSON(json)` | 1 | JSON を MySQL の書き方（キーの順、`, ` と `: `）に直す |
| `_WPPACK_DATETIME(v [, 'date'\|'time'])` | 1〜2 | `CAST(... AS DATETIME)` と日時の比較の変換先。日時でない値は `NULL` |
| `_WPPACK_DATE_ADD(d, n, unit, sign, keepsDate)` | 5 | `DATE_ADD` / `DATE_SUB` / `+ INTERVAL` の変換先 |
| `_WPPACK_INSERT(s, pos, len, t)` | 4 | MySQL の文字列関数 `INSERT()` |

## Aurora DSQL 固有の変換

Aurora DSQL は PostgreSQL ワイヤプロトコル互換だが、SQL サポートは
PostgreSQL のサブセット。`AuroraDSQLQueryTranslator` はスキーマ操作の文を
`PostgreSQLSchemaTranslator` を継承した
`AuroraDSQLSchemaTranslator` で変換し、それ以外を `PostgreSQLQueryTranslator`
に渡す。DSQL は 1 トランザクションで DDL を 1 文しか実行できないため、複数の
文に変換されたものは 1 文ずつ実行される。

### 変換

| MySQL | Aurora DSQL |
|-------|-------------|
| `AUTO_INCREMENT` | `BIGINT GENERATED BY DEFAULT AS IDENTITY (CACHE 1)`。`CACHE` の値は DSN の `identityCache` で変えられる（1 か 65536 以上） |
| `CREATE TABLE` の `UNIQUE KEY` | `UNIQUE` 制約 |
| それ以外のインデックス | `CREATE [UNIQUE] INDEX ASYNC`（バックグラウンドで構築） |
| `FULLTEXT` / `SPATIAL KEY` | 作らない |
| `CREATE TABLE` の `FOREIGN KEY` | そのまま残し、カラムのインデックスも作る |
| `ADD CONSTRAINT … FOREIGN KEY` | `… NOT VALID` の後に `ALTER TABLE ASYNC … VALIDATE CONSTRAINT` |
| `ADD COLUMN c … NOT NULL DEFAULT d` | カラムとデフォルト値を追加し、既存行を `UPDATE`。`NOT NULL` は付かない。デフォルトのない `NOT NULL` は型ごとの値（`0`、`''`、ゼロ日付）で埋める |
| `DROP COLUMN`、`RENAME`、`ALTER COLUMN … SET / DROP DEFAULT` | そのまま |
| `MODIFY` / `CHANGE COLUMN` | カラム名、デフォルト値、`NOT NULL` の解除、`AUTO_INCREMENT` の付け外しを適用。型の変更は拒否 |
| `CREATE TABLE` の `CHECK` | 式を変換して残す。`NOT ENFORCED` のものは作らない |
| `ADD … CHECK` | `… NOT VALID` の後に `ALTER TABLE ASYNC … VALIDATE CONSTRAINT` |
| `CREATE TABLE` の生成カラム | `GENERATED ALWAYS AS (…) STORED`（`VIRTUAL` も `STORED` になる） |
| 式のインデックス `KEY k ((lower(c)))` | `CREATE INDEX ASYNC … ((lower(c)))`。関数は immutable でなければならない |
| `RENAME TABLE a TO b, c TO d` | テーブルごとに `ALTER TABLE … RENAME TO`。インデックスの名前も変える |
| `CREATE VIEW` の `ALGORITHM` / `DEFINER` | 外す。`SQL SECURITY INVOKER` は `WITH (security_invoker = true)` |
| `ON UPDATE CURRENT_TIMESTAMP` | PostgreSQL と同じく PL/pgSQL のトリガーを作る（DSQL は 2026-12-18 からトリガーに対応） |
| `TRUNCATE TABLE t` | `DELETE FROM "t"` の後、identity を 1 に戻す |
| `DROP TEMPORARY TABLE IF EXISTS t` | 無視 |
| `LOCK IN SHARE MODE` / `FOR SHARE` | `FOR UPDATE` |
| `NOWAIT` / `SKIP LOCKED` | 外す。DSQL はロックを待たず、衝突は `COMMIT` で報告される |

`CREATE INDEX ASYNC`、`CREATE SEQUENCE`、`CREATE STATISTICS`、`SET CONSTRAINTS`、
`DO $$ … $$` など、MySQL にない DSQL の文はそのまま実行する。

インデックス名は MySQL ではテーブルごと、DSQL ではスキーマごとに一意でなければ
ならない（WordPress では `meta_key` が 4 つのテーブルにある）。そのため
`<テーブル名>_<キー名>` という名前で作り、`SHOW INDEX` では接頭辞を外して返す。

### 注意点

- 1 トランザクションで変更できるのは 3,000 行まで。それより大きいテーブルでは
  `TRUNCATE` が失敗するので、分割して実行する。既存の行を埋める `ADD COLUMN`
  （`DEFAULT` か `NOT NULL` 付き）は、カラムを追加する前に
  `UnsupportedFeatureException` になる
- `CREATE INDEX ASYNC` はインデックスの完成を待たずに戻る。UNIQUE インデックス
  は完成するまで重複を拒否しない。既存の行に重複があると作成に失敗し、
  無効なインデックスが残る。残っている間は重複する書き込みも拒否されるので、
  重複を直し、`DROP INDEX` してから作り直す。完成を待つには
  `CALL sys.wait_for_job('<job_id>')` を使う（[AWS ドキュメント][dsql-create-index]）
- インデックスの `DESC` は外す。DSQL の `CREATE INDEX` には並び順の指定がない
- `BINARY` / `VARBINARY` / `BLOB` は `bytea`、`JSON` は `jsonb` になる。DSQL では
  どちらも主キーやインデックスに使えない

サイズや個数の上限など、DSQL そのものの制限は
[Aurora DSQL の制限事項](./aurora-dsql-database.md#制限事項)にまとめてある。

### UnsupportedFeatureException を投げるケース

| 入力 | 理由 |
|------|------|
| `CREATE TEMPORARY TABLE …` | 一時テーブルがない。永続テーブルに読み替えると意図と変わる |
| MySQL の本体を持つ `CREATE TRIGGER …` | 本体は変換できない。PostgreSQL 用に書いたもの（`EXECUTE FUNCTION`）はそのまま実行する |
| MySQL の本体を持つ `CREATE FUNCTION` / `CREATE PROCEDURE` | 本体は変換できない。PostgreSQL 用に書いたもの（`LANGUAGE sql` / `plpgsql`）はそのまま実行する |
| `GET_LOCK()` / `RELEASE_LOCK()` など | アドバイザリロックがない |
| `CREATE TABLE … AS SELECT` | 未対応。作成してから `INSERT … SELECT` する |
| カラムの型の変更 | 未対応（下記の手順で移行する） |
| 既存テーブルへの主キー・`AUTO_INCREMENT` カラム・生成カラムの追加 | 未対応 |
| 8 列を超える主キー・インデックス | DSQL の上限。`CREATE TABLE` に含まれるときは、テーブルも作らない |
| 解析できない定義を含む `CREATE TABLE` | 一部を落としたまま作らない |

カラムの型を変えるには、次の順で実行する:

1. `ALTER TABLE t ADD COLUMN c_new …`
2. `UPDATE t SET c_new = c` を 3,000 行以下に分けて実行
3. `ALTER TABLE t DROP COLUMN c`
4. `ALTER TABLE t RENAME COLUMN c_new TO c`

### DSQL 固有のドライバ機能

| 機能 | 説明 |
|------|------|
| IAM トークン認証 | SigV4 presigned URL で自動生成（`async-aws/core`） |
| SSL verify-full | 接続時に `sslmode=verify-full` を強制し、OS のルート証明書で検証する（libpq 16+） |
| OCC リトライ | SQLSTATE 40001/OC000/OC001 で指数バックオフ + ジッター |
| `server unavailable` (XX000) のリトライ | 読み取りと、`transaction()` の `COMMIT` より前だけ。`COMMIT` 中の失敗は保存済みの可能性があるため再実行しない |
| 再接続 | DSQL が 60 分でセッションを切る前に、55 分でトランザクション外に再接続 |

### OCC（楽観的同時実行制御）リトライ

Aurora DSQL は OCC ベースのトランザクション管理を使用。コミット時に衝突が検出されると、以下の SQLSTATE コードを返す:

- `40001` — シリアライゼーション失敗
- `OC000` — DSQL 固有 OCC 衝突
- `OC001` — DSQL 固有 OCC 衝突

ドライバはトランザクション外の `executeQuery` と `executeStatement`、および `transaction()` を自動で再試行する:

```
初期待機: 100ms
倍率: 2.0
上限: 5,000ms
ジッター: 待機時間の 1/2〜待機時間のランダム値
```

トランザクション内では文ごとの再試行をせず、`transaction()` と
`Connection::transactional()` がコールバック全体を再実行する。

DSN で `occMaxRetries=0` を指定するとリトライを無効化。

## 未対応機能

変換しないものと、`UnsupportedFeatureException` になるものは、次の節にまとめてある。

- [SQLite で変換できないもの](#sqlite-で変換できないもの)
- [変換できないもの（PostgreSQL）](#変換できないもの)
- [UnsupportedFeatureException を投げるケース（Aurora DSQL）](#unsupportedfeatureexception-を投げるケース)

## 関連ドキュメント

- [プラグイン比較: SQLite Database Integration / PG4WP](./plugin-comparison.md) — 既存プラグインとの機能比較・アーキテクチャ比較

### Aurora DSQL 公式ドキュメント

- [PostgreSQL 互換性の概要][dsql-compat]
- [サポートされる SQL 機能][dsql-sql-support]
- [PostgreSQL との違い][dsql-unsupported]
- [`CREATE INDEX ASYNC` 構文][dsql-create-index]
- [OCC（楽観的同時実行制御）モデル][dsql-concurrency]

[dsql-compat]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility.html
[dsql-sql-support]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-supported-sql-features.html
[dsql-unsupported]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-postgresql-compatibility-migration-guide.html#working-with-postgresql-compatibility-unsupported-limitations
[dsql-create-index]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-create-index-async.html
[dsql-concurrency]: https://docs.aws.amazon.com/aurora-dsql/latest/userguide/working-with-concurrency-control.html
