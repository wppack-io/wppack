# 属性

[English](../../../components/scim/attributes.md) | 日本語

SCIM のユーザーの属性と WordPress のデータの対応、および独自の属性の追加方法を説明します。

## 属性の対応

`UserAttributeMapper` が、SCIM の属性と WordPress のデータを双方向に変換します。

| SCIM 属性 | WordPress の保存先 | 説明 |
|---|---|---|
| `userName` | `user_login` | 作成後は変更できない |
| `name.givenName` | `first_name` | |
| `name.familyName` | `last_name` | |
| `displayName` | `display_name` | |
| `nickName` | `nickname` | |
| `profileUrl` | `user_url` | |
| `emails` | `user_email` | `primary` が `true` のメールアドレス。ない場合は先頭のメールアドレス |
| `externalId` | ユーザーメタ `_wppack_scim_external_id` | IdP での ID |
| `active` | ユーザーメタ `_wppack_scim_active` | `0` または `1` |
| `locale` | ユーザーメタ `locale` | |
| `timezone` | ユーザーメタ `_wppack_scim_timezone` | |
| `title` | ユーザーメタ `_wppack_scim_title` | |

値は、WordPress のサニタイズ関数（`sanitize_user()`、`sanitize_email()`、`sanitize_text_field()`、`esc_url_raw()`）で処理してから保存します。

### 値を削除する

PUT で省略した属性は、保存されている値のまま変わりません。`title` などの任意の属性の値を削除するには、PUT で空文字列を送信するか、[PATCH](patch.md) の `remove` を使用します。

- `displayName` と `nickName` を削除すると、代わりにログイン名が保存されます。
- `emails` と `active` は削除できません。保存されている値のまま変わりません。

## カスタム属性をマッピングする

`ScimAttributeMapping` で、SCIM の属性とユーザーメタのキーの対応を定義し、`UserAttributeMapper` に渡します。

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department', 'department'),
    ]);
```

| 引数 | 型 | 説明 |
|---|---|---|
| `scimPath` | `string` | SCIM の属性。入れ子の属性は `.` で区切り（`name.middleName`）、スキーマ拡張の属性はスキーマ名の後に `:` を付ける |
| `metaKey` | `string` | ユーザーメタのキー |

- 対象は、値が文字列の属性だけです。
- 保存した値は、レスポンスにも含まれます。スキーマ拡張の属性を返す場合は、`schemas` にそのスキーマを追加します。

## イベントで変換する

条件による変換や、複数の属性の結合など、`ScimAttributeMapping` で対応できない場合は、[イベント](events.md)のリスナーで変換します。

| イベント | 方向 | 時点 | 変更できるデータ |
|---|---|---|---|
| `ScimUserAttributesMappedEvent` | SCIM → WordPress | 変換後、保存前 | `wp_insert_user()`、`wp_update_user()` の引数（`setData()`）とユーザーメタ（`setMeta()`） |
| `ScimUserSerializedEvent` | WordPress → SCIM | 変換後 | SCIM の属性（`setScimAttributes()`） |

次の例では、Enterprise 拡張の `costCenter` をユーザーメタに保存し、レスポンスに含めます。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\ScimUserAttributesMappedEvent;
use WPPack\Component\Scim\Event\ScimUserSerializedEvent;

final class CustomScimAttributeListener
{
    private const ENTERPRISE_SCHEMA = 'urn:ietf:params:scim:schemas:extension:enterprise:2.0:User';

    #[AsEventListener(event: ScimUserAttributesMappedEvent::class)]
    public function onAttributesMapped(ScimUserAttributesMappedEvent $event): void
    {
        $costCenter = $event->getScimAttributes()[self::ENTERPRISE_SCHEMA]['costCenter'] ?? null;

        if ($costCenter !== null) {
            $meta = $event->getMeta();
            $meta['cost_center'] = sanitize_text_field($costCenter);
            $event->setMeta($meta);
        }
    }

    #[AsEventListener(event: ScimUserSerializedEvent::class)]
    public function onUserSerialized(ScimUserSerializedEvent $event): void
    {
        $costCenter = get_user_meta($event->getUser()->ID, 'cost_center', true);

        if ($costCenter !== '') {
            $scimAttributes = $event->getScimAttributes();
            $scimAttributes[self::ENTERPRISE_SCHEMA]['costCenter'] = $costCenter;
            $event->setScimAttributes($scimAttributes);
        }
    }
}
```
