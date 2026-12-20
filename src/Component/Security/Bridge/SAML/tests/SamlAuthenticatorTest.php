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

namespace WPPack\Component\Security\Bridge\SAML\Tests;

use LightSaml\Binding\AbstractBinding;
use LightSaml\Binding\BindingFactory;
use LightSaml\Context\Profile\MessageContext;
use LightSaml\Credential\X509Credential;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\Attribute;
use LightSaml\Model\Assertion\AttributeStatement;
use LightSaml\Model\Assertion\AudienceRestriction;
use LightSaml\Model\Assertion\AuthnStatement;
use LightSaml\Model\Assertion\Conditions;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Assertion\SubjectConfirmation;
use LightSaml\Model\Assertion\SubjectConfirmationData;
use LightSaml\Model\Protocol\Response as SamlResponse;
use LightSaml\Model\Protocol\Status;
use LightSaml\Model\Protocol\StatusCode;
use LightSaml\Model\XmlDSig\AbstractSignatureReader;
use LightSaml\SamlConstants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Authentication\Passport\Badge\AccountLinkBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Badge\SamlAttributesBadge;
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;
use WPPack\Component\Security\Bridge\SAML\Exception\UnsolicitedResponseException;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\Multisite\CrossSiteRedirector;
use WPPack\Component\Security\Bridge\SAML\SamlAuthenticator;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\Session\RememberedRequest;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Site\BlogContext;

#[CoversClass(SamlAuthenticator::class)]
final class SamlAuthenticatorTest extends TestCase
{
    private SamlAuthFactory $factory;
    private SamlUserResolverInterface $userResolver;
    private EventDispatcherInterface $eventDispatcher;
    private SamlMessageStore $messageStore;

    protected function setUp(): void
    {
        $this->messageStore = new SamlMessageStore();
        $this->factory = $this->createMock(SamlAuthFactory::class);
        $this->userResolver = $this->createMock(SamlUserResolverInterface::class);
        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);
    }

    private function createAuthenticator(string $acsPath = '/saml/acs'): SamlAuthenticator
    {
        return new SamlAuthenticator(
            $this->factory,
            $this->userResolver,
            $this->eventDispatcher,
            blogContext: new BlogContext(),
            messageStore: $this->messageStore,
            acsPath: $acsPath,
        );
    }

    /**
     * Configure factory mock to return a BindingFactory whose binding
     * populates the MessageContext with the given SamlResponse.
     */
    private function configureMockBinding(SamlResponse $samlResponse): void
    {
        $binding = $this->createMock(AbstractBinding::class);
        $binding->method('receive')
            ->willReturnCallback(function ($request, MessageContext $messageContext) use ($samlResponse): SamlResponse {
                $messageContext->setMessage($samlResponse);

                return $samlResponse;
            });

        $bindingFactory = $this->createMock(BindingFactory::class);
        $bindingFactory->method('getBindingByRequest')->willReturn($binding);

        $this->factory->method('createBindingFactory')->willReturn($bindingFactory);
    }

    /**
     * Build a successful SamlResponse with the given attributes: signed by the
     * IdP, for this SP's ACS and audience, valid for five minutes.
     *
     * @param array<string, list<string>> $attributes
     */
    private function buildSamlResponse(
        string $nameId = 'user@example.com',
        array $attributes = [],
        ?string $sessionIndex = '_session123',
        bool $signed = true,
        bool $signatureValid = true,
        ?string $destination = 'https://sp.example.com/acs',
        ?string $responseIssuer = 'https://idp.example.com',
        ?string $assertionIssuer = 'https://idp.example.com',
        ?string $audience = 'https://sp.example.com',
        string $recipient = 'https://sp.example.com/acs',
        string $confirmationMethod = SamlConstants::CONFIRMATION_METHOD_BEARER,
        int $expiresIn = 300,
        ?string $inResponseTo = null,
        ?string $confirmedInResponseTo = null,
        ?string $assertionId = null,
        bool $solicited = true,
        bool $withSubject = true,
        bool $withId = true,
        string $status = SamlConstants::STATUS_SUCCESS,
    ): SamlResponse {
        // By default the Response answers a request this browser started
        if ($solicited && $inResponseTo === null && $confirmedInResponseTo === null) {
            $inResponseTo = $confirmedInResponseTo = '_request_' . uniqid('', true);
            $this->messageStore->rememberRequest($inResponseTo, new RememberedRequest(null, hash('sha256', self::BROWSER)));
        }

        $nameIdObj = new NameID($nameId, SamlConstants::NAME_ID_FORMAT_UNSPECIFIED);

        $confirmationData = new SubjectConfirmationData();
        $confirmationData->setRecipient($recipient);
        $confirmationData->setNotOnOrAfter(time() + $expiresIn);
        if ($confirmedInResponseTo !== null) {
            $confirmationData->setInResponseTo($confirmedInResponseTo);
        }

        $confirmation = new SubjectConfirmation();
        $confirmation->setMethod($confirmationMethod);
        $confirmation->setSubjectConfirmationData($confirmationData);

        $subject = new Subject();
        $subject->setNameID($nameIdObj);
        $subject->addSubjectConfirmation($confirmation);

        $assertion = new Assertion();
        if ($withId) {
            $assertion->setId($assertionId ?? '_assertion_' . uniqid('', true));
        }
        if ($assertionIssuer !== null) {
            $assertion->setIssuer(new Issuer($assertionIssuer));
        }
        if ($withSubject) {
            $assertion->setSubject($subject);
        }

        $conditions = new Conditions();
        $conditions->setNotBefore(time() - 60);
        $conditions->setNotOnOrAfter(time() + $expiresIn);
        if ($audience !== null) {
            $conditions->addItem(new AudienceRestriction([$audience]));
        }
        $assertion->setConditions($conditions);

        if ($attributes !== []) {
            $attrStatement = new AttributeStatement();
            foreach ($attributes as $name => $values) {
                $attr = new Attribute($name);
                foreach ($values as $value) {
                    $attr->addAttributeValue($value);
                }
                $attrStatement->addAttribute($attr);
            }
            $assertion->addItem($attrStatement);
        }

        if ($sessionIndex !== null) {
            $authnStatement = new AuthnStatement();
            $authnStatement->setSessionIndex($sessionIndex);
            $assertion->addItem($authnStatement);
        }

        if ($signed) {
            $signature = $this->createMock(AbstractSignatureReader::class);
            $signature->method('validate')->willReturn($signatureValid);
            $assertion->setSignature($signature);
        }

        $status = new Status(new StatusCode($status));

        $response = new SamlResponse();
        $response->setStatus($status);
        if ($destination !== null) {
            $response->setDestination($destination);
        }
        if ($responseIssuer !== null) {
            $response->setIssuer(new Issuer($responseIssuer));
        }
        if ($inResponseTo !== null) {
            $response->setInResponseTo($inResponseTo);
        }
        $response->addAssertion($assertion);

        return $response;
    }

    private function authenticateResponse(SamlResponse $samlResponse): void
    {
        $this->configureMockBinding($samlResponse);
        $this->configureFactoryWithConfiguration();

        $this->createAuthenticator()->authenticate(new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        ));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function rejectedResponseProvider(): iterable
    {
        yield 'unsigned' => [['signed' => false], 'no valid signature'];
        yield 'bad signature' => [['signatureValid' => false], 'no valid signature'];
        yield 'another destination' => [['destination' => 'https://other-sp.example.com/acs'], 'another Destination'];
        yield 'response from another issuer' => [['responseIssuer' => 'https://evil.example.com'], 'another Issuer'];
        yield 'assertion from another issuer' => [['assertionIssuer' => 'https://evil.example.com'], 'another Issuer'];
        yield 'assertion without an issuer' => [['assertionIssuer' => null], 'another Issuer'];
        yield 'assertion without a subject' => [['withSubject' => false], 'no Subject'];
        yield 'assertion without an ID' => [['withId' => false], 'no ID'];
        yield 'for another audience' => [['audience' => 'https://other-sp.example.com'], 'another Audience'];
        yield 'recipient is another ACS' => [['recipient' => 'https://other-sp.example.com/acs'], 'bearer SubjectConfirmation'];
        yield 'no bearer confirmation' => [['confirmationMethod' => SamlConstants::CONFIRMATION_METHOD_HOK], 'bearer SubjectConfirmation'];
        yield 'expired' => [['expiresIn' => -600], 'NotOnOrAfter'];
        yield 'answers no request of this SP' => [['inResponseTo' => '_unknown_request'], 'InResponseTo'];
        yield 'confirmation answers another request' => [['confirmedInResponseTo' => '_unknown_request'], 'InResponseTo'];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('rejectedResponseProvider')]
    public function rejectsAResponseThatIsNotForThisServiceProvider(array $options, string $reason): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage($reason);

        $this->authenticateResponse($this->buildSamlResponse(...$options));
    }

    #[Test]
    public function acceptsAResponseWithoutAudienceRestriction(): void
    {
        $this->authenticateResponse($this->buildSamlResponse(audience: null));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function anAssertionLogsInOnce(): void
    {
        // The same Assertion in a Response to another request of this browser
        $assertionId = '_replayed_' . uniqid();
        $this->authenticateResponse($this->buildSamlResponse(assertionId: $assertionId));
        $this->factory = $this->createMock(SamlAuthFactory::class);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('used already');

        $this->authenticateResponse($this->buildSamlResponse(assertionId: $assertionId));
    }

    #[Test]
    public function aLoginCompletesOnlyInTheBrowserThatStartedIt(): void
    {
        // Login CSRF: someone keeps the Response to their own login and has another browser post it
        $this->configureMockBinding($this->buildSamlResponse());
        $this->configureFactoryWithConfiguration();

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('started in another browser');

        $this->createAuthenticator()->authenticate(new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => str_repeat('cd', 32)],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        ));
    }

    #[Test]
    public function onASiteThatIsNotHttpsALoginHasNoBinding(): void
    {
        // No Secure cookie survives the IdP's cross-site POST there
        $requestId = '_request_' . uniqid();
        $this->messageStore->rememberRequest($requestId, new RememberedRequest(null, null));
        $this->configureMockBinding($this->buildSamlResponse(inResponseTo: $requestId, confirmedInResponseTo: $requestId));
        $this->configureFactoryWithConfiguration();

        $this->createAuthenticator()->authenticate(new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        ));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function aLinkNeedsABinding(): void
    {
        $requestId = '_link_' . uniqid();
        $this->messageStore->rememberRequest($requestId, new RememberedRequest(1, null));
        $this->configureMockBinding($this->buildSamlResponse(inResponseTo: $requestId, confirmedInResponseTo: $requestId));
        $this->configureFactoryWithConfiguration();

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('needs an HTTPS site');

        $this->createAuthenticator()->authenticate(new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        ));
    }

    #[Test]
    public function anIdpInitiatedResponseDoesNotLogIn(): void
    {
        $this->configureMockBinding($this->buildSamlResponse(solicited: false));
        $this->configureFactoryWithConfiguration();
        $this->userResolver->expects(self::never())->method('resolveUser');

        $this->expectException(UnsolicitedResponseException::class);

        $this->createAuthenticator()->authenticate(new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        ));
    }

    #[Test]
    public function anIdpInitiatedLoginRestartsFromThisSiteInThisBrowser(): void
    {
        $this->configureFactoryWithConfiguration();
        $cookies = [];
        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse', 'RelayState' => admin_url('edit.php')],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );
        $entryPoint = new SamlEntryPoint(
            $this->factory,
            new AuthenticationSession(),
            $request,
            $this->messageStore,
            new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME, static function (string $name, string $value) use (&$cookies): void {
                $cookies[$name] = $value;
            }, secure: true),
        );
        $authenticator = new SamlAuthenticator(
            $this->factory,
            $this->userResolver,
            $this->eventDispatcher,
            blogContext: new BlogContext(),
            messageStore: $this->messageStore,
            entryPoint: $entryPoint,
        );

        $response = $authenticator->onAuthenticationFailure($request, new UnsolicitedResponseException());

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringStartsWith('https://idp.example.com/sso?SAMLRequest=', $response->url, 'an SP-initiated login');
        parse_str((string) parse_url($response->url, \PHP_URL_QUERY), $query);
        self::assertSame(admin_url('edit.php'), $query['RelayState']);
        $xml = (string) gzinflate((string) base64_decode((string) $query['SAMLRequest'], true));
        self::assertSame(1, preg_match('/ID="([^"]+)"/', $xml, $matches));
        self::assertSame(hash('sha256', $cookies[SamlEntryPoint::BINDING_COOKIE_NAME]), $this->messageStore->consumeRequest($matches[1])?->browserBinding);
    }

    #[Test]
    public function withoutAnEntryPointAnIdpInitiatedLoginFails(): void
    {
        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $response = $this->createAuthenticator()->onAuthenticationFailure($request, new UnsolicitedResponseException());

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('saml_error=true', $response->url);
    }

    #[Test]
    public function aResponseAnswersARequestOfThisServiceProviderOnce(): void
    {
        $requestId = '_request_' . uniqid();
        $this->messageStore->rememberRequest($requestId, new RememberedRequest(null, hash('sha256', self::BROWSER)));

        $this->authenticateResponse($this->buildSamlResponse(
            inResponseTo: $requestId,
            confirmedInResponseTo: $requestId,
        ));

        self::assertNull($this->messageStore->consumeRequest($requestId), 'the request is answered');
    }

    #[Test]
    public function theSignedConfirmationNamesTheRequestWhenTheResponseIsUnsigned(): void
    {
        // Only the Assertion is signed: an InResponseTo stripped from the
        // Response wrapper is still checked through the SubjectConfirmation.
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('InResponseTo');

        $this->authenticateResponse($this->buildSamlResponse(confirmedInResponseTo: '_another_request'));
    }

    #[Test]
    public function theResponseAndItsConfirmationMustAnswerTheSameRequest(): void
    {
        $this->messageStore->rememberRequest('_request_a');
        $this->messageStore->rememberRequest('_request_b');

        try {
            $this->expectException(AuthenticationException::class);
            $this->expectExceptionMessage('InResponseTo');

            $this->authenticateResponse($this->buildSamlResponse(
                inResponseTo: '_request_a',
                confirmedInResponseTo: '_request_b',
            ));
        } finally {
            $this->messageStore->consumeRequest('_request_a');
            $this->messageStore->consumeRequest('_request_b');
        }
    }

    private const BROWSER = 'abababababababababababababababababababababababababababababababab';

    /**
     * @param array<string, mixed> $responseOptions
     */
    private function linkRequest(string $requestId, array $cookies = [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER], array $responseOptions = []): Request
    {
        $this->messageStore->rememberRequest($requestId, new RememberedRequest(1, hash('sha256', self::BROWSER)));
        $this->configureMockBinding($this->buildSamlResponse(...['inResponseTo' => $requestId, 'confirmedInResponseTo' => $requestId, ...$responseOptions]));
        $this->configureFactoryWithConfiguration();

        return new Request(
            post: ['SAMLResponse' => 'base64encodedresponse', 'RelayState' => admin_url('profile.php')],
            cookies: $cookies,
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );
    }

    #[Test]
    public function aLinkBindsTheAccountToTheUserWhoStartedIt(): void
    {
        $request = $this->linkRequest('_link_' . uniqid());
        $this->userResolver->expects(self::never())->method('resolveUser');
        $this->userResolver->expects(self::once())->method('linkUser')
            ->with(self::callback(static fn(\WP_User $u): bool => $u->ID === 1), 'user@example.com')
            ->willReturnArgument(0);
        $authenticator = $this->createAuthenticator();
        $logins = did_action('wppack_saml_authenticated');

        $passport = $authenticator->authenticate($request);
        $user = $passport->getUser();
        $response = $authenticator->onAuthenticationSuccess($request, new PostAuthenticationToken($user, ['administrator']));

        self::assertSame(1, $user->ID);
        self::assertTrue($passport->hasBadge(AccountLinkBadge::class), 'a link is not a login');
        self::assertSame($logins, did_action('wppack_saml_authenticated'), 'nor is it heard as one');
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('saml_linked', '1', admin_url('profile.php')), $response->url);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function anotherBrowserProvider(): iterable
    {
        yield 'no cookie' => [[]];
        yield 'another cookie' => [[SamlEntryPoint::BINDING_COOKIE_NAME => str_repeat('cd', 32)]];
    }

    /**
     * @param array<string, string> $cookies
     */
    #[Test]
    #[DataProvider('anotherBrowserProvider')]
    public function aLinkCompletesOnlyInTheBrowserThatStartedIt(array $cookies): void
    {
        $request = $this->linkRequest('_link_' . uniqid(), $cookies);
        $this->userResolver->expects(self::never())->method('linkUser');
        $authenticator = $this->createAuthenticator();

        try {
            $authenticator->authenticate($request);
            self::fail('A link from another browser completed.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('another browser', $e->getMessage());
            $response = $authenticator->onAuthenticationFailure($request, $e);
        }

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('saml_link_error', '1', admin_url('profile.php')), $response->url);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function failedLinkProvider(): iterable
    {
        yield 'cancelled or refused at the IdP' => [['status' => SamlConstants::STATUS_REQUESTER, 'signed' => false]];
        yield 'not for this SP' => [['audience' => 'https://other-sp.example.com']];
    }

    /**
     * @param array<string, mixed> $responseOptions
     */
    #[Test]
    #[DataProvider('failedLinkProvider')]
    public function aLinkThatFailsBeforeItIsCheckedReturnsToTheProfile(array $responseOptions): void
    {
        $requestId = '_link_' . uniqid();
        $request = $this->linkRequest($requestId, responseOptions: $responseOptions);
        $this->userResolver->expects(self::never())->method('linkUser');
        $authenticator = $this->createAuthenticator();

        try {
            $authenticator->authenticate($request);
            self::fail('A failed link completed.');
        } catch (AuthenticationException $e) {
            $response = $authenticator->onAuthenticationFailure($request, $e);
        }

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('saml_link_error', '1', admin_url('profile.php')), $response->url);
    }

    #[Test]
    public function aFailedLinkOfAnotherBrowserGoesToTheLoginPage(): void
    {
        $request = $this->linkRequest('_link_' . uniqid(), [], ['status' => SamlConstants::STATUS_REQUESTER]);
        $authenticator = $this->createAuthenticator();

        try {
            $authenticator->authenticate($request);
            self::fail('A failed link completed.');
        } catch (AuthenticationException $e) {
            $response = $authenticator->onAuthenticationFailure($request, $e);
        }

        self::assertStringContainsString('saml_error=true', $response->url);
    }

    private function configureFactoryWithConfiguration(): void
    {
        $config = new SamlConfiguration(
            idpSettings: new IdpSettings(
                entityId: 'https://idp.example.com',
                ssoUrl: 'https://idp.example.com/sso',
                sloUrl: 'https://idp.example.com/slo',
                x509Cert: 'MIICDummyCert==',
            ),
            spSettings: new SpSettings(
                entityId: 'https://sp.example.com',
                acsUrl: 'https://sp.example.com/acs',
            ),
        );

        $this->factory->method('getConfiguration')->willReturn($config);

        $mockKey = $this->createMock(XMLSecurityKey::class);
        $credential = $this->createMock(X509Credential::class);
        $credential->method('getPublicKey')->willReturn($mockKey);
        $this->factory->method('createCredential')->willReturn($credential);
    }

    #[Test]
    public function supportsWithValidRequest(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        self::assertTrue($authenticator->supports($request));
    }

    #[Test]
    public function supportsWithGetRequest(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/acs'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsWithoutSamlResponse(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['action' => 'login'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsWithWrongPath(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/login'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsWithSubdirectoryInstall(): void
    {
        $authenticator = $this->createAuthenticator(acsPath: '/wp/saml/acs');

        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/wp/saml/acs'],
        );

        self::assertTrue($authenticator->supports($request));
    }

    #[Test]
    public function authenticate(): void
    {
        $samlResponse = $this->buildSamlResponse(
            nameId: 'user@example.com',
            attributes: ['email' => ['user@example.com']],
            sessionIndex: '_session123',
        );

        $this->configureMockBinding($samlResponse);
        $this->configureFactoryWithConfiguration();

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);
        self::assertTrue($passport->hasBadge(UserBadge::class));
        self::assertTrue($passport->hasBadge(SamlAttributesBadge::class));

        $samlBadge = $passport->getBadge(SamlAttributesBadge::class);
        self::assertInstanceOf(SamlAttributesBadge::class, $samlBadge);
        self::assertSame('user@example.com', $samlBadge->getNameId());
        self::assertSame(['email' => ['user@example.com']], $samlBadge->getAttributes());
        self::assertSame('_session123', $samlBadge->getSessionIndex());
    }

    #[Test]
    public function authenticateWithErrors(): void
    {
        $bindingFactory = $this->createMock(BindingFactory::class);
        $bindingFactory->method('getBindingByRequest')
            ->willThrowException(new \RuntimeException('Signature validation failed'));

        $this->factory->method('createBindingFactory')->willReturn($bindingFactory);

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'invalidresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('SAML authentication failed: Signature validation failed');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateWithErrorsIncludesDetailInMessageButNotInSafeMessage(): void
    {
        $bindingFactory = $this->createMock(BindingFactory::class);
        $bindingFactory->method('getBindingByRequest')
            ->willThrowException(new \RuntimeException('Signature validation failed. Certificate mismatch.'));

        $this->factory->method('createBindingFactory')->willReturn($bindingFactory);

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'invalidresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        try {
            $authenticator->authenticate($request);
            self::fail('Expected AuthenticationException was not thrown.');
        } catch (AuthenticationException $e) {
            // getMessage() contains SAML error details for developers/logs
            self::assertStringContainsString('Signature validation failed', $e->getMessage());
            self::assertStringContainsString('Certificate mismatch', $e->getMessage());

            // getSafeMessage() remains generic (no detail leak to users)
            self::assertSame('Authentication failed.', $e->getSafeMessage());
        }
    }

    #[Test]
    public function createToken(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $authenticator = $this->createAuthenticator();

        $userBadge = new UserBadge('user@example.com', fn() => $user);
        $passport = new SelfValidatingPassport($userBadge);

        $token = $authenticator->createToken($passport);

        self::assertInstanceOf(PostAuthenticationToken::class, $token);
    }

    #[Test]
    public function onAuthenticationFailure(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $exception = new AuthenticationException('SAML authentication failed');

        $response = $authenticator->onAuthenticationFailure($request, $exception);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(site_url('wp-login.php', 'login') . '?saml_error=true', $response->url);
    }

    #[Test]
    public function onAuthenticationSuccess(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function onAuthenticationSuccessIgnoresNonSameOriginRelayState(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['RelayState' => 'https://evil.example.com/phishing'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringNotContainsString('evil.example.com', $response->url);
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function onAuthenticationSuccessWithSameOriginRelayState(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        $siteUrl = home_url('/custom-page');

        $request = new Request(
            post: ['RelayState' => $siteUrl],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    #[Test]
    public function onAuthenticationSuccessWithoutRelayState(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: [],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function onAuthenticationSuccessWithInvalidRelayStateUrl(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        // RelayState with no host
        $request = new Request(
            post: ['RelayState' => '/relative/path'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        // Should fall back to admin_url()
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function authenticateDispatchesEvent(): void
    {
        $samlResponse = $this->buildSamlResponse(
            nameId: 'user@example.com',
            attributes: ['email' => ['user@example.com']],
            sessionIndex: '_session456',
        );

        $this->configureMockBinding($samlResponse);
        $this->configureFactoryWithConfiguration();

        $this->eventDispatcher->expects(self::once())
            ->method('dispatch');

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateWithCrossSiteRedirectorNoRedirectNeeded(): void
    {
        $samlResponse = $this->buildSamlResponse(
            nameId: 'user@example.com',
            attributes: ['email' => ['user@example.com']],
            sessionIndex: '_session',
        );

        $this->configureMockBinding($samlResponse);
        $this->configureFactoryWithConfiguration();

        // CrossSiteRedirector is final, use a real instance
        // needsRedirect returns false for same-host URLs
        $crossSiteRedirector = new CrossSiteRedirector();

        $authenticator = new SamlAuthenticator(
            $this->factory,
            $this->userResolver,
            $this->eventDispatcher,
            blogContext: new BlogContext(),
            messageStore: $this->messageStore,
            acsPath: '/saml/acs',
            crossSiteRedirector: $crossSiteRedirector,
        );

        // Use a same-site relay state so needsRedirect returns false
        $sameHostUrl = site_url('/custom-page');

        $request = new Request(
            post: ['SAMLResponse' => 'base64response', 'RelayState' => $sameHostUrl],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);
    }

    #[Test]
    public function authenticateWithCrossSiteRedirectorWithNullRelayState(): void
    {
        $samlResponse = $this->buildSamlResponse(
            nameId: 'user@example.com',
            attributes: ['email' => ['user@example.com']],
            sessionIndex: '_session',
        );

        $this->configureMockBinding($samlResponse);
        $this->configureFactoryWithConfiguration();

        // CrossSiteRedirector is final, use a real instance
        $crossSiteRedirector = new CrossSiteRedirector();

        $authenticator = new SamlAuthenticator(
            $this->factory,
            $this->userResolver,
            $this->eventDispatcher,
            blogContext: new BlogContext(),
            messageStore: $this->messageStore,
            acsPath: '/saml/acs',
            crossSiteRedirector: $crossSiteRedirector,
        );

        $request = new Request(
            post: ['SAMLResponse' => 'base64response'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);
    }

    #[Test]
    public function createTokenWithCrossSiteRedirectorOnNonMultisite(): void
    {
        if (is_multisite()) {
            self::markTestSkipped('This test requires a non-multisite installation.');
        }

        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $crossSiteRedirector = new CrossSiteRedirector();

        $authenticator = new SamlAuthenticator(
            $this->factory,
            $this->userResolver,
            $this->eventDispatcher,
            blogContext: new BlogContext(),
            messageStore: $this->messageStore,
            acsPath: '/saml/acs',
            crossSiteRedirector: $crossSiteRedirector,
        );

        $userBadge = new UserBadge('user@example.com', fn() => $user);
        $passport = new SelfValidatingPassport($userBadge);

        $token = $authenticator->createToken($passport);

        self::assertInstanceOf(PostAuthenticationToken::class, $token);
        // On non-multisite, blogId should be null even with crossSiteRedirector
        self::assertNull($token->getBlogId());
    }

    #[Test]
    public function createTokenWithoutCrossSiteRedirector(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['editor'];

        // No crossSiteRedirector provided
        $authenticator = $this->createAuthenticator();

        $userBadge = new UserBadge('user@example.com', fn() => $user);
        $passport = new SelfValidatingPassport($userBadge);

        $token = $authenticator->createToken($passport);

        self::assertInstanceOf(PostAuthenticationToken::class, $token);
        // blogId should be null when no crossSiteRedirector
        self::assertNull($token->getBlogId());
    }

    #[Test]
    public function authenticateWithNullSessionIndex(): void
    {
        $samlResponse = $this->buildSamlResponse(
            nameId: 'user@example.com',
            attributes: [],
            sessionIndex: null,
        );

        $this->configureMockBinding($samlResponse);
        $this->configureFactoryWithConfiguration();

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            post: ['SAMLResponse' => 'base64encodedresponse'],
            cookies: [SamlEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/saml/acs'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);

        $samlBadge = $passport->getBadge(SamlAttributesBadge::class);
        self::assertInstanceOf(SamlAttributesBadge::class, $samlBadge);
        self::assertNull($samlBadge->getSessionIndex());
    }
}
