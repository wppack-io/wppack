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

namespace WPPack\Component\Security\Authentication\Passport\Badge;

/**
 * The passport links an account to the user who asked for it; it is not a
 * login. The authentication manager neither logs the user in (no auth
 * cookies, no wp_login) nor dispatches AuthenticationSuccessEvent: the
 * browser stays as logged in, or out, as it was.
 */
final class AccountLinkBadge implements BadgeInterface
{
    public function isResolved(): bool
    {
        return true;
    }
}
