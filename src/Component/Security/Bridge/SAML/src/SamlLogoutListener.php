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

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Security\Bridge\SAML\Session\SamlSessionManager;

/**
 * Initiates SAML SLO when a WordPress user logs out.
 */
final class SamlLogoutListener
{
    /**
     * @param bool $enabled SAML logins are configured: until then a logout
     *                      stays on this site
     */
    public function __construct(
        private readonly SamlLogoutHandler $logoutHandler,
        private readonly SamlSessionManager $sessionManager,
        private readonly bool $enabled = true,
    ) {}

    /**
     * wp_logout: the user ID is the hook's first argument.
     */
    #[AsEventListener(event: 'wp_logout', priority: 5)]
    public function onLogout(WordPressEvent $event): void
    {
        if (!$this->enabled) {
            return;
        }

        $userId = (int) ($event->args[0] ?? 0);
        $nameId = $this->sessionManager->getNameId($userId);

        if ($nameId === null) {
            return;
        }

        $sessionIndex = $this->sessionManager->getSessionIndex($userId);
        $this->sessionManager->clear($userId);

        // @codeCoverageIgnoreStart
        $this->logoutHandler->initiateLogout($nameId, $sessionIndex, home_url());
        // @codeCoverageIgnoreEnd
    }
}
