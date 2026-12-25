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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization;

final readonly class SynchronizationResult
{
    /**
     * @param int $failed changes that could not be made; the log has the errors
     */
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $deleted = 0,
        public int $unchanged = 0,
        public int $failed = 0,
    ) {}
}
