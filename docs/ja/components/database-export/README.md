# DatabaseExport

[English](../../../components/database-export/README.md) | 日本語

WordPress のデータベースを、SQL、JSON、CSV で出力するコンポーネントです。MySQL、MariaDB、SQLite、PostgreSQL、Aurora DSQL から読み取ることができます。SQL は、どのデータベースから読み取った場合も MySQL の形式で出力され、All-in-One WP Migration の `.wpress` アーカイブに使用できます。

```mermaid
flowchart LR
    mysql[("MySQL / MariaDB")] --> exporter["DatabaseExporter"]
    sqlite[("SQLite")] --> exporter
    pgsql[("PostgreSQL / Aurora DSQL")] --> exporter
    exporter --> sql["SQL（MySQL の形式）"]
    exporter --> json["JSON"]
    exporter --> csv["CSV"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| データベースを SQL で出力する | このページの[SQL で出力する](#sql-で出力する) |
| SQLite、PostgreSQL、Aurora DSQL から読み取る | このページの[データベースに合わせて SchemaReader を選択する](#データベースに合わせて-schemareader-を選択する) |
| JSON、CSV で出力する | このページの[出力形式を選択する](#出力形式を選択する) |
| 対象のテーブルやサイトを限定する | このページの[対象を限定する](#対象を限定する) |
| 出力しないデータ、初期化されるデータを確認する | このページの[除外、初期化されるデータ](#除外初期化されるデータ) |
| 設定項目、型の変換、クラスを調べる | [リファレンス](reference.md) |
| `.wpress` アーカイブを作成する | [Wpress](../wpress/README.md) |

## インストール

```bash
composer require wppack/database-export
```

SQLite、PostgreSQL、Aurora DSQL から読み取る場合は、次のパッケージも必要です。

| データベース | パッケージ |
|---|---|
| SQLite | `wppack/sqlite-database` |
| PostgreSQL、Aurora DSQL | `wppack/postgresql-database` |

## SQL で出力する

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
```

文字列で受け取る場合は、`exportToString()` を使用します。

```php
$sql = $exporter->exportToString($config);
```

対象のテーブルが 1 つもない場合は、`WPPack\Component\DatabaseExport\Exception\ExportException` がスローされます。

テーブル名のプレフィックスは、プレースホルダ `WPPACK_PREFIX_` に置き換えて出力されます。All-in-One WP Migration で読み込む場合は、`SERVMASK_PREFIX_` を指定します。

```php
$config = new ExportConfiguration(
    dbPrefix: $db->basePrefix(),
    tablePrefix: 'SERVMASK_PREFIX_',
);
```

## データベースに合わせて SchemaReader を選択する

`DatabaseExporter` の `schemaReader` に、読み取るデータベースに合ったクラスを渡します。`db.php` ドロップインを使用している場合も、ほかの指定は上の例と同じです。

| データベース | クラス | 名前空間 |
|---|---|---|
| MySQL、MariaDB | `MySQLSchemaReader` | `WPPack\Component\Database\SchemaReader` |
| MariaDB（`VECTOR` 型をバイナリとして扱う） | `MariadbSchemaReader` | `WPPack\Component\Database\SchemaReader` |
| SQLite | `SqliteSchemaReader` | `WPPack\Component\Database\Bridge\Sqlite\SchemaReader` |
| PostgreSQL、Aurora DSQL | `PostgreSQLSchemaReader` | `WPPack\Component\Database\Bridge\PostgreSQL\SchemaReader` |

## 出力形式を選択する

`DatabaseExporter` の `writer` に、次のいずれかを渡します。名前空間は `WPPack\Component\DatabaseExport\Writer` です。すべてのデータベースで使用できます。

| クラス | 形式 | バイナリデータ |
|---|---|---|
| `WpressSqlWriter` | MySQL の SQL | `0x...` の 16 進数リテラル |
| `JsonWriter` | JSON | Base64 |
| `CsvWriter` | CSV（RFC 4180） | Base64 |

出力の例は[リファレンス](reference.md#出力形式)を参照してください。

## 対象を限定する

`PrefixTableFilter` は、`ExportConfiguration` の設定に従って、対象のテーブルを選択します。

```php
$config = new ExportConfiguration(
    dbPrefix: $db->basePrefix(),
    excludeTables: ['actionscheduler_logs'], // プレフィックスを除いた名前
    blogIds: [2],
);
```

マルチサイトでは、`blogIds` で対象のサイトを指定します。

| `blogIds` | 対象 |
|---|---|
| `[]`（デフォルト） | ネットワーク全体 |
| `[1]` | メインサイトのみ |
| `[2]` | サブサイト 2 のみ |

`users`、`usermeta`、`site` など、ネットワークで共通のテーブルは、`blogIds` に関係なく出力されます。

## 除外、初期化されるデータ

`WpOptionsTransformer` と `WpUserMetaTransformer` を渡すと、デフォルトでは次のように変換されます。渡さない場合は、行がそのまま出力されます。

| データ | 動作 |
|---|---|
| トランジェント（`_transient_*`、`_site_transient_*`） | 除外する |
| WooCommerce のセッション（`_wc_session_*`） | 除外する |
| ログインのセッショントークン（`session_tokens`） | 除外する |
| 有効なプラグイン（`active_plugins`） | 空の配列（`a:0:{}`）に変更する |
| テーマ（`template`、`stylesheet`） | 空の文字列に変更する |

動作は [ExportConfiguration](reference.md#exportconfiguration) で変更できます。
