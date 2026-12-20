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

use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpClient\Exception\ExceptionInterface as HttpClientException;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\HttpFoundation\ParameterBag;
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Authentication\AuthenticatorInterface;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Authentication\Passport\Badge\AccountLinkBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Bridge\OAuth\Badge\OAuthTokenBadge;
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\Event\OAuthResponseReceivedEvent;
use WPPack\Component\Security\Bridge\OAuth\Multisite\CrossSiteRedirector;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderInterface;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;
use WPPack\Component\Security\Bridge\OAuth\Token\JwksProvider;
use WPPack\Component\Security\Bridge\OAuth\Token\TokenExchanger;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\User\UserRepositoryInterface;

final class OAuthAuthenticator implements AuthenticatorInterface
{
    /**
     * Where the login being handled returns to: the URL kept with its state.
     */
    private ?string $returnTo = null;

    /**
     * Whether the request being handled links an identity to a logged-in
     * user (rather than logging in).
     */
    private bool $linking = false;

    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly OAuthConfiguration $configuration,
        private readonly OAuthStateStore $stateStore,
        private readonly TokenExchanger $tokenExchanger,
        private readonly OAuthUserResolverInterface $userResolver,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly BlogContextInterface $blogContext,
        private readonly UserRepositoryInterface $userRepository,
        private readonly string $callbackPath = '/oauth/callback',
        private readonly ?IdTokenValidator $idTokenValidator = null,
        private readonly ?JwksProvider $jwksProvider = null,
        private readonly ?CrossSiteRedirector $crossSiteRedirector = null,
        private readonly ?HttpClient $httpClient = null,
        private readonly string $verifyPath = '/oauth/verify',
        private readonly BrowserBinding $browserBinding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME),
    ) {}

    public function supports(Request $request): bool
    {
        // Pattern 1: IdP callback — success (code + state) or error (error + state),
        // in the query or, with response_mode=form_post (Apple), in the body
        $params = self::callbackParameters($request);
        if ($params !== null && $params->has('state')) {
            if ($params->has('code') || $params->has('error')) {
                return $request->getPathInfo() === $this->callbackPath;
            }
        }

        // Pattern 2: Cross-site transfer (POST + _wppack_oauth_token, exact path match)
        if ($request->isMethod('POST') && $request->post->has('_wppack_oauth_token')) {
            return $request->getPathInfo() === $this->verifyPath;
        }

        return false;
    }

    public function authenticate(Request $request): Passport
    {
        $this->returnTo = null;
        $this->linking = false;

        // Pattern 2: Cross-site token verification
        if ($request->isMethod('POST') && $request->post->has('_wppack_oauth_token')) {
            return $this->handleCrossSiteVerification($request);
        }

        $params = self::callbackParameters($request) ?? $request->query;

        // Handle error response from IdP
        if ($params->has('error')) {
            $error = $params->getString('error');
            $desc = $params->getString('error_description');

            do_action('wppack_oauth_authentication_error', $error, $desc);

            // The state cannot be used any more; a cancelled or refused link
            // goes back to the profile it started on
            $storedState = $params->getString('state') !== '' ? $this->stateStore->retrieve($params->getString('state')) : null;

            if ($storedState?->getLinkUserId() !== null) {
                $this->linking = true;
                $this->returnTo = $storedState->getReturnTo();
            }

            throw new AuthenticationException('OAuth authentication failed.');
        }

        // Pattern 1: Normal OAuth callback. The token endpoint, the JWKS, the
        // ID token, the userinfo endpoint or the cross-site redirect may fail
        // with a runtime error: that is a failed login, not a fatal error.
        try {
            return $this->handleOAuthCallback($request, $params);
        } catch (AuthenticationException $e) {
            throw $e;
        } catch (\RuntimeException|HttpClientException $e) {
            throw new AuthenticationException('OAuth authentication failed.', previous: $e);
        }
    }

    public function createToken(Passport $passport): TokenInterface
    {
        $user = $passport->getUser();

        $blogId = null;

        if ($this->crossSiteRedirector !== null && $this->blogContext->isMultisite()) {
            $blogId = $this->blogContext->getCurrentBlogId();
        }

        return new PostAuthenticationToken(
            $user,
            array_values($user->roles),
            $blogId,
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $user = $token->getUser();

        // The callback returns to the URL kept with its state; a cross-site
        // login to the returnTo posted with its token
        $returnTo = $this->returnTo ?? $request->post->getString('returnTo');
        $fallback = admin_url();

        if ($returnTo !== '' && $this->isSameOrigin($returnTo)) {
            $redirect = wp_validate_redirect($returnTo, $fallback);
        } else {
            $redirect = $fallback;
        }

        if ($this->linking) {
            $redirect = add_query_arg('oauth_linked', '1', $redirect);
        }

        return new RedirectResponse($redirect);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        do_action('wppack_oauth_authentication_failed', $exception);

        // A failed link goes back to where it started (the profile), here or
        // on the site of the network it started on
        if ($this->linking && $this->returnTo !== null) {
            if ($this->isSameOrigin($this->returnTo)) {
                return new RedirectResponse(add_query_arg('oauth_link_error', '1', wp_validate_redirect($this->returnTo, admin_url())));
            }

            if ($this->crossSiteRedirector?->isNetworkUrl($this->returnTo) === true) {
                return new RedirectResponse(add_query_arg('oauth_link_error', '1', $this->returnTo), safe: false);
            }
        }

        return new RedirectResponse(add_query_arg('oauth_error', '1', wp_login_url()));
    }

    private function handleOAuthCallback(Request $request, ParameterBag $params): Passport
    {
        $code = $params->getString('code');
        $state = $params->getString('state');

        // Retrieve and validate state
        $storedState = $this->stateStore->retrieve($state);

        if ($storedState === null) {
            throw new AuthenticationException('OAuth authentication failed.');
        }

        // The login completes in the browser that started it: here, or, when
        // it started on another site of the network, there (the binding goes
        // with the cross-site token).
        $returnTo = $storedState->getReturnTo();
        $crossSite = $this->crossSiteRedirector !== null
            && $returnTo !== null
            && $this->crossSiteRedirector->needsRedirect($returnTo);

        // A login that returns with a cross-site POST on a site that is not
        // HTTPS has no binding (OAuthEntryPoint); a link always needs one
        $binding = $storedState->getBrowserBinding();

        if (!$crossSite && $binding !== null && $binding !== '' && !$this->browserBinding->matches($request, $binding)) {
            throw new AuthenticationException('OAuth authentication failed.');
        }

        // A link started by a logged-in user (see OAuthEntryPoint::getLinkUrl())
        $linkUser = null;
        if ($storedState->getLinkUserId() !== null) {
            $linkUser = $this->userRepository->find($storedState->getLinkUserId())
                ?? throw new AuthenticationException('OAuth authentication failed.');
            $this->linking = true;
            $this->returnTo = $returnTo;
        }

        if ($linkUser !== null && ($binding === null || $binding === '')) {
            throw new AuthenticationException('Linking an OAuth account needs an HTTPS site.');
        }

        // A callback that returns with a GET here brings the site's login
        // cookies: the user who started the link must still be logged in (a
        // cross-site POST, form_post or from the main site, brings none)
        if ($linkUser !== null && !$crossSite && $request->isMethod('GET') && get_current_user_id() !== $linkUser->ID) {
            throw new AuthenticationException('The user who started the OAuth link is no longer logged in.');
        }

        // Exchange code for tokens
        $tokenSet = $this->tokenExchanger->exchange(
            $this->provider->getTokenEndpoint(),
            $code,
            $this->configuration->getRedirectUri(),
            $this->configuration->getClientId(),
            $this->configuration->getClientSecret(),
            $storedState->getCodeVerifier(),
        );

        // If OIDC with ID token, validate it
        $claims = [];
        $subject = '';

        if ($tokenSet->getIdToken() !== null && $this->provider->supportsOidc()) {
            if ($this->idTokenValidator === null || $this->jwksProvider === null) {
                throw new AuthenticationException('OAuth authentication failed.');
            }

            $jwksUri = $this->provider->getJwksUri();
            $issuer = $this->provider->getIssuer();
            if ($jwksUri === null || $issuer === null) {
                throw new AuthenticationException('OIDC provider is missing jwks_uri or issuer.');
            }

            $jwks = $this->jwksProvider->getKeys($jwksUri);
            $claims = $this->idTokenValidator->validate(
                $tokenSet->getIdToken(),
                $storedState->getNonce(),
                $this->configuration->getClientId(),
                $issuer,
                $jwks,
            );
            $subject = (string) ($claims['sub'] ?? '');
        } else {
            // For non-OIDC (e.g., GitHub): fetch userinfo
            $userInfoEndpoint = $this->provider->getUserInfoEndpoint();

            if ($userInfoEndpoint !== null && !str_starts_with($userInfoEndpoint, 'https://')) {
                throw new AuthenticationException('OAuth authentication failed.');
            }

            if ($this->httpClient !== null && $userInfoEndpoint !== null) {
                $response = $this->httpClient->withHeaders([
                    'Authorization' => 'Bearer ' . $tokenSet->getAccessToken(),
                    'Accept' => 'application/json',
                ])->get($userInfoEndpoint);

                if (!$response->successful()) {
                    throw new AuthenticationException('Failed to fetch user info from OAuth provider.');
                }

                /** @var array<string, mixed> $rawClaims */
                $rawClaims = json_decode($response->body(), true) ?? [];
                $claims = $this->provider->normalizeUserInfo($rawClaims);
            }

            $subject = (string) ($claims['sub'] ?? $claims['id'] ?? '');
        }

        if ($subject === '') {
            throw new AuthenticationException('OAuth authentication failed.');
        }

        // Provider-specific claim validation (e.g., Google hosted domain)
        $this->provider->validateClaims($claims);

        $userResolver = $this->userResolver;
        $resolve = static fn(string $identifier): \WP_User => $linkUser !== null
            ? $userResolver->linkUser($linkUser, $identifier, $claims)
            : $userResolver->resolveUser($identifier, $claims);

        // The browser is checked on the site the login started on: a link
        // is saved there, once it has been
        if ($crossSite) {
            if ($linkUser !== null) {
                $this->crossSiteRedirector->redirect($returnTo, $linkUser->ID, $returnTo, (string) $storedState->getBrowserBinding(), [
                    'subject' => $subject,
                    'claims' => $claims,
                ]);
            }

            $user = $resolve($subject);
            $this->crossSiteRedirector->redirect($returnTo, $user->ID, $returnTo, (string) $storedState->getBrowserBinding());
        }

        $this->returnTo = $returnTo;

        // A link is not a login: listeners (audit logs, ...) hear only logins
        if ($linkUser === null) {
            $this->dispatcher->dispatch(new OAuthResponseReceivedEvent($subject, $claims, $tokenSet));

            do_action('wppack_oauth_authenticated', $subject, $claims);
        }

        return new SelfValidatingPassport(
            new UserBadge($subject, $resolve),
            $linkUser !== null
                ? [new OAuthTokenBadge($subject, $claims, $tokenSet), new AccountLinkBadge()]
                : [new OAuthTokenBadge($subject, $claims, $tokenSet)],
        );
    }

    private function handleCrossSiteVerification(Request $request): Passport
    {
        if ($this->crossSiteRedirector === null) {
            throw new AuthenticationException('OAuth authentication failed.');
        }

        $token = $request->post->getString('_wppack_oauth_token');
        $login = $this->crossSiteRedirector->verify($token, $request);

        if ($login === null) {
            throw new AuthenticationException('OAuth authentication failed.');
        }

        $user = $this->userRepository->find($login->userId);

        if ($user === null) {
            throw new AuthenticationException('OAuth authentication failed.');
        }

        if ($login->isLink()) {
            $this->linking = true;
            $this->returnTo = $request->post->getString('returnTo');
            $userResolver = $this->userResolver;
            $subject = (string) $login->linkSubject;
            $claims = $login->linkClaims;

            return new SelfValidatingPassport(
                new UserBadge($subject, static fn(string $identifier): \WP_User => $userResolver->linkUser($user, $identifier, $claims)),
                [new AccountLinkBadge()],
            );
        }

        return new SelfValidatingPassport(
            new UserBadge(
                (string) $user->ID,
                static fn(): \WP_User => $user,
            ),
        );
    }

    /**
     * The parameters an IdP callback carries: the query of a GET, the body
     * of a POST (response_mode=form_post). Null for other methods.
     */
    private static function callbackParameters(Request $request): ?ParameterBag
    {
        return match (true) {
            $request->isMethod('GET') => $request->query,
            $request->isMethod('POST') && !$request->post->has('_wppack_oauth_token') => $request->post,
            default => null,
        };
    }

    private function isSameOrigin(string $url): bool
    {
        $host = parse_url($url, \PHP_URL_HOST);

        if ($host === null || $host === false) {
            return false;
        }

        $siteHost = parse_url(home_url(), \PHP_URL_HOST);

        return $siteHost !== null && $host === $siteHost;
    }
}
