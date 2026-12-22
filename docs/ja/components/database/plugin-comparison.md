# プラグイン比較: SQLite Database Integration / PG4WP

[English](../../../components/database/plugin-comparison.md) | 日本語

WPPack Database コンポーネントの MySQL→SQLite / MySQL→PostgreSQL クエリ変換機能を、WordPress エコシステムの既存プラグインと比較する。

## 概要

| | SQLite Database Integration | PG4WP | WPPack |
|---|---|---|---|
| リポジトリ | wordpress/sqlite-database-integration | PostgreSQL-For-Wordpress/postgresql-for-wordpress | wppack-io/wppack |
| エンジン | SQLite | PostgreSQL | SQLite + PostgreSQL + Aurora DSQL |
| アーキテクチャ | 独自 Lexer + トークン書き換え + UDF 46個 | 正規表現ベース文字列置換 | AST (phpmyadmin/sql-parser) + QueryRewriter + UDF 44個（SQLite） |
| テスト | WordPress e2e 依存 | 504 スタブベーステスト | モノレポ全体で ~10,000 テスト。CI は wpdb/mysql/sqlite/postgresql × PHP 8.2/8.3/8.4/8.5 の 16 通りで実行 |

## 対応範囲一覧

全4実装の対応状況を一覧で示す。

- ✅ = 対応済
- N/A = そのエンジンでは対応不要（ネイティブ対応 or 該当なし）
- — = 未対応

### 関数

| MySQL 関数 | SQLite プラグイン | PG4WP | WPPack SQLite | WPPack PgSQL |
|-----------|:---:|:---:|:---:|:---:|
| NOW() | ✅ UDF | N/A ネイティブ | ✅ AST | ✅ AST |
| CURDATE() / CURTIME() | ✅ UDF | — | ✅ AST | ✅ AST |
| UNIX_TIMESTAMP() | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| FROM_UNIXTIME() | ✅ UDF | — | ✅ AST | ✅ AST |
| UTC_TIMESTAMP/DATE/TIME | ✅ UDF | — | ✅ AST | ✅ AST |
| DATE_ADD / DATE_SUB | ✅ トークン | ✅ | ✅ AST→UDF | ✅ AST |
| DATE_FORMAT | ✅ トークン | — | ✅ UDF (全31仕様) | ✅ AST (`%V` と `%X` を除く) |
| MONTH/YEAR/DAY | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| HOUR/MINUTE/SECOND | ✅ UDF | — | ✅ AST | ✅ AST |
| DAYOFWEEK/WEEKDAY | ✅ UDF | — | ✅ AST | ✅ AST |
| WEEK(d, mode) | ✅ UDF | — | ✅ UDF | ✅ AST |
| DATEDIFF | ✅ UDF | — | ✅ UDF | ✅ AST |
| RAND() | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| CONCAT / CONCAT_WS | ✅ トークン | N/A ネイティブ | ✅ AST / UDF | ✅ AST / ネイティブ |
| LEFT / RIGHT | ✅ トークン | N/A ネイティブ | ✅ AST | ✅ AST/ネイティブ |
| SUBSTRING / CHAR_LENGTH | ✅ トークン | N/A ネイティブ | ✅ AST | ✅ AST |
| LOCATE | ✅ UDF | — | ✅ UDF | ✅ AST |
| MID / LCASE / UCASE | ✅ UDF (LCASE/UCASE) | — | ✅ AST | ✅ AST |
| IF() | ✅ UDF | ✅ | ✅ AST | ✅ AST |
| IFNULL | ✅ ネイティブ | N/A COALESCE | ✅ ネイティブ | ✅ AST→COALESCE |
| ISNULL | ✅ UDF | — | ✅ AST | ✅ AST |
| GREATEST / LEAST | ✅ UDF | N/A ネイティブ | ✅ AST | ✅ AST（`NULL` の扱いを合わせる） |
| FIELD() | ✅ UDF | ✅ | ✅ AST→CASE | ✅ AST→CASE |
| CONVERT() | — | ✅ | ✅ AST | ✅ AST |
| CAST(AS SIGNED/CHAR/BINARY) | — | ✅ | ✅ AST | ✅ AST |
| GROUP_CONCAT | ✅ ネイティブ | ✅ | ✅ AST→UDF（集約） | ✅ AST→STRING_AGG |
| VERSION / DATABASE | ✅ UDF | N/A ネイティブ | ✅ AST | ✅ AST |
| FOUND_ROWS() | ✅ | ✅ | ✅ | ✅ |
| LAST_INSERT_ID | — | ✅ | ✅ UDF | ✅ AST |
| REGEXP | ✅ UDF | ✅ | ✅ UDF | ✅ AST→~* |
| MD5 | ✅ UDF | N/A ネイティブ | ✅ UDF | N/A ネイティブ |
| LOG | ✅ UDF | N/A ネイティブ | ✅ UDF | ✅ AST→LN (意味差異修正) |
| UNHEX / BASE64 / INET | ✅ UDF | N/A | ✅ UDF | ✅ AST (decode/encode) |
| GET_LOCK / RELEASE_LOCK | ✅ UDF (ダミー: 常に1) | N/A | ✅ UDF (`_wppack_locks` テーブル) | ✅ `pg_try_advisory_lock`（DSQL は不可） |
| IS_FREE_LOCK | — | N/A | ✅ UDF (`_wppack_locks` テーブル) | ✅ advisory lock チェック（DSQL は不可） |

### DML 文

| 機能 | SQLite プラグイン | PG4WP | WPPack SQLite | WPPack PgSQL |
|------|:---:|:---:|:---:|:---:|
| INSERT IGNORE | ✅ | ✅ | ✅ | ✅ |
| REPLACE INTO | ✅ | ✅ | ✅ | ✅ |
| INSERT ... SET | — | — | ✅ | ✅ |
| ON DUPLICATE KEY UPDATE | ✅ | ✅ | ✅ | ✅ |
| LIMIT offset, count | ✅ | ✅ | ✅ | ✅ |
| UPDATE/DELETE LIMIT | ✅ | ⚠️ 除去 | ✅ rowid | ✅ 主キー / ctid |
| DELETE JOIN | ✅ | — | ✅ rowid | ✅ サブクエリ |
| FOR UPDATE | N/A | N/A | ✅ 除去 | N/A ネイティブ |
| SQL_CALC_FOUND_ROWS | ✅ | ✅ | ✅ | ✅ |
| FROM DUAL | ✅ | — | ✅ | ✅ |
| INDEX HINTS | ✅ | — | ✅ | ✅ |
| LIKE → ILIKE (PgSQL) | N/A | ✅ | N/A | ✅ |
| LIKE BINARY → GLOB | ✅ | — | ✅ | ✅ LIKE |
| LIKE のエスケープ | ✅ | — | ✅ `ESCAPE` を付与 | ✅ 既定が同じ |
| HAVING without GROUP BY | ✅ | ✅ | ✅ | ✅ |
| CONVERT → CAST | — | ✅ | ✅ | ✅ |
| COLLATE の変換 | — | — | ✅ `BINARY` / `NOCASE` | ✅ 除去 |
| @@変数 → デフォルト値 | — | — | ✅ | ✅ |
| 空 IN () → IN (NULL) | — | — | ✅ | ✅ |
| DISTINCT + 選択していない列の ORDER BY | N/A | ✅ 列注入 | N/A | ✅ `GROUP BY` |
| meta_value + 0 → CAST | N/A | ✅ | N/A | ✅ |
| ゼロ日付処理 | ✅ | — | ✅ text | ✅ → '0001-01-01' |
| LOW_PRIORITY / DELAYED | ✅ | — | ✅ | ✅ |
| START TRANSACTION | ✅ | — | ✅ | ✅ |
| SAVEPOINT | — | — | ✅ | ✅ |

### DDL

| 機能 | SQLite プラグイン | PG4WP | WPPack SQLite | WPPack PgSQL |
|------|:---:|:---:|:---:|:---:|
| CREATE TABLE 型変換 | ✅ | ✅ | ✅ AST | ✅ AST |
| PRIMARY KEY マージ | ✅ | N/A | ✅ AST | N/A |
| AUTO_INCREMENT | N/A | ✅ SERIAL | ✅ AUTOINCREMENT | ✅ IDENTITY |
| ON UPDATE CURRENT_TIMESTAMP | ✅ トリガー | — | ✅ トリガー | ✅ トリガー |
| ALTER ADD/DROP/CHANGE | ✅ | ✅ | ✅ | ✅ |
| KEY/INDEX → CREATE INDEX 分離 | ✅ | ✅ | ✅ AST | ✅ AST |
| ENGINE/CHARSET/COLLATE 除去 | ✅ | ✅ | ✅ AST | ✅ AST |
| IF NOT EXISTS | ✅ | ✅ | ✅ | ✅ |
| DDL ゼロ日付 DEFAULT 変換 | — | — | — (TEXT) | ✅ → '0001-01-01' |
| 識別子ケース正規化 | — | ✅ | — (不要) | ✅ 大文字を含む名前をクォート |
| データ型キャッシュ | ✅ | N/A | ✅ | N/A |
| information_schema 対応 | ✅ | N/A | ✅ → sqlite_master | ✅ MySQL と同じ列の形 |
| ISO 8601 日付正規化 | ✅ | N/A | ✅ | N/A PgSQL 互換 |

### SHOW 文

| 機能 | SQLite プラグイン | PG4WP | WPPack SQLite | WPPack PgSQL |
|------|:---:|:---:|:---:|:---:|
| SHOW TABLES [LIKE] | ✅ | ✅ | ✅ | ✅ |
| SHOW FULL TABLES | ✅ | — | ✅ | ✅ |
| SHOW COLUMNS FROM | ✅ | ✅ | ✅ | ✅ |
| SHOW CREATE TABLE | ✅ | — | ✅ | ✅ |
| SHOW INDEX FROM | ✅ | ✅ | ✅ | ✅ |
| SHOW TABLE STATUS [LIKE] | ✅ | ✅ | ✅ | ✅ |
| SHOW VARIABLES | ✅ | ✅ | ✅ | ✅ |
| SHOW DATABASES | — | — | ✅ | ✅ |
| SHOW COLLATION | — | — | ✅ 空結果 | ✅ 空結果 |
| SHOW GRANTS | ✅ | — | ✅ ダミー | ✅ ダミー |
| DESCRIBE | — | ✅ | ✅ | ✅ |
| CHECK/ANALYZE/REPAIR TABLE | ✅ | — | ✅ ダミー | ✅ ダミー |

## SQLite Database Integration との比較

### コード規模

| | SQLite プラグイン | WPPack SQLite | WPPack PgSQL |
|---|---:|---:|---:|
| トランスレーター | 4,543行 | 4,237行 | 7,165行 |
| QueryRewriter（共有） | 343行 | 256行 | 256行 |
| UDF / Driver | 899行（46関数） | 1,341行（44関数、ドライバを含む） | 657行（ドライバ） |
| **合計** | **5,785行** | **5,834行** | **8,078行** |

プラグインの行数には、独自の Lexer（2,997行）は含まない。WPPack は構文解析を phpmyadmin/sql-parser に任せるため、パーサーを自前で持たない。

### アーキテクチャ

| | SQLite プラグイン | WPPack |
|---|---|---|
| パーサー | 独自 WP_MySQL_Lexer（2,997行） | phpmyadmin/sql-parser v6.0（標準ライブラリ） |
| 変換方式 | トークンストリーム書き換え + UDF 46個 | AST ルーティング + QueryRewriter + UDF 44個 |
| DDL 処理 | 独自パーサーで AST → SQL | phpmyadmin AST `CreateDefinition[]` から直接構築 |
| 関数変換 | 大半を UDF で実行（行単位で PHP 呼び出し） | ネイティブ関数で表せるものは AST レベルで変換し、残りを UDF で実行 |
| 文字列リテラル保護 | トークン型による判定 | `TokenType::String` で構造的に保証 |
| Prepared Statement | 文字列結合（vsprintf ベース） | ネイティブ `?` パラメータ（Driver 分離） |
| エンジン対応 | SQLite のみ | SQLite + PostgreSQL + Aurora DSQL |

### 関数変換: UDF vs AST

プラグインは46個の UDF を SQLite に登録する方式。WPPack は、SQLite のネイティブ関数で表せるものを AST レベルで変換し、表せないもの（`DATE_FORMAT`、`DATEDIFF`、`WEEK` など）だけを UDF で実行する。登録する UDF は、変換に使う内部用のものを含めて44個。

| 方式 | 利点 | 欠点 |
|------|------|------|
| UDF | MySQL 動作の正確な再現 | 行ごとに PHP 呼び出し → パフォーマンス劣化。インデックス無効化 |
| AST 変換 | SQLite ネイティブ実行 → 高速。インデックス有効 | 100%の MySQL 互換性は保証できない |

例: 10,000行の SELECT で NOW() を使用する場合
- UDF: NOW() が10,000回 PHP に呼び出される
- AST: `datetime('now')` に1回変換されて SQLite がネイティブ実行

### 機能カバレッジ: 関数変換

| 関数 | プラグイン | WPPack | 方式の違い |
|------|:---:|:---:|---|
| NOW() | UDF | **AST** | プラグイン: PHP `gmdate()` / WPPack: `datetime('now')` ネイティブ |
| CURDATE() / CURTIME() | UDF | **AST** | 同上 |
| UNIX_TIMESTAMP() | UDF | **AST** | WPPack: `strftime('%s','now')` |
| FROM_UNIXTIME() | UDF | **AST** | WPPack: `datetime(t, 'unixepoch')` |
| UTC_TIMESTAMP/DATE/TIME | UDF | **AST** | 同上 |
| DATE_ADD / DATE_SUB | トークン | **AST→UDF** | WPPack: `INTERVAL` を内部用の UDF の引数に変換（月末の丸めを MySQL に合わせる） |
| DATE_FORMAT | トークン | **UDF** | MySQL 全31仕様対応（プラグインは PHP date() フォーマット含む独自マップ） |
| MONTH / YEAR / DAY | UDF | **AST** | WPPack: `strftime()` → `CAST AS INTEGER` |
| HOUR / MINUTE / SECOND | UDF | **AST** | 同上 |
| DAYOFWEEK / WEEKDAY | UDF | **AST** | WPPack: `strftime('%w')` 演算 |
| WEEK | UDF | **UDF** | WPPack: MySQL の全モードに対応 |
| DATEDIFF | UDF | **UDF** | 同方式 |
| CONCAT | トークン→\|\| | **AST**→\|\| | 同じ出力 |
| LEFT / RIGHT | トークン | **AST** | WPPack: RIGHT も対応 |
| SUBSTRING / CHAR_LENGTH | トークン | **AST** | 同等 |
| MID / LCASE / UCASE | UDF (LCASE/UCASE) | **AST** | プラグイン: UDF / WPPack: `lower()`/`upper()` ネイティブ |
| LOCATE | UDF | **UDF** | WPPack: 大文字と小文字を区別しない |
| IF | UDF | **AST** | WPPack: `CASE WHEN ... END` ネイティブ |
| IFNULL | ネイティブ | ネイティブ | 同等 |
| GREATEST / LEAST | UDF | **AST** | WPPack: `MAX/MIN` ネイティブ |
| RAND | UDF | **AST** | WPPack: `random()` ネイティブ |
| VERSION | UDF | **AST** | プラグイン: '5.5' / WPPack: '10.0.0-wppack' |
| LAST_INSERT_ID | — | **UDF** | WPPack のみ対応 |
| CONVERT | — | **AST** | WPPack: → `CAST(... AS ...)` |
| ISNULL | UDF | **AST** | WPPack: `(x IS NULL)` 構造変換 |
| MD5 / REGEXP | UDF | **UDF** | 同方式 |
| FIELD | UDF | **AST** | WPPack: `CASE WHEN ... END` ネイティブ |
| LOG | UDF | **UDF** | WPPack: UDF + 2引数構造変換 |
| UNHEX / BASE64 / INET | UDF | **UDF** | 同方式 |
| GET_LOCK / RELEASE_LOCK | UDF (no-op) | **UDF** | WPPack: `_wppack_locks` テーブルで実際にロックを管理 |
| GROUP_CONCAT | ✅ ネイティブ | **AST→UDF** | WPPack: `DISTINCT` / `ORDER BY` / `SEPARATOR` に対応する集約 UDF（SQLite 3.44 以降） |

### 機能カバレッジ: 文レベル変換

| 機能 | プラグイン | WPPack |
|------|:---:|:---:|
| INSERT IGNORE | ✅ | ✅ |
| REPLACE INTO | ✅ | ✅ |
| ON DUPLICATE KEY UPDATE | ✅ (PK/UNIQUE 自動検出) | ✅ (`ON CONFLICT DO UPDATE`。対象のキーは SQLite が判定) |
| VALUES(col) → excluded.col | ✅ | ✅ |
| INSERT ... SET | — | ✅ |
| LIMIT offset, count | ✅ | ✅ |
| UPDATE/DELETE ... LIMIT N | ✅ (rowid サブクエリ) | ✅ (rowid サブクエリ) |
| DELETE JOIN | ✅ | ✅ (rowid サブクエリ) |
| FOR UPDATE | — | ✅ (除去) |
| SQL_CALC_FOUND_ROWS | ✅ (カウント保存) | ✅ (カウント保存) |
| FOUND_ROWS() | ✅ (保存値返却) | ✅ (保存値返却) |
| FROM DUAL | ✅ | ✅ |
| INDEX HINTS | ✅ | ✅ |
| HAVING without GROUP BY | ✅ | ✅ |
| LIKE BINARY → GLOB | ✅ | ✅ |
| LIKE ESCAPE | ✅ | ✅ |
| CONVERT → CAST | — | ✅ |
| COLLATE の変換 | — | ✅ (`BINARY` / `NOCASE`) |
| @@変数 → デフォルト値 | — | ✅ |
| 空 IN () → IN (NULL) | — | ✅ |
| information_schema → sqlite_master | ✅ | ✅ |
| START TRANSACTION / SAVEPOINT | ✅ / — | ✅ / ✅ |
| LOW_PRIORITY / DELAYED | ✅ | ✅ |

### 機能カバレッジ: DDL

| 機能 | プラグイン | WPPack |
|------|:---:|:---:|
| CREATE TABLE 型変換 | ✅ | ✅ (AST ベース) |
| PRIMARY KEY マージ | ✅ | ✅ (AST ベース) |
| ON UPDATE CURRENT_TIMESTAMP → トリガー | ✅ | ✅ |
| ALTER TABLE ADD/DROP/CHANGE COLUMN | ✅ | ✅ |
| ENGINE / CHARSET / COLLATE 除去 | ✅ | ✅ (AST ベース) |
| IF NOT EXISTS | ✅ | ✅ |
| MySQL データ型キャッシュ | ✅ | ✅ |

### 機能カバレッジ: SHOW 文

| 機能 | プラグイン | WPPack |
|------|:---:|:---:|
| SHOW TABLES [LIKE] | ✅ | ✅ |
| SHOW FULL TABLES | ✅ | ✅ |
| SHOW COLUMNS FROM | ✅ | ✅ |
| SHOW CREATE TABLE | ✅ | ✅ (pragma + キャッシュ) |
| SHOW INDEX FROM | ✅ | ✅ |
| SHOW TABLE STATUS [LIKE] | ✅ | ✅ |
| SHOW VARIABLES | ✅ | ✅ |
| SHOW DATABASES | — | ✅ |
| SHOW COLLATION | — | ✅ (空結果) |
| SHOW GRANTS / CREATE PROCEDURE | ✅ | ✅ (ダミー) |
| DESCRIBE | — | ✅ |
| CHECK / ANALYZE / REPAIR TABLE | ✅ | ✅ (ダミー) |

### WPPack の優位点

| 機能 | 説明 |
|------|------|
| **PostgreSQL + Aurora DSQL** | プラグインは SQLite のみ。WPPack は3エンジン対応 |
| **AST ベース DDL** | `CreateDefinition[]` から型安全に構築。プラグインはトークン操作 |
| **ネイティブ関数優先** | `NOW()`、`YEAR()`、`IF()`、`LEFT()` などを、行ごとの PHP 呼び出しなしで実行 |
| **真の Prepared Statement** | `?` パラメータを Driver に分離。SQL インジェクション構造的防止 |
| **Reader/Writer Split** | `DATABASE_READER_DSN` で読み書き分離 |
| **~10,000 テスト（モノレポ全体）** | PHP 8.2/8.3/8.4/8.5 × wpdb/mysql/sqlite/postgresql の 16 通りを CI で実行。プラグインは WordPress e2e テスト依存 |
| **文字列リテラル安全性** | `TokenType::String` による構造的保証 |

### プラグインの優位点

| 機能 | 説明 |
|------|------|
| **WordPress フック統合** | `pre_query_sqlite_db` 等のフックでクエリの前後にカスタム処理を挿入可能 |

## PG4WP との比較

### コード規模

| | PG4WP | WPPack PgSQL |
|---|---:|---:|
| トランスレーター/ドライバ | ~4,000行 | 7,822行 |
| QueryRewriter（共有） | — | 256行 |
| **合計** | **~4,000行** | **8,078行** |

### アーキテクチャ

| | PG4WP | WPPack |
|---|---|---|
| パース方式 | 正規表現ベース文字列置換 | phpmyadmin/sql-parser AST |
| 関数変換 | ~20関数 | 50+関数 |
| 型マッピング | 基本的（~15型） | 包括的（25+型、JSONB 含む） |
| Prepared Statement | なし | ネイティブ `?` パラメータ |
| Reader/Writer Split | なし | DATABASE_READER_DSN 対応 |

### WPPack のみの機能（PG4WP にない）

50以上の機能が WPPack のみ対応。

#### 関数（PG4WP 未対応 → WPPack 対応）

| MySQL | WPPack PgSQL 変換先 | カテゴリ |
|-------|-------------------|---------|
| `CURDATE()` / `CURTIME()` | `CURRENT_DATE` / `DATE_TRUNC('second', LOCALTIMESTAMP)::time(0)` | 日時 |
| `UTC_TIMESTAMP()` / `UTC_DATE()` / `UTC_TIME()` | `DATE_TRUNC('second', NOW() AT TIME ZONE 'UTC')` 等 | 日時 |
| `LOCALTIME()` / `LOCALTIMESTAMP()` | `DATE_TRUNC('second', LOCALTIMESTAMP)` | 日時 |
| `DATE_FORMAT(d, fmt)` | `TO_CHAR(d, fmt)`（`%V` と `%X` は `UnsupportedFeatureException`） | 日時 |
| `FROM_UNIXTIME(t)` | `TO_TIMESTAMP(t)::timestamp` | 日時 |
| `DATEDIFF(d1, d2)` | `d1::date - d2::date` | 日時 |
| `HOUR(d)` / `MINUTE(d)` / `SECOND(d)` | `EXTRACT(HOUR/MINUTE/SECOND FROM d)` | 抽出 |
| `DAYOFWEEK(d)` / `WEEKDAY(d)` / `WEEK(d)` | `EXTRACT(DOW/ISODOW FROM d)` を使う式、`WEEK` はモードごとの計算式 | 抽出 |
| `DAYOFYEAR(d)` | `EXTRACT(DOY FROM d)` | 抽出 |
| `CONCAT(a, b)` / `CONCAT_WS(sep, a, b)` | <code>a::text &#124;&#124; b::text</code> / ネイティブ | 文字列 |
| `LEFT(s, n)` | `SUBSTRING(s::text FROM 1 FOR n)` | 文字列 |
| `LOCATE(sub, str)` | `POSITION(sub IN str)` | 文字列 |
| `CHAR_LENGTH(s)` / `MID(s, p, n)` | `LENGTH(s)` / `SUBSTRING(s::text FROM p FOR n)` | 文字列 |
| `LCASE(s)` / `UCASE(s)` | `lower(s)` / `upper(s)` | 文字列 |
| `ISNULL(x)` | `(x IS NULL)` | 比較 |
| `IFNULL(a, b)` | `COALESCE(a, b)` | 比較 |
| `VERSION()` / `DATABASE()` | `version()` / `CURRENT_DATABASE()` | システム |
| `CONVERT(val, type)` | `CAST(val AS type)` | 型変換 |
| `CAST(AS CHAR)` | `CAST(AS TEXT)` | 型変換 |

#### DML 文（PG4WP 未対応 → WPPack 対応）

| MySQL 構文 | WPPack PgSQL 変換 |
|-----------|-----------------|
| `TRUNCATE TABLE t` | `TRUNCATE ... RESTART IDENTITY` |
| `START TRANSACTION` | `BEGIN` |
| `SAVEPOINT / RELEASE / ROLLBACK TO` | ネイティブ |
| `INSERT ... SET col=val` | `INSERT INTO (col) VALUES (val)` |
| `DELETE JOIN` | `主キー IN (SELECT ... JOIN ...)` |
| `UPDATE/DELETE ... LIMIT N` | `主キー IN (SELECT 主キー ... LIMIT N)`（主キーが分からなければ `ctid`） |
| `LIKE` | `ILIKE`（大文字小文字区別なし） |
| `CONVERT(val, type)` | `CAST(val AS type)` |
| `COLLATE utf8mb4_*` | 除去 |
| `SELECT @@SESSION.sql_mode` | 変数名別デフォルト値返却 |
| `IN ()` (空) | `IN (NULL)` |
| `LOW_PRIORITY` / `DELAYED` | 除去 |
| `'0000-00-00 00:00:00'` | `'0001-01-01 00:00:00'` |

#### SHOW 文（PG4WP 未対応 → WPPack 対応）

| MySQL SHOW | WPPack PgSQL 変換先 |
|-----------|-------------------|
| `SHOW CREATE TABLE t` | `pg_attribute` と `pg_index` から再構築 |
| `SHOW DATABASES` | `pg_database` クエリ |
| `SHOW COLLATION` | 空結果 |
| `SHOW GRANTS` | ダミー GRANT 文 |
| `SHOW CREATE PROCEDURE` | 空結果 |
| `CHECK / ANALYZE / REPAIR TABLE` | ダミー OK 結果 |

#### インフラ（PG4WP にない機能）

| 機能 | 説明 |
|------|------|
| **ネイティブ Prepared Statement** | `?` パラメータを Driver に分離。PG4WP は文字列結合 |
| **Reader/Writer Split** | `DATABASE_READER_DSN` で読み書き分離 |
| **AST ベース解析** | phpmyadmin/sql-parser。PG4WP は正規表現 |
| **JSON → JSONB** | PG4WP は JSON 型未対応 |
| **BLOB → BYTEA** | PG4WP は BLOB 型未対応 |
| **DISTINCT + 選択していない列の ORDER BY** | `GROUP BY` と `MIN` / `MAX` に変換。列を足さないので、行も増えない |
| **meta_value + 0** | 文字列の先頭にある数値を取り出す。数値でない行があっても失敗しない |
| **シーケンス自動同期** | 明示 ID INSERT 後に、次の値を setval() で使用中の ID より先に進める |
| **TRUNCATE RESTART IDENTITY** | TRUNCATE 時にシーケンスを1にリセット（MySQL 互換） |
| **AS 'alias' → AS "alias"** | PgSQL はシングルクォート識別子非対応。プラグイン互換 |
| **ALTER TABLE ADD/DROP INDEX** | `CREATE INDEX` と `DROP CONSTRAINT` / `DROP INDEX IF EXISTS` に変換 |
| **COUNT(*) ORDER BY 除去** | 不要な ORDER BY をパフォーマンス向上のため除去 |
| **~10,000 テスト（モノレポ全体）** | PG4WP は 504 スタブテスト。WPPack は CI で 16 通りの組み合わせを実行 |

### PG4WP のみの機能（WPPack にない）

| 機能 | 説明 | WordPress 影響 | 実装必要性 |
|------|------|---------------|-----------|
| Akismet comment_ID 正規化 | 小文字 `comment_id` → 大文字 `comment_ID` | 低 | 不要（Akismet プラグイン固有のバグ。WP コアは常に正しいケースを使用） |
| wp_options マルチ行 INSERT | 複数行 INSERT を個別実行 | なし | 不要（PgSQL はマルチ行 INSERT をネイティブサポート） |

※ NextGen Gallery AS クォート（`AS 'alias'` → `AS "alias"`）は WPPack で汎用的に対応済み。

## 総合評価

| 評価軸 | SQLite プラグイン | PG4WP | WPPack |
|--------|:---:|:---:|:---:|
| 関数カバレッジ | ★★★ (46 UDF) | ★★ (~20) | ★★★★ (50+ AST変換 + 44 UDF) |
| パフォーマンス | ★★ (UDF オーバーヘッド) | ★★★ | ★★★★ (ネイティブ関数優先) |
| DDL 対応 | ★★★★ | ★★★ | ★★★★ |
| SHOW 対応 | ★★★ | ★★★ | ★★★★ |
| 型安全性 | ★★ (文字列結合) | ★★ | ★★★★ (Prepared Statement) |
| マルチエンジン | ★ (SQLite のみ) | ★ (PgSQL のみ) | ★★★★★ (SQLite + PgSQL + DSQL) |
| テスト | ★★ (e2e 依存) | ★★★ (504 スタブ) | ★★★★★ (モノレポ全体で ~10,000 テスト、CI 16 通り) |
| WP 固有対応 | ★★★★★ | ★★★★ | ★★★★★ |
