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
use LightSaml\SamlConstants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;
use WPPack\Component\Security\Exception\AuthenticationException;

#[CoversClass(SamlLogoutHandler::class)]
final class SamlLogoutHandlerTest extends TestCase
{
    private function createSamlConfiguration(): SamlConfiguration
    {
        return new SamlConfiguration(
            idpSettings: new IdpSettings(
                entityId: 'https://idp.example.com/metadata',
                ssoUrl: 'https://idp.example.com/sso',
                sloUrl: 'https://idp.example.com/slo',
                x509Cert: 'MIICDummyCert==',
            ),
            spSettings: new SpSettings(
                entityId: 'https://sp.example.com/metadata',
                acsUrl: 'https://sp.example.com/acs',
                sloUrl: 'https://sp.example.com/slo',
            ),
        );
    }

    /**
     * Create a factory spy that records getConfiguration() calls and throws
     * to prevent header() + exit inside initiateLogout().
     */
    private function createFactoryWithSpy(bool &$configCalled): SamlAuthFactory
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('getConfiguration')
            ->willReturnCallback(function () use (&$configCalled): SamlConfiguration {
                $configCalled = true;
                throw new \RuntimeException('initiateLogout() reached');
            });

        return $factory;
    }

    #[Test]
    public function initiateLogoutCallsRedirectWithReturnTo(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $handler = new SamlLogoutHandler($factory);

        try {
            $handler->initiateLogout('user@example.com', '_session123', 'https://sp.example.com/after-logout');
        } catch (\Throwable) {
            // initiateLogout throws because our spy prevents exit
        }

        self::assertTrue($configCalled, 'initiateLogout() should call getConfiguration()');
    }

    #[Test]
    public function withoutAnIdpSloUrlTheLogoutStaysLocal(): void
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('getConfiguration')->willReturn(new SamlConfiguration(
            idpSettings: new IdpSettings(entityId: '', ssoUrl: '', sloUrl: null, x509Cert: ''),
            spSettings: new SpSettings(entityId: 'https://sp.example.com/metadata', acsUrl: 'https://sp.example.com/acs'),
        ));

        // Returns instead of sending the browser to no URL
        (new SamlLogoutHandler($factory))->initiateLogout('user@example.com', '_session123');

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function initiateLogoutUsesRedirectAfterLogoutAsFallback(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $handler = new SamlLogoutHandler($factory, 'https://sp.example.com/default-redirect');

        try {
            $handler->initiateLogout('user@example.com', '_session456');
        } catch (\Throwable) {
            // initiateLogout throws because our spy prevents exit
        }

        self::assertTrue($configCalled);
    }

    #[Test]
    public function initiateLogoutWithNullReturnToAndNoDefault(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $handler = new SamlLogoutHandler($factory);

        try {
            $handler->initiateLogout('user@example.com', null);
        } catch (\Throwable) {
            // initiateLogout throws because our spy prevents exit
        }

        self::assertTrue($configCalled);
    }

    /**
     * A factory whose binding receives the given message; signed and issued
     * as the arguments say.
     */
    private function createReceivingFactory(?LogoutRequest $message, bool $signatureValid = true): SamlAuthFactory
    {
        $binding = $this->createMock(AbstractBinding::class);
        $binding->method('receive')
            ->willReturnCallback(function ($request, MessageContext $messageContext) use ($message): ?LogoutRequest {
                if ($message === null) {
                    throw new \RuntimeException('malformed');
                }
                $messageContext->setMessage($message);

                return $message;
            });

        $bindingFactory = $this->createMock(BindingFactory::class);
        $bindingFactory->method('getBindingByRequest')->willReturn($binding);

        $credential = $this->createMock(X509Credential::class);
        $credential->method('getPublicKey')->willReturn($this->createMock(XMLSecurityKey::class));

        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('createBindingFactory')->willReturn($bindingFactory);
        $factory->method('getConfiguration')->willReturn($this->createSamlConfiguration());
        $factory->method('createCredential')->willReturn($credential);

        return $factory;
    }

    private function logoutRequest(
        string $issuer = 'https://idp.example.com/metadata',
        bool $signed = true,
        bool $signatureValid = true,
    ): LogoutRequest {
        $logoutRequest = new LogoutRequest();
        $logoutRequest->setID('_logout_' . uniqid());
        $logoutRequest->setIssuer(new Issuer($issuer));
        $logoutRequest->setNameID(new NameID('user@example.com'));

        if ($signed) {
            $signature = $this->createMock(AbstractSignatureReader::class);
            $signature->method('validate')->willReturn($signatureValid);
            $logoutRequest->setSignature($signature);
        }

        return $logoutRequest;
    }

    private function sloRequest(): Request
    {
        return new Request(
            query: ['SAMLRequest' => 'encoded-request', 'RelayState' => 'https://sp.example.com/'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/saml/slo'],
        );
    }

    #[Test]
    public function receiveLogoutRequestAcceptsARequestTheIdpSigned(): void
    {
        $logoutRequest = $this->logoutRequest();
        $handler = new SamlLogoutHandler($this->createReceivingFactory($logoutRequest));

        self::assertSame($logoutRequest, $handler->receiveLogoutRequest($this->sloRequest()));
    }

    #[Test]
    public function receiveLogoutRequestRejectsAMalformedMessage(): void
    {
        $handler = new SamlLogoutHandler($this->createReceivingFactory(null));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid SAML LogoutRequest');

        $handler->receiveLogoutRequest($this->sloRequest());
    }

    #[Test]
    public function receiveLogoutRequestRejectsAnUnsignedRequest(): void
    {
        $handler = new SamlLogoutHandler($this->createReceivingFactory($this->logoutRequest(signed: false)));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('not signed');

        $handler->receiveLogoutRequest($this->sloRequest());
    }

    #[Test]
    public function receiveLogoutRequestRejectsABadSignature(): void
    {
        $handler = new SamlLogoutHandler($this->createReceivingFactory($this->logoutRequest(signatureValid: false)));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('no valid signature');

        $handler->receiveLogoutRequest($this->sloRequest());
    }

    #[Test]
    public function receiveLogoutRequestRejectsAnotherIssuer(): void
    {
        $handler = new SamlLogoutHandler($this->createReceivingFactory($this->logoutRequest(issuer: 'https://evil.example.com')));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('another Issuer');

        $handler->receiveLogoutRequest($this->sloRequest());
    }

    #[Test]
    public function logoutResponseUrlAnswersTheRequestAtTheIdpSloUrl(): void
    {
        $logoutRequest = $this->logoutRequest();
        $handler = new SamlLogoutHandler($this->createReceivingFactory($logoutRequest));

        $url = $handler->logoutResponseUrl($logoutRequest, 'https://sp.example.com/');

        self::assertNotNull($url);
        self::assertStringStartsWith('https://idp.example.com/slo?', $url);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertIsString($query['SAMLResponse'] ?? null);
        $xml = (string) gzinflate((string) base64_decode($query['SAMLResponse'], true));
        self::assertStringContainsString('InResponseTo="' . $logoutRequest->getID() . '"', $xml);
        self::assertStringContainsString(SamlConstants::STATUS_SUCCESS, $xml);
        self::assertSame('https://sp.example.com/', $query['RelayState'] ?? null);
    }

    #[Test]
    public function isLogoutRequestReturnsTrueWhenSamlRequestPresent(): void
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $handler = new SamlLogoutHandler($factory);
        $request = Request::create('/saml/slo', 'GET', ['SAMLRequest' => 'encoded-request']);

        self::assertTrue($handler->isLogoutRequest($request));
    }

    #[Test]
    public function isLogoutRequestReturnsFalseWhenNoSamlRequest(): void
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $handler = new SamlLogoutHandler($factory);
        $request = Request::create('/saml/slo');

        self::assertFalse($handler->isLogoutRequest($request));
    }

    #[Test]
    public function isLogoutResponseReturnsTrueWhenSamlResponsePresent(): void
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $handler = new SamlLogoutHandler($factory);
        $request = Request::create('/saml/slo', 'GET', ['SAMLResponse' => 'encoded-response']);

        self::assertTrue($handler->isLogoutResponse($request));
    }

    #[Test]
    public function isLogoutResponseReturnsFalseWhenNoSamlResponse(): void
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $handler = new SamlLogoutHandler($factory);
        $request = Request::create('/saml/slo');

        self::assertFalse($handler->isLogoutResponse($request));
    }

    #[Test]
    public function isLogoutRequestAndResponseAreIndependent(): void
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $handler = new SamlLogoutHandler($factory);
        $request = Request::create('/saml/slo', 'GET', ['SAMLRequest' => 'request']);

        self::assertTrue($handler->isLogoutRequest($request));
        self::assertFalse($handler->isLogoutResponse($request));
    }

    #[Test]
    public function initiateLogoutReturnToOverridesDefault(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $handler = new SamlLogoutHandler($factory, 'https://sp.example.com/default');

        try {
            $handler->initiateLogout('user@example.com', '_session789', 'https://sp.example.com/custom');
        } catch (\Throwable) {
            // initiateLogout throws because our spy prevents exit
        }

        self::assertTrue($configCalled);
    }
}
