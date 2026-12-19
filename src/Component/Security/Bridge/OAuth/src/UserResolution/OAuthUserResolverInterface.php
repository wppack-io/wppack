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

interface OAuthUserResolverInterface
{
    /**
     * Resolve a WordPress user from OAuth subject identifier and claims.
     *
     * @param string $subject The subject identifier (sub claim)
     * @param array<string, mixed> $claims All available claims from ID token or userinfo
     * @return \WP_User The resolved WordPress user
     * @throws \WPPack\Component\Security\Exception\AuthenticationException If user cannot be resolved
     */
    public function resolveUser(string $subject, array $claims): \WP_User;

    /**
     * Link the subject to a user who asked for it while logged in.
     *
     * @param \WP_User $user The logged-in user who started the link
     * @param string $subject The subject identifier (sub claim)
     * @param array<string, mixed> $claims All available claims from ID token or userinfo
     * @return \WP_User The linked user
     * @throws \WPPack\Component\Security\Exception\AuthenticationException If the subject belongs to another user,
     *                                                                         or the user has another one
     */
    public function linkUser(\WP_User $user, string $subject, array $claims): \WP_User;
}
