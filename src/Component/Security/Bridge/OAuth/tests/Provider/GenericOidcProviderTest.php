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

namespace WPPack\Component\Security\Bridge\OAuth\Tests\Provider;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\Provider\GenericOidcProvider;
use WPPack\Component\Security\Bridge\OAuth\Token\DiscoveryDocument;
use WPPack\Component\Security\Bridge\OAuth\Token\OidcDiscovery;
use WPPack\Component\Transient\TransientManager;

#[CoversClass(GenericOidcProvider::class)]
final class GenericOidcProviderTest extends TestCase
{
    private OAuthConfiguration $configuration;

    protected function setUp(): void
    {
        $this->configuration = new OAuthConfiguration(
            clientId: 'test-client-id',
            clientSecret: 'test-client-secret',
            redirectUri: 'https://example.com/callback',
            scopes: ['openid', 'profile', 'email'],
            authorizationEndpoint: 'https://idp.example.com/authorize',
            tokenEndpoint: 'https://idp.example.com/token',
            userinfoEndpoint: 'https://idp.example.com/userinfo',
            jwksUri: 'https://idp.example.com/.well-known/jwks.json',
            issuer: 'https://idp.example.com',
            endSessionEndpoint: 'https://idp.example.com/logout',
        );
    }

    #[Test]
    public function endpointsComeFromTheDiscoveryUrlWhenFirstNeeded(): void
    {
        $discoveryUrl = 'https://oidc.example.com/.well-known/openid-configuration';
        $requests = 0;
        $answer = static function ($response, $args, $url) use (&$requests, $discoveryUrl) {
            if ($url !== $discoveryUrl) {
                return $response;
            }
            ++$requests;

            return [
                'response' => ['code' => 200, 'message' => 'OK'],
                'headers' => ['content-type' => 'application/json'],
                'body' => (string) json_encode([
                    'issuer' => 'https://oidc.example.com',
                    'authorization_endpoint' => 'https://oidc.example.com/auth',
                    'token_endpoint' => 'https://oidc.example.com/token',
                    'jwks_uri' => 'https://oidc.example.com/keys',
                ]),
            ];
        };
        add_filter('pre_http_request', $answer, 10, 3);
        delete_transient('_wppack_oidc_discovery_' . md5($discoveryUrl));

        try {
            $provider = new GenericOidcProvider(
                new OAuthConfiguration(clientId: 'c', clientSecret: 's', redirectUri: 'https://example.com/cb', discoveryUrl: $discoveryUrl),
                discovery: new OidcDiscovery(new HttpClient(), new TransientManager()),
            );
            self::assertSame(0, $requests, 'building the provider makes no request');

            self::assertStringStartsWith('https://oidc.example.com/auth?', $provider->getAuthorizationUrl('s', 'n'));
            self::assertSame('https://oidc.example.com/token', $provider->getTokenEndpoint());
            self::assertSame('https://oidc.example.com/keys', $provider->getJwksUri());
            self::assertSame('https://oidc.example.com', $provider->getIssuer());
            self::assertSame(1, $requests);
        } finally {
            remove_filter('pre_http_request', $answer, 10);
            delete_transient('_wppack_oidc_discovery_' . md5($discoveryUrl));
        }
    }

    #[Test]
    public function getAuthorizationUrlBuildsCorrectUrl(): void
    {
        $provider = new GenericOidcProvider($this->configuration);

        $url = $provider->getAuthorizationUrl('test-state', 'test-nonce');
        $parsed = parse_url($url);
        parse_str($parsed['query'], $params);

        self::assertSame('https', $parsed['scheme']);
        self::assertSame('idp.example.com', $parsed['host']);
        self::assertSame('/authorize', $parsed['path']);
        self::assertSame('test-client-id', $params['client_id']);
        self::assertSame('https://example.com/callback', $params['redirect_uri']);
        self::assertSame('code', $params['response_type']);
        self::assertSame('openid profile email', $params['scope']);
        self::assertSame('test-state', $params['state']);
        self::assertSame('test-nonce', $params['nonce']);
        self::assertArrayNotHasKey('code_challenge', $params);
    }

    #[Test]
    public function getAuthorizationUrlWithPkce(): void
    {
        $provider = new GenericOidcProvider($this->configuration);

        $url = $provider->getAuthorizationUrl('state', 'nonce', 'challenge123', 'S256');
        $parsed = parse_url($url);
        parse_str($parsed['query'], $params);

        self::assertSame('challenge123', $params['code_challenge']);
        self::assertSame('S256', $params['code_challenge_method']);
    }

    #[Test]
    public function endpointGettersFromConfiguration(): void
    {
        $provider = new GenericOidcProvider($this->configuration);

        self::assertSame('https://idp.example.com/token', $provider->getTokenEndpoint());
        self::assertSame('https://idp.example.com/userinfo', $provider->getUserInfoEndpoint());
        self::assertSame('https://idp.example.com/.well-known/jwks.json', $provider->getJwksUri());
        self::assertSame('https://idp.example.com', $provider->getIssuer());
        self::assertSame('https://idp.example.com/logout', $provider->getEndSessionEndpoint());
    }

    #[Test]
    public function endpointGettersFromDiscoveryDocumentOverride(): void
    {
        $discoveryDocument = new DiscoveryDocument(
            issuer: 'https://discovered.example.com',
            authorizationEndpoint: 'https://discovered.example.com/authorize',
            tokenEndpoint: 'https://discovered.example.com/token',
            userinfoEndpoint: 'https://discovered.example.com/userinfo',
            jwksUri: 'https://discovered.example.com/jwks',
            endSessionEndpoint: 'https://discovered.example.com/logout',
        );

        $provider = new GenericOidcProvider($this->configuration, $discoveryDocument);

        self::assertSame('https://discovered.example.com/token', $provider->getTokenEndpoint());
        self::assertSame('https://discovered.example.com/userinfo', $provider->getUserInfoEndpoint());
        self::assertSame('https://discovered.example.com/jwks', $provider->getJwksUri());
        self::assertSame('https://discovered.example.com', $provider->getIssuer());
        self::assertSame('https://discovered.example.com/logout', $provider->getEndSessionEndpoint());
    }

    #[Test]
    public function setDiscoveryDocumentOverridesConfiguration(): void
    {
        $provider = new GenericOidcProvider($this->configuration);

        self::assertSame('https://idp.example.com/token', $provider->getTokenEndpoint());

        $discoveryDocument = new DiscoveryDocument(
            issuer: 'https://discovered.example.com',
            authorizationEndpoint: 'https://discovered.example.com/authorize',
            tokenEndpoint: 'https://discovered.example.com/token',
        );

        $provider->setDiscoveryDocument($discoveryDocument);

        self::assertSame('https://discovered.example.com/token', $provider->getTokenEndpoint());
    }

    #[Test]
    public function authorizationUrlUsesDiscoveryEndpoint(): void
    {
        $discoveryDocument = new DiscoveryDocument(
            issuer: 'https://discovered.example.com',
            authorizationEndpoint: 'https://discovered.example.com/auth',
            tokenEndpoint: 'https://discovered.example.com/token',
        );

        $provider = new GenericOidcProvider($this->configuration, $discoveryDocument);

        $url = $provider->getAuthorizationUrl('state', 'nonce');
        self::assertStringStartsWith('https://discovered.example.com/auth?', $url);
    }

    #[Test]
    public function normalizeUserInfoPassesThrough(): void
    {
        $provider = new GenericOidcProvider($this->configuration);
        $data = ['sub' => '123', 'name' => 'Test User', 'email' => 'test@example.com'];

        self::assertSame($data, $provider->normalizeUserInfo($data));
    }

    #[Test]
    public function supportsOidcReturnsTrue(): void
    {
        $provider = new GenericOidcProvider($this->configuration);

        self::assertTrue($provider->supportsOidc());
    }

    #[Test]
    public function definitionReturnsGenericOidcMetadata(): void
    {
        $def = GenericOidcProvider::definition();

        self::assertSame('oidc', $def->type);
        self::assertSame('OIDC', $def->label);
        self::assertTrue($def->oidc);
        self::assertContains('discovery_url', $def->requiredFields);
    }

    #[Test]
    public function validateClaimsIsNoop(): void
    {
        $provider = new GenericOidcProvider($this->configuration);

        $this->expectNotToPerformAssertions();
        $provider->validateClaims([]);
    }

    #[Test]
    public function getAuthorizationUrlThrowsWhenEndpointIsNotConfigured(): void
    {
        $bareConfig = new OAuthConfiguration(
            clientId: 'id',
            clientSecret: 'secret',
            redirectUri: 'https://example.com/callback',
        );
        $provider = new GenericOidcProvider($bareConfig);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Authorization endpoint is not configured');

        $provider->getAuthorizationUrl('s', 'n');
    }

    #[Test]
    public function getTokenEndpointThrowsWhenNotConfigured(): void
    {
        $bareConfig = new OAuthConfiguration(
            clientId: 'id',
            clientSecret: 'secret',
            redirectUri: 'https://example.com/callback',
        );
        $provider = new GenericOidcProvider($bareConfig);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Token endpoint is not configured');

        $provider->getTokenEndpoint();
    }
}
