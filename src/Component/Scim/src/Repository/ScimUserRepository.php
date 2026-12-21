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

use WPPack\Component\Scim\Exception\InvalidValueException;
use WPPack\Component\Scim\Exception\ResourceConflictException;
use WPPack\Component\Scim\Exception\ScimException;
use WPPack\Component\Scim\Filter\FilterNode;
use WPPack\Component\Scim\Filter\WpUserQueryAdapter;
use WPPack\Component\Scim\Schema\ScimConstants;
use WPPack\Component\Security\Authentication\ProvisionedUser;
use WPPack\Component\Site\BlogSwitcherInterface;
use WPPack\Component\Site\SiteRepositoryInterface;
use WPPack\Component\User\Exception\UserException;
use WPPack\Component\User\UserRepositoryInterface;

readonly class ScimUserRepository
{
    use MultisiteAwareTrait;

    public function __construct(
        private UserRepositoryInterface $userRepository,
        private WpUserQueryAdapter $queryAdapter,
        private ?BlogSwitcherInterface $blogSwitcher = null,
        private ?SiteRepositoryInterface $siteRepository = null,
    ) {}

    public function find(int $userId): ?\WP_User
    {
        return $this->userRepository->find($userId);
    }

    public function findByLogin(string $login): ?\WP_User
    {
        return $this->userRepository->findByLogin($login);
    }

    public function findByExternalId(string $externalId): ?\WP_User
    {
        $users = $this->userRepository->findAll([
            'blog_id' => 0,
            'meta_key' => ScimConstants::META_EXTERNAL_ID,
            'meta_value' => $externalId,
            'number' => 1,
        ]);

        return $users[0] ?? null;
    }

    /**
     * @return array{users: list<\WP_User>, totalResults: int}
     */
    public function findFiltered(?FilterNode $filter, int $startIndex, int $count): array
    {
        // The whole network: SCIM provisions network users, who need not
        // belong to the site the request runs on
        $args = [
            'blog_id' => 0,
            'number' => $count,
            'offset' => max(0, $startIndex - 1),
            'count_total' => true,
        ];

        if ($filter !== null) {
            $filterArgs = $this->queryAdapter->toQueryArgs($filter);
            $args = array_merge($args, $filterArgs);
        }

        $query = new \WP_User_Query($args);
        $users = $query->get_results();
        $total = $query->get_total();

        return [
            'users' => array_values(array_filter(
                $users,
                static fn($user): bool => $user instanceof \WP_User,
            )),
            'totalResults' => $total,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $meta
     */
    public function create(array $data, array $meta): int
    {
        // Generate a random password for SCIM-provisioned users
        if (!isset($data['user_pass'])) {
            $data['user_pass'] = wp_generate_password(32, true, true);
        }

        try {
            $userId = $this->userRepository->insert($data);
        } catch (UserException $e) {
            throw self::scimException($e);
        }

        foreach ($meta as $key => $value) {
            $this->userRepository->updateMeta($userId, $key, $value);
        }

        // Mark as SCIM active by default
        if (!isset($meta[ScimConstants::META_ACTIVE])) {
            $this->userRepository->updateMeta($userId, ScimConstants::META_ACTIVE, '1');
        }

        // The IdP's own user: its SSO login (a SAML NameID equal to the
        // userName) may link it
        $this->userRepository->updateMeta($userId, ProvisionedUser::META_KEY, '1');

        return $userId;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $meta
     */
    public function update(int $userId, array $data, array $meta): void
    {
        if ($data !== []) {
            $data['ID'] = $userId;

            try {
                $this->userRepository->update($data);
            } catch (UserException $e) {
                throw self::scimException($e);
            }
        }

        foreach ($meta as $key => $value) {
            $this->userRepository->updateMeta($userId, $key, $value);
        }

        // Track lastModified as ISO 8601 for SCIM meta
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DateTimeInterface::ATOM);
        $this->userRepository->updateMeta($userId, ScimConstants::META_LAST_MODIFIED, $now);
    }

    public function reactivate(int $userId, string $defaultRole): void
    {
        $this->userRepository->updateMeta($userId, ScimConstants::META_ACTIVE, '1');

        $this->markDeleted($userId, false);

        // Only the sites the user belongs to: set_role() on another site
        // would make the user a member of it.
        $this->forEachSite(function () use ($userId, $defaultRole): void {
            if (!is_user_member_of_blog($userId)) {
                return;
            }

            $user = $this->userRepository->find($userId);
            if ($user !== null && $user->roles === []) {
                $user->set_role($defaultRole);
            }
        });
    }

    public function isActive(int $userId): bool
    {
        $meta = $this->userRepository->getMeta($userId, ScimConstants::META_ACTIVE, true);

        return $meta !== '0';
    }

    public function deactivate(int $userId): void
    {
        $this->userRepository->updateMeta($userId, ScimConstants::META_ACTIVE, '0');

        $this->markDeleted($userId, true);
        \WP_Session_Tokens::get_instance($userId)->destroy_all();

        // Only the sites the user belongs to: set_role('') on another site
        // would make the user a member of it, and reactivate() would then
        // give the user the default role there.
        $this->forEachSite(function () use ($userId): void {
            if (!is_user_member_of_blog($userId)) {
                return;
            }

            $user = $this->userRepository->find($userId);
            $user?->set_role('');
        });
    }

    /**
     * The identity provider deleted the user: on a multisite the account goes
     * from the network, not only from the current site.
     */
    public function delete(int $userId): void
    {
        $this->userRepository->deleteFromNetwork($userId);
    }

    /**
     * The network's "deleted" flag of the user, which update_user_status()
     * (deprecated since WordPress 5.3) used to set.
     */
    private function markDeleted(int $userId, bool $deleted): void
    {
        if ($this->blogSwitcher === null || !is_multisite()) {
            return;
        }

        global $wpdb;
        $wpdb->update($wpdb->users, ['deleted' => $deleted ? 1 : 0], ['ID' => $userId]);
        clean_user_cache($userId);
    }

    /**
     * A user WordPress refused to save: a login or email another user has
     * is a conflict (409), anything else an invalid value (400), not a 500.
     */
    private static function scimException(UserException $e): ScimException
    {
        $codes = $e->getWpErrorCodes();

        if (array_intersect($codes, ['existing_user_login', 'existing_user_email']) !== []) {
            return new ResourceConflictException($e->getMessage(), $e);
        }

        return new InvalidValueException($e->getMessage() !== '' ? $e->getMessage() : 'The user could not be saved.', $e);
    }
}
