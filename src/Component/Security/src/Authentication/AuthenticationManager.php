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

namespace WPPack\Component\Security\Authentication;

use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\Passport\Badge\AccountLinkBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Event\AuthenticationFailureEvent;
use WPPack\Component\Security\Event\AuthenticationSuccessEvent;
use WPPack\Component\Security\Event\CheckPassportEvent;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Security\Exception\LoginRefusedException;

final class AuthenticationManager implements AuthenticationManagerInterface
{
    /** @var list<AuthenticatorInterface> */
    private array $authenticators = [];

    private ?TokenInterface $token = null;

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly Request $request,
        private readonly AuthenticationSession $authSession,
    ) {}

    public function addAuthenticator(AuthenticatorInterface $authenticator): void
    {
        $this->authenticators[] = $authenticator;
    }

    /**
     * WordPress `authenticate` filter handler (priority 10).
     *
     * Returns \WP_User on success, passes through $user otherwise.
     */
    public function handleAuthentication(mixed $user, string $username, #[\SensitiveParameter] string $password): mixed
    {
        // If already authenticated (e.g., by another filter), pass through
        if ($user instanceof \WP_User) {
            return $user;
        }

        foreach ($this->authenticators as $authenticator) {
            // Skip stateless authenticators (handled by determine_current_user)
            if ($authenticator instanceof StatelessAuthenticatorInterface) {
                continue;
            }

            if (!$authenticator->supports($this->request)) {
                continue;
            }

            try {
                [$passport, $token] = $this->authenticateWith($authenticator);

                // A link is not a login: the browser stays as it was
                if ($passport->hasBadge(AccountLinkBadge::class)) {
                    $authenticator->onAuthenticationSuccess($this->request, $token)?->send();

                    return $token->getUser();
                }

                $this->ensureWordPressAllowsLogin($token);
                $this->token = $token;

                $this->dispatcher->dispatch(new AuthenticationSuccessEvent($token));
                $response = $authenticator->onAuthenticationSuccess($this->request, $token);

                if ($response !== null) {
                    $this->establishAuthSession($token);
                    $response->send();
                }

                return $token->getUser();
            } catch (AuthenticationException $e) {
                $this->dispatcher->dispatch(new AuthenticationFailureEvent($e));
                $response = $authenticator->onAuthenticationFailure($this->request, $e);
                $response?->send();

                // A refusal with WordPress's or a plugin's own error is shown
                // as wp_signon() shows it; anything else stays generic
                return $e instanceof LoginRefusedException
                    ? $e->getError()
                    : new \WP_Error('authentication_failed', $e->getSafeMessage());
            }
        }

        return $user; // No authenticator handled this request
    }

    /**
     * WordPress `determine_current_user` filter handler (priority 30).
     *
     * Returns user ID on success, passes through $userId otherwise.
     */
    public function handleStatelessAuthentication(int $userId): int
    {
        // If already authenticated, pass through
        if ($userId > 0) {
            return $userId;
        }

        foreach ($this->authenticators as $authenticator) {
            if (!$authenticator instanceof StatelessAuthenticatorInterface) {
                continue;
            }

            if (!$authenticator->supports($this->request)) {
                continue;
            }

            try {
                [, $token] = $this->authenticateWith($authenticator);
                $this->token = $token;

                $this->dispatcher->dispatch(new AuthenticationSuccessEvent($token));
                $response = $authenticator->onAuthenticationSuccess($this->request, $token);

                if ($response !== null) {
                    $this->establishAuthSession($token);
                    $response->send();
                }

                $user = $token->getUser();

                return $user !== null ? $user->ID : 0;
            } catch (AuthenticationException $e) {
                $this->dispatcher->dispatch(new AuthenticationFailureEvent($e));
                $response = $authenticator->onAuthenticationFailure($this->request, $e);
                $response?->send();
                // For stateless auth, silently continue to next authenticator
                continue;
            }
        }

        return $userId;
    }

    /**
     * The token of the login this manager handled, or, for a user WordPress
     * logged in itself (auth cookie, application password), a token for the
     * current user: core resolves those in determine_current_user before
     * any authenticator here runs.
     */
    public function getToken(): ?TokenInterface
    {
        if ($this->token !== null) {
            return $this->token;
        }

        // Resolving the current user inside determine_current_user would recurse
        if (!\function_exists('wp_get_current_user') || doing_filter('determine_current_user')) {
            return null;
        }

        $user = $this->authSession->getCurrentUser();

        if ($user->ID === 0) {
            return null;
        }

        // Not kept: the current user can change during the request
        return new PostAuthenticationToken($user, array_values($user->roles));
    }

    /**
     * The passport and token of an authenticator. A runtime error on the
     * way (a user that cannot be saved, an IdP that cannot be reached) is a
     * failed login, not a fatal error: it becomes an AuthenticationException,
     * with the error as its previous exception. A LogicException or an
     * \Error is a bug and is not caught.
     *
     * @return array{Passport, TokenInterface}
     */
    private function authenticateWith(AuthenticatorInterface $authenticator): array
    {
        try {
            $passport = $authenticator->authenticate($this->request);
            $this->dispatcher->dispatch(new CheckPassportEvent($authenticator, $passport));
            $passport->ensureAllBadgesResolved();

            return [$passport, $authenticator->createToken($passport)];
        } catch (AuthenticationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw new AuthenticationException(\sprintf('Authentication failed: %s', $e->getMessage()), previous: $e);
        }
    }

    /**
     * A login handled outside wp_signon() (an SSO callback calls the manager
     * directly) runs the checks wp_signon() would: the authenticate filters.
     * Inside the authenticate filter, wp_signon() runs them itself.
     */
    private function ensureWordPressAllowsLogin(TokenInterface $token): void
    {
        $user = $token->getUser();

        if ($user === null || doing_filter('authenticate')) {
            return;
        }

        $error = $this->authSession->checkLogin($user);

        if ($error !== null) {
            throw new LoginRefusedException($error);
        }
    }

    private function establishAuthSession(TokenInterface $token): void
    {
        $user = $token->getUser();

        if ($user === null || headers_sent()) {
            return;
        }

        // Inside wp_signon() it sets the cookies again and fires wp_login
        if (doing_filter('authenticate')) {
            $this->authSession->login($user->ID, false, is_ssl());

            return;
        }

        $this->authSession->completeLogin($user, false, is_ssl());
    }

    /**
     * Register WordPress filter hooks.
     */
    public function register(): void
    {
        add_filter('authenticate', [$this, 'handleAuthentication'], 10, 3);
        add_filter('determine_current_user', [$this, 'handleStatelessAuthentication'], 30, 1);
    }
}
