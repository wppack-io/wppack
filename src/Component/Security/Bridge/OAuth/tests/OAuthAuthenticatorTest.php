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

namespace WPPack\Component\Security\Bridge\OAuth\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Authentication\Passport\Badge\AccountLinkBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Bridge\OAuth\Badge\OAuthTokenBadge;
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\Multisite\CrossSiteRedirector;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthenticator;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderInterface;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Security\Bridge\OAuth\State\StoredState;
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;
use WPPack\Component\Security\Bridge\OAuth\Token\JwksProvider;
use WPPack\Component\Security\Bridge\OAuth\Token\OAuthTokenSet;
use WPPack\Component\Security\Bridge\OAuth\Token\TokenExchanger;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Transient\SiteTransientManager;
use WPPack\Component\Transient\TransientManager;
use WPPack\Component\User\UserRepository;

#[CoversClass(OAuthAuthenticator::class)]
final class OAuthAuthenticatorTest extends TestCase
{
    private ProviderInterface $provider;
    private OAuthStateStore $stateStore;
    private OAuthUserResolverInterface $userResolver;
    private EventDispatcherInterface $eventDispatcher;

    /** @var array{body: string, headers: array<string, string>, response: array{code: int, message: string}}|null */
    private ?array $mockResponse = null;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(ProviderInterface::class);
        $this->stateStore = new OAuthStateStore();
        $this->userResolver = $this->createMock(OAuthUserResolverInterface::class);
        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);

        add_filter('pre_http_request', [$this, 'mockHttpResponse'], 10, 3);
    }

    protected function tearDown(): void
    {
        remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
        $this->mockResponse = null;
        wp_set_current_user(0);
    }

    /**
     * @param false|array<string, mixed> $response
     * @param array<string, mixed> $parsedArgs
     */
    public function mockHttpResponse(mixed $response, array $parsedArgs, string $url): mixed
    {
        if ($this->mockResponse !== null) {
            return $this->mockResponse;
        }

        return $response;
    }

    private const BROWSER = 'abababababababababababababababababababababababababababababababab';

    private static function binding(): string
    {
        return hash('sha256', self::BROWSER);
    }

    private function createConfiguration(): OAuthConfiguration
    {
        return new OAuthConfiguration(
            clientId: 'test-client-id',
            clientSecret: 'test-client-secret',
            redirectUri: 'https://example.com/oauth/callback',
        );
    }

    private function createAuthenticator(
        string $callbackPath = '/oauth/callback',
        string $verifyPath = '/oauth/verify',
        ?CrossSiteRedirector $crossSiteRedirector = null,
        ?IdTokenValidator $idTokenValidator = null,
        ?JwksProvider $jwksProvider = null,
        ?HttpClient $httpClient = null,
    ): OAuthAuthenticator {
        return new OAuthAuthenticator(
            $this->provider,
            $this->createConfiguration(),
            $this->stateStore,
            new TokenExchanger(new HttpClient()),
            $this->userResolver,
            $this->eventDispatcher,
            new BlogContext(),
            new UserRepository(),
            $callbackPath,
            $idTokenValidator,
            $jwksProvider,
            $crossSiteRedirector,
            $httpClient,
            $verifyPath,
        );
    }

    private function storeState(string $stateKey, ?string $codeVerifier = null, ?string $returnTo = null): StoredState
    {
        $state = StoredState::create('test-nonce', $codeVerifier, $returnTo, self::binding());
        $this->stateStore->store($stateKey, $state);

        return $state;
    }

    #[Test]
    public function supportsWithValidGetCallback(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => 'random-state'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        self::assertTrue($authenticator->supports($request));
    }

    #[Test]
    public function supportsWithPostCrossSiteToken(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => 'cross-site-token'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        self::assertTrue($authenticator->supports($request));
    }

    #[Test]
    public function supportsReturnsFalseForWrongPath(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => 'random-state'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/login'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsReturnsFalseForGetWithoutCode(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['state' => 'random-state'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsReturnsFalseForGetWithoutState(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsWithCustomPaths(): void
    {
        $authenticator = $this->createAuthenticator(
            callbackPath: '/wp/oauth/callback',
            verifyPath: '/wp/oauth/verify',
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => 'random-state'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/wp/oauth/callback'],
        );

        self::assertTrue($authenticator->supports($request));
    }

    #[Test]
    public function authenticateWithErrorResponse(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['error' => 'access_denied', 'error_description' => 'User denied'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateWithErrorDoesNotLeakDetails(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['error' => 'invalid_grant', 'error_description' => 'Authorization code expired'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        try {
            $authenticator->authenticate($request);
            self::fail('Expected AuthenticationException was not thrown.');
        } catch (AuthenticationException $e) {
            self::assertStringNotContainsString('invalid_grant', $e->getMessage());
            self::assertStringNotContainsString('expired', $e->getMessage());
        }
    }

    #[Test]
    public function authenticateWithInvalidState(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => 'invalid-state'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateCrossSiteWithoutRedirector(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => 'some-token'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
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
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $exception = new AuthenticationException('OAuth authentication failed');

        $response = $authenticator->onAuthenticationFailure($request, $exception);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('oauth_error=1', $response->url);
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
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function authenticateCrossSiteWithValidToken(): void
    {
        $user = get_user_by('id', 1);

        if (!$user instanceof \WP_User) {
            self::markTestSkipped('No user with ID 1 found in test database.');
        }

        $token = 'test-crosssite-auth-token';
        $timestamp = time();
        $payload = $user->ID . '|' . $timestamp . '|' . self::binding() . '|' . $token;
        $hmac = wp_hash($payload);

        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $user->ID,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );

        $crossSiteRedirector = new CrossSiteRedirector(
            new BlogContext(),
            new SiteRepository(),
            new SiteTransientManager(),
            allowedHosts: ['example.com'],
            verifyPath: '/oauth/verify',
        );

        $authenticator = $this->createAuthenticator(
            crossSiteRedirector: $crossSiteRedirector,
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => $token],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);
        self::assertSame($user->ID, $passport->getUser()->ID);
    }

    #[Test]
    public function supportsReturnsFalseForPostWithoutToken(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['other_param' => 'value'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function supportsReturnsFalseForDeleteMethod(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => 'random-state'],
            server: ['REQUEST_METHOD' => 'DELETE', 'REQUEST_URI' => '/oauth/callback'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function authenticateWithEmptyCode(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => '', 'state' => 'some-state'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateWithEmptyState(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => ''],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function onAuthenticationSuccessIgnoresNonSameOriginReturnTo(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['returnTo' => 'https://evil.example.com/phishing'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringNotContainsString('evil.example.com', $response->url);
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function authenticateNonOidcFlowWithUserInfo(): void
    {
        $stateKey = 'test-state-non-oidc';
        $this->storeState($stateKey);

        $user = $this->createMock(\WP_User::class);
        $user->ID = 42;
        $user->roles = ['subscriber'];

        $this->provider->method('getTokenEndpoint')->willReturn('https://github.com/login/oauth/access_token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn('https://api.github.com/user');
        $this->provider->method('normalizeUserInfo')->willReturnCallback(static function (array $data): array {
            $normalized = [];
            if (isset($data['id'])) {
                $normalized['sub'] = (string) $data['id'];
            }
            if (isset($data['email'])) {
                $normalized['email'] = $data['email'];
            }

            return $normalized;
        });

        $this->userResolver->method('resolveUser')->willReturn($user);

        // Mock token exchange response
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'gho_test_access_token',
                'token_type' => 'Bearer',
            ]),
        ];

        $httpClient = new HttpClient();

        $authenticator = $this->createAuthenticator(
            httpClient: $httpClient,
        );

        // First request will be token exchange, second will be userinfo
        // We need to handle both; after the token exchange the userinfo call happens
        $callCount = 0;
        remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
        add_filter('pre_http_request', function ($response, $parsedArgs, $url) use (&$callCount) {
            $callCount++;
            if ($callCount === 1) {
                // Token exchange
                return [
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'headers' => ['content-type' => 'application/json'],
                    'body' => json_encode([
                        'access_token' => 'gho_test_access_token',
                        'token_type' => 'Bearer',
                    ]),
                ];
            }

            // Userinfo
            return [
                'response' => ['code' => 200, 'message' => 'OK'],
                'headers' => ['content-type' => 'application/json'],
                'body' => json_encode([
                    'id' => 12345,
                    'login' => 'testuser',
                    'email' => 'test@example.com',
                ]),
            ];
        }, 10, 3);

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);
        self::assertTrue($passport->hasBadge(OAuthTokenBadge::class));

        remove_all_filters('pre_http_request');
    }

    /**
     * A non-OIDC provider (GitHub-like) whose token and userinfo endpoints
     * answer through pre_http_request; $tokenStatus is the token endpoint's.
     */
    private function userInfoFlow(int $tokenStatus = 200): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 42;
        $user->roles = ['subscriber'];

        $this->provider->method('getTokenEndpoint')->willReturn('https://github.com/login/oauth/access_token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn('https://api.github.com/user');
        $this->provider->method('normalizeUserInfo')->willReturnCallback(
            static fn(array $data): array => ['sub' => (string) $data['id']],
        );
        $this->userResolver->method('resolveUser')->willReturn($user);

        remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
        add_filter('pre_http_request', static function ($response, $parsedArgs, $url) use ($tokenStatus) {
            $token = str_contains((string) $url, 'access_token');

            return [
                'response' => ['code' => $token ? $tokenStatus : 200, 'message' => ''],
                'headers' => ['content-type' => 'application/json'],
                'body' => (string) json_encode($token ? ['access_token' => 'gho', 'token_type' => 'Bearer'] : ['id' => 12345]),
            ];
        }, 10, 3);
    }

    /**
     * @param array<string, string> $cookies
     */
    private static function callbackRequest(string $state, array $cookies = [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER], string $method = 'GET'): Request
    {
        $params = ['code' => 'auth-code', 'state' => $state];

        return new Request(
            query: $method === 'GET' ? $params : [],
            post: $method === 'POST' ? $params : [],
            cookies: $cookies,
            server: ['REQUEST_METHOD' => $method, 'REQUEST_URI' => '/oauth/callback'],
        );
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function anotherBrowserProvider(): iterable
    {
        yield 'no binding cookie' => [[]];
        yield 'another binding cookie' => [[OAuthEntryPoint::BINDING_COOKIE_NAME => str_repeat('cd', 32)]];
        yield 'a malformed cookie' => [[OAuthEntryPoint::BINDING_COOKIE_NAME => 'x']];
    }

    #[Test]
    #[DataProvider('anotherBrowserProvider')]
    public function aCallbackCompletesOnlyInTheBrowserThatStartedTheLogin(array $cookies): void
    {
        $this->storeState('state-other-browser');
        $this->userInfoFlow();

        try {
            $this->createAuthenticator(httpClient: new HttpClient())->authenticate(self::callbackRequest('state-other-browser', $cookies));
            self::fail('Login CSRF: the callback was accepted in another browser.');
        } catch (AuthenticationException) {
            $this->addToAssertionCount(1);
        } finally {
            remove_all_filters('pre_http_request');
        }
    }

    #[Test]
    public function aFormPostCallbackIsSupported(): void
    {
        $this->storeState('state-form-post');
        $this->userInfoFlow();
        $authenticator = $this->createAuthenticator(httpClient: new HttpClient());
        $request = self::callbackRequest('state-form-post', method: 'POST');

        try {
            self::assertTrue($authenticator->supports($request));
            self::assertInstanceOf(SelfValidatingPassport::class, $authenticator->authenticate($request));
        } finally {
            remove_all_filters('pre_http_request');
        }
    }

    #[Test]
    public function aFailingTokenEndpointFailsTheLogin(): void
    {
        $this->storeState('state-token-500');
        $this->userInfoFlow(tokenStatus: 500);

        try {
            // A runtime error: AuthenticationManager makes it a failed login
            $this->expectException(\RuntimeException::class);
            $this->createAuthenticator(httpClient: new HttpClient())->authenticate(self::callbackRequest('state-token-500'));
        } finally {
            remove_all_filters('pre_http_request');
        }
    }

    #[Test]
    public function aLoginReturnsToTheUrlKeptWithItsState(): void
    {
        $returnTo = home_url('/wp-admin/edit.php');
        $this->storeState('state-return-to', returnTo: $returnTo);
        $this->userInfoFlow();
        $authenticator = $this->createAuthenticator(httpClient: new HttpClient());
        $request = self::callbackRequest('state-return-to');

        try {
            $passport = $authenticator->authenticate($request);
            $response = $authenticator->onAuthenticationSuccess($request, new PostAuthenticationToken($passport->getUser(), ['subscriber']));
        } finally {
            remove_all_filters('pre_http_request');
        }

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame($returnTo, $response->url);
    }

    #[Test]
    public function aLinkBindsTheAccountToTheUserWhoStartedIt(): void
    {
        $linker = new \WP_User();
        $linker->ID = 7;
        $linker->roles = ['subscriber'];
        $returnTo = admin_url('profile.php');
        $this->stateStore->store('state-link', StoredState::create('test-nonce', null, $returnTo, self::binding(), linkUserId: 1));
        $this->userInfoFlow();
        $this->userResolver->expects(self::once())->method('linkUser')
            ->with(self::callback(static fn(\WP_User $u): bool => $u->ID === 1), '12345')
            ->willReturnArgument(0);
        $authenticator = $this->createAuthenticator(httpClient: new HttpClient());
        $request = self::callbackRequest('state-link');
        $logins = did_action('wppack_oauth_authenticated');
        wp_set_current_user(1);

        try {
            $passport = $authenticator->authenticate($request);
            $user = $passport->getUser();
            $response = $authenticator->onAuthenticationSuccess($request, new PostAuthenticationToken($user, ['subscriber']));
        } finally {
            remove_all_filters('pre_http_request');
        }

        self::assertSame(1, $user->ID);
        self::assertTrue($passport->hasBadge(AccountLinkBadge::class), 'a link is not a login');
        self::assertSame($logins, did_action('wppack_oauth_authenticated'), 'nor is it heard as one');
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('oauth_linked', '1', $returnTo), $response->url);
    }

    #[Test]
    public function aFailedLinkReturnsToWhereItStarted(): void
    {
        $returnTo = admin_url('profile.php');
        $this->stateStore->store('state-link-fail', StoredState::create('test-nonce', null, $returnTo, self::binding(), linkUserId: 1));
        $this->userInfoFlow();
        $this->userResolver->method('linkUser')->willThrowException(new AuthenticationException('linked to another user'));
        $authenticator = $this->createAuthenticator(httpClient: new HttpClient());
        $request = self::callbackRequest('state-link-fail');
        wp_set_current_user(1);

        try {
            $authenticator->authenticate($request)->getUser();
            self::fail('The link should fail.');
        } catch (AuthenticationException $e) {
            $response = $authenticator->onAuthenticationFailure($request, $e);
        } finally {
            remove_all_filters('pre_http_request');
        }

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('oauth_link_error', '1', $returnTo), $response->url);
    }

    #[Test]
    public function aLinkDoesNotCompleteOnceTheUserLoggedOut(): void
    {
        // Left at the provider, then someone else signs in there in this browser
        $returnTo = admin_url('profile.php');
        $this->stateStore->store('state-link-out', StoredState::create('test-nonce', null, $returnTo, self::binding(), linkUserId: 1));
        $this->userResolver->expects(self::never())->method('linkUser');
        $authenticator = $this->createAuthenticator(httpClient: new HttpClient());
        $request = self::callbackRequest('state-link-out');

        try {
            $authenticator->authenticate($request);
            self::fail('The link completed for a visitor.');
        } catch (AuthenticationException $e) {
            self::assertStringContainsString('no longer logged in', $e->getMessage());
            $response = $authenticator->onAuthenticationFailure($request, $e);
        }

        self::assertSame(add_query_arg('oauth_link_error', '1', $returnTo), $response->url);
    }

    #[Test]
    public function aLinkCancelledAtTheProviderReturnsToWhereItStarted(): void
    {
        $returnTo = admin_url('profile.php');
        $this->stateStore->store('state-link-cancel', StoredState::create('test-nonce', null, $returnTo, self::binding(), linkUserId: 1));
        $authenticator = $this->createAuthenticator();
        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['error' => 'access_denied', 'state' => 'state-link-cancel'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        try {
            $authenticator->authenticate($request);
            self::fail('A cancelled link fails.');
        } catch (AuthenticationException $e) {
            $response = $authenticator->onAuthenticationFailure($request, $e);
        }

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('oauth_link_error', '1', $returnTo), $response->url);
        self::assertNull($this->stateStore->retrieve('state-link-cancel'), 'the state is used up');
    }

    #[Test]
    public function authenticateOidcFlowWithIdToken(): void
    {
        $stateKey = 'test-state-oidc';
        $this->storeState($stateKey);

        $user = $this->createMock(\WP_User::class);
        $user->ID = 42;
        $user->roles = ['subscriber'];

        $this->provider->method('getTokenEndpoint')->willReturn('https://accounts.google.com/o/oauth2/token');
        $this->provider->method('supportsOidc')->willReturn(true);
        $this->provider->method('getJwksUri')->willReturn('https://www.googleapis.com/oauth2/v3/certs');
        $this->provider->method('getIssuer')->willReturn('https://accounts.google.com');

        $this->userResolver->method('resolveUser')->willReturn($user);

        // Generate a real RSA key pair and valid JWT for the OIDC test
        $resource = openssl_pkey_new([
            'digest_alg' => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => \OPENSSL_KEYTYPE_RSA,
        ]);
        \assert($resource instanceof \OpenSSLAsymmetricKey);

        $details = openssl_pkey_get_details($resource);
        \assert(\is_array($details));

        $kid = 'test-key-1';
        $nonce = 'test-nonce';
        $jwks = [
            [
                'kty' => 'RSA',
                'kid' => $kid,
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
                'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
            ],
        ];

        $idTokenPayload = [
            'iss' => 'https://accounts.google.com',
            'aud' => 'test-client-id',
            'sub' => 'google-user-123',
            'exp' => time() + 3600,
            'iat' => time() - 10,
            'nonce' => $nonce,
        ];
        $idToken = \Firebase\JWT\JWT::encode($idTokenPayload, $resource, 'RS256', $kid);

        // Create real IdTokenValidator
        $idTokenValidator = new IdTokenValidator();

        // Create a JwksProvider that returns our test keys via transient cache
        $jwksCacheKey = '_wppack_oauth_jwks_' . md5('https://www.googleapis.com/oauth2/v3/certs');
        set_transient($jwksCacheKey, $jwks, 3600);
        $jwksProvider = new JwksProvider(new HttpClient(), new TransientManager());

        // We need to override the stored state nonce to match
        // Store state with the correct nonce
        $stateKey2 = 'test-state-oidc-real';
        $state = StoredState::create($nonce, null, null, self::binding());
        $this->stateStore->store($stateKey2, $state);

        // Mock token exchange (returns id_token)
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'ya29_test',
                'token_type' => 'Bearer',
                'id_token' => $idToken,
            ]),
        ];

        $authenticator = $this->createAuthenticator(
            idTokenValidator: $idTokenValidator,
            jwksProvider: $jwksProvider,
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey2],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);
        self::assertTrue($passport->hasBadge(OAuthTokenBadge::class));

        $badge = $passport->getBadge(UserBadge::class);
        self::assertInstanceOf(UserBadge::class, $badge);
        self::assertSame('google-user-123', $badge->getUserIdentifier());

        // Clean up
        delete_transient($jwksCacheKey);
    }

    #[Test]
    public function authenticateOidcThrowsWhenMissingValidator(): void
    {
        $stateKey = 'test-state-no-validator';
        $this->storeState($stateKey);

        $this->provider->method('getTokenEndpoint')->willReturn('https://accounts.google.com/o/oauth2/token');
        $this->provider->method('supportsOidc')->willReturn(true);

        // Mock token exchange (returns id_token)
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'ya29_test',
                'token_type' => 'Bearer',
                'id_token' => 'eyJ.test.id_token',
            ]),
        ];

        // No idTokenValidator or jwksProvider provided
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateNonOidcThrowsForNonHttpsUserInfoEndpoint(): void
    {
        $stateKey = 'test-state-http-userinfo';
        $this->storeState($stateKey);

        $this->provider->method('getTokenEndpoint')->willReturn('https://github.com/login/oauth/access_token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn('http://api.github.com/user');

        // Mock token exchange (no id_token)
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'gho_test',
                'token_type' => 'Bearer',
            ]),
        ];

        $authenticator = $this->createAuthenticator(
            httpClient: new HttpClient(),
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateNonOidcThrowsWhenSubjectIsEmpty(): void
    {
        $stateKey = 'test-state-empty-sub';
        $this->storeState($stateKey);

        $this->provider->method('getTokenEndpoint')->willReturn('https://github.com/login/oauth/access_token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn(null);

        // Mock token exchange (no id_token)
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'gho_test',
                'token_type' => 'Bearer',
            ]),
        ];

        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateCrossSiteWithInvalidToken(): void
    {
        $crossSiteRedirector = new CrossSiteRedirector(
            new BlogContext(),
            new SiteRepository(),
            new SiteTransientManager(),
            allowedHosts: ['example.com'],
            verifyPath: '/oauth/verify',
        );

        $authenticator = $this->createAuthenticator(
            crossSiteRedirector: $crossSiteRedirector,
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => 'invalid-token-xyz'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateCrossSiteWithNonExistentUser(): void
    {
        $token = 'test-crosssite-nonexistent-user-token';
        $userId = 999999;
        $timestamp = time();
        $payload = $userId . '|' . $timestamp . '|' . $token;
        $hmac = wp_hash($payload);

        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );

        $crossSiteRedirector = new CrossSiteRedirector(
            new BlogContext(),
            new SiteRepository(),
            new SiteTransientManager(),
            allowedHosts: ['example.com'],
            verifyPath: '/oauth/verify',
        );

        $authenticator = $this->createAuthenticator(
            crossSiteRedirector: $crossSiteRedirector,
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => $token],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    /**
     * A link that started on another site of the network is saved there,
     * once the browser that started it presents the cross-site token.
     */
    private function storeCrossSiteLink(string $token): void
    {
        $timestamp = time();
        $link = ['subject' => 'subject-1', 'claims' => ['email' => 'user@example.com']];

        set_site_transient('_wppack_oauth_xsite_' . hash('sha256', $token), [
            'user_id' => 1,
            'hmac' => wp_hash('1|' . $timestamp . '|' . self::binding() . '|' . $token . '|' . json_encode($link)),
            'created_at' => $timestamp,
            'browser_binding' => self::binding(),
            'link' => $link,
        ], 120);
    }

    private function crossSiteAuthenticator(): OAuthAuthenticator
    {
        return $this->createAuthenticator(crossSiteRedirector: new CrossSiteRedirector(
            new BlogContext(),
            new SiteRepository(),
            new SiteTransientManager(),
            allowedHosts: ['example.com'],
            verifyPath: '/oauth/verify',
        ));
    }

    #[Test]
    public function aCrossSiteLinkIsSavedWhereTheBrowserIsChecked(): void
    {
        $this->storeCrossSiteLink('xsite-link');
        $this->userResolver->expects(self::never())->method('resolveUser');
        $this->userResolver->expects(self::once())->method('linkUser')
            ->with(self::callback(static fn(\WP_User $u): bool => $u->ID === 1), 'subject-1', ['email' => 'user@example.com'])
            ->willReturnArgument(0);
        $authenticator = $this->crossSiteAuthenticator();
        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => 'xsite-link', 'returnTo' => admin_url('profile.php')],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $passport = $authenticator->authenticate($request);
        $user = $passport->getUser();
        $response = $authenticator->onAuthenticationSuccess($request, new PostAuthenticationToken($user, ['administrator']));

        self::assertSame(1, $user->ID);
        self::assertTrue($passport->hasBadge(AccountLinkBadge::class));
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('oauth_linked', '1', admin_url('profile.php')), $response->url);
    }

    #[Test]
    public function aCrossSiteLinkFromAnotherBrowserLinksNothing(): void
    {
        $this->storeCrossSiteLink('xsite-link-other');
        $this->userResolver->expects(self::never())->method('linkUser');
        $authenticator = $this->crossSiteAuthenticator();

        $this->expectException(AuthenticationException::class);

        $authenticator->authenticate(new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => str_repeat('cd', 32)],
            post: ['_wppack_oauth_token' => 'xsite-link-other'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        ));
    }

    #[Test]
    public function onAuthenticationSuccessWithSameOriginReturnTo(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        $siteUrl = home_url('/custom-page');

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['returnTo' => $siteUrl],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    #[Test]
    public function onAuthenticationSuccessWithInvalidReturnToUrl(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['subscriber'];

        $token = new PostAuthenticationToken($user, ['subscriber']);

        $authenticator = $this->createAuthenticator();

        // returnTo with no host
        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['returnTo' => '/relative/path'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        // Should fall back to admin_url()
        self::assertStringContainsString('/wp-admin', $response->url);
    }

    #[Test]
    public function authenticateNonOidcWithNullUserInfoEndpoint(): void
    {
        $stateKey = 'test-state-null-userinfo';
        $this->storeState($stateKey);

        $this->provider->method('getTokenEndpoint')->willReturn('https://custom.example.com/token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn(null);

        // Mock token exchange (no id_token)
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'test_access_token',
                'token_type' => 'Bearer',
            ]),
        ];

        $authenticator = $this->createAuthenticator(
            httpClient: new HttpClient(),
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        // No userinfo endpoint + no id_token => subject will be empty => exception
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateNonOidcWithoutHttpClient(): void
    {
        $stateKey = 'test-state-no-http-client';
        $this->storeState($stateKey);

        $this->provider->method('getTokenEndpoint')->willReturn('https://custom.example.com/token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn('https://api.example.com/userinfo');

        // Mock token exchange (no id_token)
        $this->mockResponse = [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => ['content-type' => 'application/json'],
            'body' => json_encode([
                'access_token' => 'test_access_token',
                'token_type' => 'Bearer',
            ]),
        ];

        // No httpClient provided => userinfo won't be fetched => empty subject
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateErrorWithOnlyErrorParam(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['error' => 'server_error'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('OAuth authentication failed.');

        $authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateNonOidcWithCrossSiteRedirectorButSameHost(): void
    {
        $stateKey = 'test-state-xsite-same';
        // Store state with a returnTo that is the same host (needsRedirect returns false)
        $this->storeState($stateKey, null, site_url('/dashboard'));

        $user = $this->createMock(\WP_User::class);
        $user->ID = 42;
        $user->roles = ['subscriber'];

        $this->provider->method('getTokenEndpoint')->willReturn('https://github.com/login/oauth/access_token');
        $this->provider->method('supportsOidc')->willReturn(false);
        $this->provider->method('getUserInfoEndpoint')->willReturn('https://api.github.com/user');
        $this->provider->method('normalizeUserInfo')->willReturnCallback(static function (array $data): array {
            return ['sub' => (string) ($data['id'] ?? '')];
        });

        $this->userResolver->method('resolveUser')->willReturn($user);

        $callCount = 0;
        remove_filter('pre_http_request', [$this, 'mockHttpResponse'], 10);
        add_filter('pre_http_request', function ($response, $parsedArgs, $url) use (&$callCount) {
            $callCount++;
            if ($callCount === 1) {
                return [
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'headers' => ['content-type' => 'application/json'],
                    'body' => json_encode([
                        'access_token' => 'gho_test',
                        'token_type' => 'Bearer',
                    ]),
                ];
            }

            return [
                'response' => ['code' => 200, 'message' => 'OK'],
                'headers' => ['content-type' => 'application/json'],
                'body' => json_encode(['id' => 12345]),
            ];
        }, 10, 3);

        $crossSiteRedirector = new CrossSiteRedirector(
            new BlogContext(),
            new SiteRepository(),
            new SiteTransientManager(),
            allowedHosts: ['example.com'],
            verifyPath: '/oauth/verify',
        );

        $authenticator = $this->createAuthenticator(
            httpClient: new HttpClient(),
            crossSiteRedirector: $crossSiteRedirector,
        );

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            query: ['code' => 'auth-code', 'state' => $stateKey],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/oauth/callback'],
        );

        $passport = $authenticator->authenticate($request);

        self::assertInstanceOf(SelfValidatingPassport::class, $passport);

        remove_all_filters('pre_http_request');
    }

    #[Test]
    public function supportsReturnsFalseForPostTokenWithWrongPath(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: ['_wppack_oauth_token' => 'some-token'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/wrong/path'],
        );

        self::assertFalse($authenticator->supports($request));
    }

    #[Test]
    public function onAuthenticationSuccessWithoutReturnTo(): void
    {
        $user = $this->createMock(\WP_User::class);
        $user->ID = 1;
        $user->roles = ['editor'];

        $token = new PostAuthenticationToken($user, ['editor']);

        $authenticator = $this->createAuthenticator();

        // No returnTo in POST
        $request = new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => self::BROWSER],
            post: [],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );

        $response = $authenticator->onAuthenticationSuccess($request, $token);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('/wp-admin', $response->url);
    }
}
