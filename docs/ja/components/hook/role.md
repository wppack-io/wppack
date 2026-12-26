# Role Named Hook アトリビュート

[English](../../../components/hook/role.md) | 日本語

権限とロールのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Role\Action` と `WPPack\Component\Hook\Attribute\Role\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[SetUserRoleAction]` | `set_user_role` | ユーザーのロールの変更後に処理を実行する |
| `#[GrantSuperAdminAction]` | `grant_super_admin` | 特権管理者の権限の付与前に処理を実行する |
| `#[RevokeSuperAdminAction]` | `revoke_super_admin` | 特権管理者の権限の取り消し前に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[UserHasCapFilter]` | `user_has_cap` | 実行時に権限を付与、拒否する |
| `#[MapMetaCapFilter]` | `map_meta_cap` | メタ権限をプリミティブ権限に対応付ける |

## 例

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
