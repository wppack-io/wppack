# イベント

[English](../../../components/scim/events.md) | 日本語

ユーザーとグループの作成、更新、無効化、削除のときに、イベントをディスパッチします。名前空間は `WPPack\Component\Scim\Event` です。

## リスナーを追加する

次のリスナーを DI コンテナに登録すると、`RegisterEventListenersPass` が検出します。

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\GroupMembershipChangedEvent;
use WPPack\Component\Scim\Event\UserProvisionedEvent;

final class ScimAuditListener
{
    #[AsEventListener(event: UserProvisionedEvent::class)]
    public function onUserProvisioned(UserProvisionedEvent $event): void
    {
        $user = $event->getUser();
        $attributes = $event->getScimAttributes();
        // 監査ログを記録する
    }

    #[AsEventListener(event: GroupMembershipChangedEvent::class)]
    public function onMembershipChanged(GroupMembershipChangedEvent $event): void
    {
        $roleName = $event->getRoleName();
        $added = $event->getAdded();       // list<int>
        $removed = $event->getRemoved();   // list<int>
        // メンバーの変更を通知する
    }
}
```

## ユーザーのイベント

| イベント | 時点 | メソッド |
|---|---|---|
| `UserProvisionedEvent` | ユーザーの作成後 | `getUser()`、`getScimAttributes()` |
| `UserUpdatedEvent` | ユーザーの更新後 | `getUser()`、`getChangedAttributes()` |
| `UserDeactivatedEvent` | ユーザーの無効化後 | `getUser()` |
| `UserReactivatedEvent` | ユーザーの再有効化後 | `getUser()` |
| `UserDeletedEvent` | ユーザーの削除後 | `getUserId()`、`getUserLogin()` |
| `ScimUserAttributesMappedEvent` | SCIM の属性を WordPress のデータに変換した後（保存前） | `getScimAttributes()`、`getData()`、`setData()`、`getMeta()`、`setMeta()` |
| `ScimUserSerializedEvent` | WordPress のユーザーを SCIM の属性に変換した後 | `getUser()`、`getScimAttributes()`、`setScimAttributes()` |

`ScimUserAttributesMappedEvent` と `ScimUserSerializedEvent` の使い方は、[属性](attributes.md#イベントで変換する)を参照してください。

## グループのイベント

| イベント | 時点 | メソッド |
|---|---|---|
| `GroupProvisionedEvent` | ロールの作成後 | `getRoleName()`、`getRoleLabel()` |
| `GroupUpdatedEvent` | ロールの更新後 | `getRoleName()`、`getChanges()` |
| `GroupDeletedEvent` | ロールの削除後 | `getRoleName()` |
| `GroupMembershipChangedEvent` | メンバーの変更後 | `getRoleName()`、`getAdded()`、`getRemoved()` |

`UserUpdatedEvent::getChangedAttributes()` と `GroupUpdatedEvent::getChanges()` は、PUT ではリクエストの内容を、PATCH では適用後のすべての属性を返します。
