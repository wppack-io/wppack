# DatabaseExport コンポーネント

[English](../../../components/database-export/README.md) | 日本語

**パッケージ:** `wppack/database-export`
**名前空間:** `WPPack\Component\DatabaseExport\`
**Category:** Data

WordPress データベースを SQL / JSON / CSV 形式でエクスポートする。wpress（All-in-One WP Migration）互換の SQL 出力に対応。MySQL、MariaDB、SQLite、PostgreSQL の各ソース DB からの読み取りに対応。

## インストール

```bash
composer require wppack/database-export
```

## マルチエンジン対応

どのデータベースエンジンから読み取っても、SQL 出力は **MySQL フォーマット**（wpress 互換）で生成される。

```mermaid
flowchart LR
    mysql[("MySQL DB")] --> out["MySQL SQL 出力"]
    sqlite[("SQLite DB")] -->|"型変換付き"| out
    pgsql[("PostgreSQL DB")] -->|"型変換付き"| out
    dsql[("Aurora DSQL")] -->|"型変換付き"| out
```

| 機能 | MySQL | SQLite | PostgreSQL | DSQL |
|------|:---:|:---:|:---:|:---:|
| JSON エクスポート | ✅ | ✅ | ✅ | ✅ |
| CSV エクスポート | ✅ | ✅ | ✅ | ✅ |
| SQL エクスポート | ✅ | ✅ | ✅ | ✅ |
| スキーマ読み取り | ✅ MySQLSchemaReader | ✅ SqliteSchemaReader | ✅ PostgreSQLSchemaReader | ✅ PostgreSQLSchemaReader |

## アーキテクチャ

```mermaid
flowchart TB
    schema["SchemaReader<br/>（エンジン固有）"]
    filter["TableFilter<br/>（WordPress テーブルフィルタ）"]
    exporter["DatabaseExporter<br/>（バッチ SELECT でデータ読み取り）"]
    row["RowTransformer<br/>（WordPress 固有の変換、任意）"]
    writer["ExportWriter<br/>（フォーマット別出力）"]
    schema -->|"テーブル一覧 + スキーマ（MySQL DDL 形式）"| filter
    filter -->|"対象テーブル"| exporter
    exporter --> row
    row -->|"行データ"| writer
    writer --> sql["WpressSqlWriter<br/>(MySQL SQL)"]
    writer --> json["JsonWriter<br/>(JSON)"]
    writer --> csv["CsvWriter<br/>(CSV)"]
```

## SchemaReader

各エンジンのスキーマを MySQL 互換 CREATE TABLE SQL に変換する。SQLite と PostgreSQL では、カラムの型、`NOT NULL`、`AUTO_INCREMENT`、主キーだけを出力する。`DEFAULT` と、主キー以外のインデックスは含まれない。

| SchemaReader | エンジン | スキーマ取得方法 |
|-------------|--------|---------------|
| `MySQLSchemaReader` | MySQL / MariaDB | `SHOW CREATE TABLE`（Database コア） |
| `MariadbSchemaReader` | MariaDB | `MySQLSchemaReader` 継承。`VECTOR` をバイナリとして扱う（Database コア） |
| `SqliteSchemaReader` | SQLite | `PRAGMA table_info`（Bridge/Sqlite） |
| `PostgreSQLSchemaReader` | PostgreSQL / DSQL | `information_schema`（Bridge/PostgreSQL） |

### SQLite → MySQL 型変換

SQLite のカラムの型（アフィニティ）から変換する。元の MySQL の型（`varchar(191)` など）は復元しない。

| SQLite | MySQL |
|--------|-------|
| `INTEGER` | `bigint(20)` |
| `TEXT` | `longtext` |
| `REAL` | `double` |
| `BLOB` | `longblob` |

### PostgreSQL → MySQL 型変換

| PostgreSQL | MySQL |
|-----------|-------|
| `bigint` | `bigint(20)` |
| `integer` | `int(11)` |
| `smallint` | `smallint(6)` |
| `text` | `longtext` |
| `character varying(N)` | `varchar(N)` |
| `timestamp` | `datetime` |
| `bytea` | `longblob` |
| `jsonb` / `json` | `json` |
| `boolean` | `tinyint(1)` |

## ExportWriter

### WpressSqlWriter

MySQL 互換の SQL ダンプを生成。wpress / All-in-One WP Migration と互換。

- `DROP TABLE IF EXISTS` + `CREATE TABLE` + `INSERT` 文
- `START TRANSACTION` / `COMMIT` でバッチラップ
- テーブルプレフィックスをプレースホルダ (`WPPACK_PREFIX_`) に置換。All-in-One WP Migration で読み込むには `tablePrefix: 'SERVMASK_PREFIX_'` を指定する
- MySQL エスケープ（`\'`, `\"`, `\\`, `\n`, `\r`, `\0`, `\Z`）
- バイナリデータは `0x...` hex リテラル

### JsonWriter

ストリーミング JSON:
```json
{"tables": {"wp_posts": {"columns": [...], "rows": [[...], ...]}}}
```

バイナリデータは Base64 になる。

### CsvWriter

RFC 4180 CSV:
```
--- wp_posts ---
ID,post_title,post_status
1,"Hello World",publish
```

`NULL` は空欄、バイナリデータは Base64 になる。

## マルチサイト対応

`PrefixTableFilter` を使うと、`ExportConfiguration::$blogIds` で対象サイトを制御できます。`users` や `usermeta`、`site` などのネットワーク共通のテーブルは、`$blogIds` に関係なく含まれます。

| blogIds | 動作 |
|---------|------|
| `[]`（空） | ネットワーク全体 |
| `[1]` | メインサイトのみ |
| `[2]` | サブサイト 2 のみ |

## セキュリティデフォルト

`WpOptionsTransformer` と `WpUserMetaTransformer` を `DatabaseExporter` に渡したときに適用されます。渡さなければ、行はそのまま出力されます。

- トランジェント（`_transient_*`、`_site_transient_*`）と WooCommerce のセッション（`_wc_session_*`）はデフォルトで除外
- セッショントークン（`session_tokens`）はデフォルトで除外
- `active_plugins` は空配列 `a:0:{}` にリセット
- `template` / `stylesheet` は空文字にリセット

## 設定 (ExportConfiguration)

| オプション | デフォルト | 説明 |
|----------|----------|------|
| `dbPrefix` | `''` | 実際のテーブルプレフィックス（`wp_` など） |
| `tablePrefix` | `'WPPACK_PREFIX_'` | 出力に使うプレフィックスのプレースホルダ |
| `excludeTables` | `[]` | 除外テーブル名リスト（プレフィックスなし） |
| `includeTables` | `[]` | 含めるテーブル名リスト（プレフィックスなし。空 = 全テーブル） |
| `additionalPrefixes` | `[]` | `dbPrefix` 以外で対象に含めるテーブルのプレフィックス |
| `blogIds` | `[]` | 対象サイトの ID（空 = 全サイト） |
| `batchSize` | `1000` | SELECT バッチサイズ |
| `transactionSize` | `1000` | SQL 出力の 1 トランザクションの行数 |
| `excludeOptionPrefixes` | `['_transient_', '_site_transient_', '_wc_session_']` | wp_options から除外するプレフィックス |
| `excludeUserMetaKeys` | `['session_tokens']` | wp_usermeta から除外するメタキー |
| `resetActivePlugins` | `true` | active_plugins を空にリセット |
| `resetTheme` | `true` | `template` / `stylesheet` を空文字にリセット |
| `replacePrefixInValues` | `true` | `option_name` と `meta_key` の先頭のテーブルプレフィックスをプレースホルダに置換 |

## 使用例

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\SchemaReader\MySQLSchemaReader;
use WPPack\Component\DatabaseExport\DatabaseExporter;
use WPPack\Component\DatabaseExport\ExportConfiguration;
use WPPack\Component\DatabaseExport\RowTransformer\WpOptionsTransformer;
use WPPack\Component\DatabaseExport\RowTransformer\WpUserMetaTransformer;
use WPPack\Component\DatabaseExport\TableFilter\PrefixTableFilter;
use WPPack\Component\DatabaseExport\Writer\WpressSqlWriter;

$db = new DatabaseManager();
$config = new ExportConfiguration(dbPrefix: $db->basePrefix());

$exporter = new DatabaseExporter(
    db: $db,
    schemaReader: new MySQLSchemaReader(),
    writer: new WpressSqlWriter(),
    tableFilter: new PrefixTableFilter($config),
    rowTransformers: [
        new WpOptionsTransformer($config),
        new WpUserMetaTransformer($config),
    ],
);

$outputStream = fopen('/path/to/database.sql', 'wb');
$exporter->export($outputStream, $config);
fclose($outputStream);

// 文字列で受け取る場合
$sql = $exporter->exportToString($config);
```

対象のテーブルが 1 つもなければ、`WPPack\Component\DatabaseExport\Exception\ExportException` を投げます。

### SQLite / PostgreSQL から読み取る

エンジンに合った SchemaReader を渡します。db.php ドロップインを使っているときも、ほかは上の例と同じです。

```php
use WPPack\Component\Database\Bridge\Sqlite\SchemaReader\SqliteSchemaReader;
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();
$reader = new SqliteSchemaReader(); // PostgreSQL / Aurora DSQL では PostgreSQLSchemaReader
```

## 依存関係

```mermaid
flowchart TB
    n1["wppack/database-export"]
    n2["wppack/database"]
    n1 -->|"requires"| n2
```

SQLite / PostgreSQL の SchemaReader は `wppack/sqlite-database` / `wppack/postgresql-database` にあります。wpress アーカイブを作るには `wppack/wpress` を使います。

## 関連ドキュメント

- [Database コンポーネント](../database/README.md) — ドライバ、プラットフォーム、クエリ変換
- [Query Translation Architecture](../database/query-translation.md) — MySQL → SQLite/PostgreSQL 変換の詳細
- [プラグイン比較](../database/plugin-comparison.md) — 既存プラグインとの機能比較
