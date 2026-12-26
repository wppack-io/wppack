# PATCH

[English](../../../components/scim/patch.md) | 日本語

ユーザーとグループを部分的に更新する PATCH リクエスト（RFC 7644 §3.5.2）の指定方法を説明します。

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

## 操作

| `op` | 説明 | 例 |
|---|---|---|
| `add` | 属性を追加する。複数の値を持つ属性では、既存の値に追加する | `{"op": "add", "path": "emails", "value": [...]}` |
| `replace` | 属性を置き換える | `{"op": "replace", "path": "name.givenName", "value": "Jane"}` |
| `remove` | 属性を削除する。複数の値を持つ属性では、`value` で削除する値を指定できる | `{"op": "remove", "path": "members", "value": [{"value": "5"}]}` |

- `op` の大文字と小文字は区別しません。
- `add` と `replace` では、`path` を省略できます。省略した場合は、`value` のオブジェクトをリソースに統合します。
- ユーザーの属性を `remove` すると、[保存されている値を削除します](attributes.md#値を削除する)。
- グループの `displayName` を `remove` すると、`invalidValue`（400）を返します。
- `userName` と `id` は変更できません。変更しようとすると、`mutability`（400）を返します。

## path の指定方法

| 属性 | 例 |
|---|---|
| 入れ子の属性 | `name.givenName` |
| スキーマ拡張の属性 | `urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department` |
| コアスキーマの名前を付けた属性 | `urn:ietf:params:scim:schemas:core:2.0:User:displayName`（`displayName` と同じ） |

### 値を条件で選択する

複数の値を持つ属性では、`path` に条件を指定し、対象の値を選択できます。

| `path` | 動作 |
|---|---|
| `emails[type eq "work"].value` | `type` が `work` のメールアドレスの `value` だけを変更する |
| `members[value eq "5"]`（`remove`） | ID 5 のメンバーだけを削除する |
| `emails[type eq "home"].primary`（`remove`） | `type` が `home` のメールアドレスの `primary` だけを削除する |

値の大文字と小文字は区別しません。`primary eq true` のように、真偽値も比較できます。

`add` と `replace` で条件に一致する値がない場合の動作は、次のとおりです。

- 条件が `attr eq "値"` の 1 つだけの場合は、その属性を持つ値を追加します。たとえば、`type` が `work` のメールアドレスがない状態で `emails[type eq "work"].value` を指定すると、追加されます。
- それ以外の場合は、`noTarget`（400）を返します。
