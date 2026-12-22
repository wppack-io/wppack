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

namespace WPPack\Component\Messenger\Attribute;

/**
 * Attribute for auto-discovery of message handlers.
 *
 * A handler with a higher priority is called first. `method` is for the
 * attribute on a class; the default is __invoke().
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class AsMessageHandler
{
    public function __construct(
        public readonly ?string $handles = null,
        public readonly ?string $method = null,
        public readonly int $priority = 0,
    ) {}
}
