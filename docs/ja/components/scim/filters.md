# フィルター

[English](../../../components/scim/filters.md) | 日本語

ユーザーとグループの一覧を、`filter` パラメータの条件（RFC 7644 §3.4.2.2）で絞り込みます。

```
GET /wp-json/scim/v2/Users?filter=userName eq "john"
```

## 演算子

| 演算子 | 説明 | 例 |
|---|---|---|
| `eq` | 等しい | `userName eq "john"` |
| `ne` | 等しくない | `active ne false` |
| `co` | 含む | `displayName co "Smith"` |
| `sw` | 前方一致 | `userName sw "j"` |
| `ew` | 後方一致 | `emails.value ew "@example.com"` |
| `pr` | 値が存在する | `externalId pr` |

`gt`、`ge`、`lt`、`le` に対応した属性はありません。指定すると、`invalidFilter`（400）を返します。

複数の条件は `and` と `or` で組み合わせます。`and` が優先されます。優先順位は括弧で変更できます。

```
userName eq "john" and active eq true

name.familyName eq "Smith" or name.familyName eq "Jones"

(name.familyName eq "Smith" or externalId eq "a1b2") and active eq true
```

## ユーザーのフィルター

条件は、1 つの `WP_User_Query` に変換されます。

| SCIM 属性 | `WP_User_Query` の引数 |
|---|---|
| `userName` | `login`（`eq`）、`search`（`user_login` 列） |
| `displayName` | `search`（`display_name` 列） |
| `emails.value` | `search`（`user_email` 列） |
| `name.givenName` | `meta_query`（`first_name`） |
| `name.familyName` | `meta_query`（`last_name`） |
| `externalId` | `meta_query`（`_wppack_scim_external_id`） |
| `active` | `meta_query`（`_wppack_scim_active`） |

属性名は大文字と小文字を区別します。表にない属性を指定すると、`invalidFilter`（400）を返します。

`active` のユーザーメタがあるのは、SCIM で作成したユーザーと、SCIM で `active` を保存したユーザーだけです。

### 組み合わせの制限

次の制限を超える条件を指定すると、`invalidFilter`（400）を返します。

- `or` の両辺には、ユーザーメタの属性（`name.givenName`、`name.familyName`、`externalId`、`active`）だけを指定できます。
- `and` では、次の条件のうち 1 つだけを指定できます。
  - `userName` の `co`、`sw`、`ew`
  - `displayName` と `emails.value` の `eq`、`co`、`sw`、`ew`

## グループのフィルター

`id` と `displayName` に対応しています。値の大文字と小文字は区別しません。`and` と `or` を自由に組み合わせることができます。ほかの属性を指定すると、`invalidFilter`（400）を返します。
