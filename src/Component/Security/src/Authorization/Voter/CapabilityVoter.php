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
 * have it, WordPress does not map it as a meta capability, and it is not a
 * network capability) is not this voter's to deny: it abstains, so that
 * another voter may decide it.
 *
 * Attributes written as a custom voter's are (with an upper-case letter,
 * EDIT_OWN_POST) are always left to other voters, with or without a subject.
 * An attribute written as a capability (view_reports) may be one a plugin
 * grants through user_has_cap, which no role lists: it is denied when it is
 * checked against a subject or for a visitor who is not logged in, and left
 * to other voters otherwise. The access decision manager denies when every
 * voter abstains, unless configured otherwise.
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
        } elseif (self::isCustomAttribute($attribute)) {
            // Not user_can()'s: it grants a super admin anything
            return self::ACCESS_ABSTAIN;
        } elseif ($subject !== null) {
            // Use user_can() for subject-based checks, otherwise check capability directly
            $granted = user_can($user, $attribute, $subject);
        } else {
            $granted = user_can($user, $attribute);
        }

        if ($granted) {
            return self::ACCESS_GRANTED;
        }

        if (self::isKnownCapability($attribute, $user, $subject)) {
            return self::ACCESS_DENIED;
        }

        if (self::isCustomAttribute($attribute)) {
            return self::ACCESS_ABSTAIN;
        }

        // Checked against a subject, or for a visitor, an attribute written as
        // a capability may be one a plugin grants through user_has_cap
        if ($subject !== null || !$token->isAuthenticated()) {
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

    private static function isKnownCapability(string $attribute, ?\WP_User $user, mixed $subject): bool
    {
        if (\in_array($attribute, self::NETWORK_CAPABILITIES, true)) {
            return true;
        }

        // A meta capability (edit_user, delete_user, ...) maps to others.
        // Some (edit_post) must be mapped against their subject.
        $userId = $user !== null ? $user->ID : 0;
        $mapped = $subject !== null ? map_meta_cap($attribute, $userId, $subject) : map_meta_cap($attribute, $userId);

        if ($mapped !== [$attribute]) {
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
