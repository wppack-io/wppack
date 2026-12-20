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
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Protocol\LogoutRequest;
use LightSaml\Model\Protocol\LogoutResponse;
use LightSaml\Model\Protocol\Status;
use LightSaml\Model\Protocol\StatusCode;
use LightSaml\Model\XmlDSig\AbstractSignatureReader;
use LightSaml\SamlConstants;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Exception\AuthenticationException;

final class SamlLogoutHandler
{
    public function __construct(
        private readonly SamlAuthFactory $authFactory,
        private readonly ?string $redirectAfterLogout = null,
    ) {}

    /**
     * Build and send a SAML LogoutRequest to the IdP. Without an IdP SLO URL
     * (not configured, or SAML turned off since the user logged in) the
     * logout stays local: it returns.
     */
    public function initiateLogout(?string $nameId, ?string $sessionIndex, ?string $returnTo = null): void
    {
        $config = $this->authFactory->getConfiguration();
        $destination = $config->getIdpSloUrl();

        if ($destination === null || $destination === '') {
            return;
        }

        $logoutRequest = new LogoutRequest();
        $logoutRequest->setID(Helper::generateID());
        $logoutRequest->setIssueInstant(new \DateTime());
        $logoutRequest->setDestination($destination);
        $logoutRequest->setIssuer(new Issuer($config->getSpEntityId()));

        if ($nameId !== null) {
            $logoutRequest->setNameID(new NameID($nameId, SamlConstants::NAME_ID_FORMAT_UNSPECIFIED));
        }

        if ($sessionIndex !== null) {
            $logoutRequest->setSessionIndex($sessionIndex);
        }

        $relayState = $returnTo ?? $this->redirectAfterLogout;
        if ($relayState !== null) {
            $logoutRequest->setRelayState($relayState);
        }

        $messageContext = new MessageContext();
        $messageContext->setMessage($logoutRequest);

        $binding = new HttpRedirectBinding();
        /** @var \Symfony\Component\HttpFoundation\RedirectResponse $symfonyResponse */
        $symfonyResponse = $binding->send($messageContext);

        // @codeCoverageIgnoreStart
        header('Location: ' . $symfonyResponse->getTargetUrl());
        exit;
        // @codeCoverageIgnoreEnd
    }

    /**
     * The LogoutRequest of an IdP-initiated logout, once it is known to be the
     * IdP's: signed with its key, issued by it, not expired. Anyone can send
     * a browser to the SLO URL, so an unchecked request would log users out.
     *
     * @throws AuthenticationException when it is not
     */
    public function receiveLogoutRequest(Request $request): LogoutRequest
    {
        $symfonyRequest = SamlAuthFactory::toSymfonyRequest($request);

        try {
            $binding = $this->authFactory->createBindingFactory()->getBindingByRequest($symfonyRequest);
            $messageContext = new MessageContext();
            $binding->receive($symfonyRequest, $messageContext);
            $message = $messageContext->getMessage();
        } catch (\Throwable $e) {
            throw new AuthenticationException('Invalid SAML LogoutRequest.', previous: $e);
        }

        if (!$message instanceof LogoutRequest) {
            throw new AuthenticationException('SAML message is not a LogoutRequest.');
        }

        $config = $this->authFactory->getConfiguration();

        if ($message->getIssuer()?->getValue() !== $config->getIdpEntityId()) {
            throw new AuthenticationException('SAML LogoutRequest is from another Issuer.');
        }

        $signature = $message->getSignature();
        $publicKey = $this->authFactory->createCredential()->getPublicKey();

        if (!$signature instanceof AbstractSignatureReader || $publicKey === null) {
            throw new AuthenticationException('SAML LogoutRequest is not signed.');
        }

        try {
            $valid = $signature->validate($publicKey);
        } catch (\Throwable $e) {
            throw new AuthenticationException('SAML LogoutRequest has no valid signature.', previous: $e);
        }

        if ($valid !== true) {
            throw new AuthenticationException('SAML LogoutRequest has no valid signature.');
        }

        $notOnOrAfter = $message->getNotOnOrAfterTimestamp();
        if ($notOnOrAfter !== null && !Helper::validateNotOnOrAfter($notOnOrAfter, time(), 120)) {
            throw new AuthenticationException('SAML LogoutRequest has expired.');
        }

        return $message;
    }

    /**
     * Where to send the browser with the LogoutResponse to a LogoutRequest of
     * the IdP, or null when the IdP has no SLO URL.
     */
    public function logoutResponseUrl(LogoutRequest $logoutRequest, ?string $relayState): ?string
    {
        $config = $this->authFactory->getConfiguration();
        $destination = $config->getIdpSloUrl();

        if ($destination === null || $destination === '') {
            return null;
        }

        $logoutResponse = new LogoutResponse();
        $logoutResponse->setID(Helper::generateID());
        $logoutResponse->setIssueInstant(new \DateTime());
        $logoutResponse->setDestination($destination);
        $logoutResponse->setIssuer(new Issuer($config->getSpEntityId()));
        $logoutResponse->setInResponseTo($logoutRequest->getID());
        $logoutResponse->setStatus(new Status(new StatusCode(SamlConstants::STATUS_SUCCESS)));

        if ($relayState !== null && $relayState !== '') {
            $logoutResponse->setRelayState($relayState);
        }

        $messageContext = new MessageContext();
        $messageContext->setMessage($logoutResponse);

        /** @var \Symfony\Component\HttpFoundation\RedirectResponse $symfonyResponse */
        $symfonyResponse = (new HttpRedirectBinding())->send($messageContext);

        return $symfonyResponse->getTargetUrl();
    }

    public function isLogoutRequest(Request $request): bool
    {
        return $request->query->has('SAMLRequest');
    }

    public function isLogoutResponse(Request $request): bool
    {
        return $request->query->has('SAMLResponse');
    }
}
