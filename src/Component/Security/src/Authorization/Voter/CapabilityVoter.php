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
 * Decides a WordPress capability with user_can().
 *
 * Attributes with an upper-case letter (ROLE_EDITOR, EDIT_OWN_POST) are not
 * capabilities: it abstains, leaving them to RoleVoter and custom voters.
 * A service token has the capabilities it lists; a visitor who is not
 * logged in has none.
 */
final class CapabilityVoter implements VoterInterface
{
    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        // WordPress capabilities are lower case
        if (strtolower($attribute) !== $attribute) {
            return self::ACCESS_ABSTAIN;
        }

        $user = $token->isAuthenticated() ? $token->getUser() : null;

        if ($user !== null) {
            $granted = $subject !== null ? user_can($user, $attribute, $subject) : user_can($user, $attribute);
        } else {
            $granted = $token instanceof ServiceToken && $token->isAuthenticated() && \in_array($attribute, $token->getCapabilities(), true);
        }

        return $granted ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
    }
}
