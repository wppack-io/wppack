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

/**
 * A user an identity provider created on this site (SCIM): their user_login
 * is the identifier the identity provider gave them.
 *
 * An SSO login whose identifier is that login (a SAML NameID) may link the
 * user even when existing users are not linked by email: both come from the
 * identity provider, and no one can set them but its administrators.
 */
final class ProvisionedUser
{
    /** User meta set on a user an identity provider created. */
    public const META_KEY = '_wppack_provisioned';

    private function __construct() {}
}
