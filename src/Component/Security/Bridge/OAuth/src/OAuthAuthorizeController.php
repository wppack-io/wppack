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
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;

/**
 * Handles /oauth/{provider}/authorize requests.
 *
 * Each provider gets its own controller instance bound to a specific
 * OAuthEntryPoint, eliminating the need for query-parameter-based dispatch.
 */
final class OAuthAuthorizeController
{
    public function __construct(
        private readonly OAuthEntryPoint $entryPoint,
        private readonly Request $request,
    ) {}

    public function __invoke(): Response
    {
        $returnTo = $this->request->query->getString('return_to');
        $returnTo = $returnTo !== '' ? wp_validate_redirect($returnTo, admin_url()) : null;

        try {
            $url = $this->entryPoint->getLoginUrl($returnTo);
        } catch (\RuntimeException) {
            // The provider could not be reached or is misconfigured (OIDC
            // discovery): show the login page's error, not a fatal error
            return new RedirectResponse(add_query_arg('oauth_error', '1', wp_login_url()));
        }

        return new RedirectResponse($url, safe: false);
    }
}
