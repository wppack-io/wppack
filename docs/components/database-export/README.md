# DatabaseExport component

English | [日本語](../../ja/components/database-export/README.md)

**Package:** `wppack/database-export`
**Namespace:** `WPPack\Component\DatabaseExport\`
**Category:** Data

Exports a WordPress database as SQL / JSON / CSV. It can write SQL compatible with wpress (All-in-One WP Migration), and reads from MySQL, MariaDB, SQLite and PostgreSQL.

## Installation

```bash
composer require wppack/database-export
```

## Multi-engine support

Whatever database engine it reads from, the SQL output is in **MySQL format** (wpress-compatible).

```mermaid
flowchart LR
    mysql[("MySQL DB")] --> out["MySQL SQL output"]
    sqlite[("SQLite DB")] -->|"types converted"| out
    pgsql[("PostgreSQL DB")] -->|"types converted"| out
    dsql[("Aurora DSQL")] -->|"types converted"| out
```

| Feature | MySQL | SQLite | PostgreSQL | DSQL |
|------|:---:|:---:|:---:|:---:|
| JSON export | ✅ | ✅ | ✅ | ✅ |
| CSV export | ✅ | ✅ | ✅ | ✅ |
| SQL export | ✅ | ✅ | ✅ | ✅ |
| Reading the schema | ✅ MySQLSchemaReader | ✅ SqliteSchemaReader | ✅ PostgreSQLSchemaReader | ✅ PostgreSQLSchemaReader |

## Architecture

```mermaid
flowchart TB
    schema["SchemaReader<br/>(engine-specific)"]
    filter["TableFilter<br/>(filters the WordPress tables)"]
    exporter["DatabaseExporter<br/>(reads the data with batched SELECTs)"]
    row["RowTransformer<br/>(WordPress-specific conversion, optional)"]
    writer["ExportWriter<br/>(output by format)"]
    schema -->|"list of tables + schemas (as MySQL DDL)"| filter
    filter -->|"tables to export"| exporter
    exporter --> row
    row -->|"rows"| writer
    writer --> sql["WpressSqlWriter<br/>(MySQL SQL)"]
    writer --> json["JsonWriter<br/>(JSON)"]
    writer --> csv["CsvWriter<br/>(CSV)"]
```

## SchemaReader

Converts the schema of each engine to MySQL-compatible CREATE TABLE SQL. For SQLite and PostgreSQL it only outputs the column types, `NOT NULL`, `AUTO_INCREMENT` and the primary key. `DEFAULT` and indexes other than the primary key are not included.

| SchemaReader | Engine | How the schema is read |
|-------------|--------|---------------|
| `MySQLSchemaReader` | MySQL / MariaDB | `SHOW CREATE TABLE` (Database core) |
| `MariadbSchemaReader` | MariaDB | Extends `MySQLSchemaReader` and treats `VECTOR` as binary (Database core) |
| `SqliteSchemaReader` | SQLite | `PRAGMA table_info` (Bridge/Sqlite) |
| `PostgreSQLSchemaReader` | PostgreSQL / DSQL | `information_schema` (Bridge/PostgreSQL) |

### SQLite → MySQL type conversion

Types are converted from those of the SQLite columns (their affinity). The original MySQL types (such as `varchar(191)`) are not restored.

| SQLite | MySQL |
|--------|-------|
| `INTEGER` | `bigint(20)` |
| `TEXT` | `longtext` |
| `REAL` | `double` |
| `BLOB` | `longblob` |

### PostgreSQL → MySQL type conversion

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

Writes a MySQL-compatible SQL dump. Compatible with wpress / All-in-One WP Migration.

- `DROP TABLE IF EXISTS` + `CREATE TABLE` + `INSERT` statements
- Batches wrapped in `START TRANSACTION` / `COMMIT`
- Replaces the table prefix with a placeholder (`WPPACK_PREFIX_`). For import with All-in-One WP Migration, set `tablePrefix: 'SERVMASK_PREFIX_'`
- MySQL escapes (`\'`, `\"`, `\\`, `\n`, `\r`, `\0`, `\Z`)
- Binary data as `0x...` hex literals

### JsonWriter

Streaming JSON:
```json
{"tables": {"wp_posts": {"columns": [...], "rows": [[...], ...]}}}
```

Binary data is written as Base64.

### CsvWriter

RFC 4180 CSV:
```
--- wp_posts ---
ID,post_title,post_status
1,"Hello World",publish
```

`NULL` is written as an empty field, binary data as Base64.

## Multisite support

With `PrefixTableFilter`, `ExportConfiguration::$blogIds` controls which sites are exported. Tables shared by the network, such as `users`, `usermeta` and `site`, are included whatever `$blogIds` says.

| blogIds | Behavior |
|---------|------|
| `[]` (empty) | The whole network |
| `[1]` | The main site only |
| `[2]` | Subsite 2 only |

## Secure defaults

These apply when `WpOptionsTransformer` and `WpUserMetaTransformer` are passed to `DatabaseExporter`. Without them, rows are written as they are.

- Transients (`_transient_*`, `_site_transient_*`) and WooCommerce sessions (`_wc_session_*`) are excluded by default
- Session tokens (`session_tokens`) are excluded by default
- `active_plugins` is reset to an empty array, `a:0:{}`
- `template` / `stylesheet` are reset to an empty string

## Configuration (ExportConfiguration)

| Option | Default | Description |
|----------|----------|------|
| `dbPrefix` | `''` | The actual table prefix (such as `wp_`) |
| `tablePrefix` | `'WPPACK_PREFIX_'` | Placeholder for the prefix in the output |
| `excludeTables` | `[]` | Tables to exclude (without the prefix) |
| `includeTables` | `[]` | Tables to include (without the prefix; empty = all tables) |
| `additionalPrefixes` | `[]` | Prefixes of tables to include besides `dbPrefix` |
| `blogIds` | `[]` | IDs of the sites to export (empty = all sites) |
| `batchSize` | `1000` | Batch size of the SELECTs |
| `transactionSize` | `1000` | Rows per transaction in the SQL output |
| `excludeOptionPrefixes` | `['_transient_', '_site_transient_', '_wc_session_']` | Prefixes of options to exclude from wp_options |
| `excludeUserMetaKeys` | `['session_tokens']` | Meta keys to exclude from wp_usermeta |
| `resetActivePlugins` | `true` | Reset active_plugins to empty |
| `resetTheme` | `true` | Reset `template` / `stylesheet` to an empty string |
| `replacePrefixInValues` | `true` | Replace the table prefix at the start of `option_name` and `meta_key` with the placeholder |

## Example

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

// To get a string instead
$sql = $exporter->exportToString($config);
```

If there is no table to export, a `WPPack\Component\DatabaseExport\Exception\ExportException` is thrown.

### Reading from SQLite / PostgreSQL

Pass the SchemaReader of the engine. The rest of the example above stays the same, with the db.php drop-in as well.

```php
use WPPack\Component\Database\Bridge\Sqlite\SchemaReader\SqliteSchemaReader;
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();
$reader = new SqliteSchemaReader(); // PostgreSQLSchemaReader on PostgreSQL / Aurora DSQL
```

## Dependencies

```mermaid
flowchart TB
    n1["wppack/database-export"]
    n2["wppack/database"]
    n1 -->|"requires"| n2
```

The SchemaReaders of SQLite / PostgreSQL are in `wppack/sqlite-database` / `wppack/postgresql-database`. To create wpress archives, use `wppack/wpress`.

## Related documentation

- [Database component](../database/README.md) — drivers, platforms, query translation
- [Query Translation Architecture](../database/query-translation.md) — details of the MySQL → SQLite/PostgreSQL conversion
- [Plugin comparison](../database/plugin-comparison.md) — feature comparison with existing plugins
