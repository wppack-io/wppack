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

namespace WPPack\Component\Security\Authorization\Voter;

use WPPack\Component\Security\Authentication\Token\ServiceToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;

/**
 * Grants a WordPress capability the token's user has.
 *
 * An attribute that is not a capability (no role has it, the user does not
 * have it, and there is no subject to check it against) is not this voter's
 * to deny: it abstains, so that another voter may decide it. The access
 * decision manager denies when every voter abstains, unless configured
 * otherwise.
 */
final class CapabilityVoter implements VoterInterface
{
    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        // Let RoleVoter handle role checks
        if (str_starts_with($attribute, 'ROLE_')) {
            return self::ACCESS_ABSTAIN;
        }

        $user = $token->isAuthenticated() ? $token->getUser() : null;

        if (!$token->isAuthenticated()) {
            $granted = false;
        } elseif ($user === null) {
            $granted = $token instanceof ServiceToken && \in_array($attribute, $token->getCapabilities(), true);
        } elseif ($subject !== null) {
            // Use user_can() for subject-based checks, otherwise check capability directly
            $granted = user_can($user, $attribute, $subject);
        } else {
            $granted = user_can($user, $attribute);
        }

        if ($granted) {
            return self::ACCESS_GRANTED;
        }

        return $subject !== null || self::isKnownCapability($attribute, $user)
            ? self::ACCESS_DENIED
            : self::ACCESS_ABSTAIN;
    }

    private static function isKnownCapability(string $attribute, ?\WP_User $user): bool
    {
        if ($user !== null && \array_key_exists($attribute, $user->allcaps)) {
            return true;
        }

        foreach (wp_roles()->roles as $role) {
            if (\is_array($role['capabilities'] ?? null) && \array_key_exists($attribute, $role['capabilities'])) {
                return true;
            }
        }

        return false;
    }
}
