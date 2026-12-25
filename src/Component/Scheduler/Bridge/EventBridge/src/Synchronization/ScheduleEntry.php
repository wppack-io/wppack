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

/**
 * An event with the state of its schedule, or a schedule without an event.
 */
final readonly class ScheduleEntry
{
    /**
     * @param ScheduleDefinition|null $definition null for a leftover or unsupported one
     * @param string                  $hook       empty for a leftover, which only has its ID
     * @param string                  $error      why it is not supported
     */
    public function __construct(
        public ScheduleSource $source,
        public ScheduleStatus $status,
        public string $id,
        public ?ScheduleDefinition $definition = null,
        public string $hook = '',
        public string $error = '',
    ) {}
}
