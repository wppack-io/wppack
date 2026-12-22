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

namespace WPPack\Component\Scheduler\Trigger;

use WPPack\Component\Scheduler\Exception\InvalidArgumentException;

final class IntervalTrigger implements TriggerInterface
{
    public function __construct(
        private readonly int $intervalInSeconds,
        private readonly ?\DateTimeImmutable $from = null,
    ) {
        if ($intervalInSeconds <= 0) {
            throw new InvalidArgumentException('Interval must be positive.');
        }
    }

    public function getNextRunDate(\DateTimeImmutable $now, ?\DateTimeImmutable $lastRun = null): \DateTimeImmutable
    {
        if ($lastRun !== null) {
            $next = $lastRun->modify("+{$this->intervalInSeconds} seconds");

            return $next > $now ? $next : $now;
        }

        $from = $this->from ?? $now;

        return $from > $now ? $from : $now;
    }

    public function getFrom(): ?\DateTimeImmutable
    {
        return $this->from;
    }

    public function getIntervalInSeconds(): int
    {
        return $this->intervalInSeconds;
    }

    public function __toString(): string
    {
        return sprintf('every %d seconds', $this->intervalInSeconds);
    }
}
