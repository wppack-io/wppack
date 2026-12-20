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
    /**
     * The nonce action of a request to link an identity (?link=1).
     */
    public const LINK_NONCE_ACTION = 'wppack_oauth_link';

    public function __construct(
        private readonly OAuthEntryPoint $entryPoint,
        private readonly Request $request,
    ) {}

    public function __invoke(): Response
    {
        $returnTo = $this->request->query->getString('return_to');
        $returnTo = $returnTo !== '' ? wp_validate_redirect($returnTo, admin_url()) : null;
        $link = $this->request->query->has('link');

        // Linking needs the logged-in user's consent: a nonce, else any page
        // could link the visitor's account to the IdP account their browser
        // is signed in to
        if ($link && (!is_user_logged_in() || wp_verify_nonce($this->request->query->getString('_wpnonce'), self::LINK_NONCE_ACTION) === false)) {
            return new Response('The link could not be verified. Go back and try again.', 403);
        }

        try {
            $url = $link
                ? $this->entryPoint->getLinkUrl(wp_get_current_user(), $returnTo)
                : $this->entryPoint->getLoginUrl($returnTo);
        } catch (\RuntimeException) {
            // The provider could not be reached or is misconfigured (OIDC
            // discovery): show an error, not a fatal error. A link returns
            // to where it started (the profile), the user still logged in.
            return $link
                ? new RedirectResponse(add_query_arg('oauth_link_error', '1', $returnTo ?? admin_url('profile.php')))
                : new RedirectResponse(add_query_arg('oauth_error', '1', wp_login_url()));
        }

        return new RedirectResponse($url, safe: false);
    }
}
