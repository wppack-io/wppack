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

namespace WPPack\Component\Security\Tests\Authorization\Voter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Security\Authentication\Token\NullToken;
use WPPack\Component\Security\Authentication\Token\ServiceToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Authorization\Voter\RoleVoter;
use WPPack\Component\Security\Authorization\Voter\VoterInterface;

final class RoleVoterTest extends TestCase
{
    private RoleVoter $voter;

    protected function setUp(): void
    {
        $this->voter = new RoleVoter();
    }

    #[Test]
    public function abstainForNonRoleAttribute(): void
    {
        $token = new NullToken();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'edit_posts'));
    }

    #[Test]
    public function grantedForUserWithRole(): void
    {
        $token = $this->createTokenWithRoles(['administrator']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'ROLE_ADMINISTRATOR'));
    }

    #[Test]
    public function deniedForUserWithoutRole(): void
    {
        $token = $this->createTokenWithRoles(['subscriber']);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'ROLE_EDITOR'));
    }

    #[Test]
    public function deniedForUnauthenticatedToken(): void
    {
        $token = new NullToken();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'ROLE_ADMINISTRATOR'));
    }

    #[Test]
    public function roleComparisonIsCaseInsensitive(): void
    {
        $token = $this->createTokenWithRoles(['Administrator']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'ROLE_ADMINISTRATOR'));
    }

    #[Test]
    public function superAdminGrantedForAdminOnSingleSite(): void
    {
        if (is_multisite()) {
            self::markTestSkipped('On a multisite an administrator is not a super admin.');
        }

        $userId = wp_insert_user([
            'user_login' => 'test_admin_' . uniqid(),
            'user_pass' => wp_generate_password(),
            'role' => 'administrator',
        ]);
        $user = new \WP_User($userId);

        $token = $this->createTokenWithUser($user);

        // On single-site, administrators have delete_users capability, so is_super_admin() returns true
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'ROLE_SUPER_ADMIN'));
    }

    #[Test]
    public function superAdminDeniedForSiteAdminOnMultisite(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Needs a multisite: run with WP_MULTISITE=1.');
        }

        $userId = wp_insert_user([
            'user_login' => 'test_siteadmin_' . uniqid(),
            'user_pass' => wp_generate_password(),
            'role' => 'administrator',
        ]);
        self::assertIsInt($userId);

        $token = $this->createTokenWithUser(new \WP_User($userId));

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'ROLE_SUPER_ADMIN'));
    }

    #[Test]
    public function superAdminGrantedForNetworkSuperAdminOnMultisite(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Needs a multisite: run with WP_MULTISITE=1.');
        }

        $userId = wp_insert_user([
            'user_login' => 'test_superadmin_' . uniqid(),
            'user_pass' => wp_generate_password(),
            'role' => 'subscriber',
        ]);
        self::assertIsInt($userId);
        grant_super_admin($userId);

        try {
            $token = $this->createTokenWithUser(new \WP_User($userId));

            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'ROLE_SUPER_ADMIN'));
        } finally {
            revoke_super_admin($userId);
        }
    }

    #[Test]
    public function superAdminDeniedForServiceToken(): void
    {
        $token = new ServiceToken('scim-service', capabilities: ['scim_provision']);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'ROLE_SUPER_ADMIN'));
    }

    #[Test]
    public function superAdminDeniedForSubscriber(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'test_subscriber_' . uniqid(),
            'user_pass' => wp_generate_password(),
            'role' => 'subscriber',
        ]);
        $user = new \WP_User($userId);

        $token = $this->createTokenWithUser($user);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'ROLE_SUPER_ADMIN'));
    }

    /**
     * @param list<string> $roles
     */
    private function createTokenWithRoles(array $roles): TokenInterface
    {
        return new class ($roles) implements TokenInterface {
            /** @param list<string> $roles */
            public function __construct(private readonly array $roles) {}

            public function getUser(): \WP_User
            {
                throw new \LogicException('Not needed for this test.');
            }

            public function getRoles(): array
            {
                return $this->roles;
            }

            public function isAuthenticated(): bool
            {
                return true;
            }

            public function getBlogId(): ?int
            {
                return null;
            }
        };
    }

    private function createTokenWithUser(\WP_User $user): TokenInterface
    {
        return new class ($user) implements TokenInterface {
            public function __construct(private readonly \WP_User $user) {}

            public function getUser(): \WP_User
            {
                return $this->user;
            }

            public function getRoles(): array
            {
                return $this->user->roles;
            }

            public function isAuthenticated(): bool
            {
                return true;
            }

            public function getBlogId(): ?int
            {
                return null;
            }
        };
    }
}
