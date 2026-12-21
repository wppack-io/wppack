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
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\ServiceToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Authorization\Voter\AccessDecisionManager;
use WPPack\Component\Security\Authorization\Voter\CapabilityVoter;
use WPPack\Component\Security\Authorization\Voter\VoterInterface;

final class CapabilityVoterTest extends TestCase
{
    private CapabilityVoter $voter;

    protected function setUp(): void
    {
        $this->voter = new CapabilityVoter();
    }

    #[Test]
    public function abstainForRolePrefix(): void
    {
        $token = new NullToken();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'ROLE_ADMINISTRATOR'));
    }

    #[Test]
    public function deniedForUnauthenticatedToken(): void
    {
        $token = new NullToken();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'edit_posts'));
    }

    #[Test]
    public function grantedForUserWithCapability(): void
    {
        $userId = wp_create_user('cap_voter_test_user', 'password123', 'cap_voter_test@example.com');
        self::assertIsInt($userId);

        try {
            $user = new \WP_User($userId);
            $user->set_role('administrator');

            $token = new \WPPack\Component\Security\Authentication\Token\PostAuthenticationToken($user, $user->roles);

            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'manage_options'));
        } finally {
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function deniedForUserWithoutCapability(): void
    {
        $userId = wp_create_user('cap_voter_sub_user', 'password123', 'cap_voter_sub@example.com');
        self::assertIsInt($userId);

        try {
            $user = new \WP_User($userId);
            $user->set_role('subscriber');

            $token = new \WPPack\Component\Security\Authentication\Token\PostAuthenticationToken($user, $user->roles);

            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'manage_options'));
        } finally {
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function grantedForSubjectBasedCapabilityCheck(): void
    {
        $authorId = wp_create_user('cap_voter_author_' . uniqid(), 'password123', 'cap_author_' . uniqid() . '@example.com');
        self::assertIsInt($authorId);

        try {
            $user = new \WP_User($authorId);
            $user->set_role('author');

            // Create a post by this author
            $postId = wp_insert_post([
                'post_title' => 'Test Post for Capability',
                'post_content' => 'Content',
                'post_status' => 'publish',
                'post_author' => $authorId,
            ]);

            self::assertIsInt($postId);

            $token = new \WPPack\Component\Security\Authentication\Token\PostAuthenticationToken($user, $user->roles);

            // Author should be able to edit their own post
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'edit_post', $postId));

            wp_delete_post($postId, true);
        } finally {
            wp_delete_user($authorId);
        }
    }

    #[Test]
    public function grantedForServiceTokenWithMatchingCapability(): void
    {
        $token = new ServiceToken('scim-service', capabilities: ['scim_provision']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'scim_provision'));
    }

    #[Test]
    public function deniedForServiceTokenWithoutMatchingCapability(): void
    {
        $token = new ServiceToken('scim-service', capabilities: ['scim_provision']);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'manage_options'));
    }


    #[Test]
    public function anAttributeThatIsNoCapabilityIsLeftToOtherVoters(): void
    {
        // Not a super admin: on a network, WordPress grants a super admin any capability
        $admin = wp_insert_user([
            'user_login' => 'cap_voter_admin_' . uniqid(),
            'user_email' => 'cap_voter_admin_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'administrator',
        ]);
        self::assertIsInt($admin);
        $token = new PostAuthenticationToken(get_userdata($admin), ['administrator']);
        $customVoter = new class implements VoterInterface {
            public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
            {
                return $attribute === 'VIEW_REPORTS' ? self::ACCESS_GRANTED : self::ACCESS_ABSTAIN;
            }
        };

        try {
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'VIEW_REPORTS'));
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote(new NullToken(), 'VIEW_REPORTS'));
            self::assertTrue((new AccessDecisionManager([$this->voter, $customVoter]))->decide($token, 'VIEW_REPORTS'));
        } finally {
            is_multisite() ? wpmu_delete_user($admin) : wp_delete_user($admin);
        }
    }

    #[Test]
    public function aSuperAdminIsNotGrantedACustomAttributeByCapabilities(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Super admins are a network\'s.');
        }

        // user_can() grants a super admin anything; the custom voter decides
        $token = new PostAuthenticationToken(get_userdata(1), ['administrator']);
        self::assertTrue(is_super_admin(1));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'EDIT_OWN_POST', 1));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'VIEW_REPORTS'));
    }

    #[Test]
    public function aVisitorIsDeniedWhatLooksLikeACapability(): void
    {
        $allowAll = new AccessDecisionManager([$this->voter], allowIfAllAbstain: true);

        // Maybe granted through user_has_cap only: no role lists it
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), 'view_reports'));
        self::assertFalse($allowAll->decide(new NullToken(), 'view_reports'));
        // A custom voter's attribute is still left to it
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote(new NullToken(), 'VIEW_REPORTS'));
    }

    #[Test]
    public function aCustomAttributeCheckedAgainstASubjectIsLeftToOtherVoters(): void
    {
        $author = wp_insert_user([
            'user_login' => 'cap_voter_' . uniqid(),
            'user_email' => 'cap_voter_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'subscriber',
        ]);
        self::assertIsInt($author);
        $postId = wp_insert_post(['post_title' => 'Own post', 'post_status' => 'publish', 'post_author' => $author]);
        self::assertIsInt($postId);
        $token = new PostAuthenticationToken(get_userdata($author), ['subscriber']);
        $ownerVoter = new class implements VoterInterface {
            public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
            {
                if ($attribute !== 'EDIT_OWN_POST') {
                    return self::ACCESS_ABSTAIN;
                }

                return (int) get_post_field('post_author', $subject) === $token->getUser()?->ID ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
            }
        };

        try {
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, 'EDIT_OWN_POST', $postId));
            self::assertTrue((new AccessDecisionManager([$this->voter, $ownerVoter]))->decide($token, 'EDIT_OWN_POST', $postId));
            // Written as a capability, it is denied against a subject
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'edit_own_post', $postId));
        } finally {
            wp_delete_post($postId, true);
            is_multisite() ? wpmu_delete_user($author) : wp_delete_user($author);
        }
    }

    #[Test]
    public function aCapabilityTheUserLacksIsDeniedWhateverOtherVotersSay(): void
    {
        $subscriber = wp_insert_user([
            'user_login' => 'cap_voter_' . uniqid(),
            'user_email' => 'cap_voter_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'subscriber',
        ]);
        self::assertIsInt($subscriber);
        $token = new PostAuthenticationToken(get_userdata($subscriber), ['subscriber']);
        $grantAll = new class implements VoterInterface {
            public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
            {
                return self::ACCESS_GRANTED;
            }
        };

        try {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'manage_options'));
            self::assertFalse((new AccessDecisionManager([$this->voter, $grantAll]))->decide($token, 'manage_options'));
        } finally {
            is_multisite() ? wpmu_delete_user($subscriber) : wp_delete_user($subscriber);
        }
    }

    #[Test]
    public function networkAndMetaCapabilitiesAreDeniedToUsersWithoutThem(): void
    {
        $editor = wp_insert_user([
            'user_login' => 'cap_voter_' . uniqid(),
            'user_email' => 'cap_voter_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'editor',
        ]);
        self::assertIsInt($editor);
        $token = new PostAuthenticationToken(get_userdata($editor), ['editor']);

        try {
            // No role lists them, but they are WordPress's to decide
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'manage_network'));
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'upgrade_network'));
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'delete_users'));
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'promote_user'));
        } finally {
            is_multisite() ? wpmu_delete_user($editor) : wp_delete_user($editor);
        }
    }

    #[Test]
    public function deniedForSubjectBasedCapabilityCheckOnOthersPost(): void
    {
        $subscriberId = wp_create_user('cap_voter_subscriber_' . uniqid(), 'password123', 'cap_sub_' . uniqid() . '@example.com');
        self::assertIsInt($subscriberId);

        $authorId = wp_create_user('cap_voter_other_author_' . uniqid(), 'password123', 'cap_other_' . uniqid() . '@example.com');
        self::assertIsInt($authorId);

        try {
            $subscriber = new \WP_User($subscriberId);
            $subscriber->set_role('subscriber');

            $postId = wp_insert_post([
                'post_title' => 'Other Author Post',
                'post_content' => 'Content',
                'post_status' => 'publish',
                'post_author' => $authorId,
            ]);

            self::assertIsInt($postId);

            $token = new \WPPack\Component\Security\Authentication\Token\PostAuthenticationToken($subscriber, $subscriber->roles);

            // Subscriber should NOT be able to edit another user's post
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($token, 'edit_post', $postId));

            wp_delete_post($postId, true);
        } finally {
            wp_delete_user($subscriberId);
            wp_delete_user($authorId);
        }
    }

    #[Test]
    public function aCapabilityWithUpperCaseLettersIsACapability(): void
    {
        $role = get_role('editor');
        self::assertNotNull($role);
        $role->add_cap('NextGEN Manage gallery');
        $editor = wp_insert_user([
            'user_login' => 'cap_voter_' . uniqid(),
            'user_email' => 'cap_voter_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'editor',
        ]);
        self::assertIsInt($editor);

        try {
            $token = new PostAuthenticationToken(get_userdata($editor), ['editor']);

            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($token, 'NextGEN Manage gallery'));
        } finally {
            $role->remove_cap('NextGEN Manage gallery');
            is_multisite() ? wpmu_delete_user($editor) : wp_delete_user($editor);
        }
    }
}
