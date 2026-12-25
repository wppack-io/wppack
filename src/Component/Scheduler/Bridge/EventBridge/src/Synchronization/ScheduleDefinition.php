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

use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;

/**
 * The schedule that an event of WP-Cron or an action of Action Scheduler needs.
 */
final readonly class ScheduleDefinition
{
    /** Seconds from now within which an at() schedule serves an event that is due */
    private const DUE_WITHIN = 60;

    /**
     * @param array<mixed> $args
     * @param string|null  $recurrence the name of a WP-Cron schedule, a cron expression or "every n seconds"; null for a one-time event
     * @param int|null     $interval   seconds between the runs of a rate() schedule
     * @param int|null     $nextRun    null when it is to run at once
     */
    public function __construct(
        public string $id,
        public string $hook,
        public array $args,
        public string $expression,
        public string $payload,
        public bool $autoDelete,
        public ?\DateTimeImmutable $startDate = null,
        public ?string $recurrence = null,
        public ?int $interval = null,
        public ?int $nextRun = null,
    ) {}

    /**
     * Whether a schedule with these values runs at the same times.
     *
     * The values themselves can differ: a recurring schedule keeps the start
     * date it was created with, while that of the event is always ahead.
     */
    public function runsLike(string $expression, ?\DateTimeImmutable $startDate): bool
    {
        $now = time();

        if ($this->autoDelete && ($this->nextRun ?? $now) <= $now) {
            // Due: EventBridge is about to send the message, or is sending it
            return preg_match('/^at\((.+)\)$/', $expression, $m) === 1
                && (new \DateTimeImmutable($m[1], new \DateTimeZone('UTC')))->getTimestamp() <= $now + self::DUE_WITHIN;
        }

        if ($expression !== $this->expression) {
            return false;
        }

        $wanted = $this->startDate?->getTimestamp();
        $actual = $startDate?->getTimestamp();

        if ($this->interval === null) {
            return $this->autoDelete || $wanted === $actual || ($wanted === null && $actual <= $now);
        }

        if ($wanted === $actual) {
            return true;
        }

        // It has begun, and one of its next runs is the one that is wanted
        $rate = EventBridgeScheduleFactory::rateInSeconds($this->interval);

        return $wanted !== null && $actual !== null && $actual <= $now
            && ($wanted - $actual) % $rate === 0 && $wanted <= $now + $rate;
    }
}
