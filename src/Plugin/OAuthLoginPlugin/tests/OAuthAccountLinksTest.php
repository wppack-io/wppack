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

namespace WPPack\Plugin\OAuthLoginPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\User\UserRepository;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\OAuthLoginConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\ProviderConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\OAuthAccountLinks;

#[CoversClass(OAuthAccountLinks::class)]
final class OAuthAccountLinksTest extends TestCase
{
    private int $userId = 0;

    protected function setUp(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'oauth_links_' . uniqid(),
            'user_email' => 'oauth_links_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);
        $this->userId = $userId;
        wp_set_current_user($userId);
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        is_multisite() ? wpmu_delete_user($this->userId) : wp_delete_user($this->userId);
    }

    private function links(Request $request, bool $ssoOnly = false): OAuthAccountLinks
    {
        $google = new ProviderConfiguration(name: 'google', type: 'google', clientId: 'id', clientSecret: 'secret', label: 'Google');
        $github = new ProviderConfiguration(name: 'github', type: 'github', clientId: 'id', clientSecret: 'secret', label: 'GitHub', linkExistingUsers: ExistingUserLinking::Never);

        return new OAuthAccountLinks(
            [$google, $github],
            new OAuthLoginConfiguration(providers: ['google' => $google, 'github' => $github], ssoOnly: $ssoOnly),
            new UserRepository(),
            $request,
        );
    }

    #[Test]
    public function loggingOutForgetsTheBrowser(): void
    {
        // A link left at the IdP must not complete for whoever signs in next
        $written = [];
        $binding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME, static function (string $name, string $value, array $options) use (&$written): void {
            $written[$name] = [$value, $options['expires']];
        }, true);
        $links = new OAuthAccountLinks([], new OAuthLoginConfiguration(providers: []), new UserRepository(), new Request(), $binding);

        $links->forgetBrowser();

        self::assertSame([OAuthEntryPoint::BINDING_COOKIE_NAME => ['', 1]], $written);
    }

    #[Test]
    public function theBrowserIsForgottenBeforeASamlSingleLogoutLeaves(): void
    {
        $listener = (new \ReflectionMethod(OAuthAccountLinks::class, 'forgetBrowser'))->getAttributes(AsEventListener::class)[0]->newInstance();

        // With the SAML plugin too, its single logout (priority 5) exits
        self::assertLessThan(5, $listener->priority);
    }

    #[Test]
    public function theProfileOffersALinkOrAnUnlinkPerProvider(): void
    {
        update_user_meta($this->userId, '_wppack_oauth_sub_github', 'gh-123');

        ob_start();
        $this->links(Request::create(admin_url('profile.php')))->render(new WordPressEvent('show_user_profile', [get_userdata($this->userId)]));
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Linked Accounts', $html);
        $link = esc_url(add_query_arg([
            'link' => '1',
            'return_to' => admin_url('profile.php'),
            '_wpnonce' => wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION),
        ], home_url('/oauth/google/authorize')));
        self::assertStringContainsString($link, $html, 'Google is not linked, so it offers a link');
        self::assertStringContainsString('action=wppack_oauth_unlink&#038;provider=github', $html, 'GitHub is linked, so it offers an unlink');
        self::assertStringNotContainsString('provider=google', $html);
    }

    #[Test]
    public function onAnSsoOnlySiteTheOnlyWayToLogInIsNotOfferedForUnlinking(): void
    {
        update_user_meta($this->userId, '_wppack_oauth_sub_github', 'gh-123');

        ob_start();
        $this->links(Request::create(admin_url('profile.php')), ssoOnly: true)->render(new WordPressEvent('show_user_profile', [get_userdata($this->userId)]));
        $html = (string) ob_get_clean();

        // GitHub logins never link existing users, and nothing else is linked
        self::assertStringContainsString('cannot be unlinked', $html);
        self::assertStringNotContainsString('provider=github', $html);
    }

    #[Test]
    public function anotherLinkedAccountKeepsTheWayIn(): void
    {
        update_user_meta($this->userId, '_wppack_oauth_sub_github', 'gh-123');
        update_user_meta($this->userId, '_wppack_oauth_sub_google', 'g-123');

        ob_start();
        $this->links(Request::create(admin_url('profile.php')), ssoOnly: true)->render(new WordPressEvent('show_user_profile', [get_userdata($this->userId)]));
        $html = (string) ob_get_clean();

        self::assertStringContainsString('provider=github', $html);
        self::assertStringContainsString('provider=google', $html);
        self::assertStringNotContainsString('cannot be unlinked', $html);
    }

    #[Test]
    public function aVerifiedEmailLinkMayNotComeBack(): void
    {
        // Google links by a verified email: not every provider sends one
        update_user_meta($this->userId, '_wppack_oauth_sub_google', 'g-123');

        ob_start();
        $this->links(Request::create(admin_url('profile.php')), ssoOnly: true)->render(new WordPressEvent('show_user_profile', [get_userdata($this->userId)]));
        $html = (string) ob_get_clean();

        self::assertStringContainsString('cannot be unlinked', $html);
        self::assertStringNotContainsString('provider=google', $html);
    }

    #[Test]
    public function anAppleLinkNeedsHttps(): void
    {
        $apple = new ProviderConfiguration(name: 'apple', type: 'apple', clientId: 'id', clientSecret: 'secret', label: 'Apple');
        $links = new OAuthAccountLinks([$apple], new OAuthLoginConfiguration(providers: ['apple' => $apple]), new UserRepository(), Request::create(admin_url('profile.php')));
        unset($_SERVER['HTTPS']);

        ob_start();
        $links->render(new WordPressEvent('show_user_profile', [get_userdata($this->userId)]));
        $html = (string) ob_get_clean();

        // Apple posts its callback from its own origin: no Lax cookie
        self::assertStringContainsString('needs an HTTPS site', $html);
        self::assertStringNotContainsString('/oauth/apple/authorize', $html);
    }

    #[Test]
    public function theResultOfALinkIsShown(): void
    {
        ob_start();
        $this->links(Request::create(admin_url('profile.php?oauth_link_error=1')))->renderNotice();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('notice-error', $html);
        self::assertStringContainsString('could not be linked', $html);
    }

    #[Test]
    public function noNoticeWithoutAResult(): void
    {
        ob_start();
        $this->links(Request::create(admin_url('profile.php')))->renderNotice();

        self::assertSame('', ob_get_clean());
    }
}
