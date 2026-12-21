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

namespace WPPack\Component\Security\Bridge\SAML;

use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Protocol\LogoutRequest;
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Session\SamlSessionManager;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Site\BlogContextInterface;

final class SamlSloController
{
    public function __construct(
        private readonly SamlLogoutHandler $logoutHandler,
        private readonly SamlSessionManager $sessionManager,
        private readonly AuthenticationSession $authSession,
        private readonly Request $request,
        private readonly BlogContextInterface $blogContext,
    ) {}

    public function __invoke(): Response
    {
        if ($this->logoutHandler->isLogoutRequest($this->request)) {
            return $this->onIdpLogoutRequest();
        }

        // The IdP answers the LogoutRequest this site sent when the user
        // logged out here: the WordPress session is over already. Logging out
        // on any SAMLResponse would let any page log its visitors out.
        if ($this->logoutHandler->isLogoutResponse($this->request)) {
            return new RedirectResponse($this->resolvePostLogoutRedirect(), safe: false);
        }

        return new Response('', 400);
    }

    /**
     * The IdP ends the user's SSO session: log them out here when the
     * request is the IdP's and names the user of this browser, then answer.
     */
    private function onIdpLogoutRequest(): Response
    {
        try {
            $logoutRequest = $this->logoutHandler->receiveLogoutRequest($this->request);
        } catch (AuthenticationException) {
            return new Response('', 400);
        }

        $userId = $this->authSession->getCurrentUserId();
        $nameId = $userId > 0 ? $this->sessionManager->getNameId($userId) : null;

        if ($nameId !== null && self::nameIdOf($logoutRequest) === $nameId) {
            // Cleared first: the logout must not send a LogoutRequest back.
            $this->sessionManager->clear($userId);
            $this->authSession->logout();
        }

        $relayState = $this->request->query->get('RelayState');
        $responseUrl = $this->logoutHandler->logoutResponseUrl(
            $logoutRequest,
            \is_string($relayState) ? $relayState : null,
        );

        if ($responseUrl === null) {
            return new RedirectResponse($this->resolvePostLogoutRedirect(), safe: false);
        }

        // The IdP's SLO URL, from the settings: another host.
        return new RedirectResponse($responseUrl, safe: false);
    }

    /**
     * This site or another of the network, whose hosts wp_safe_redirect()
     * does not know: redirect to it with safe: false.
     */
    private function resolvePostLogoutRedirect(): string
    {
        $relayState = $this->request->query->get('RelayState');

        if ($relayState === null) {
            return home_url();
        }

        $parsed = parse_url($relayState);

        if (
            !isset($parsed['scheme'], $parsed['host'])
            || !in_array($parsed['scheme'], ['http', 'https'], true)
        ) {
            return home_url();
        }

        // Same host — always allowed
        $currentHost = parse_url(home_url(), \PHP_URL_HOST);

        if ($parsed['host'] === $currentHost) {
            return $relayState;
        }

        // Different host — only allowed for registered multisite domains
        if ($this->blogContext->isMultisite() && get_blog_id_from_url($parsed['host']) > 0) {
            return $relayState;
        }

        return home_url();
    }


    /**
     * The request's NameID, or null when it has no plain one (an
     * EncryptedID): LightSAML documents a NameID, but returns null then.
     */
    private static function nameIdOf(LogoutRequest $logoutRequest): ?string
    {
        /** @var NameID|null $nameId */
        $nameId = $logoutRequest->getNameID();

        return $nameId?->getValue();
    }
}
