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

namespace WPPack\Component\Security\Authentication;

/**
 * Whether an SSO login links a WordPress user that has the identity's email
 * address but no SSO identity yet.
 *
 * Linking by email trusts the identity provider with the address: anyone who
 * can put an address in their IdP profile could otherwise sign in as its
 * WordPress owner, an administrator included. A user can always link an
 * identity to their own account after logging in.
 */
enum ExistingUserLinking: string
{
    /**
     * Never: the user links the identity after logging in.
     */
    case Never = 'never';

    /**
     * Only when the identity provider says it verified the email
     * (email_verified).
     */
    case VerifiedEmail = 'verified_email';

    /**
     * Whenever the email matches: for an identity provider that only holds
     * addresses its organisation controls.
     */
    case Email = 'email';

    /**
     * Whether a user found by email is linked.
     *
     * @param bool $emailVerified Whether the identity provider verified the email
     */
    public function allows(bool $emailVerified): bool
    {
        return match ($this) {
            self::Never => false,
            self::VerifiedEmail => $emailVerified,
            self::Email => true,
        };
    }
}
