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

use LightSaml\Binding\HttpRedirectBinding;
use LightSaml\Context\Profile\MessageContext;
use LightSaml\Helper;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Protocol\AuthnRequest;
use LightSaml\SamlConstants;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\Session\RememberedRequest;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;

final class SamlEntryPoint
{
    /** The cookie that ties a login or link to the browser that started it. */
    public const BINDING_COOKIE_NAME = 'wppack_saml_binding';

    public function __construct(
        private readonly SamlAuthFactory $authFactory,
        private readonly AuthenticationSession $authSession,
        private readonly Request $request,
        private readonly SamlMessageStore $messageStore,
        private readonly BrowserBinding $browserBinding = new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME),
    ) {}

    /**
     * login_init of an SSO-only site: wp-login.php sends the browser to the
     * IdP instead of showing the login form. Call it from a login_init
     * listener (the SAML Login plugin's SamlLoginForm does).
     *
     * GET requests go to the IdP, except logout and postpass. ?loggedout goes
     * to home_url(): the IdP's live session would log the user in again.
     *
     * Login links keep pointing at wp-login.php, which sends the browser on to
     * the IdP: an AuthnRequest is made when someone logs in, not each time a
     * page renders a login link.
     */
    public function onLoginInit(): void
    {
        // SSO-only: show error page instead of login form
        if ($this->request->query->has('saml_error')) {
            wp_die(
                'SAML authentication failed. Please contact your administrator.',
                'Authentication Error',
                ['response' => 403, 'back_link' => false],
            );
        }

        // Without SLO, logout lands on ?loggedout=true at wp-login.php.
        // Redirecting to IdP would re-authenticate via live IdP session, so send to home_url().
        if ($this->request->query->has('loggedout')) {
            wp_safe_redirect(home_url());
            exit;
        }

        $action = $this->request->query->getString('action');

        // Interim-login (session expired modal): skip redirect, let WP show
        // the login form with SSO buttons opening in a new tab.
        if ($this->request->query->has('interim-login')) {
            return;
        }

        // confirmaction: the link of a personal data request, which people
        // without an account here confirm too
        if ($this->request->isMethod('GET')
            && $action !== 'logout'
            && $action !== 'postpass'
            && $action !== 'confirmaction'
        ) {
            $redirectTo = $this->request->query->getString('redirect_to');
            $destination = $redirectTo !== ''
                ? wp_validate_redirect($redirectTo, admin_url())
                : admin_url();

            // reauth: wp-admin did not accept the session (auth_redirect()).
            // Sending the user back there would loop; log in again instead.
            if ($this->authSession->isLoggedIn() && !$this->request->query->has('reauth')) {
                wp_safe_redirect($destination);
                exit;
            }

            $this->start($destination);
        }
    }

    /**
     * Initiate SAML SSO by redirecting to the IdP.
     *
     * @return never
     */
    public function start(?string $returnTo = null): void
    {
        $url = $this->getLoginUrl($returnTo);

        // @codeCoverageIgnoreStart
        header('Location: ' . $url);
        exit;
        // @codeCoverageIgnoreEnd
    }

    /**
     * The IdP URL that logs this browser in. Call it before any output: it
     * may set the browser's binding cookie.
     */
    public function getLoginUrl(?string $returnTo = null): string
    {
        return $this->redirectUrl($this->buildAuthnRequest($this->authFactory->getConfiguration(), $returnTo));
    }

    /**
     * The IdP URL that links the account the user signs in with to $user,
     * who must be the logged-in user of this browser. The Response returns
     * to $returnTo, which must be on this site (default: the user's profile).
     */
    public function getLinkUrl(\WP_User $user, ?string $returnTo = null): string
    {
        $fallback = admin_url('profile.php');
        $returnTo = $returnTo !== null ? wp_validate_redirect($returnTo, $fallback) : $fallback;

        if (parse_url($returnTo, \PHP_URL_HOST) !== parse_url(home_url(), \PHP_URL_HOST)) {
            $returnTo = $fallback;
        }

        return $this->redirectUrl($this->buildAuthnRequest(
            $this->authFactory->getConfiguration(),
            $returnTo,
            $user->ID,
        ));
    }

    private function redirectUrl(AuthnRequest $authnRequest): string
    {
        $messageContext = new MessageContext();
        $messageContext->setMessage($authnRequest);

        $binding = new HttpRedirectBinding();
        /** @var \Symfony\Component\HttpFoundation\RedirectResponse $symfonyResponse */
        $symfonyResponse = $binding->send($messageContext);

        return $symfonyResponse->getTargetUrl();
    }

    private function buildAuthnRequest(
        SamlConfiguration $config,
        ?string $returnTo,
        ?int $linkUserId = null,
    ): AuthnRequest {
        $authnRequest = new AuthnRequest();
        $authnRequest->setID(Helper::generateID());
        $authnRequest->setIssueInstant(new \DateTime());
        $authnRequest->setDestination($config->getIdpSsoUrl());
        $authnRequest->setAssertionConsumerServiceURL($config->getSpAcsUrl());
        $authnRequest->setProtocolBinding(SamlConstants::BINDING_SAML2_HTTP_POST);
        $authnRequest->setIssuer(new Issuer($config->getSpEntityId()));

        if ($returnTo !== null) {
            $authnRequest->setRelayState($returnTo);
        }

        // The Response must answer this request (InResponseTo), in this browser
        $this->messageStore->rememberRequest(
            $authnRequest->getID(),
            new RememberedRequest($linkUserId, $this->browserBinding->bindCrossSite($this->request)),
        );

        return $authnRequest;
    }
}
