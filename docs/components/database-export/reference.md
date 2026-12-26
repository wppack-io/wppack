# DatabaseExport reference

English | [日本語](../../ja/components/database-export/reference.md)

The flow, the settings, the output formats and the type conversions. For how to use them, see [DatabaseExport](README.md).

## Flow

```mermaid
flowchart TB
    schema["SchemaReader<br/>one for each database"]
    filter["TableFilter<br/>selects the tables"]
    exporter["DatabaseExporter<br/>reads in batches with SELECT"]
    row["RowTransformer<br/>converts or skips rows (optional)"]
    writer["ExportWriter<br/>writes the format"]
    schema -->|"list of tables"| filter
    filter -->|"tables to export"| exporter
    schema -->|"table definitions (MySQL DDL) and rows"| exporter
    exporter --> row
    row --> writer
```

## ExportConfiguration

| Setting | Default | Description |
|---|---|---|
| `dbPrefix` | `''` | The actual table prefix (such as `wp_`) |
| `tablePrefix` | `'WPPACK_PREFIX_'` | Placeholder for the prefix in the output |
| `excludeTables` | `[]` | Tables to exclude (names without the prefix) |
| `includeTables` | `[]` | Tables to include (names without the prefix). All if empty |
| `additionalPrefixes` | `[]` | Prefixes of tables to include besides `dbPrefix` |
| `blogIds` | `[]` | IDs of the sites to export. All if empty |
| `batchSize` | `1000` | Rows read by one SELECT |
| `transactionSize` | `1000` | Rows per transaction in the SQL output |
| `excludeOptionPrefixes` | `['_transient_', '_site_transient_', '_wc_session_']` | Prefixes of the option names to exclude from `wp_options` |
| `excludeUserMetaKeys` | `['session_tokens']` | Meta keys to exclude from `wp_usermeta` |
| `resetActivePlugins` | `true` | Reset `active_plugins` to an empty array |
| `resetTheme` | `true` | Reset `template` and `stylesheet` to an empty string |
| `replacePrefixInValues` | `true` | Replace the table prefix at the start of `option_name` and `meta_key` with the placeholder |

`PrefixTableFilter` reads `includeTables`, `excludeTables`, `additionalPrefixes` and `blogIds`. `WpOptionsTransformer` and `WpUserMetaTransformer` read `excludeOptionPrefixes` and the settings below it.

## Output formats

### WpressSqlWriter

Writes MySQL-compatible SQL.

- For each table, `DROP TABLE IF EXISTS`, `CREATE TABLE` and `INSERT` statements.
- The `INSERT` statements are wrapped in `START TRANSACTION` and `COMMIT` for every `transactionSize` rows.
- The prefix of the table names is replaced with the value of `tablePrefix`.
- Strings are escaped as in MySQL (`\'`, `\"`, `\\`, `\n`, `\r`, `\0`, `\Z`).

### JsonWriter

```json
{"tables":{"wp_posts":{"columns":["ID","post_title"],"rows":[[1,"Hello World"]]}}}
```

Numbers are written with the digits read from the database. To read large integers or decimals back, use a JSON parser that keeps their precision.

### CsvWriter

For each table, a line with the table name, a line with the column names, and the rows. `NULL` is an empty field.

```text
--- wp_posts ---
ID,post_title,post_status
1,"Hello World",publish
```

## SchemaReader

Reads the table definitions and converts them to a MySQL-compatible `CREATE TABLE`.

| SchemaReader | How it reads |
|---|---|
| `MySQLSchemaReader`, `MariadbSchemaReader` | `SHOW CREATE TABLE` |
| `SqliteSchemaReader` | `PRAGMA table_info` |
| `PostgreSQLSchemaReader` | `information_schema` |

For SQLite and PostgreSQL, only the column types, `NOT NULL`, `AUTO_INCREMENT` and the primary key are written. `DEFAULT` and indexes other than the primary key are not included.

### Type conversion from SQLite

Types are converted from those of the SQLite columns. The original MySQL types (such as `varchar(191)`) are not restored.

| SQLite | MySQL |
|---|---|
| `INTEGER` | `BIGINT(20)` |
| `TEXT` | `LONGTEXT` |
| `REAL` | `DOUBLE` |
| `BLOB` | `LONGBLOB` |

### Type conversion from PostgreSQL

| PostgreSQL | MySQL |
|---|---|
| `bigint` | `BIGINT(20)` |
| `integer` | `INT(11)` |
| `smallint` | `SMALLINT(6)` |
| `text` | `LONGTEXT` |
| `character varying(N)` | `VARCHAR(N)` |
| `timestamp` | `DATETIME` |
| `bytea` | `LONGBLOB` |
| `jsonb`, `json` | `JSON` |
| `boolean` | `TINYINT(1)` |

## Related pages

- [Database](../database/README.md): connecting to databases and running SQL
- [Query translation](../database/translation/README.md): translating MySQL statements to SQLite and PostgreSQL
- [Plugin comparison](../database/plugin-comparison.md): comparing the features with existing plugins
