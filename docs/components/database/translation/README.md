# Query translation

English | [日本語](../../../ja/components/database/translation/README.md)

On engines other than MySQL, the MySQL statements of WordPress and plugins are translated to the syntax of the engine when they run. This page describes what is translated and what happens when a statement cannot be translated.

## Where to start

| Goal | Page |
|---|---|
| Look up functions such as `DATE_FORMAT()` and `GROUP_CONCAT()` | [Functions](functions.md) |
| Look up statements such as `INSERT`, `CREATE TABLE` and `SHOW` | [Statements](statements.md) |
| Check the differences and limits on SQLite | [Translation for SQLite](sqlite.md) |
| Check the differences and limits on PostgreSQL | [Translation for PostgreSQL](postgresql.md) |
| Check the differences and limits on Aurora DSQL | [Translation for Aurora DSQL](aurora-dsql.md) |
| Understand how the translation works and why | [Design of the translation](design.md) |

## What is translated

| Engine | Translation |
|---|---|
| MySQL, MariaDB, Aurora MySQL (Data API) | None |
| SQLite | To SQLite syntax |
| PostgreSQL, Aurora PostgreSQL (Data API) | To PostgreSQL syntax |
| Aurora DSQL | Statements that change the schema to DSQL syntax, everything else to PostgreSQL syntax |

Function names and symbols inside string values are not translated.

The SQL of 470 widely used plugins was examined and the translations they need were added. Automated tests verify for representative patterns that the results match MySQL 8.4. This does not mean that every statement is supported.

## When a statement cannot be translated

A statement that cannot be translated is not run, and an exception is thrown. This prevents wrong results.

| Exception | Cause |
|---|---|
| `UnsupportedFeatureException` | The statement uses a feature the engine does not support |
| `ParserFailureException` | The SQL cannot be parsed |

`$wpdb` returns `false` instead of throwing, and sets `$wpdb->last_error` to a message that starts with `[Translation]`.

These features cannot be translated for either SQLite or PostgreSQL.

- Full-text search (`MATCH ... AGAINST`)
- An `UPDATE` that changes several tables at once

For the limits of each engine, see [SQLite](sqlite.md#limits), [PostgreSQL](postgresql.md#limits) and [Aurora DSQL](aurora-dsql.md#unsupported-statements).
