# PATCH

English | [日本語](../../ja/components/scim/patch.md)

Describes the PATCH requests (RFC 7644 §3.5.2) that update parts of users and groups.

```json
{
  "schemas": ["urn:ietf:params:scim:api:messages:2.0:PatchOp"],
  "Operations": [
    {
      "op": "replace",
      "path": "name.givenName",
      "value": "Jane"
    },
    {
      "op": "replace",
      "path": "active",
      "value": false
    }
  ]
}
```

## Operations

| `op` | Description | Example |
|---|---|---|
| `add` | Adds an attribute. For a multi-valued attribute, adds to the existing values | `{"op": "add", "path": "emails", "value": [...]}` |
| `replace` | Replaces an attribute | `{"op": "replace", "path": "name.givenName", "value": "Jane"}` |
| `remove` | Removes an attribute. For a multi-valued attribute, `value` can select the values to remove | `{"op": "remove", "path": "members", "value": [{"value": "5"}]}` |

- `op` is case-insensitive.
- `path` is optional for `add` and `replace`. Without it, the object in `value` is merged into the resource.
- A `remove` on an attribute of a user [clears the saved value](attributes.md#clearing-values).
- A `remove` on the `displayName` of a group returns `invalidValue` (400).
- `userName` and `id` cannot be changed. An attempt to change them returns `mutability` (400).

## Specifying the path

| Attribute | Example |
|---|---|
| Nested attribute | `name.givenName` |
| Attribute of a schema extension | `urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department` |
| Attribute with the name of a core schema | `urn:ietf:params:scim:schemas:core:2.0:User:displayName` (same as `displayName`) |

### Selecting values with a condition

For a multi-valued attribute, a condition in `path` selects the values to change.

| `path` | Behavior |
|---|---|
| `emails[type eq "work"].value` | Changes only the `value` of the email address whose `type` is `work` |
| `members[value eq "5"]` (`remove`) | Removes only the member with ID 5 |
| `emails[type eq "home"].primary` (`remove`) | Removes only `primary` of the email address whose `type` is `home` |

Values are compared case-insensitively. Boolean values can be compared too, as in `primary eq true`.

If no value matches the condition of an `add` or `replace`, the behavior is as follows.

- If the condition is a single `attr eq "value"`, a value with that attribute is added. For example, `emails[type eq "work"].value` adds an email address if there is none whose `type` is `work`.
- Otherwise, `noTarget` (400) is returned.
