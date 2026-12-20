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

namespace WPPack\Component\Security\Exception;

/**
 * WordPress, or a plugin hooked into it (wp_authenticate_user, authenticate),
 * refused the login with its own WP_Error: a lockout, an account that is not
 * activated yet. The login page shows that error, as wp_signon() would,
 * rather than a generic one.
 */
final class LoginRefusedException extends AuthenticationException
{
    public function __construct(
        private readonly \WP_Error $error,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(\sprintf('WordPress refused the login (%s).', (string) $error->get_error_code()), 0, $previous);
    }

    public function getError(): \WP_Error
    {
        return $this->error;
    }
}
