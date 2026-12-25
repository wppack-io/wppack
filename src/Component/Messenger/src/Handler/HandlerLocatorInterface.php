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

namespace WPPack\Component\Messenger\Handler;

interface HandlerLocatorInterface
{
    /**
     * @return iterable<HandlerDescriptor>
     */
    public function getHandlers(object $message): iterable;

    /**
     * Whether messages of the class are handled. Unlike getHandlers(), it
     * takes the name of a class: a consumer has to know before it makes an
     * object of a class that it was sent the name of.
     */
    public function handles(string $messageClass): bool;
}
