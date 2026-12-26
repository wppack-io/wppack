# DatabaseExport リファレンス

[English](../../../components/database-export/reference.md) | 日本語

処理の流れ、設定項目、出力形式、型の変換の一覧です。使い方は [DatabaseExport](README.md) を参照してください。

## 処理の流れ

```mermaid
flowchart TB
    schema["SchemaReader<br/>データベースごとの実装"]
    filter["TableFilter<br/>対象のテーブルを選択"]
    exporter["DatabaseExporter<br/>一定の行数ごとに SELECT"]
    row["RowTransformer<br/>行の変換、除外（任意）"]
    writer["ExportWriter<br/>形式ごとの出力"]
    schema -->|"テーブルの一覧"| filter
    filter -->|"対象のテーブル"| exporter
    schema -->|"テーブルの定義（MySQL の DDL）と行"| exporter
    exporter --> row
    row --> writer
```

## ExportConfiguration

| 設定項目 | デフォルト | 説明 |
|---|---|---|
| `dbPrefix` | `''` | 実際のテーブルのプレフィックス（`wp_` など） |
| `tablePrefix` | `'WPPACK_PREFIX_'` | 出力で使用するプレフィックスのプレースホルダ |
| `excludeTables` | `[]` | 除外するテーブル（プレフィックスを除いた名前） |
| `includeTables` | `[]` | 対象のテーブル（プレフィックスを除いた名前）。空の場合はすべて |
| `additionalPrefixes` | `[]` | `dbPrefix` のほかに対象とするテーブルのプレフィックス |
| `blogIds` | `[]` | 対象のサイトの ID。空の場合はすべて |
| `batchSize` | `1000` | 1 回の SELECT で読み取る行数 |
| `transactionSize` | `1000` | SQL の出力で、1 つのトランザクションに含める行数 |
| `excludeOptionPrefixes` | `['_transient_', '_site_transient_', '_wc_session_']` | `wp_options` から除外するオプション名のプレフィックス |
| `excludeUserMetaKeys` | `['session_tokens']` | `wp_usermeta` から除外するメタキー |
| `resetActivePlugins` | `true` | `active_plugins` を空の配列に変更する |
| `resetTheme` | `true` | `template` と `stylesheet` を空の文字列に変更する |
| `replacePrefixInValues` | `true` | `option_name` と `meta_key` の先頭にあるテーブルのプレフィックスを、プレースホルダに置き換える |

`includeTables`、`excludeTables`、`additionalPrefixes`、`blogIds` は `PrefixTableFilter` が、`excludeOptionPrefixes` 以降は `WpOptionsTransformer` と `WpUserMetaTransformer` が参照します。

## 出力形式

### WpressSqlWriter

MySQL 互換の SQL を出力します。

- テーブルごとに `DROP TABLE IF EXISTS`、`CREATE TABLE`、`INSERT` を出力します。
- `INSERT` は、`transactionSize` の行数ごとに `START TRANSACTION` と `COMMIT` で囲みます。
- テーブル名のプレフィックスを、`tablePrefix` の値に置き換えます。
- 文字列は MySQL の形式でエスケープします（`\'`、`\"`、`\\`、`\n`、`\r`、`\0`、`\Z`）。

### JsonWriter

```json
{"tables":{"wp_posts":{"columns":["ID","post_title"],"rows":[[1,"Hello World"]]}}}
```

数値は、データベースから読み取った桁のまま出力します。大きな整数や小数を読み込む場合は、精度を維持できる JSON パーサーを使用してください。

### CsvWriter

テーブルごとに、テーブル名の行、列名の行、データの行を出力します。`NULL` は空欄です。

```text
--- wp_posts ---
ID,post_title,post_status
1,"Hello World",publish
```

## SchemaReader

テーブルの定義を読み取り、MySQL 互換の `CREATE TABLE` に変換します。

| SchemaReader | 読み取り方法 |
|---|---|
| `MySQLSchemaReader`、`MariadbSchemaReader` | `SHOW CREATE TABLE` |
| `SqliteSchemaReader` | `PRAGMA table_info` |
| `PostgreSQLSchemaReader` | `information_schema` |

SQLite と PostgreSQL では、カラムの型、`NOT NULL`、`AUTO_INCREMENT`、主キーだけを出力します。`DEFAULT` と、主キー以外のインデックスは含まれません。

### SQLite の型の変換

SQLite のカラムの型から変換します。元の MySQL の型（`varchar(191)` など）は復元しません。

| SQLite | MySQL |
|---|---|
| `INTEGER` | `BIGINT(20)` |
| `TEXT` | `LONGTEXT` |
| `REAL` | `DOUBLE` |
| `BLOB` | `LONGBLOB` |

### PostgreSQL の型の変換

| PostgreSQL | MySQL |
|---|---|
| `bigint` | `BIGINT(20)` |
| `integer` | `INT(11)` |
| `smallint` | `SMALLINT(6)` |
| `text` | `LONGTEXT` |
| `character varying(N)` | `VARCHAR(N)` |
| `timestamp` | `DATETIME` |
| `bytea` | `LONGBLOB` |
| `jsonb`、`json` | `JSON` |
| `boolean` | `TINYINT(1)` |

## 関連ページ

- [Database](../database/README.md): データベースの接続と SQL の実行
- [クエリ変換](../database/translation/README.md): MySQL の SQL から SQLite、PostgreSQL への変換
- [プラグイン比較](../database/plugin-comparison.md): 既存のプラグインとの機能の比較
