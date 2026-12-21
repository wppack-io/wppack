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

use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\Pkce\PkceGenerator;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderInterface;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Security\Bridge\OAuth\State\StoredState;

final class OAuthEntryPoint
{
    /** The cookie that ties a login to the browser that started it. */
    public const BINDING_COOKIE_NAME = 'wppack_oauth_binding';

    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly OAuthConfiguration $configuration,
        private readonly OAuthStateStore $stateStore,
        private readonly AuthenticationSession $authSession,
        private readonly Request $request,
        private readonly BrowserBinding $browserBinding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME),
    ) {}

    /**
     * Start OAuth authorization flow.
     *
     * @return never
     */
    public function start(?string $returnTo = null): void
    {
        try {
            $url = $this->getLoginUrl($returnTo);
        } catch (\RuntimeException) {
            // The provider could not be reached or is misconfigured (OIDC
            // discovery): the login page shows the error and does not start
            // another login (see onLoginInit()), so wp-login.php stays usable
            wp_safe_redirect(add_query_arg('oauth_error', '1', wp_login_url()));

            exit;
        }

        wp_redirect($url);

        exit;
    }

    /**
     * login_init of an SSO-only site with this one provider: wp-login.php
     * sends the browser to the IdP instead of showing the login form. Call
     * it from a login_init listener (the OAuth Login plugin's OAuthLoginForm
     * does). GET requests go to the IdP, except ?action= (logout,
     * lostpassword), ?oauth_error, so that a failed login shows its error
     * instead of starting another, and ?loggedout, as the IdP's session
     * would log the user straight back in.
     *
     * There is no login_url filter: every login link on a page would start an
     * authorization request, store its state and set the binding cookie just
     * to render the page. Login links keep pointing at wp-login.php, which
     * redirects here when visited.
     */
    public function onLoginInit(): void
    {
        // Interim-login (session expired modal): skip redirect, let WP show
        // the login form with SSO buttons opening in a new tab.
        if ($this->request->query->has('interim-login')) {
            return;
        }

        if ($this->request->query->has('oauth_error') || $this->request->query->has('loggedout')) {
            return;
        }

        if ($this->request->isMethod('GET') && !$this->request->query->has('action')) {
            // reauth: wp-admin did not accept the session (auth_redirect()),
            // so the user logs in again
            if ($this->authSession->isLoggedIn() && !$this->request->query->has('reauth')) {
                return;
            }

            $redirectTo = $this->request->query->getString('redirect_to');
            $returnTo = $redirectTo !== ''
                ? wp_validate_redirect($redirectTo, admin_url())
                : admin_url();
            $this->start($returnTo);
        }
    }

    /**
     * The IdP authorization URL for a new login. Stores its state, bound to
     * this browser, and sets the binding cookie when the browser has none.
     *
     * The return URL must be on this site's host, where the binding cookie
     * is: on a multisite the login completes here after the callback at the
     * main site. Any other URL becomes this site's admin URL.
     */
    public function getLoginUrl(?string $returnTo = null): string
    {
        return $this->authorizationUrl($returnTo ?? admin_url(), null);
    }

    /**
     * The IdP authorization URL for linking an identity to a logged-in user.
     * The caller must have checked that the user asked for it (a nonce):
     * otherwise a page could link the visitor's account to whatever IdP
     * account their browser is signed in to.
     */
    public function getLinkUrl(\WP_User $user, ?string $returnTo = null): string
    {
        return $this->authorizationUrl($returnTo ?? admin_url('profile.php'), $user->ID);
    }

    private function authorizationUrl(string $returnTo, ?int $linkUserId): string
    {
        $returnTo = self::onThisHost($returnTo) ?? admin_url();

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));

        $codeVerifier = null;
        $codeChallenge = null;

        if ($this->configuration->isPkceEnabled()) {
            $pkce = PkceGenerator::generate();
            $codeVerifier = $pkce['code_verifier'];
            $codeChallenge = $pkce['code_challenge'];
        }

        $url = $this->provider->getAuthorizationUrl($state, $nonce, $codeChallenge);

        // A login that comes back with a POST from another origin (Apple's
        // form_post, the main site of a multisite) has no binding on a site
        // that is not HTTPS: no cookie comes back with such a POST there
        $binding = $this->returnsCrossSite($url)
            ? $this->browserBinding->bindCrossSite($this->request)
            : $this->browserBinding->bind($this->request);

        $this->stateStore->store($state, StoredState::create($nonce, $codeVerifier, $returnTo, $binding, $linkUserId));

        return $url;
    }

    private function returnsCrossSite(string $authorizationUrl): bool
    {
        parse_str((string) parse_url($authorizationUrl, \PHP_URL_QUERY), $query);

        if (($query['response_mode'] ?? null) === 'form_post') {
            return true;
        }

        $callbackHost = parse_url($this->configuration->getRedirectUri(), \PHP_URL_HOST);

        return \is_string($callbackHost) && $callbackHost !== parse_url(home_url(), \PHP_URL_HOST);
    }

    /**
     * The URL, absolute, when it is on this site's host; null otherwise.
     */
    private static function onThisHost(string $url): ?string
    {
        $home = parse_url(home_url());
        if (!\is_array($home) || !isset($home['scheme'], $home['host'])) {
            return null;
        }
        $origin = $home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '');

        // A path on this host
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $origin . $url;
        }

        $parts = parse_url($url);
        if (!\is_array($parts) || !isset($parts['host'])) {
            return null;
        }

        $sameHost = strcasecmp($parts['host'], $home['host']) === 0
            && ($parts['port'] ?? null) === ($home['port'] ?? null);

        return $sameHost ? $url : null;
    }
}
