<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WPPack\Component\Scim\Repository;

use WPPack\Component\Role\RoleProvider;
use WPPack\Component\Scim\Exception\InvalidFilterException;
use WPPack\Component\Scim\Exception\InvalidValueException;
use WPPack\Component\Scim\Filter\ComparisonNode;
use WPPack\Component\Scim\Filter\FilterNode;
use WPPack\Component\Scim\Filter\LogicalNode;
use WPPack\Component\Scim\Schema\ScimConstants;
use WPPack\Component\Site\BlogSwitcherInterface;
use WPPack\Component\Site\SiteRepositoryInterface;
use WPPack\Component\User\UserRepositoryInterface;

readonly class ScimGroupRepository
{
    use MultisiteAwareTrait;

    public function __construct(
        private UserRepositoryInterface $userRepository,
        private RoleProvider $roleProvider,
        private ?BlogSwitcherInterface $blogSwitcher = null,
        private ?SiteRepositoryInterface $siteRepository = null,
    ) {}

    /**
     * @return array{name: string, capabilities: array<string, bool>}|null
     */
    public function findByName(string $roleName): ?array
    {
        return $this->roleProvider->find($roleName);
    }

    /**
     * @return array{groups: list<array{roleName: string, role: array{name: string, capabilities: array<string, bool>}, members: list<\WP_User>}>, totalResults: int}
     */
    public function findAll(int $startIndex, int $count, ?FilterNode $filter = null): array
    {
        $allRoles = $this->roleProvider->all();

        if ($filter !== null) {
            $allRoles = array_filter(
                $allRoles,
                // PHP makes a numeric role name an int key
                fn(array $role, int|string $roleName): bool => $this->matches($filter, (string) $roleName, $role),
                \ARRAY_FILTER_USE_BOTH,
            );
        }

        $totalResults = \count($allRoles);

        $roleNames = array_keys($allRoles);
        $sliced = \array_slice($roleNames, max(0, $startIndex - 1), $count);

        $groups = [];
        foreach ($sliced as $roleName) {
            $groups[] = [
                'roleName' => (string) $roleName,
                'role' => $allRoles[$roleName],
                'members' => $this->getMembersOfRole((string) $roleName),
            ];
        }

        return [
            'groups' => $groups,
            'totalResults' => $totalResults,
        ];
    }

    /**
     * Whether a group matches the filter. A group has an id (the role name)
     * and a displayName (the role's label); both compare case-insensitively.
     *
     * @param array<string, mixed> $role
     */
    private function matches(FilterNode $filter, string $roleName, array $role): bool
    {
        if ($filter instanceof LogicalNode) {
            return match ($filter->operator) {
                'and' => $this->matches($filter->left, $roleName, $role) && $this->matches($filter->right, $roleName, $role),
                'or' => $this->matches($filter->left, $roleName, $role) || $this->matches($filter->right, $roleName, $role),
                default => throw new InvalidFilterException(\sprintf('Unsupported logical operator "%s".', $filter->operator)),
            };
        }

        if (!$filter instanceof ComparisonNode) {
            throw new InvalidFilterException('Unsupported filter.');
        }

        $actual = match (strtolower($filter->attributePath)) {
            'id' => $roleName,
            'displayname' => \is_string($role['name'] ?? null) ? $role['name'] : '',
            default => throw new InvalidFilterException(\sprintf('Groups cannot be filtered by "%s".', $filter->attributePath)),
        };

        if ($filter->operator === 'pr') {
            return $actual !== '';
        }

        $actual = mb_strtolower($actual);
        $expected = mb_strtolower($filter->value ?? '');

        return match ($filter->operator) {
            'eq' => $actual === $expected,
            'ne' => $actual !== $expected,
            'co' => str_contains($actual, $expected),
            'sw' => str_starts_with($actual, $expected),
            'ew' => str_ends_with($actual, $expected),
            default => throw new InvalidFilterException(\sprintf('Operator "%s" is not supported for groups.', $filter->operator)),
        };
    }

    /**
     * @param array<string, bool> $capabilities
     */
    public function create(string $name, string $label, array $capabilities = []): void
    {
        $this->forEachSite(fn() => $this->roleProvider->add($name, $label, $capabilities));
    }

    public function update(string $name, string $label): void
    {
        $this->forEachSite(fn() => $this->roleProvider->updateLabel($name, $label));
    }

    public function delete(string $name): void
    {
        $members = $this->getMembersOfRole($name);
        foreach ($members as $member) {
            $this->userRepository->deleteMeta($member->ID, ScimConstants::META_GROUP_PREFIX . $name);
        }

        $this->forEachSite(fn() => $this->roleProvider->remove($name));
    }

    /**
     * @param list<int> $userIds
     */
    public function setMembers(string $roleName, array $userIds): void
    {
        // Validate all user IDs upfront to prevent partial membership changes
        foreach ($userIds as $userId) {
            if ($this->userRepository->find($userId) === null) {
                throw new InvalidValueException(sprintf('User "%d" does not exist.', $userId));
            }
        }

        $currentMembers = $this->getMembersOfRole($roleName);
        $currentIds = array_map(static fn(\WP_User $u): int => $u->ID, $currentMembers);

        $toAdd = array_diff($userIds, $currentIds);
        $toRemove = array_diff($currentIds, $userIds);

        foreach ($toAdd as $userId) {
            $this->addMember($roleName, $userId);
        }

        foreach ($toRemove as $userId) {
            $this->removeMember($roleName, $userId);
        }
    }

    public function addMember(string $roleName, int $userId): void
    {
        $user = $this->userRepository->find($userId);

        if ($user === null) {
            throw new InvalidValueException(sprintf('User "%d" does not exist.', $userId));
        }

        $this->userRepository->updateMeta($userId, ScimConstants::META_GROUP_PREFIX . $roleName, '1');
    }

    public function removeMember(string $roleName, int $userId): void
    {
        $user = $this->userRepository->find($userId);

        if ($user === null) {
            throw new InvalidValueException(sprintf('User "%d" does not exist.', $userId));
        }

        $this->userRepository->deleteMeta($userId, ScimConstants::META_GROUP_PREFIX . $roleName);
    }

    /**
     * @return list<\WP_User>
     */
    public function getMembersOfRole(string $roleName): array
    {
        // The whole network: membership is user meta, which is the network's
        return $this->userRepository->findAll([
            'blog_id' => 0,
            'meta_key' => ScimConstants::META_GROUP_PREFIX . $roleName,
            'meta_value' => '1',
        ]);
    }

    /**
     * @return list<string> Role names the user belongs to via SCIM
     */
    public function getGroupNamesForUser(int $userId): array
    {
        $allMeta = $this->userRepository->getMeta($userId);
        if (!\is_array($allMeta)) {
            return [];
        }

        $prefix = ScimConstants::META_GROUP_PREFIX;
        $prefixLen = \strlen($prefix);
        $groups = [];

        foreach ($allMeta as $key => $values) {
            if (str_starts_with($key, $prefix) && ($values[0] ?? '') === '1') {
                $groups[] = substr($key, $prefixLen);
            }
        }

        return $groups;
    }
}
