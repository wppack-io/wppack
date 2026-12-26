# Attributes

English | [日本語](../../ja/components/scim/attributes.md)

Describes how the attributes of SCIM users correspond to WordPress data, and how to add your own attributes.

## Attribute mapping

`UserAttributeMapper` converts between SCIM attributes and WordPress data in both directions.

| SCIM attribute | Saved in WordPress as | Description |
|---|---|---|
| `userName` | `user_login` | Cannot be changed after creation |
| `name.givenName` | `first_name` | |
| `name.familyName` | `last_name` | |
| `displayName` | `display_name` | |
| `nickName` | `nickname` | |
| `profileUrl` | `user_url` | |
| `emails` | `user_email` | The email address with `primary` set to `true`, or the first one if there is none |
| `externalId` | User meta `_wppack_scim_external_id` | ID at the IdP |
| `active` | User meta `_wppack_scim_active` | `0` or `1` |
| `locale` | User meta `locale` | |
| `timezone` | User meta `_wppack_scim_timezone` | |
| `title` | User meta `_wppack_scim_title` | |

Values are processed with the WordPress sanitization functions (`sanitize_user()`, `sanitize_email()`, `sanitize_text_field()`, `esc_url_raw()`) before they are saved.

### Clearing values

Attributes omitted from a PUT keep their saved value. To clear an optional attribute such as `title`, send an empty string with PUT, or use `remove` with [PATCH](patch.md).

- If `displayName` or `nickName` is cleared, the login name is saved instead.
- `emails` and `active` cannot be cleared. They keep their saved value.

## Mapping custom attributes

Define which SCIM attribute is saved under which user meta key with `ScimAttributeMapping`, and pass the mappings to `UserAttributeMapper`.

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department', 'department'),
    ]);
```

| Argument | Type | Description |
|---|---|---|
| `scimPath` | `string` | SCIM attribute. Separate nested attributes with `.` (`name.middleName`). For an attribute of a schema extension, add `:` after the schema name |
| `metaKey` | `string` | User meta key |

- Only attributes with a string value can be mapped.
- The saved value is also included in the response. If an attribute of a schema extension is returned, its schema is added to `schemas`.

## Converting with events

For cases that `ScimAttributeMapping` does not cover, such as conditions or combining several attributes, convert the data in a listener for an [event](events.md).

| Event | Direction | When | Data that can be changed |
|---|---|---|---|
| `ScimUserAttributesMappedEvent` | SCIM → WordPress | After the conversion, before saving | Arguments of `wp_insert_user()` and `wp_update_user()` (`setData()`) and user meta (`setMeta()`) |
| `ScimUserSerializedEvent` | WordPress → SCIM | After the conversion | SCIM attributes (`setScimAttributes()`) |

This example saves `costCenter` of the Enterprise extension as user meta and includes it in the response.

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
