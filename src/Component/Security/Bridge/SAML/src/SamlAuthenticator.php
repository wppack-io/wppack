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

use LightSaml\Context\Profile\MessageContext;
use LightSaml\Helper;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Protocol\Response as SamlResponse;
use LightSaml\Model\XmlDSig\AbstractSignatureReader;
use LightSaml\SamlConstants;
use Psr\EventDispatcher\EventDispatcherInterface;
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
use WPPack\Component\Security\Bridge\SAML\Badge\SamlAttributesBadge;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Event\SamlResponseReceivedEvent;
use WPPack\Component\Security\Bridge\SAML\Exception\UnsolicitedResponseException;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\Multisite\CrossSiteRedirector;
use WPPack\Component\Security\Bridge\SAML\Session\RememberedRequest;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;
use WPPack\Component\Security\Bridge\SAML\Session\SamlSessionManager;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Site\BlogContextInterface;

final class SamlAuthenticator implements AuthenticatorInterface
{
    /** Seconds the clocks of the IdP and this site may differ by. */
    private const ALLOWED_SKEW = 120;

    private ?string $lastNameId = null;
    private ?string $lastSessionIndex = null;

    /** Whether the Response answers a link a logged-in user started. */
    private bool $linking = false;

    public function __construct(
        private readonly SamlAuthFactory $authFactory,
        private readonly SamlUserResolverInterface $userResolver,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly BlogContextInterface $blogContext,
        private readonly SamlMessageStore $messageStore,
        private readonly ?SamlSessionManager $sessionManager = null,
        private readonly string $acsPath = '/saml/acs',
        private readonly ?CrossSiteRedirector $crossSiteRedirector = null,
        private readonly BrowserBinding $browserBinding = new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME),
        private readonly ?SamlEntryPoint $entryPoint = null,
    ) {}

    public function supports(Request $request): bool
    {
        return $request->isMethod('POST')
            && $request->post->has('SAMLResponse')
            && $request->getPathInfo() === $this->acsPath;
    }

    public function authenticate(Request $request): Passport
    {
        $this->linking = false;
        $relayState = $request->post->get('RelayState');

        if ($this->crossSiteRedirector !== null && $relayState !== null) {
            if ($this->crossSiteRedirector->needsRedirect($relayState)) {
                // @codeCoverageIgnoreStart
                $this->crossSiteRedirector->redirect(
                    $relayState,
                    $request->post->get('SAMLResponse', ''),
                    $relayState,
                );
                // @codeCoverageIgnoreEnd
            }
        }

        $symfonyRequest = SamlAuthFactory::toSymfonyRequest($request);
        $bindingFactory = $this->authFactory->createBindingFactory();

        try {
            $binding = $bindingFactory->getBindingByRequest($symfonyRequest);
            $messageContext = new MessageContext();
            $binding->receive($symfonyRequest, $messageContext);
        } catch (\Throwable $e) {
            do_action('wppack_saml_authentication_error', [$e->getMessage()], $e->getMessage());

            throw new AuthenticationException(\sprintf(
                'SAML authentication failed: %s',
                $e->getMessage(),
            ), previous: $e);
        }

        $response = $messageContext->asResponse();

        if (!$response instanceof SamlResponse) {
            throw new AuthenticationException('SAML message is not a Response.');
        }

        try {
            // Validate status
            $status = $response->getStatus();
            if (!$status->isSuccess()) {
                $statusCode = $status->getStatusCode()->getValue();
                $statusMessage = $status->getStatusMessage();
                $detail = \sprintf(
                    'SAML authentication failed: status=%s %s',
                    $statusCode,
                    $statusMessage ?? '',
                );

                do_action('wppack_saml_authentication_error', [$statusCode], $statusMessage);

                throw new AuthenticationException(trim($detail));
            }

            $config = $this->authFactory->getConfiguration();
            $assertion = $response->getFirstAssertion();

            if ($assertion === null) {
                throw new AuthenticationException('No Assertion in SAML response.');
            }

            // What makes the Response this SP's, and fresh: without these checks a
            // Response the IdP signed for another SP, or one used before, logs in.
            $this->validateSignature($response);
            $this->validateDestination($response, $config);
            $this->validateIssuers($response, $assertion, $config);
            $this->validateAssertionConditions($assertion, $config);
            [$expiresAt, $confirmedInResponseTo] = $this->validateSubjectConfirmation($assertion, $config);
            $remembered = $this->validateInResponseTo($response, $confirmedInResponseTo);
            $this->preventReplay($assertion, $expiresAt);

            if ($remembered === null) {
                throw new UnsolicitedResponseException();
            }

            $linkUser = $this->linkUser($request, $remembered);
        } catch (AuthenticationException $e) {
            // A link the IdP refused (cancelled, user not assigned) or that
            // failed a check returns to the profile, not to the login page.
            // A link that failed in linkUser() is known as one already.
            if ($this->answersLinkOfThisBrowser($request, $response)) {
                $this->linking = true;
            }

            throw $e;
        }

        // LightSAML documents a NameID, but returns null for an EncryptedID,
        // which this SP does not decrypt
        /** @var NameID|null $subjectNameId */
        $subjectNameId = $assertion->getSubject()->getNameID();
        $nameId = $subjectNameId?->getValue() ?? '';

        if ($nameId === '') {
            throw new AuthenticationException('No NameID in SAML response.');
        }

        $attributes = $this->extractAttributes($assertion);
        $sessionIndex = $assertion->getFirstAuthnStatement()?->getSessionIndex();

        $this->lastNameId = $nameId;
        $this->lastSessionIndex = $sessionIndex;

        // A link is not a login: listeners (audit logs, ...) hear only logins
        if ($linkUser === null) {
            $this->dispatcher->dispatch(new SamlResponseReceivedEvent(
                $nameId,
                $attributes,
                $sessionIndex,
            ));

            do_action('wppack_saml_authenticated', $nameId, $attributes);
        }

        $userResolver = $this->userResolver;

        return new SelfValidatingPassport(
            new UserBadge(
                $nameId,
                static fn(string $identifier): \WP_User => $linkUser !== null
                    ? $userResolver->linkUser($linkUser, $identifier, $attributes)
                    : $userResolver->resolveUser($identifier, $attributes),
            ),
            $linkUser !== null
                ? [new SamlAttributesBadge($nameId, $attributes, $sessionIndex), new AccountLinkBadge()]
                : [new SamlAttributesBadge($nameId, $attributes, $sessionIndex)],
        );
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

        // A link is not a login: there is no session for the IdP to log out
        if (!$this->linking && $user !== null && $this->sessionManager !== null && $this->lastNameId !== null) {
            $this->sessionManager->save($user->ID, $this->lastNameId, $this->lastSessionIndex);
        }

        $relayState = $request->post->get('RelayState');
        $fallback = admin_url();

        if ($relayState !== null && $this->isSameOrigin($relayState)) {
            $redirect = wp_validate_redirect($relayState, $fallback);
        } else {
            $redirect = $fallback;
        }

        if ($this->linking) {
            $redirect = add_query_arg('saml_linked', '1', $redirect);
        }

        return new RedirectResponse($redirect);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $relayState = $request->post->get('RelayState');

        // IdP-initiated: start an SP-initiated login, tied to this browser
        if ($exception instanceof UnsolicitedResponseException && $this->entryPoint !== null) {
            $returnTo = $relayState !== null && $this->isSameOrigin($relayState)
                ? wp_validate_redirect($relayState, admin_url())
                : admin_url();

            return new RedirectResponse($this->entryPoint->getLoginUrl($returnTo), safe: false);
        }

        do_action('wppack_saml_authentication_failed', $exception);

        // A failed link returns to where it started (the profile), not to the login page
        if ($this->linking && $relayState !== null && $this->isSameOrigin($relayState)) {
            return new RedirectResponse(add_query_arg('saml_link_error', '1', wp_validate_redirect($relayState, admin_url('profile.php'))));
        }

        return new RedirectResponse(site_url('wp-login.php', 'login') . '?saml_error=true');
    }

    /**
     * The Response, or its first Assertion, must carry a valid signature of
     * the IdP: an unsigned Response could come from anyone who can POST to
     * the ACS. A signed Response covers the Assertion inside it.
     */
    private function validateSignature(SamlResponse $response): void
    {
        $credential = $this->authFactory->createCredential();
        $publicKey = $credential->getPublicKey();
        if ($publicKey === null) {
            throw new AuthenticationException('IdP credential has no public key for signature validation.');
        }

        $signature = $response->getSignature();
        if (!$signature instanceof AbstractSignatureReader) {
            $signature = $response->getFirstAssertion()?->getSignature();
        }

        if (!$signature instanceof AbstractSignatureReader) {
            throw new AuthenticationException('SAML response has no valid signature.');
        }

        try {
            $valid = $signature->validate($publicKey);
        } catch (\Throwable $e) {
            throw new AuthenticationException('SAML response has no valid signature.', previous: $e);
        }

        if ($valid !== true) {
            throw new AuthenticationException('SAML response has no valid signature.');
        }
    }

    private function validateDestination(SamlResponse $response, SamlConfiguration $config): void
    {
        $destination = $response->getDestination();

        if ($destination !== null && $destination !== '' && $destination !== $config->getSpAcsUrl()) {
            throw new AuthenticationException('SAML response is for another Destination.');
        }
    }

    private function validateIssuers(SamlResponse $response, Assertion $assertion, SamlConfiguration $config): void
    {
        $idpEntityId = $config->getIdpEntityId();

        $responseIssuer = $response->getIssuer()?->getValue();
        if ($responseIssuer !== null && $responseIssuer !== $idpEntityId) {
            throw new AuthenticationException('SAML response is from another Issuer.');
        }

        // LightSAML declares an Issuer, but it is null when the element is missing
        /** @var Issuer|null $assertionIssuer */
        $assertionIssuer = $assertion->getIssuer();
        if ($assertionIssuer === null || $assertionIssuer->getValue() !== $idpEntityId) {
            throw new AuthenticationException('SAML assertion is from another Issuer.');
        }
    }

    /**
     * NotBefore / NotOnOrAfter, and the audiences: every AudienceRestriction
     * must name this SP.
     */
    private function validateAssertionConditions(Assertion $assertion, SamlConfiguration $config): void
    {
        $conditions = $assertion->getConditions();

        if ($conditions === null) {
            return;
        }

        $now = time();

        $notBefore = $conditions->getNotBeforeTimestamp();
        if ($notBefore !== null && !Helper::validateNotBefore($notBefore, $now, self::ALLOWED_SKEW)) {
            throw new AuthenticationException('Assertion condition NotBefore is in the future.');
        }

        $notOnOrAfter = $conditions->getNotOnOrAfterTimestamp();
        if ($notOnOrAfter !== null && !Helper::validateNotOnOrAfter($notOnOrAfter, $now, self::ALLOWED_SKEW)) {
            throw new AuthenticationException('Assertion condition NotOnOrAfter is in the past.');
        }

        foreach ($conditions->getAllAudienceRestrictions() as $restriction) {
            if (!$restriction->hasAudience($config->getSpEntityId())) {
                throw new AuthenticationException('SAML assertion is for another Audience.');
            }
        }
    }

    /**
     * The Web Browser SSO profile confirms the subject with a bearer
     * SubjectConfirmation addressed to this ACS, which has not expired.
     *
     * @return array{int, ?string} When the confirmation expires, and the
     *                             request it answers if it names one
     */
    private function validateSubjectConfirmation(Assertion $assertion, SamlConfiguration $config): array
    {
        $now = time();

        // LightSAML declares a Subject, but it is null when the element is missing
        /** @var Subject|null $subject */
        $subject = $assertion->getSubject();
        if ($subject === null) {
            throw new AuthenticationException('SAML assertion has no Subject.');
        }

        foreach ($subject->getAllSubjectConfirmations() as $confirmation) {
            if ($confirmation->getMethod() !== SamlConstants::CONFIRMATION_METHOD_BEARER) {
                continue;
            }

            $data = $confirmation->getSubjectConfirmationData();
            $notOnOrAfter = $data?->getNotOnOrAfterTimestamp();

            if ($data === null || $notOnOrAfter === null
                || !Helper::validateNotOnOrAfter($notOnOrAfter, $now, self::ALLOWED_SKEW)
            ) {
                continue;
            }

            $notBefore = $data->getNotBeforeTimestamp();
            if ($notBefore !== null && !Helper::validateNotBefore($notBefore, $now, self::ALLOWED_SKEW)) {
                continue;
            }

            if ($data->getRecipient() !== $config->getSpAcsUrl()) {
                continue;
            }

            $inResponseTo = $data->getInResponseTo();

            return [$notOnOrAfter, $inResponseTo !== null && $inResponseTo !== '' ? $inResponseTo : null];
        }

        throw new AuthenticationException('SAML assertion has no bearer SubjectConfirmation for this service provider.');
    }

    /**
     * A Response to an AuthnRequest of this SP must answer one it is still
     * waiting on, once. The InResponseTo of the Response may be unsigned when
     * only the Assertion is signed, so the one in the SubjectConfirmation
     * counts too.
     *
     * A Response that answers no request is IdP-initiated SSO.
     */
    private function validateInResponseTo(SamlResponse $response, ?string $confirmedInResponseTo): ?RememberedRequest
    {
        /** @var string|null $inResponseTo LightSAML declares string but returns null when unset */
        $inResponseTo = $response->getInResponseTo();
        $inResponseTo = $inResponseTo !== null && $inResponseTo !== '' ? $inResponseTo : null;

        if ($inResponseTo !== null && $confirmedInResponseTo !== null && $inResponseTo !== $confirmedInResponseTo) {
            throw new AuthenticationException('SAML InResponseTo validation failed: response does not match request.');
        }

        $requestId = $confirmedInResponseTo ?? $inResponseTo;

        if ($requestId === null) {
            return null;
        }

        $remembered = $this->messageStore->consumeRequest($requestId);

        if ($remembered === null) {
            throw new AuthenticationException('SAML InResponseTo validation failed: response does not match request.');
        }

        return $remembered;
    }

    /**
     * Whether the Response answers a link this browser started. It only
     * decides where a failed Response goes: the request is left unanswered.
     */
    private function answersLinkOfThisBrowser(Request $request, SamlResponse $response): bool
    {
        /** @var string|null $inResponseTo LightSAML declares string but returns null when unset */
        $inResponseTo = $response->getInResponseTo();

        if ($inResponseTo === null || $inResponseTo === '') {
            return false;
        }

        $remembered = $this->messageStore->findRequest($inResponseTo);

        return $remembered !== null
            && $remembered->isLink()
            && $remembered->browserBinding !== null
            && $this->browserBinding->matches($request, $remembered->browserBinding);
    }

    /**
     * The user a link Response links to: the user who started the link.
     * Any Response is accepted only in the browser that started its request.
     */
    private function linkUser(Request $request, RememberedRequest $remembered): ?\WP_User
    {
        $this->linking = $remembered->isLink();

        // A login started on a site that is not HTTPS has no binding (no
        // Secure cookie survives the IdP's cross-site POST); a link always needs one
        if ($this->linking && $remembered->browserBinding === null) {
            throw new AuthenticationException('Linking a SAML account needs an HTTPS site.');
        }

        if ($remembered->browserBinding !== null && !$this->browserBinding->matches($request, $remembered->browserBinding)) {
            throw new AuthenticationException($this->linking
                ? 'The SAML link was started in another browser.'
                : 'The SAML login was started in another browser.');
        }

        if (!$remembered->isLink()) {
            return null;
        }

        $user = get_userdata((int) $remembered->linkUserId);

        if (!$user instanceof \WP_User) {
            throw new AuthenticationException('The user who started the SAML link no longer exists.');
        }

        return $user;
    }

    /**
     * An Assertion logs in once: a captured Response cannot be posted again
     * while it is still valid.
     */
    private function preventReplay(Assertion $assertion, int $expiresAt): void
    {
        // LightSAML declares a string, but it is null when the ID is missing
        /** @var string|null $assertionId */
        $assertionId = $assertion->getId();

        if ($assertionId === null || $assertionId === '') {
            throw new AuthenticationException('SAML assertion has no ID.');
        }

        if (!$this->messageStore->useAssertion($assertionId, $expiresAt + self::ALLOWED_SKEW)) {
            throw new AuthenticationException('SAML assertion was used already.');
        }
    }

    /**
     * Extract attributes from all AttributeStatements in the Assertion.
     *
     * @return array<string, list<string>>
     */
    private function extractAttributes(Assertion $assertion): array
    {
        $attributes = [];

        foreach ($assertion->getAllAttributeStatements() as $statement) {
            foreach ($statement->getAllAttributes() as $attribute) {
                $name = $attribute->getName();
                $values = array_values($attribute->getAllAttributeValues());
                if (isset($attributes[$name])) {
                    $attributes[$name] = array_merge($attributes[$name], $values);
                } else {
                    $attributes[$name] = $values;
                }
            }
        }

        return $attributes;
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
