# Events

English | [日本語](../../ja/components/scim/events.md)

Events are dispatched when users and groups are created, updated, deactivated or deleted. The namespace is `WPPack\Component\Scim\Event`.

## Adding a listener

Register a listener like this one in the DI container, and `RegisterEventListenersPass` finds it.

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
        // Write an audit log
    }

    #[AsEventListener(event: GroupMembershipChangedEvent::class)]
    public function onMembershipChanged(GroupMembershipChangedEvent $event): void
    {
        $roleName = $event->getRoleName();
        $added = $event->getAdded();       // list<int>
        $removed = $event->getRemoved();   // list<int>
        // Notify about the membership change
    }
}
```

## User events

| Event | When | Methods |
|---|---|---|
| `UserProvisionedEvent` | After a user is created | `getUser()`, `getScimAttributes()` |
| `UserUpdatedEvent` | After a user is updated | `getUser()`, `getChangedAttributes()` |
| `UserDeactivatedEvent` | After a user is deactivated | `getUser()` |
| `UserReactivatedEvent` | After a user is reactivated | `getUser()` |
| `UserDeletedEvent` | After a user is deleted | `getUserId()`, `getUserLogin()` |
| `ScimUserAttributesMappedEvent` | After SCIM attributes are converted to WordPress data (before saving) | `getScimAttributes()`, `getData()`, `setData()`, `getMeta()`, `setMeta()` |
| `ScimUserSerializedEvent` | After a WordPress user is converted to SCIM attributes | `getUser()`, `getScimAttributes()`, `setScimAttributes()` |

For how to use `ScimUserAttributesMappedEvent` and `ScimUserSerializedEvent`, see [Attributes](attributes.md#converting-with-events).

## Group events

| Event | When | Methods |
|---|---|---|
| `GroupProvisionedEvent` | After a role is created | `getRoleName()`, `getRoleLabel()` |
| `GroupUpdatedEvent` | After a role is updated | `getRoleName()`, `getChanges()` |
| `GroupDeletedEvent` | After a role is deleted | `getRoleName()` |
| `GroupMembershipChangedEvent` | After the members change | `getRoleName()`, `getAdded()`, `getRemoved()` |

`UserUpdatedEvent::getChangedAttributes()` and `GroupUpdatedEvent::getChanges()` return the request body for PUT, and all attributes after the change for PATCH.
