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

namespace WPPack\Component\Scim\Authentication;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Scim\Schema\ScimConstants;
use WPPack\Component\User\UserRepositoryInterface;

/**
 * Refuses the login of a user the identity provider deactivated: with a
 * password (wp_authenticate_user), an application password, by SSO or a passkey.
 */
#[AsEventListener(event: 'wp_authenticate_user', priority: 30)]
#[AsEventListener(event: 'wppack_security_check_login')]
final readonly class ScimUserStatusChecker
{
    private const ERROR_CODE = 'scim_user_deactivated';
    private const ERROR_MESSAGE = 'This account has been deactivated.';

    public function __construct(
        private UserRepositoryInterface $userRepository,
    ) {}

    public function __invoke(WordPressEvent $event): void
    {
        $user = $event->filterValue;

        if ($user instanceof \WP_User && $this->isDeactivated($user)) {
            $event->filterValue = new \WP_Error(self::ERROR_CODE, self::ERROR_MESSAGE);
        }
    }

    /**
     * Core checks an application password without wp_authenticate_user, and
     * takes an objection through the error object of this action.
     */
    #[AsEventListener(event: 'wp_authenticate_application_password_errors')]
    public function onApplicationPassword(WordPressEvent $event): void
    {
        [$error, $user] = $event->args + [null, null];

        if ($error instanceof \WP_Error && $user instanceof \WP_User && $this->isDeactivated($user)) {
            $error->add(self::ERROR_CODE, self::ERROR_MESSAGE);
        }
    }

    private function isDeactivated(\WP_User $user): bool
    {
        return $this->userRepository->getMeta($user->ID, ScimConstants::META_ACTIVE, true) === '0';
    }
}
