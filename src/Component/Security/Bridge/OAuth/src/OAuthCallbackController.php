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

namespace WPPack\Component\Security\Bridge\OAuth;

use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Authentication\AuthenticationManagerInterface;

/**
 * Handles /oauth/{provider}/callback — delegates to AuthenticationManager
 * which finds the matching OAuthAuthenticator via supports().
 */
final class OAuthCallbackController
{
    public function __construct(
        private readonly AuthenticationManagerInterface $authenticationManager,
    ) {}

    public function __invoke(): Response
    {
        $result = $this->authenticationManager->handleAuthentication(null, '', '');

        // AuthenticationManager already sent the authenticator's redirect
        // (the return URL, the profile after a link, the login error page):
        // an empty 302 keeps its Location header
        if ($result instanceof \WP_User || $result instanceof \WP_Error) {
            return new Response('', 302);
        }

        return new RedirectResponse(add_query_arg('oauth_error', '1', wp_login_url()));
    }
}
