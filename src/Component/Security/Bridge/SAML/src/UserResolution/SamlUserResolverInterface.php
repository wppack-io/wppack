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

namespace WPPack\Component\Security\Bridge\SAML\UserResolution;

interface SamlUserResolverInterface
{
    /**
     * @param array<string, list<string>> $attributes
     */
    public function resolveUser(string $nameId, array $attributes): \WP_User;

    /**
     * Link the NameID to $user, a user who started a link after logging in.
     *
     * @param array<string, list<string>> $attributes
     *
     * @throws \WPPack\Component\Security\Exception\AuthenticationException when the NameID
     *         belongs to another user, or $user is linked to another NameID
     */
    public function linkUser(\WP_User $user, string $nameId, array $attributes): \WP_User;
}
