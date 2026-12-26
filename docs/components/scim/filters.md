# Filters

English | [日本語](../../ja/components/scim/filters.md)

The `filter` parameter narrows down the lists of users and groups with conditions (RFC 7644 §3.4.2.2).

```
GET /wp-json/scim/v2/Users?filter=userName eq "john"
```

## Operators

| Operator | Description | Example |
|---|---|---|
| `eq` | Equal | `userName eq "john"` |
| `ne` | Not equal | `active ne false` |
| `co` | Contains | `displayName co "Smith"` |
| `sw` | Starts with | `userName sw "j"` |
| `ew` | Ends with | `emails.value ew "@example.com"` |
| `pr` | Has a value | `externalId pr` |

No attribute supports `gt`, `ge`, `lt` and `le`. They return `invalidFilter` (400).

Combine conditions with `and` and `or`. `and` takes precedence. Parentheses change the precedence.

```
userName eq "john" and active eq true

name.familyName eq "Smith" or name.familyName eq "Jones"

(name.familyName eq "Smith" or externalId eq "a1b2") and active eq true
```

## User filters

The conditions are converted to a single `WP_User_Query`.

| SCIM attribute | `WP_User_Query` argument |
|---|---|
| `userName` | `login` (`eq`), `search` (`user_login` column) |
| `displayName` | `search` (`display_name` column) |
| `emails.value` | `search` (`user_email` column) |
| `name.givenName` | `meta_query` (`first_name`) |
| `name.familyName` | `meta_query` (`last_name`) |
| `externalId` | `meta_query` (`_wppack_scim_external_id`) |
| `active` | `meta_query` (`_wppack_scim_active`) |

Attribute names are case-sensitive. Attributes that are not in the table return `invalidFilter` (400).

Only users created by SCIM, and users whose `active` was saved by SCIM, have the user meta for `active`.

### Limits on combinations

Conditions beyond these limits return `invalidFilter` (400).

- Both sides of an `or` must be attributes in user meta (`name.givenName`, `name.familyName`, `externalId`, `active`).
- An `and` can contain only one of these conditions:
  - `co`, `sw` or `ew` on `userName`
  - `eq`, `co`, `sw` or `ew` on `displayName` or `emails.value`

## Group filters

`id` and `displayName` are supported. Values are compared case-insensitively. `and` and `or` can be combined freely. Other attributes return `invalidFilter` (400).
