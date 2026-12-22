# Role named hook attributes

English | [日本語](../../ja/components/hook/role.md)

> Recommended location for subscribers that use named hooks: `src/Role/Subscriber/`

## Capability filtering

### #[UserHasCapFilter]

Grants or denies capabilities dynamically at runtime.

**WordPress hook:** `user_has_cap`

```php
use WPPack\Component\Hook\Attribute\Role\Filter\UserHasCapFilter;

class CapabilityManager
{
    #[UserHasCapFilter(priority: 10)]
    public function filterCapabilities(
        array $allCaps,
        array $caps,
        array $args,
        \WP_User $user,
    ): array {
        // Restrict by time of day
        if ($this->isOutsideWorkingHours() && !in_array('administrator', $user->roles, true)) {
            unset($allCaps['publish_posts'], $allCaps['delete_posts']);
        }

        // Grant capabilities by department
        $department = get_user_meta($user->ID, 'department', true);
        if ($department) {
            foreach ($this->getDepartmentCapabilities($department) as $cap) {
                $allCaps[$cap] = true;
            }
        }

        return $allCaps;
    }
}
```

### #[MapMetaCapFilter]

Maps meta capabilities to primitive capabilities.

**WordPress hook:** `map_meta_cap`

```php
use WPPack\Component\Hook\Attribute\Role\Filter\MapMetaCapFilter;

class MetaCapabilityMapper
{
    #[MapMetaCapFilter(priority: 10)]
    public function mapMetaCapabilities(
        array $caps,
        string $cap,
        int $userId,
        array $args,
    ): array {
        if ($cap === 'edit_product') {
            $postId = $args[0] ?? 0;
            $post = get_post($postId);

            if (!$post) {
                return ['do_not_allow'];
            }

            if ((int) $post->post_author === $userId) {
                return ['edit_products'];
            }

            return ['edit_others_products'];
        }

        return $caps;
    }
}
```

## Role assignment hooks

### #[SetUserRoleAction]

Runs an action when the role of a user changes.

**WordPress hook:** `set_user_role`

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Role\Action\SetUserRoleAction;

class RoleChangeHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[SetUserRoleAction(priority: 10)]
    public function handleRoleChange(int $userId, string $role, array $oldRoles): void
    {
        $this->logger->info('User role changed', [
            'user_id' => $userId,
            'new_role' => $role,
            'old_roles' => $oldRoles,
            'changed_by' => get_current_user_id(),
        ]);

        update_user_meta($userId, '_role_changed_at', current_time('mysql'));
        update_user_meta($userId, '_previous_roles', $oldRoles);
    }
}
```

## List of hook attributes

```php
// Capability filtering
#[UserHasCapFilter(priority: 10)]           // Filter user capabilities
#[MapMetaCapFilter(priority: 10)]           // Map meta capabilities

// Role assignment
#[SetUserRoleAction(priority: 10)]          // When a role changes

// Multisite
#[GrantSuperAdminAction(priority: 10)]      // When super admin is granted
#[RevokeSuperAdminAction(priority: 10)]     // When super admin is revoked
```
