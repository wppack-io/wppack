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

namespace WPPack\Component\Security\Bridge\OAuth\Tests\UserResolution;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\User\UserRepository;

#[CoversClass(OAuthUserResolver::class)]
final class OAuthUserResolverTest extends TestCase
{
    #[Test]
    public function resolveUserByEmail(): void
    {
        $subject = 'oauth-sub-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_test_email_' . uniqid(),
            'user_email' => 'oauth-test-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $createdUser = get_user_by('id', $userId);
        self::assertInstanceOf(\WP_User::class, $createdUser);

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

        $user = $resolver->resolveUser(
            $subject,
            ['email' => $createdUser->user_email, 'email_verified' => true],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
        self::assertSame($subject, get_user_meta($userId, '_wppack_oauth_sub_google', true));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unverifiedEmailProvider(): iterable
    {
        yield 'no email_verified claim' => [null];
        yield 'email_verified false' => [false];
        yield 'email_verified "false"' => ['false'];
        yield 'email_verified 1' => [1];
    }

    #[Test]
    #[DataProvider('unverifiedEmailProvider')]
    public function anExistingUserIsNotLinkedByAnUnverifiedEmail(mixed $emailVerified): void
    {
        $email = 'oauth-unverified-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'oauth_unverified_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        $claims = ['email' => $email];
        if ($emailVerified !== null) {
            $claims['email_verified'] = $emailVerified;
        }

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: true);

        try {
            $resolver->resolveUser('oauth-sub-' . uniqid(), $claims);
            self::fail('An unverified email must not link the account.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('has not verified the email', $e->getMessage());
        }

        self::assertSame('', get_user_meta($userId, '_wppack_oauth_sub_google', true));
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

    /**
     * @return iterable<string, array{ExistingUserLinking, bool, bool}>
     */
    public static function linkingPolicyProvider(): iterable
    {
        yield 'never, verified' => [ExistingUserLinking::Never, true, false];
        yield 'verified_email, verified' => [ExistingUserLinking::VerifiedEmail, true, true];
        yield 'verified_email, unverified' => [ExistingUserLinking::VerifiedEmail, false, false];
        yield 'email, unverified' => [ExistingUserLinking::Email, false, true];
    }

    #[Test]
    #[DataProvider('linkingPolicyProvider')]
    public function theLinkingSettingDecidesWhetherAnEmailMatchLinks(ExistingUserLinking $linking, bool $verified, bool $links): void
    {
        $userId = self::existingUser('oauth_policy_');
        $email = get_userdata($userId)->user_email;
        $subject = 'policy-sub-' . uniqid();
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), existingUserLinking: $linking);

        try {
            $user = $resolver->resolveUser($subject, ['email' => $email, 'email_verified' => $verified]);
            self::assertTrue($links, 'linked although the setting does not allow it');
            self::assertSame($userId, $user->ID);
        } catch (AuthenticationException) {
            self::assertFalse($links, 'not linked although the setting allows it');
            self::assertSame('', get_user_meta($userId, '_wppack_oauth_sub_google', true));
        }
    }

    #[Test]
    public function emailVerifiedSaysNothingAboutAnAddressFromAnotherClaim(): void
    {
        $userId = self::existingUser('oauth_claim_');
        $resolver = new OAuthUserResolver('generic', new UserRepository(), new Sanitizer(), emailClaim: 'preferred_username');

        try {
            // The provider verified the attacker's own email, not this one
            $resolver->resolveUser('claim-sub-' . uniqid(), [
                'preferred_username' => get_userdata($userId)->user_email,
                'email' => 'attacker@example.net',
                'email_verified' => true,
            ]);
            self::fail('linked');
        } catch (AuthenticationException) {
            self::assertSame('', get_user_meta($userId, OAuthUserResolver::subjectMetaKey('generic'), true));
        }
    }

    #[Test]
    public function aLoggedInUserLinksTheirAccount(): void
    {
        $userId = self::existingUser('oauth_link_');
        $subject = 'link-sub-' . uniqid();
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), existingUserLinking: ExistingUserLinking::Never);

        $user = $resolver->linkUser(get_userdata($userId), $subject, ['email' => 'someone-else@example.com']);

        self::assertSame($userId, $user->ID);
        self::assertSame($subject, get_user_meta($userId, OAuthUserResolver::subjectMetaKey('google'), true));
        self::assertSame($userId, $resolver->resolveUser($subject, [])->ID, 'the next login finds the user');
    }

    #[Test]
    public function anAccountLinkedToAnotherUserCannotBeLinked(): void
    {
        $owner = self::existingUser('oauth_owner_');
        $other = self::existingUser('oauth_other_');
        $subject = 'owned-sub-' . uniqid();
        update_user_meta($owner, '_wppack_oauth_sub_google', $subject);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('linked to another user');

        (new OAuthUserResolver('google', new UserRepository(), new Sanitizer()))->linkUser(get_userdata($other), $subject, []);
    }

    #[Test]
    public function aUserLinkedToAnotherAccountMustUnlinkItFirst(): void
    {
        $userId = self::existingUser('oauth_relink_');
        update_user_meta($userId, '_wppack_oauth_sub_google', 'first-sub');

        try {
            (new OAuthUserResolver('google', new UserRepository(), new Sanitizer()))->linkUser(get_userdata($userId), 'second-sub-' . uniqid(), []);
            self::fail('Linking replaced the linked account.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('unlink it first', $e->getMessage());
        }

        self::assertSame('first-sub', get_user_meta($userId, '_wppack_oauth_sub_google', true));
    }

    #[Test]
    public function cognitosStringTrueCountsAsVerified(): void
    {
        $email = 'oauth-cognito-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'oauth_cognito_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        $resolver = new OAuthUserResolver('cognito', new UserRepository(), new Sanitizer());

        $user = $resolver->resolveUser('cognito-sub-' . uniqid(), ['email' => $email, 'email_verified' => 'true']);

        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function aUserBoundOnAnotherSiteIsFoundBySubject(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Multisite only.');
        }

        $subject = 'oauth-network-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_network_' . uniqid(),
            'user_email' => 'oauth-network-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);
        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        // A member of another site only
        $siteId = wp_insert_site(['domain' => 'oauth-network-' . uniqid() . '.example.com', 'path' => '/']);
        self::assertIsInt($siteId);
        remove_user_from_blog($userId, get_current_blog_id());
        add_user_to_blog($siteId, $userId, 'subscriber');

        try {
            $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

            self::assertSame($userId, $resolver->resolveUser($subject, [])->ID);
        } finally {
            wp_delete_site($siteId);
            wpmu_delete_user($userId);
        }
    }

    #[Test]
    public function resolveUserByBoundSubject(): void
    {
        $subject = 'oauth-bound-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_test_bound_' . uniqid(),
            'user_email' => 'oauth-bound-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        // Pre-bind the subject
        update_user_meta($userId, '_wppack_oauth_sub_azure', $subject);

        $resolver = new OAuthUserResolver('azure', new UserRepository(), new Sanitizer());

        $user = $resolver->resolveUser($subject, ['email' => 'different@example.com']);

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function resolveUserByEmailRejectsSubjectMismatch(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'oauth_test_mismatch_' . uniqid(),
            'user_email' => 'oauth-mismatch-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        // Bind a different subject
        update_user_meta($userId, '_wppack_oauth_sub_github', 'original-subject');

        $createdUser = get_user_by('id', $userId);
        self::assertInstanceOf(\WP_User::class, $createdUser);

        $resolver = new OAuthUserResolver('github', new UserRepository(), new Sanitizer());

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('subject mismatch');

        $resolver->resolveUser(
            'different-subject',
            ['email' => $createdUser->user_email],
        );
    }

    #[Test]
    public function anExistingUserWithTheSubjectAsLoginIsNotLinked(): void
    {
        $login = 'oauth_test_login_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'oauth-login-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: true);

        try {
            $resolver->resolveUser($login, []);
            self::fail('A matching login must not link the account.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('not linked to this OAuth account', $e->getMessage());
        }

        self::assertSame('', get_user_meta($userId, '_wppack_oauth_sub_google', true));
    }

    #[Test]
    public function resolveUserNotFoundThrowsException(): void
    {
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: false);

        $this->expectException(AuthenticationException::class);

        $resolver->resolveUser(
            'nonexistent_subject',
            ['email' => 'nonexistent-' . uniqid() . '@example.com'],
        );
    }

    #[Test]
    public function resolveUserRejectsEmptySubject(): void
    {
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid OAuth subject identifier');

        // Characters that sanitize_user(, true) strips entirely
        $resolver->resolveUser(
            '   ',
            ['email' => 'test@example.com'],
        );
    }

    #[Test]
    public function autoProvision(): void
    {
        $email = 'oauth-provision-' . uniqid() . '@example.com';
        $subject = 'provisioned_user_' . uniqid();
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: true);

        $user = $resolver->resolveUser(
            $subject,
            [
                'email' => $email,
                'given_name' => 'John',
                'family_name' => 'Doe',
                'name' => 'John Doe',
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($email, $user->user_email);
        self::assertSame($subject, get_user_meta($user->ID, '_wppack_oauth_sub_google', true));
        self::assertSame('John', $user->first_name);
        self::assertSame('Doe', $user->last_name);
        self::assertSame('John Doe', $user->display_name);
    }


    #[Test]
    public function syncUserAttributesUpdatesChangedFields(): void
    {
        $subject = 'oauth-sync-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_sync_' . uniqid(),
            'user_email' => 'oauth-sync-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'first_name' => 'OldFirst',
            'last_name' => 'OldLast',
            'display_name' => 'OldDisplay',
        ]);

        self::assertIsInt($userId);

        // Pre-bind the subject
        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

        $user = $resolver->resolveUser(
            $subject,
            [
                'email' => 'different@example.com',
                'given_name' => 'NewFirst',
                'family_name' => 'NewLast',
                'name' => 'NewDisplay',
            ],
        );

        // Re-fetch to confirm persistence
        $refreshed = get_user_by('id', $user->ID);
        self::assertInstanceOf(\WP_User::class, $refreshed);
        self::assertSame('NewFirst', $refreshed->first_name);
        self::assertSame('NewLast', $refreshed->last_name);
        self::assertSame('NewDisplay', $refreshed->display_name);
    }

    #[Test]
    public function syncUserAttributesSkipsWhenNoChanges(): void
    {
        $subject = 'oauth-nochange-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_nochange_' . uniqid(),
            'user_email' => 'oauth-nochange-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'first_name' => 'Same',
            'last_name' => 'Same',
            'display_name' => 'Same Same',
        ]);

        self::assertIsInt($userId);

        // Pre-bind the subject
        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

        // Should not throw or error even when claims match existing values
        $user = $resolver->resolveUser(
            $subject,
            [
                'given_name' => 'Same',
                'family_name' => 'Same',
                'name' => 'Same Same',
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function differentProviderNamesCreateDifferentMetaKeys(): void
    {
        $email = 'oauth-multi-' . uniqid() . '@example.com';
        $userId = wp_insert_user([
            'user_login' => 'oauth_multi_' . uniqid(),
            'user_email' => $email,
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $googleSubject = 'google-sub-' . uniqid();
        $azureSubject = 'azure-sub-' . uniqid();

        $googleResolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());
        $azureResolver = new OAuthUserResolver('azure', new UserRepository(), new Sanitizer());

        $claims = ['email' => $email, 'email_verified' => true];
        $googleResolver->resolveUser($googleSubject, $claims);
        $azureResolver->resolveUser($azureSubject, $claims);

        // Verify both meta keys exist independently
        self::assertSame($googleSubject, get_user_meta($userId, '_wppack_oauth_sub_google', true));
        self::assertSame($azureSubject, get_user_meta($userId, '_wppack_oauth_sub_azure', true));
    }

    #[Test]
    public function constructorWithAllOptions(): void
    {
        $resolver = new OAuthUserResolver(
            'custom',
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            emailClaim: 'preferred_email',
            firstNameClaim: 'first',
            lastNameClaim: 'last',
            displayNameClaim: 'full_name',
        );

        // Just verify it can be instantiated without errors
        self::assertInstanceOf(OAuthUserResolver::class, $resolver);
    }

    #[Test]
    public function getClaimValueHandlesIntegerValues(): void
    {
        $login = 'oauth_int_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'oauth-int-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        // Pre-bind the subject to avoid login lookup path interfering
        update_user_meta($userId, '_wppack_oauth_sub_google', $login);

        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            firstNameClaim: 'numeric_name',
        );

        // Integer claim values should be cast to string
        $user = $resolver->resolveUser(
            $login,
            ['numeric_name' => 42],
        );

        self::assertInstanceOf(\WP_User::class, $user);
    }

    #[Test]
    public function resolveUserRejectsNullByteInSubject(): void
    {
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid OAuth subject identifier');

        // Subject consisting only of null bytes becomes empty after sanitize_user()
        $resolver->resolveUser(
            "\0\0\0",
            ['email' => 'test@example.com'],
        );
    }

    #[Test]
    public function resolveUserWithInvalidEmailFormatSkipsEmailLookup(): void
    {
        $login = 'oauth_invalidemail_' . uniqid();
        $userId = wp_insert_user([
            'user_login' => $login,
            'user_email' => 'oauth-invalidemail-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer());

        update_user_meta($userId, '_wppack_oauth_sub_google', $login);

        // An invalid email is skipped: it neither finds nor is stored
        $user = $resolver->resolveUser(
            $login,
            ['email' => 'not-an-email'],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($userId, $user->ID);
    }

    #[Test]
    public function autoProvisionWithXssInDisplayName(): void
    {
        $subject = 'provisioned_xss_' . uniqid();
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: true);

        $user = $resolver->resolveUser(
            $subject,
            [
                'email' => 'xss-' . uniqid() . '@example.com',
                'name' => '<script>alert("xss")</script>',
                'given_name' => '<img src=x onerror=alert(1)>',
                'family_name' => '<b>bold</b>',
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
    public function getClaimValueReturnsNullForBooleanValue(): void
    {
        $subject = 'oauth-bool-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_bool_' . uniqid(),
            'user_email' => 'oauth-bool-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            firstNameClaim: 'bool_claim',
        );

        // Boolean claim values should be ignored (returns null)
        $user = $resolver->resolveUser(
            $subject,
            ['bool_claim' => true],
        );

        self::assertInstanceOf(\WP_User::class, $user);
    }

    #[Test]
    public function getClaimValueReturnsNullForFloatValue(): void
    {
        $subject = 'oauth-float-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_float_' . uniqid(),
            'user_email' => 'oauth-float-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            firstNameClaim: 'float_claim',
        );

        // Float claim values should be ignored (returns null)
        $user = $resolver->resolveUser(
            $subject,
            ['float_claim' => 3.14],
        );

        self::assertInstanceOf(\WP_User::class, $user);
    }

    #[Test]
    public function getClaimValueReturnsNullForArrayValue(): void
    {
        $subject = 'oauth-arr-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_arr_' . uniqid(),
            'user_email' => 'oauth-arr-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            firstNameClaim: 'array_claim',
        );

        // Array claim values should be ignored (returns null)
        $user = $resolver->resolveUser(
            $subject,
            ['array_claim' => ['value1', 'value2']],
        );

        self::assertInstanceOf(\WP_User::class, $user);
    }

    #[Test]
    public function autoProvisionWithoutEmail(): void
    {
        $subject = 'provisioned_noemail_' . uniqid();
        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: true);

        $user = $resolver->resolveUser(
            $subject,
            [
                'given_name' => 'NoEmail',
                'family_name' => 'User',
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        // When no email is provided, subject is used as fallback for user_email
        self::assertSame($subject, $user->user_login);
        self::assertSame($subject, get_user_meta($user->ID, '_wppack_oauth_sub_google', true));
    }

    #[Test]
    public function autoProvisionWithNullClaimNames(): void
    {
        $subject = 'provisioned_nullclaims_' . uniqid();
        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            firstNameClaim: null,
            lastNameClaim: null,
            displayNameClaim: null,
        );

        $user = $resolver->resolveUser(
            $subject,
            [
                'given_name' => 'Ignored',
                'family_name' => 'Ignored',
                'name' => 'Ignored',
            ],
        );

        self::assertInstanceOf(\WP_User::class, $user);
    }

    #[Test]
    public function syncUserAttributesWithNullClaimNames(): void
    {
        $subject = 'oauth-nullsync-' . uniqid();
        $userId = wp_insert_user([
            'user_login' => 'oauth_nullsync_' . uniqid(),
            'user_email' => 'oauth-nullsync-' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'first_name' => 'Original',
        ]);

        self::assertIsInt($userId);

        update_user_meta($userId, '_wppack_oauth_sub_google', $subject);

        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            firstNameClaim: null,
            lastNameClaim: null,
            displayNameClaim: null,
        );

        $user = $resolver->resolveUser(
            $subject,
            ['given_name' => 'ShouldBeIgnored'],
        );

        // first_name should not be updated since firstNameClaim is null
        $refreshed = get_user_by('id', $user->ID);
        self::assertSame('Original', $refreshed->first_name);
    }


    #[Test]
    public function autoProvisionThrowsWhenWpInsertUserFails(): void
    {
        // Use a login > 60 chars to cause wp_insert_user to return WP_Error
        $longSubject = str_repeat('a', 61);

        $resolver = new OAuthUserResolver('google', new UserRepository(), new Sanitizer(), autoProvision: true);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('User provisioning failed.');

        $resolver->resolveUser(
            $longSubject,
            ['email' => 'long-subject-' . uniqid() . '@example.com'],
        );
    }

    #[Test]
    public function autoProvisionWithCustomEmailClaim(): void
    {
        $subject = 'provisioned_custom_email_' . uniqid();
        $customEmail = 'custom-' . uniqid() . '@example.com';

        $resolver = new OAuthUserResolver(
            'google',
            new UserRepository(),
            new Sanitizer(),
            autoProvision: true,
            emailClaim: 'preferred_email',
        );

        $user = $resolver->resolveUser(
            $subject,
            ['preferred_email' => $customEmail],
        );

        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame($customEmail, $user->user_email);
    }
}
