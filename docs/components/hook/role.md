# Role named hook attributes

English | [日本語](../../ja/components/hook/role.md)

Attributes for the hooks of capabilities and roles. The namespaces are `WPPack\Component\Hook\Attribute\Role\Action` and `WPPack\Component\Hook\Attribute\Role\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[SetUserRoleAction]` | `set_user_role` | Run after the role of a user changes |
| `#[GrantSuperAdminAction]` | `grant_super_admin` | Run before a user is made a super admin |
| `#[RevokeSuperAdminAction]` | `revoke_super_admin` | Run before super admin is revoked from a user |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[UserHasCapFilter]` | `user_has_cap` | Grant or deny capabilities at runtime |
| `#[MapMetaCapFilter]` | `map_meta_cap` | Map meta capabilities to primitive capabilities |

## Example

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Role\Action\SetUserRoleAction;
use WPPack\Component\Hook\Attribute\Role\Filter\MapMetaCapFilter;
use WPPack\Component\Hook\Attribute\Role\Filter\UserHasCapFilter;

final class CapabilitySubscriber
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[UserHasCapFilter]
    public function grantByDepartment(array $allCaps, array $caps, array $args, \WP_User $user): array
    {
        if (get_user_meta($user->ID, 'department', true) === 'editorial') {
            $allCaps['publish_posts'] = true;
        }

        return $allCaps;
    }

    #[MapMetaCapFilter]
    public function mapEditProduct(array $caps, string $cap, int $userId, array $args): array
    {
        if ($cap !== 'edit_product') {
            return $caps;
        }

        $post = get_post($args[0] ?? 0);

        return match (true) {
            $post === null => ['do_not_allow'],
            (int) $post->post_author === $userId => ['edit_products'],
            default => ['edit_others_products'],
        };
    }

    #[SetUserRoleAction]
    public function logRoleChange(int $userId, string $role, array $oldRoles): void
    {
        $this->logger->info('User role changed', [
            'user_id' => $userId,
            'new_role' => $role,
            'old_roles' => $oldRoles,
            'changed_by' => get_current_user_id(),
        ]);
    }
}
```
