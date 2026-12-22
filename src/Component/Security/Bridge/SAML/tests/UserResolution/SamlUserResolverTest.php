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

namespace WPPack\Component\Security\Bridge\SAML\Tests\UserResolution;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Authentication\ProvisionedUser;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserProvisionedEvent;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserUpdatedEvent;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\User\UserRepository;

#[CoversClass(SamlUserResolver::class)]
final class SamlUserResolverTest extends TestCase
{
    #[Test]
    public function resolveUserByEmail(): void
    {
        $nameId = 'saml-nameid-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'saml_test_email_' . uniqid(),
            'user_email' => 'saml-test-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $createdUser = get_user_by('id', $userId);
        self::assertInstanceOf(\WP_User::class, $createdUser);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        // First resolve binds the NameID
        $user = $resolver->resolveUser(
            $nameId,
            ['email' => [$createdUser->user_email]],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
        self::assertSame($nameId, get_user_meta($userId, '_wppack_saml_nameid', true));
    }

    #[Test]
    public function resolveUserByEmailRejectsNameIdMismatch(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'saml_test_mismatch_' . uniqid(),
            'user_email' => 'saml-mismatch-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        // Bind a different NameID
        update_user_meta($userId, '_wppack_saml_nameid', 'original-nameid');

        $createdUser = get_user_by('id', $userId);
        self::assertInstanceOf(\WP_User::class, $createdUser);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('NameID mismatch');

        $resolver->resolveUser(
            'different-nameid',
            ['email' => [$createdUser->user_email]],
        );
    }

    #[Test]
    public function anExistingUserFoundByEmailIsNotLinkedByDefault(): void
    {
        // Anyone who can set their email at the IdP could otherwise take
        // over the WordPress account with that email.
        $email = 'saml-nolink-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_nolink_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer());

        try {
            $resolver->resolveUser('attacker-' . uniqid(), ['email' => [$email]]);
            self::fail('linked');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('link the account after logging in', $e->getMessage());
        }

        self::assertSame('', get_user_meta($userId, '_wppack_saml_nameid', true), 'not bound');
    }

    #[Test]
    public function anExistingUserFoundByLoginIsNotLinkedByDefault(): void
    {
        $login = 'saml_nolink_login_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'saml-nolink-login-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer());

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('link the account after logging in');

        $resolver->resolveUser($login, []);
    }

    private static function existingUser(string $prefix): int
    {
        $userId = wp_insert_user([
            'user_login' => $prefix . uniqid(),
            'user_email' => $prefix . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        return $userId;
    }

    private static function provisionedUser(): \WP_User
    {
        $userId = self::existingUser('saml_scim_');
        update_user_meta($userId, ProvisionedUser::META_KEY, '1');

        return get_userdata($userId);
    }

    #[Test]
    public function aUserTheIdpProvisionedIsLinkedWhenTheNameIdIsTheirLogin(): void
    {
        // SCIM created them with the userName the IdP also sends as NameID
        $user = self::provisionedUser();
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer());

        $resolved = $resolver->resolveUser($user->user_login, ['email' => [$user->user_email]]);

        self::assertSame($user->ID, $resolved->ID);
        self::assertSame($user->user_login, get_user_meta($user->ID, '_wppack_saml_nameid', true));
    }

    #[Test]
    public function aUserTheIdpProvisionedIsNotLinkedByEmailAlone(): void
    {
        // Someone who set the user's email in their own IdP profile
        $user = self::provisionedUser();
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer());

        try {
            $resolver->resolveUser('attacker-' . uniqid(), ['email' => [$user->user_email]]);
            self::fail('linked');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('link the account after logging in', $e->getMessage());
        }

        self::assertSame('', get_user_meta($user->ID, '_wppack_saml_nameid', true));
    }

    #[Test]
    public function provisionedUsersAreNotLinkedWhenTurnedOff(): void
    {
        // SCIM provisions from another IdP than this one
        $user = self::provisionedUser();
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), linkProvisionedUsers: false);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('link the account after logging in');

        $resolver->resolveUser($user->user_login, []);
    }

    #[Test]
    public function verifiedEmailDoesNotLinkBecauseSamlCannotSayAnEmailIsVerified(): void
    {
        $userId = self::existingUser('saml_verified_');
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::VerifiedEmail);

        $this->expectException(AuthenticationException::class);

        $resolver->resolveUser('verified-' . uniqid(), ['email' => [get_userdata($userId)->user_email]]);
    }

    #[Test]
    public function aLoggedInUserLinksTheirSamlAccount(): void
    {
        $userId = self::existingUser('saml_link_');
        $nameId = 'link-' . uniqid();
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer());

        $user = $resolver->linkUser(get_userdata($userId), $nameId, ['email' => ['someone-else@example.com']]);

        self::assertSame($userId, $user->ID);
        self::assertSame($nameId, get_user_meta($userId, SamlUserResolver::NAMEID_META_KEY, true));
        self::assertSame($userId, $resolver->resolveUser($nameId, [])->ID, 'the next login finds the user');
    }

    #[Test]
    public function aSamlAccountLinkedToAnotherUserCannotBeLinked(): void
    {
        $owner = self::existingUser('saml_owner_');
        $other = self::existingUser('saml_other_');
        $nameId = 'owned-' . uniqid();
        update_user_meta($owner, SamlUserResolver::NAMEID_META_KEY, $nameId);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('linked to another user');

        (new SamlUserResolver(new UserRepository(), new Sanitizer()))->linkUser(get_userdata($other), $nameId, []);
    }

    #[Test]
    public function aUserLinkedToAnotherSamlAccountMustUnlinkItFirst(): void
    {
        $userId = self::existingUser('saml_relink_');
        update_user_meta($userId, SamlUserResolver::NAMEID_META_KEY, 'first-nameid');

        try {
            (new SamlUserResolver(new UserRepository(), new Sanitizer()))->linkUser(get_userdata($userId), 'second-' . uniqid(), []);
            self::fail('Linking replaced the linked account.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('unlink it first', $e->getMessage());
        }

        self::assertSame('first-nameid', get_user_meta($userId, SamlUserResolver::NAMEID_META_KEY, true));
    }

    #[Test]
    public function aUserFoundByLoginAndBoundToAnotherNameIdIsNotTakenOver(): void
    {
        $login = 'saml_bound_login_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'saml-bound-login-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);
        update_user_meta($userId, '_wppack_saml_nameid', 'someone-else');

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('NameID mismatch');

        $resolver->resolveUser($login, []);
    }

    #[Test]
    public function aUserFoundByLoginIsNotLinkedEvenWhenEmailsLink(): void
    {
        // An IdP user named "admin" is not the WordPress admin.
        $login = 'saml_test_login_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'saml-login-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        try {
            $resolver->resolveUser($login, []);
            self::fail('linked');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('link the account after logging in', $e->getMessage());
        }

        self::assertSame('', get_user_meta($userId, '_wppack_saml_nameid', true), 'not bound');
    }

    #[Test]
    public function resolveUserNotFoundThrowsException(): void
    {
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email, autoProvision: false);

        $this->expectException(AuthenticationException::class);

        $resolver->resolveUser(
            'nonexistent@example.com',
            ['email' => ['nonexistent-' . uniqid() . '@example.com']],
        );
    }

    #[Test]
    public function resolveUserRejectsEmptyNameId(): void
    {
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid SAML NameID');

        // Characters that sanitize_user(, true) strips entirely
        $resolver->resolveUser(
            '   ',
            ['email' => ['test@example.com']],
        );
    }

    #[Test]
    public function autoProvision(): void
    {
        $email = 'saml-provision-' . uniqid() . '@example.com';
        $nameId = 'provisioned_user_' . uniqid();
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email, autoProvision: true);

        $user = $resolver->resolveUser(
            $nameId,
            ['email' => [$email]],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($email, $user->user_email);
        self::assertSame($nameId, get_user_meta($user->ID, '_wppack_saml_nameid', true));
    }

    #[Test]
    public function resolveUserRejectsNullByteInNameId(): void
    {
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid SAML NameID');

        // NameID consisting only of null bytes becomes empty after sanitize_user()
        $resolver->resolveUser(
            "\0\0\0",
            ['email' => ['test@example.com']],
        );
    }

    #[Test]
    public function resolveUserWithInvalidEmailSkipsEmailLookup(): void
    {
        $login = 'saml_invalidemail_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'saml-invalidemail-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);
        // A login links only a user the IdP provisioned.
        update_user_meta($userId, ProvisionedUser::META_KEY, '1');

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        // Invalid email format should be skipped, resolver falls through to login lookup
        $user = $resolver->resolveUser(
            $login,
            ['email' => ['not-an-email']],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function autoProvisionWithXssInAttributes(): void
    {
        $nameId = 'provisioned_xss_' . uniqid();
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email, autoProvision: true);

        $user = $resolver->resolveUser(
            $nameId,
            [
                'email' => ['xss-' . uniqid() . '@example.com'],
                'displayName' => ['<script>alert("xss")</script>'],
                'firstName' => ['<img src=x onerror=alert(1)>'],
                'lastName' => ['<b>bold</b>'],
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertStringNotContainsString('<script>', $refreshed->display_name);
        self::assertStringNotContainsString('<img', $refreshed->first_name);
        self::assertStringNotContainsString('<b>', $refreshed->last_name);
    }

    #[Test]
    public function syncUserAttributesUpdatesChanged(): void
    {
        $nameId = 'saml-sync-' . uniqid();
        $email = 'saml-sync-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_sync_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
            'first_name' => 'OldFirst',
            'last_name' => 'OldLast',
            'display_name' => 'OldDisplay',
        ]);

        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            [
                'email' => [$email],
                'firstName' => ['NewFirst'],
                'lastName' => ['NewLast'],
                'displayName' => ['NewDisplay'],
            ],
        );

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame('NewFirst', $refreshed->first_name);
        self::assertSame('NewLast', $refreshed->last_name);
        self::assertSame('NewDisplay', $refreshed->display_name);
    }

    #[Test]
    public function syncUserAttributesSkipsWhenNoChanges(): void
    {
        $nameId = 'saml-nochange-' . uniqid();
        $email = 'saml-nochange-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_nochange_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
            'first_name' => 'Same',
            'last_name' => 'Same',
            'display_name' => 'Same Same',
        ]);

        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            [
                'email' => [$email],
                'firstName' => ['Same'],
                'lastName' => ['Same'],
                'displayName' => ['Same Same'],
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function autoProvisionWithAllAttributes(): void
    {
        $nameId = 'provisioned_full_' . uniqid();
        $email = 'saml-full-' . uniqid() . '@example.com';
        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser(
            $nameId,
            [
                'email' => [$email],
                'firstName' => ['John'],
                'lastName' => ['Doe'],
                'displayName' => ['John Doe'],
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($email, $user->user_email);

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame('John', $refreshed->first_name);
        self::assertSame('Doe', $refreshed->last_name);
        self::assertSame('John Doe', $refreshed->display_name);
    }

    #[Test]
    public function autoProvisionWithoutOptionalAttributes(): void
    {
        $nameId = 'provisioned_minimal_' . uniqid();
        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            firstNameAttribute: null,
            lastNameAttribute: null,
            displayNameAttribute: null,
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser(
            $nameId,
            [],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($nameId, $user->user_login);
    }

    #[Test]
    public function autoProvisionWithoutEmail(): void
    {
        // Use an email-like NameID so it serves as a valid fallback email
        // when no email attribute is provided (user_email = nameId).
        $nameId = 'noemail-' . uniqid() . '@example.com';
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email, autoProvision: true);

        $user = $resolver->resolveUser(
            $nameId,
            [],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($nameId, $user->user_login);
        // When no email attribute is provided, the NameID is used as fallback email
        self::assertSame($nameId, $user->user_email);
    }

    #[Test]
    public function syncWithNullAttributeNames(): void
    {
        $login = 'saml_null_attr_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'saml-null-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'first_name' => 'Existing',
        ]);

        self::assertIsInt($userId);
        // A login links only a user the IdP provisioned.
        update_user_meta($userId, ProvisionedUser::META_KEY, '1');

        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            firstNameAttribute: null,
            lastNameAttribute: null,
            displayNameAttribute: null,
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser(
            $login,
            [],
        );

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame('Existing', $refreshed->first_name);
    }

    #[Test]
    public function resolveUserByEmailWithExistingBoundNameId(): void
    {
        $nameId = 'saml-bound-' . uniqid();
        $email = 'saml-bound-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_bound_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        // Pre-bind with same NameID
        update_user_meta($userId, '_wppack_saml_nameid', $nameId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            ['email' => [$email]],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function resolveUserWithEmptyEmailAttribute(): void
    {
        $login = 'saml_emptyemail_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'saml-emptyemail-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);
        // A login links only a user the IdP provisioned.
        update_user_meta($userId, ProvisionedUser::META_KEY, '1');

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        // Empty email value should be skipped
        $user = $resolver->resolveUser(
            $login,
            ['email' => ['']],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function autoProvisionFailsWithDuplicateLogin(): void
    {
        $existingLogin = 'saml_dup_' . uniqid();
        $existingEmail = 'saml-dup-' . uniqid() . '@example.com';

        // Create a user first
        $userId = wp_insert_user([
            'user_login' => $existingLogin,
            'user_email' => $existingEmail,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email, autoProvision: true);

        // The login is taken by a user the IdP did not provision.
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('link the account after logging in');

        $resolver->resolveUser(
            $existingLogin,
            ['email' => ['different-' . uniqid() . '@example.com']],
        );
    }

    #[Test]
    public function autoProvisionFailsWhenWpInsertUserReturnsError(): void
    {
        // Use an extremely long login name that wp_insert_user should reject
        // or use a pre_user_login filter to force an error
        $nameId = 'provision_fail_' . uniqid();

        add_filter('pre_user_login', function () {
            return ''; // Force empty login which wp_insert_user will reject
        });

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email, autoProvision: true);

        try {
            $this->expectException(AuthenticationException::class);
            $this->expectExceptionMessage('User provisioning failed.');

            $resolver->resolveUser(
                $nameId,
                ['email' => ['provision-fail-' . uniqid() . '@example.com']],
            );
        } finally {
            remove_all_filters('pre_user_login');
        }
    }

    #[Test]
    public function resolveUserByNameIdMeta(): void
    {
        $nameId = 'saml-meta-' . uniqid();
        $email = 'saml-meta-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_meta_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        // Pre-bind NameID via meta
        update_user_meta($userId, '_wppack_saml_nameid', $nameId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            ['email' => [$email]],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function resolveUserByNameIdMetaSyncsEmail(): void
    {
        $nameId = 'saml-meta-sync-' . uniqid();
        $oldEmail = 'saml-old-' . uniqid() . '@example.com';
        $newEmail = 'saml-new-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_meta_sync_' . uniqid(),
            'user_email' => $oldEmail,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_saml_nameid', $nameId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            ['email' => [$newEmail]],
        );

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame($newEmail, $refreshed->user_email);
    }

    #[Test]
    public function resolveUserByNameIdMetaDoesNotSyncInvalidEmail(): void
    {
        $nameId = 'saml-meta-invalid-' . uniqid();
        $originalEmail = 'saml-original-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_meta_invalid_' . uniqid(),
            'user_email' => $originalEmail,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_saml_nameid', $nameId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            ['email' => ['not-an-email']],
        );

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame($originalEmail, $refreshed->user_email);
    }

    #[Test]
    public function resolveUserByNameIdMetaSkipsEmailSyncWhenSame(): void
    {
        $nameId = 'saml-meta-same-' . uniqid();
        $email = 'saml-same-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'saml_meta_same_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_saml_nameid', $nameId);

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $nameId,
            ['email' => [$email]],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
        self::assertSame($email, $user->user_email);
    }

    #[Test]
    public function resolveUserLoginFallbackSyncsEmail(): void
    {
        $login = 'saml_login_sync_' . uniqid();
        $oldEmail = 'saml-login-old-' . uniqid() . '@example.com';
        $newEmail = 'saml-login-new-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => $oldEmail,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);
        // A login links only a user the IdP provisioned.
        update_user_meta($userId, ProvisionedUser::META_KEY, '1');

        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Email);

        $user = $resolver->resolveUser(
            $login,
            ['email' => [$newEmail]],
        );

        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame($newEmail, $refreshed->user_email);
    }

    #[Test]
    public function customMappingsStoreMetaOnProvision(): void
    {
        $nameId = 'saml_custom_map_' . uniqid();
        $email = 'saml-custom-' . uniqid() . '@example.com';

        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            customMappings: [
                new SamlAttributeMapping('department', 'org_department'),
                new SamlAttributeMapping('employeeNumber', 'employee_id'),
            ],
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser($nameId, [
            'email' => [$email],
            'department' => ['Engineering'],
            'employeeNumber' => ['EMP-001'],
        ]);

        self::assertSame('Engineering', get_user_meta($user->ID, 'org_department', true));
        self::assertSame('EMP-001', get_user_meta($user->ID, 'employee_id', true));
    }

    #[Test]
    public function customMappingsStoreMetaOnSync(): void
    {
        $nameId = 'saml_sync_custom_' . uniqid();
        $email = 'saml-sync-custom-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => $nameId,
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            customMappings: [
                new SamlAttributeMapping('department', 'org_department'),
            ],
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser($nameId, [
            'email' => [$email],
            'department' => ['Marketing'],
        ]);

        self::assertSame('Marketing', get_user_meta($user->ID, 'org_department', true));
    }

    #[Test]
    public function eventDispatchedOnProvision(): void
    {
        $nameId = 'saml_event_prov_' . uniqid();
        $email = 'saml-event-prov-' . uniqid() . '@example.com';
        $dispatcher = new EventDispatcher();

        $capturedEvent = null;
        add_action(SamlUserAttributesMappedEvent::class, function (SamlUserAttributesMappedEvent $event) use (&$capturedEvent): void {
            $capturedEvent = $event;
            $meta = $event->getUserMeta();
            $meta['custom_via_event'] = 'hello';
            $event->setUserMeta($meta);
        });

        $provisionedEvent = null;
        add_action(SamlUserProvisionedEvent::class, function (SamlUserProvisionedEvent $event) use (&$provisionedEvent): void {
            $provisionedEvent = $event;
        });

        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            dispatcher: $dispatcher,
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser($nameId, [
            'email' => [$email],
        ]);

        self::assertInstanceOf(SamlUserAttributesMappedEvent::class, $capturedEvent);
        self::assertTrue($capturedEvent->isNewUser());
        self::assertSame($nameId, $capturedEvent->getNameId());

        // Verify event listener's meta was persisted
        self::assertSame('hello', get_user_meta($user->ID, 'custom_via_event', true));

        // Verify post-persistence event was dispatched
        self::assertInstanceOf(SamlUserProvisionedEvent::class, $provisionedEvent);
        self::assertSame($user->ID, $provisionedEvent->getUser()->ID);

        remove_all_actions(SamlUserAttributesMappedEvent::class);
        remove_all_actions(SamlUserProvisionedEvent::class);
    }

    #[Test]
    public function eventDispatchedOnSync(): void
    {
        $nameId = 'saml_event_sync_' . uniqid();
        $email = 'saml-event-sync-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => $nameId,
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
            'first_name' => 'Old',
        ]);

        self::assertIsInt($userId);

        $dispatcher = new EventDispatcher();

        $capturedEvent = null;
        add_action(SamlUserAttributesMappedEvent::class, function (SamlUserAttributesMappedEvent $event) use (&$capturedEvent): void {
            $capturedEvent = $event;
            $meta = $event->getUserMeta();
            $meta['synced_flag'] = '1';
            $event->setUserMeta($meta);
        });

        $updatedEvent = null;
        add_action(SamlUserUpdatedEvent::class, function (SamlUserUpdatedEvent $event) use (&$updatedEvent): void {
            $updatedEvent = $event;
        });

        $resolver = new SamlUserResolver(
            new UserRepository(),
            new Sanitizer(),
            dispatcher: $dispatcher,
            existingUserLinking: ExistingUserLinking::Email,
        );

        $user = $resolver->resolveUser($nameId, [
            'email' => [$email],
            'firstName' => ['New'],
        ]);

        self::assertInstanceOf(SamlUserAttributesMappedEvent::class, $capturedEvent);
        self::assertFalse($capturedEvent->isNewUser());

        // Verify event listener's meta was persisted
        self::assertSame('1', get_user_meta($user->ID, 'synced_flag', true));

        // Verify name was synced
        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame('New', $refreshed->first_name);

        // Verify post-persistence event was dispatched
        self::assertInstanceOf(SamlUserUpdatedEvent::class, $updatedEvent);

        remove_all_actions(SamlUserAttributesMappedEvent::class);
        remove_all_actions(SamlUserUpdatedEvent::class);
    }

    #[Test]
    public function theStoredAttributesStayValidJson(): void
    {
        $attributes = ['title' => ['The "Boss" \\ CEO']];
        $resolver = new SamlUserResolver(new UserRepository(), new Sanitizer(), autoProvision: true);
        $nameId = 'json-' . uniqid();

        foreach (['created', 'updated'] as $_) {
            $user = $resolver->resolveUser($nameId, $attributes + ['email' => [$nameId . '@example.com']]);
            $stored = json_decode(get_user_meta($user->ID, '_wppack_saml_attributes', true), true);

            self::assertSame($attributes['title'], $stored['title'] ?? null);
        }

        wp_delete_user($user->ID);
    }
}
