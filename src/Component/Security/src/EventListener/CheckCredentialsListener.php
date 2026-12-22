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

namespace WPPack\Component\Security\EventListener;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Event\CheckPassportEvent;
use WPPack\Component\Security\Exception\InvalidCredentialsException;
use WPPack\Component\Security\Exception\LoginRefusedException;

#[AsEventListener(event: CheckPassportEvent::class)]
final class CheckCredentialsListener
{
    public function __invoke(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $badge = $passport->getBadge(CredentialsBadge::class);

        if (!$badge instanceof CredentialsBadge) {
            return;
        }

        $user = $passport->getUser();

        // What wp_authenticate_username_password() applies before checking
        // the password: plugins that lock out or block users hook it
        $checked = apply_filters('wp_authenticate_user', $user, $badge->getPassword());
        if ($checked instanceof \WP_Error) {
            // The plugin's reason (a lockout, ...) is shown on the login page
            throw new LoginRefusedException($checked);
        }

        if (!$checked instanceof \WP_User || $checked->ID !== $user->ID) {
            throw new InvalidCredentialsException();
        }

        if (!wp_check_password($badge->getPassword(), $user->user_pass, $user->ID)) {
            throw new InvalidCredentialsException();
        }

        $badge->markResolved();
    }
}
