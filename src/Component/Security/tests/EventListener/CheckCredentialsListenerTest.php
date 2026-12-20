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

namespace WPPack\Component\Security\Tests\EventListener;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Event\CheckPassportEvent;
use WPPack\Component\Security\EventListener\CheckCredentialsListener;
use WPPack\Component\Security\Exception\InvalidCredentialsException;
use WPPack\Component\Security\Exception\LoginRefusedException;

#[CoversClass(CheckCredentialsListener::class)]
final class CheckCredentialsListenerTest extends TestCase
{
    private CheckCredentialsListener $listener;

    protected function setUp(): void
    {
        $this->listener = new CheckCredentialsListener();
    }

    #[Test]
    public function validPasswordResolvesCredentialsBadge(): void
    {
        $password = 'correct-password-123';

        // Create a WP_User with a hashed password
        $user = new \WP_User();
        $user->ID = 1;
        $user->user_login = 'testuser';
        $user->user_pass = wp_hash_password($password);

        $userBadge = new UserBadge($user->user_login, static fn() => $user);
        $credentialsBadge = new CredentialsBadge($password);
        $passport = new Passport($userBadge, $credentialsBadge);

        $authenticator = $this->createStub(\WPPack\Component\Security\Authentication\AuthenticatorInterface::class);
        $event = new CheckPassportEvent($authenticator, $passport);

        self::assertFalse($credentialsBadge->isResolved());

        ($this->listener)($event);

        self::assertTrue($credentialsBadge->isResolved());
    }

    #[Test]
    public function invalidPasswordThrowsInvalidCredentialsException(): void
    {
        $user = new \WP_User();
        $user->ID = 2;
        $user->user_login = 'testuser2';
        $user->user_pass = wp_hash_password('correct-password');

        $userBadge = new UserBadge($user->user_login, static fn() => $user);
        $credentialsBadge = new CredentialsBadge('wrong-password');
        $passport = new Passport($userBadge, $credentialsBadge);

        $authenticator = $this->createStub(\WPPack\Component\Security\Authentication\AuthenticatorInterface::class);
        $event = new CheckPassportEvent($authenticator, $passport);

        $this->expectException(InvalidCredentialsException::class);

        ($this->listener)($event);
    }

    #[Test]
    public function aUserTheWpAuthenticateUserFilterBlocksIsRefused(): void
    {
        $user = new \WP_User();
        $user->ID = 3;
        $user->user_login = 'locked_out';
        $user->user_pass = wp_hash_password('correct-password');

        $passport = new Passport(new UserBadge($user->user_login, static fn() => $user), new CredentialsBadge('correct-password'));
        $event = new CheckPassportEvent($this->createStub(\WPPack\Component\Security\Authentication\AuthenticatorInterface::class), $passport);

        $lockout = static fn(mixed $u): \WP_Error => new \WP_Error('locked_out', 'Too many attempts.');
        add_filter('wp_authenticate_user', $lockout);

        try {
            ($this->listener)($event);
            self::fail('A locked out user logged in.');
        } catch (LoginRefusedException $e) {
            // The plugin's reason reaches the login page
            self::assertSame('locked_out', $e->getError()->get_error_code());
            self::assertSame('Too many attempts.', $e->getError()->get_error_message());
        } finally {
            remove_filter('wp_authenticate_user', $lockout);
        }
    }

    #[Test]
    public function skipsBadgeWhenNoCredentialsBadgePresent(): void
    {
        $userBadge = new UserBadge('test-user');
        $passport = new SelfValidatingPassport($userBadge);

        $authenticator = $this->createStub(\WPPack\Component\Security\Authentication\AuthenticatorInterface::class);
        $event = new CheckPassportEvent($authenticator, $passport);

        // Should not throw, simply returns
        ($this->listener)($event);

        // No credentials badge exists, nothing to resolve
        self::assertFalse($passport->hasBadge(CredentialsBadge::class));
    }
}
