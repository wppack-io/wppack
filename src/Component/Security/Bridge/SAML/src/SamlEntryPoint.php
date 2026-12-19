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
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\Session\RememberedRequest;
use WPPack\Component\Security\Bridge\SAML\Session\SamlLinkBinding;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;

final class SamlEntryPoint
{
    public function __construct(
        private readonly SamlAuthFactory $authFactory,
        private readonly AuthenticationSession $authSession,
        private readonly Request $request,
        private readonly SamlMessageStore $messageStore,
        private readonly SamlLinkBinding $linkBinding = new SamlLinkBinding(),
    ) {}

    /**
     * Register WordPress hooks for SSO-only configuration.
     *
     * login_init action redirects GET requests to IdP.
     * Allowed actions that bypass the redirect: logout, postpass.
     * The loggedout parameter redirects to home_url() to avoid re-authentication loop.
     *
     * Login links keep pointing at wp-login.php, which sends the browser on to
     * the IdP: an AuthnRequest is made when someone logs in, not each time a
     * page renders a login link.
     */
    public function register(): void
    {
        add_action('login_init', function (): void {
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

            if ($this->request->isMethod('GET')
                && $action !== 'logout'
                && $action !== 'postpass'
            ) {
                $redirectTo = $this->request->query->getString('redirect_to');
                $destination = $redirectTo !== ''
                    ? wp_validate_redirect($redirectTo, admin_url())
                    : admin_url();

                if ($this->authSession->isLoggedIn()) {
                    wp_safe_redirect($destination);
                    exit;
                }

                $this->start($destination);
            }
        });
    }

    /**
     * Initiate SAML SSO by redirecting to the IdP.
     *
     * @return never
     */
    public function start(?string $returnTo = null): void
    {
        $config = $this->authFactory->getConfiguration();

        $authnRequest = $this->buildAuthnRequest($config, $returnTo);

        $messageContext = new MessageContext();
        $messageContext->setMessage($authnRequest);

        $binding = new HttpRedirectBinding();
        /** @var \Symfony\Component\HttpFoundation\RedirectResponse $symfonyResponse */
        $symfonyResponse = $binding->send($messageContext);

        // @codeCoverageIgnoreStart
        header('Location: ' . $symfonyResponse->getTargetUrl());
        exit;
        // @codeCoverageIgnoreEnd
    }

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
            new RememberedRequest($user->ID, $this->linkBinding->bind($this->request)),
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
        ?RememberedRequest $remembered = null,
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

        // The Response must answer this request (InResponseTo)
        $this->messageStore->rememberRequest($authnRequest->getID(), $remembered);

        return $authnRequest;
    }
}
