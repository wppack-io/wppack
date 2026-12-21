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
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Protocol\LogoutRequest;
use LightSaml\Model\XmlDSig\AbstractSignatureReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;
use WPPack\Component\Security\Bridge\SAML\SamlSloController;
use WPPack\Component\Security\Bridge\SAML\Session\SamlSessionManager;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\User\UserRepository;

#[CoversClass(SamlSloController::class)]
final class SamlSloControllerTest extends TestCase
{
    private SamlLogoutHandler $logoutHandler;
    private SamlSessionManager $sessionManager;
    private AuthenticationSession $authSession;
    private ?LogoutRequest $received = null;

    protected function setUp(): void
    {
        $binding = $this->createMock(AbstractBinding::class);
        $binding->method('receive')
            ->willReturnCallback(function ($request, MessageContext $messageContext): LogoutRequest {
                $logoutRequest = $this->received ?? new LogoutRequest();
                $messageContext->setMessage($logoutRequest);

                return $logoutRequest;
            });

        $bindingFactory = $this->createMock(BindingFactory::class);
        $bindingFactory->method('getBindingByRequest')->willReturn($binding);

        $credential = $this->createMock(X509Credential::class);
        $credential->method('getPublicKey')->willReturn($this->createMock(XMLSecurityKey::class));

        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('createBindingFactory')->willReturn($bindingFactory);
        $factory->method('createCredential')->willReturn($credential);
        $factory->method('getConfiguration')->willReturn(new SamlConfiguration(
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
        ));

        $this->authSession = new AuthenticationSession();
        $this->logoutHandler = new SamlLogoutHandler($factory);
        $this->sessionManager = new SamlSessionManager(new UserRepository());
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
    }

    /**
     * The IdP's LogoutRequest for the given NameID, signed with its key.
     */
    private function idpLogoutRequest(?string $nameId = 'user@example.com', bool $signed = true): void
    {
        $logoutRequest = new LogoutRequest();
        $logoutRequest->setID('_idp_logout_' . uniqid());
        $logoutRequest->setIssuer(new Issuer('https://idp.example.com'));
        if ($nameId !== null) {
            $logoutRequest->setNameID(new NameID($nameId));
        }

        if ($signed) {
            $signature = $this->createMock(AbstractSignatureReader::class);
            $signature->method('validate')->willReturn(true);
            $logoutRequest->setSignature($signature);
        }

        $this->received = $logoutRequest;
    }

    private function loggedInSamlUser(string $prefix): int
    {
        $userId = (int) wp_insert_user([
            'user_login' => $prefix . wp_generate_password(6, false),
            'user_pass' => wp_generate_password(),
            'user_email' => $prefix . uniqid() . '@example.com',
        ]);
        wp_set_current_user($userId);
        $this->sessionManager->save($userId, 'user@example.com', '_session_idx');

        return $userId;
    }

    private function controller(Request $request): SamlSloController
    {
        return new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
    }

    #[Test]
    public function invokeHandlesLogoutRequest(): void
    {
        $this->idpLogoutRequest();
        $request = new Request(
            query: ['SAMLRequest' => 'encoded-request'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $response = $this->controller($request)();

        // Answered at the IdP's SLO URL, another host
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringStartsWith('https://idp.example.com/slo?SAMLResponse=', $response->url);
        self::assertFalse($response->safe);
    }

    #[Test]
    public function anUnsignedLogoutRequestIsRefused(): void
    {
        $userId = $this->loggedInSamlUser('slo_unsigned_');
        $this->idpLogoutRequest(signed: false);
        $request = new Request(
            query: ['SAMLRequest' => 'encoded-request'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $response = $this->controller($request)();

        self::assertSame(400, $response->statusCode);
        self::assertSame($userId, get_current_user_id(), 'still logged in');
        self::assertSame('user@example.com', $this->sessionManager->getNameId($userId));
    }

    #[Test]
    public function aLogoutRequestWithoutAPlainNameIdNamesNoOne(): void
    {
        // An EncryptedID: no NameID this SP can read
        $userId = $this->loggedInSamlUser('slo_encrypted_');
        $this->idpLogoutRequest(nameId: null);
        $request = new Request(
            query: ['SAMLRequest' => 'encoded-request'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $response = $this->controller($request)();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame($userId, get_current_user_id(), 'still logged in');
    }

    #[Test]
    public function aLogoutRequestForAnotherUserLeavesThisOneLoggedIn(): void
    {
        $userId = $this->loggedInSamlUser('slo_other_');
        $this->idpLogoutRequest(nameId: 'someone-else@example.com');
        $request = new Request(
            query: ['SAMLRequest' => 'encoded-request'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $this->controller($request)();

        self::assertSame($userId, get_current_user_id());
        self::assertSame('user@example.com', $this->sessionManager->getNameId($userId));
    }

    #[Test]
    public function invokeHandlesLogoutResponse(): void
    {
        $request = new Request(
            query: ['SAMLResponse' => 'encoded-response'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $controller = new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
        $response = $controller();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(home_url(), $response->url);
    }

    #[Test]
    public function resolvePostLogoutRedirectUsesSameHostRelayState(): void
    {
        $relayState = home_url('/custom-page');

        $request = new Request(
            query: ['SAMLResponse' => 'encoded-response', 'RelayState' => $relayState],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $controller = new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
        $response = $controller();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame($relayState, $response->url);
        // Checked already: wp_safe_redirect() refuses the network's other hosts
        self::assertFalse($response->safe);
    }

    #[Test]
    public function resolvePostLogoutRedirectFallsBackForUnknownHost(): void
    {
        $relayState = 'https://unknown.example.com/wp-admin/';

        $request = new Request(
            query: ['SAMLResponse' => 'encoded-response', 'RelayState' => $relayState],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $controller = new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
        $response = $controller();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(home_url(), $response->url);
    }

    #[Test]
    public function resolvePostLogoutRedirectRejectsInvalidScheme(): void
    {
        $relayState = 'javascript:alert(1)';

        $request = new Request(
            query: ['SAMLResponse' => 'encoded-response', 'RelayState' => $relayState],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $controller = new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
        $response = $controller();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(home_url(), $response->url);
    }

    #[Test]
    public function invokeReturnsBadRequestForUnknownRequest(): void
    {
        $request = new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $controller = new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
        $response = $controller();

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function invokeClearsSamlSessionBeforeLogoutRequest(): void
    {
        $userId = $this->loggedInSamlUser('slo_request_test_');
        $this->idpLogoutRequest();

        $request = new Request(
            query: ['SAMLRequest' => 'encoded-request'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $controller = new SamlSloController($this->logoutHandler, $this->sessionManager, $this->authSession, $request, new BlogContext());
        $controller();

        self::assertNull($this->sessionManager->getNameId($userId));
        self::assertNull($this->sessionManager->getSessionIndex($userId));
    }

    #[Test]
    public function aLogoutResponseDoesNotLogTheUserOut(): void
    {
        // Any page could send its visitors here with a SAMLResponse: the
        // response to this site's own LogoutRequest comes after the user
        // has logged out here already.
        $userId = $this->loggedInSamlUser('slo_response_test_');

        $request = new Request(
            query: ['SAMLResponse' => 'encoded-response'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );

        $response = $this->controller($request)();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame($userId, get_current_user_id());
        self::assertSame('user@example.com', $this->sessionManager->getNameId($userId));
    }
}
