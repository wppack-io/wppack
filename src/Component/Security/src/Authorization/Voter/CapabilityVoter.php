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
 * have it, WordPress does not map it as a meta capability, it is not a
 * network capability, and there is no subject to check it against) is not
 * this voter's to deny: it abstains, so that another voter may decide it.
 *
 * A visitor who is not logged in has no capability. For them the voter
 * abstains only on attributes written as a custom voter's are (with an
 * upper-case letter, VIEW_REPORTS): an attribute written as a capability
 * (view_reports) may be one a plugin grants through user_has_cap, which no
 * role lists, and is denied. The access
 * decision manager denies when every voter abstains, unless configured
 * otherwise.
 */
final class CapabilityVoter implements VoterInterface
{
    /**
     * Capabilities only a super admin has: no role lists them.
     */
    private const NETWORK_CAPABILITIES = [
        'create_sites',
        'delete_sites',
        'manage_network',
        'manage_network_options',
        'manage_network_plugins',
        'manage_network_themes',
        'manage_network_users',
        'manage_sites',
        'setup_network',
        'upgrade_network',
    ];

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

        if ($subject !== null || self::isKnownCapability($attribute, $user)) {
            return self::ACCESS_DENIED;
        }

        if (!$token->isAuthenticated() && !self::isCustomAttribute($attribute)) {
            return self::ACCESS_DENIED;
        }

        return self::ACCESS_ABSTAIN;
    }

    /**
     * Written as a custom voter's attribute: with an upper-case letter.
     * WordPress capabilities are lower case.
     */
    private static function isCustomAttribute(string $attribute): bool
    {
        return strtolower($attribute) !== $attribute;
    }

    private static function isKnownCapability(string $attribute, ?\WP_User $user): bool
    {
        if (\in_array($attribute, self::NETWORK_CAPABILITIES, true)) {
            return true;
        }

        // A meta capability (edit_user, delete_user, ...) maps to others
        if (map_meta_cap($attribute, $user !== null ? $user->ID : 0) !== [$attribute]) {
            return true;
        }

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
