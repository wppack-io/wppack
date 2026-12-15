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

namespace WPPack\Component\Secret;

use WPPack\Component\Secret\Exception\ExceptionInterface;

interface SecretStoreInterface
{
    /**
     * Returns null when there is no secret of that name. A secret that is
     * there but cannot be read is an error.
     *
     * @throws ExceptionInterface
     */
    public function get(string $name): ?SecretValue;

    /**
     * Creates or replaces a secret.
     *
     * @throws ExceptionInterface
     */
    public function set(string $name, SecretValue $value): void;

    /**
     * Does nothing when there is no secret of that name.
     *
     * @throws ExceptionInterface
     */
    public function delete(string $name): void;
}
