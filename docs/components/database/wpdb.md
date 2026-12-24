# Replacing `$wpdb`

English | [日本語](../../ja/components/database/wpdb.md)

With the [`db.php` drop-in](engines/README.md#setup), `$wpdb` is a `WPPackWpdb`. Existing plugins need no changes. This page describes where it behaves like the standard `wpdb` and where it does not.

## Same as the standard

- `prepare()` is the standard implementation and returns the same string. Code that concatenates the result with other SQL or uses it as a cache key works as before.
- Values in results are strings or `NULL`.
- On failure, methods return `false` and set `$wpdb->last_error`.
- `insert()`, `update()`, `delete()` and `replace()` take the table name with the prefix.

```php
$wpdb->insert($wpdb->posts, ['post_title' => 'Hello']);
$wpdb->insert($wpdb->prefix . 'analytics', ['url' => '/about']);
```

## Different from the standard

| Item | Behavior |
|---|---|
| Sending values | String values are taken out of the SQL and sent with a prepared statement |
| The `query` filter for `insert()` and the like | Not applied |
| `$wpdb->last_query` after `insert()` and the like | SQL with `?` in place of the values |
| `$wpdb->last_params` | The values that were sent (not in the standard `wpdb`) |
| `$wpdb->set_charset()` | Does nothing. The character set is set when connecting |
| `last_error` when the SQL cannot be translated | A message that starts with `[Translation]` |
| `SELECT FOUND_ROWS()` | On engines other than MySQL, counts the rows of the query without its final `LIMIT` |

## Taking out values

`query()` takes the string values out of `SELECT`, `INSERT`, `REPLACE`, `UPDATE` and `DELETE` statements.

```
Result of prepare()  UPDATE t SET name = 'O\'Brien' WHERE id = 1
SQL that is sent     UPDATE t SET name = ? WHERE id = 1   values: ["O'Brien"]
```

| Position of the value | How it is sent |
|---|---|
| Strings on the right of comparisons (`=`, `LIKE` and so on), in `IN (...)`, `VALUES (...)` and `SET` | Separately from the SQL |
| Numbers, empty strings, function arguments, the bounds of `BETWEEN`, columns of `SELECT`, anything after `GROUP BY`, parts of an expression | In the SQL |

In these cases, all values stay in the SQL. Values that stay in the SQL have been escaped by `prepare()`.

- The SQL contains a literal `?`
- It uses user variables (`@n`)
- It has more than 30,000 values to take out

## Recorded queries

`SAVEQUERIES`, the logger and events receive the SQL with `?`. With `SAVEQUERIES`, `params` and `interpolated_sql` in `$wpdb->queries[n][4]` also hold the values and the SQL with the values embedded.

`$wpdb->last_query` holds the SQL with its values, as in the standard, except after `insert()` and the like.
