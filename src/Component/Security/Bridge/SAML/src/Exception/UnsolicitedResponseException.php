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

namespace WPPack\Component\Security\Bridge\SAML\Exception;

use WPPack\Component\Security\Exception\AuthenticationException;

/**
 * A valid Response that answers no AuthnRequest of this SP (IdP-initiated).
 *
 * It does not log in: nothing ties it to the browser that posts it, so it
 * could be someone else's Response (login CSRF). The SP starts its own login
 * instead, which the IdP answers at once for a user signed in there.
 */
final class UnsolicitedResponseException extends AuthenticationException
{
    public function __construct()
    {
        parent::__construct('An IdP-initiated SAML Response does not log in: the login restarts from the service provider.');
    }
}
