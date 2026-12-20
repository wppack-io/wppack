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

namespace WPPack\Plugin\SamlLoginPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutListener;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;
use WPPack\Component\User\UserRepository;
use WPPack\Plugin\SamlLoginPlugin\SamlAccountLinks;

#[CoversClass(SamlAccountLinks::class)]
final class SamlAccountLinksTest extends TestCase
{
    private int $userId = 0;

    protected function setUp(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'saml_links_' . uniqid(),
            'user_email' => 'saml_links_' . uniqid() . '@example.com',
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

    private function links(Request $request, bool $linkIsTheOnlyLogin = false): SamlAccountLinks
    {
        return new SamlAccountLinks(
            new SamlEntryPoint($this->createMock(SamlAuthFactory::class), new AuthenticationSession(), $request, new SamlMessageStore()),
            new UserRepository(),
            $request,
            $linkIsTheOnlyLogin,
        );
    }

    #[Test]
    public function loggingOutForgetsTheBrowser(): void
    {
        // A link left at the IdP must not complete for whoever signs in next
        $written = [];
        $binding = new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME, static function (string $name, string $value, array $options) use (&$written): void {
            $written[$name] = [$value, $options['expires']];
        }, true);
        $links = new SamlAccountLinks(
            new SamlEntryPoint($this->createMock(SamlAuthFactory::class), new AuthenticationSession(), new Request(), new SamlMessageStore()),
            new UserRepository(),
            new Request(),
            browserBinding: $binding,
        );

        $links->forgetBrowser();

        self::assertSame([SamlEntryPoint::BINDING_COOKIE_NAME => ['', 1]], $written);
    }

    #[Test]
    public function theBrowserIsForgottenBeforeTheSingleLogoutLeaves(): void
    {
        $priority = static fn(string $class, string $method): int => (new \ReflectionMethod($class, $method))->getAttributes(AsEventListener::class)[0]->newInstance()->priority;

        // The single logout redirects to the IdP and exits
        self::assertLessThan($priority(SamlLogoutListener::class, 'onLogout'), $priority(SamlAccountLinks::class, 'forgetBrowser'));
    }

    private function render(bool $linkIsTheOnlyLogin = false): string
    {
        ob_start();
        $this->links(Request::create(admin_url('profile.php')), $linkIsTheOnlyLogin)->render(new WordPressEvent('show_user_profile', [get_userdata($this->userId)]));

        return (string) ob_get_clean();
    }

    #[Test]
    public function anUnlinkedUserIsOfferedALink(): void
    {
        $_SERVER['HTTPS'] = 'on';

        try {
            $html = $this->render();
        } finally {
            unset($_SERVER['HTTPS']);
        }

        self::assertStringContainsString('Single Sign-On', $html);
        self::assertStringContainsString('Not linked', $html);
        self::assertStringContainsString('action=' . SamlAccountLinks::LINK_ACTION . '&#038;_wpnonce=' . wp_create_nonce(SamlAccountLinks::LINK_ACTION), $html);
    }

    #[Test]
    public function onASiteThatIsNotHttpsNoLinkIsOffered(): void
    {
        unset($_SERVER['HTTPS']);

        $html = $this->render();

        self::assertStringContainsString('needs an HTTPS site', $html);
        self::assertStringNotContainsString(SamlAccountLinks::LINK_ACTION, $html);
    }

    #[Test]
    public function aLinkedUserIsOfferedAnUnlink(): void
    {
        update_user_meta($this->userId, SamlUserResolver::NAMEID_META_KEY, 'linked-nameid');

        $html = $this->render();

        self::assertStringContainsString('action=' . SamlAccountLinks::UNLINK_ACTION . '&#038;_wpnonce=' . wp_create_nonce(SamlAccountLinks::UNLINK_ACTION), $html);
        self::assertStringNotContainsString('linked-nameid', $html, 'the NameID is not shown');
    }

    #[Test]
    public function theOnlyWayToLogInIsNotOfferedForUnlinking(): void
    {
        update_user_meta($this->userId, SamlUserResolver::NAMEID_META_KEY, 'linked-nameid');

        $html = $this->render(linkIsTheOnlyLogin: true);

        self::assertStringContainsString('Linked', $html);
        self::assertStringContainsString('cannot be unlinked', $html);
        self::assertStringNotContainsString(SamlAccountLinks::UNLINK_ACTION, $html);
    }

    #[Test]
    public function theResultOfALinkIsShown(): void
    {
        ob_start();
        $this->links(Request::create(admin_url('profile.php?saml_link_error=1')))->renderNotice();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('notice-error', $html);
        self::assertStringContainsString('could not be linked', $html);
    }
}
