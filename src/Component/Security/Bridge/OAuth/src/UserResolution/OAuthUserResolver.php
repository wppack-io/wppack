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

namespace WPPack\Component\Security\Bridge\OAuth\UserResolution;

use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\Event\OAuthUserProvisionedEvent;
use WPPack\Component\Security\Bridge\OAuth\Event\OAuthUserProvisionFailedEvent;
use WPPack\Component\Security\Bridge\OAuth\Event\OAuthUserUpdatedEvent;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\User\Exception\UserException;
use WPPack\Component\User\UserRepositoryInterface;

final class OAuthUserResolver implements OAuthUserResolverInterface
{
    private const SUBJECT_META_KEY_PREFIX = '_wppack_oauth_sub_';

    /**
     * @param string $providerName Provider name used in meta key (e.g., 'google', 'azure', 'github')
     */
    public function __construct(
        private readonly string $providerName,
        private readonly UserRepositoryInterface $userRepository,
        private readonly Sanitizer $sanitizer,
        private readonly bool $autoProvision = false,
        private readonly string $emailClaim = 'email',
        private readonly ?string $firstNameClaim = 'given_name',
        private readonly ?string $lastNameClaim = 'family_name',
        private readonly ?string $displayNameClaim = 'name',
        private readonly ?EventDispatcherInterface $dispatcher = null,
        private readonly ExistingUserLinking $existingUserLinking = ExistingUserLinking::VerifiedEmail,
    ) {}

    /**
     * The user meta key holding a user's subject for a provider.
     */
    public static function subjectMetaKey(string $providerName): string
    {
        return self::SUBJECT_META_KEY_PREFIX . $providerName;
    }

    public function linkUser(\WP_User $user, string $subject, array $claims): \WP_User
    {
        $sanitizedSubject = $this->sanitizer->user($subject, true);

        if ($sanitizedSubject === '') {
            throw new AuthenticationException('Invalid OAuth subject identifier.');
        }

        $owner = $this->findBySubject($sanitizedSubject);
        if ($owner !== null && $owner->ID !== $user->ID) {
            throw new AuthenticationException('This OAuth account is linked to another user.');
        }

        $storedSubject = $this->userRepository->getMeta($user->ID, $this->getSubjectMetaKey(), true);
        if (\is_string($storedSubject) && $storedSubject !== '' && $storedSubject !== $sanitizedSubject) {
            throw new AuthenticationException('The user is linked to another account of this provider; unlink it first.');
        }

        // A link is not a login: the profile is synced at the next SSO
        // login, as configured, not overwritten now
        $this->bindSubject($user, $sanitizedSubject);

        return $user;
    }

    public function resolveUser(string $subject, array $claims): \WP_User
    {
        $sanitizedSubject = $this->sanitizer->user($subject, true);

        if ($sanitizedSubject === '') {
            throw new AuthenticationException('Invalid OAuth subject identifier.');
        }

        // 1. Try to find user by bound subject ID (meta query)
        $user = $this->findBySubject($sanitizedSubject);

        if ($user !== null) {
            $this->syncUserAttributes($user, $claims);

            return $user;
        }

        // 2. An existing user with this email: linked as the existing user
        // linking setting says (by default only a verified email), else
        // anyone who can put an address in their IdP profile could sign in
        // as its WordPress owner.
        $email = $this->getClaimValue($claims, $this->emailClaim);

        if ($email !== null) {
            $email = $this->sanitizer->email($email);

            if ($email === '' || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                $email = null;
            }
        }

        if ($email !== null) {
            $user = $this->userRepository->findByEmail($email);

            if ($user instanceof \WP_User) {
                $this->linkExistingUser($user, $sanitizedSubject, $claims);
                $this->syncUserAttributes($user, $claims);

                return $user;
            }
        }

        // 3. An existing user whose login equals the subject is not linked:
        // the subject says nothing about who owns that account.
        if ($this->userRepository->findByLogin($sanitizedSubject) instanceof \WP_User) {
            throw new AuthenticationException('A WordPress user with this login exists and is not linked to this OAuth account.');
        }

        // 4. Provision if registration is enabled
        if (!$this->autoProvision) {
            throw new AuthenticationException(\sprintf(
                'User "%s" not found and auto-provisioning is disabled.',
                $sanitizedSubject,
            ));
        }

        return $this->provisionUser($sanitizedSubject, $email, $claims);
    }

    private function getSubjectMetaKey(): string
    {
        return self::SUBJECT_META_KEY_PREFIX . $this->providerName;
    }

    /**
     * The user bound to the subject, on any site of the network: the
     * callback runs on the main site, and the user may belong to another.
     */
    private function findBySubject(string $subject): ?\WP_User
    {
        $users = $this->userRepository->findAll([
            'blog_id' => 0,
            'meta_key' => $this->getSubjectMetaKey(),
            'meta_value' => $subject,
            'number' => 1,
        ]);

        return $users[0] ?? null;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function linkExistingUser(\WP_User $user, string $subject, array $claims): void
    {
        $storedSubject = $this->userRepository->getMeta($user->ID, $this->getSubjectMetaKey(), true);

        if ($storedSubject !== '' && $storedSubject !== false) {
            // Bound to the same subject the search above would have found
            // it; any other subject is another account.
            throw new AuthenticationException('OAuth subject mismatch for existing user.');
        }

        // email_verified is about the email claim: an address found by
        // another claim (preferred_username, ...) is not verified
        $emailVerified = $this->emailClaim === 'email' && self::isEmailVerified($claims['email_verified'] ?? null);

        if (!$this->existingUserLinking->allows($emailVerified)) {
            throw new AuthenticationException($this->existingUserLinking === ExistingUserLinking::Never
                ? 'A WordPress user with this email exists; link the account after logging in.'
                : 'A WordPress user with this email exists, and the provider has not verified the email.');
        }

        $this->bindSubject($user, $subject);
    }

    /**
     * OIDC sends a boolean; some providers (Cognito) send the string "true".
     */
    private static function isEmailVerified(mixed $value): bool
    {
        return $value === true || $value === 'true';
    }

    private function bindSubject(\WP_User $user, string $subject): void
    {
        $this->userRepository->updateMeta($user->ID, $this->getSubjectMetaKey(), $subject);
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function provisionUser(string $subject, ?string $email, array $claims): \WP_User
    {
        $userdata = [
            'user_login' => $subject,
            'user_email' => $email ?? $subject,
            'user_pass' => wp_generate_password(32, true, true),
        ];

        if ($this->firstNameClaim !== null) {
            $firstName = $this->getClaimValue($claims, $this->firstNameClaim);

            if ($firstName !== null) {
                $userdata['first_name'] = $this->sanitizer->text($firstName);
            }
        }

        if ($this->lastNameClaim !== null) {
            $lastName = $this->getClaimValue($claims, $this->lastNameClaim);

            if ($lastName !== null) {
                $userdata['last_name'] = $this->sanitizer->text($lastName);
            }
        }

        if ($this->displayNameClaim !== null) {
            $displayName = $this->getClaimValue($claims, $this->displayNameClaim);

            if ($displayName !== null) {
                $userdata['display_name'] = $this->sanitizer->text($displayName);
            }
        }

        // Store SSO attributes via meta_input (available before user_register fires)
        $claimsMetaKey = '_wppack_oauth_claims_' . $this->providerName;
        $userdata['meta_input'] = [
            $this->getSubjectMetaKey() => $subject,
            '_wppack_sso_source' => 'oauth',
            '_wppack_sso_provider' => $this->providerName,
            $claimsMetaKey => wp_slash((string) json_encode($claims, \JSON_UNESCAPED_UNICODE)),
        ];

        try {
            $userId = $this->userRepository->insert($userdata);
        } catch (UserException $e) {
            $this->dispatcher?->dispatch(new OAuthUserProvisionFailedEvent(
                $subject,
                new \WP_Error('provision_failed', $e->getMessage()),
            ));

            throw new AuthenticationException('User provisioning failed.');
        }

        $user = $this->userRepository->find($userId);

        if (!$user instanceof \WP_User) {
            throw new AuthenticationException(\sprintf('Failed to retrieve provisioned user "%s".', $subject));
        }

        // Subject binding and SSO meta already stored via meta_input

        $this->dispatcher?->dispatch(new OAuthUserProvisionedEvent($user, $subject, $claims));

        return $user;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function syncUserAttributes(\WP_User $user, array $claims): void
    {
        $userdata = ['ID' => $user->ID];
        $needsUpdate = false;

        if ($this->firstNameClaim !== null) {
            $firstName = $this->getClaimValue($claims, $this->firstNameClaim);

            if ($firstName !== null) {
                $firstName = $this->sanitizer->text($firstName);

                if ($firstName !== $user->first_name) {
                    $userdata['first_name'] = $firstName;
                    $needsUpdate = true;
                }
            }
        }

        if ($this->lastNameClaim !== null) {
            $lastName = $this->getClaimValue($claims, $this->lastNameClaim);

            if ($lastName !== null) {
                $lastName = $this->sanitizer->text($lastName);

                if ($lastName !== $user->last_name) {
                    $userdata['last_name'] = $lastName;
                    $needsUpdate = true;
                }
            }
        }

        if ($this->displayNameClaim !== null) {
            $displayName = $this->getClaimValue($claims, $this->displayNameClaim);

            if ($displayName !== null) {
                $displayName = $this->sanitizer->text($displayName);

                if ($displayName !== $user->display_name) {
                    $userdata['display_name'] = $displayName;
                    $needsUpdate = true;
                }
            }
        }

        if ($needsUpdate) {
            try {
                $this->userRepository->update($userdata);
            } catch (UserException $e) {
                throw new AuthenticationException('Could not update the user from the OAuth claims.', previous: $e);
            }
        }

        // Always update SSO claims and provider on every login
        $claimsMetaKey = '_wppack_oauth_claims_' . $this->providerName;
        $this->userRepository->updateMeta($user->ID, $claimsMetaKey, wp_slash((string) json_encode($claims, \JSON_UNESCAPED_UNICODE)));
        $this->userRepository->updateMeta($user->ID, '_wppack_sso_provider', $this->providerName);

        if ($needsUpdate) {
            $this->dispatcher?->dispatch(new OAuthUserUpdatedEvent($user, $claims));
        }
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function getClaimValue(array $claims, string $name): ?string
    {
        $value = $claims[$name] ?? null;

        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return null;
        }

        return is_string($value) || is_int($value) ? (string) $value : null;
    }
}
