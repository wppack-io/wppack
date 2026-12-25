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
 * How an event of WordPress and its schedule in EventBridge compare.
 */
enum ScheduleStatus: string
{
    /** EventBridge runs the event */
    case Registered = 'registered';

    /** There is no schedule: the event does not run */
    case Missing = 'missing';

    /** The schedule is not the one the event needs, or is disabled */
    case Outdated = 'outdated';

    /** The schedule has no event any more */
    case Leftover = 'leftover';

    /** The one-time event ended with an error. It runs again only from the queue, or by hand. */
    case Failed = 'failed';

    /** EventBridge has no expression for the times of the event */
    case Unsupported = 'unsupported';
}
