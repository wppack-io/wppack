# Design of the translation

English | [日本語](../../../ja/components/database/translation/design.md)

This page describes how the translation works and why this approach was chosen. It is for developers who change the translation.

## Approaches

| Approach | Description | Advantages | Disadvantages |
|---|---|---|---|
| User-defined functions (UDF) | Implement the MySQL functions in PHP and register them with the engine | The SQL stays unchanged, and the behavior of MySQL can be reproduced exactly | PHP is called for every row, which is slow. Indexes cannot be used. Not available on PostgreSQL. Syntax such as `INTERVAL` cannot be translated |
| Rewriting tokens | Split the SQL into tokens and rewrite them from start to end | Fast, and keeps the original formatting | The structure of the statement is unknown. Telling `LEFT JOIN` from `LEFT()` and handling `CREATE TABLE` are difficult |
| Abstract syntax tree (AST) | Parse the SQL and translate it by its structure | The structure is known exactly. The same tree serves several engines | Parsing has a cost. The parser in use does not break down expressions |

## The chosen approach

The translation is based on the AST. Expressions are handled by rewriting tokens.

```mermaid
flowchart TB
    sql["SQL"] --> parser["Parser"]
    parser --> ast["AST (structure)"]
    parser --> tokens["TokensList (token list)"]
    ast --> routing["statement type routing"]
    routing --> handler["handler per statement"]
    tokens --> rewriter["QueryRewriter<br/>(consume / skip / add)"]
    handler <-->|"refers to the AST context"| rewriter
    handler --> target["target SQL"]
```

| Layer | Role | Technique |
|---------|------|---------|
| Statement routing | Tells SELECT/INSERT/CREATE and so on apart | AST (`$stmt instanceof SelectStatement`) |
| Structural translation | LIMIT, INSERT IGNORE, ON DUPLICATE KEY | AST data (`$stmt->limit`, `$stmt->options`) |
| DDL construction | Types and constraints of CREATE TABLE | Direct walk of the AST `CreateDefinition[]` |
| Expression translation | Function renames, structural translation (LEFT, IF, and so on) | QueryRewriter token operations |
| Literal protection | Function names inside strings are not translated | `TokenType::String` is skipped automatically |
| Identifier translation | Backquotes → double quotes | Automatic in QueryRewriter (on consume) |

## Where UDFs are used

UDFs are used only on SQLite, in these cases.

- SQLite has no equivalent, as for `REGEXP`
- A calculation is needed to get the same result as MySQL, as for the end of the month in `DATE_ADD`, `DATE_FORMAT` and `WEEK`

What SQLite can express itself, such as `NOW()` and `IF()`, is translated: a UDF calls PHP for every row, while translated SQL runs in SQLite alone.

## Adding a translation

- Translations are in `Bridge/{Sqlite,PostgreSQL,AuroraDSQL}/src/Translator/`.
- SQL that cannot be supported throws an `UnsupportedFeatureException`. It is never passed through unchanged.
- Add the SQL of plugins to `src/Component/Database/tests/Fixtures/plugin-queries.php`. It is compared with the results of MySQL 8.4 (`mysql-results.php`).

For the differences from existing plugins, see [Plugin comparison](../plugin-comparison.md).
