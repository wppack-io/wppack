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

namespace WPPack\Component\Scheduler\Bridge\EventBridge;

use WPPack\Component\Scheduler\Exception\InvalidArgumentException;
use WPPack\Component\Scheduler\Trigger\CronExpressionTrigger;
use WPPack\Component\Scheduler\Trigger\DateTimeTrigger;
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;
use WPPack\Component\Scheduler\Trigger\JitterTrigger;
use WPPack\Component\Scheduler\Trigger\TriggerInterface;
use WPPack\Component\Scheduler\Trigger\WpCronScheduleTrigger;

final class EventBridgeScheduleFactory
{
    /** Seconds from now at which an at() schedule that is already due is to run */
    private const DUE_DELAY = 5;

    /**
     * Convert a TriggerInterface to an EventBridge schedule expression.
     *
     * @return array{expression: string, type: 'rate'|'cron'|'at'}
     */
    public function createExpression(TriggerInterface $trigger): array
    {
        $trigger = $this->unwrapJitter($trigger);

        return match (true) {
            $trigger instanceof IntervalTrigger,
            $trigger instanceof WpCronScheduleTrigger => $this->fromInterval($trigger->getIntervalInSeconds()),
            $trigger instanceof CronExpressionTrigger => $this->fromCronExpression((string) $trigger),
            $trigger instanceof DateTimeTrigger => $this->fromDateTime($trigger->getDateTime()),
            default => throw new InvalidArgumentException(sprintf(
                'Unsupported trigger type "%s".',
                $trigger::class,
            )),
        };
    }

    /**
     * Convert a WP-Cron interval (seconds) to an EventBridge rate expression.
     *
     * @return array{expression: string, type: 'rate'}
     */
    public function fromWpCronInterval(int $intervalSeconds): array
    {
        return $this->fromInterval($intervalSeconds);
    }

    /**
     * The seconds between two runs of a rate() schedule, which counts in
     * minutes.
     */
    public static function rateInSeconds(int $intervalSeconds): int
    {
        return max(1, (int) ceil($intervalSeconds / 60)) * 60;
    }

    /**
     * When a rate() schedule is to begin, for the runs to fall on the times
     * WordPress planned: the first run, or the next one if that has passed.
     */
    public function startDate(int $firstRun, int $intervalSeconds): \DateTimeImmutable
    {
        $now = time();

        if ($firstRun <= $now && $intervalSeconds > 0) {
            $rate = self::rateInSeconds($intervalSeconds);
            $firstRun += (intdiv($now - $firstRun, $rate) + 1) * $rate;
        }

        return (new \DateTimeImmutable('@' . $firstRun));
    }

    /**
     * Convert a Unix timestamp to an EventBridge at() expression.
     *
     * @return array{expression: string, type: 'at'}
     */
    public function fromTimestamp(int $timestamp): array
    {
        $dateTime = (new \DateTimeImmutable())
            ->setTimestamp($timestamp)
            ->setTimezone(new \DateTimeZone('UTC'));

        return $this->fromDateTime($dateTime);
    }

    /**
     * @return array{expression: string, type: 'rate'}
     */
    private function fromInterval(int $seconds): array
    {
        // EventBridge minimum granularity is 1 minute
        if ($seconds < 60) {
            return [
                'expression' => 'rate(1 minute)',
                'type' => 'rate',
            ];
        }

        if ($seconds >= 3600 && $seconds % 3600 === 0) {
            $hours = $seconds / 3600;

            return [
                'expression' => sprintf('rate(%d %s)', $hours, $hours === 1 ? 'hour' : 'hours'),
                'type' => 'rate',
            ];
        }

        if ($seconds % 60 === 0) {
            $minutes = $seconds / 60;

            return [
                'expression' => sprintf('rate(%d %s)', $minutes, $minutes === 1 ? 'minute' : 'minutes'),
                'type' => 'rate',
            ];
        }

        // Non-even minutes — round up to nearest minute
        $minutes = (int) ceil($seconds / 60);

        return [
            'expression' => sprintf('rate(%d minutes)', $minutes),
            'type' => 'rate',
        ];
    }

    /**
     * Convert a 5-field cron expression to an EventBridge 6-field cron expression.
     *
     * Standard:     min hour dom month dow
     * EventBridge:  cron(min hour dom month dow year)
     *
     * EventBridge requires either dom or dow to be '?', and counts the days of
     * the week from 1 (Sunday) instead of 0.
     *
     * @return array{expression: string, type: 'cron'}
     */
    public function fromCronExpression(string $expression): array
    {
        $parts = preg_split('/\s+/', trim($expression));

        if ($parts === false || \count($parts) !== 5) {
            throw new InvalidArgumentException(sprintf(
                'Expected 5-field cron expression, got: "%s".',
                $expression,
            ));
        }

        [$minute, $hour, $dom, $month, $dow] = $parts;

        // EventBridge: one of dom/dow must be '?'
        if ($dom !== '?' && $dow !== '?') {
            if ($dow === '*') {
                $dow = '?';
            } elseif ($dom === '*') {
                $dom = '?';
            } else {
                // Both specified — prefer dom, set dow to ?
                $dow = '?';
            }
        }

        $dow = $this->convertDayOfWeek($dow);

        return [
            'expression' => sprintf('cron(%s %s %s %s %s *)', $minute, $hour, $dom, $month, $dow),
            'type' => 'cron',
        ];
    }

    /**
     * Cron's 0-7 (0 and 7 are Sunday) to EventBridge's 1-7. Names (MON), "*"
     * and "?" are the same in both.
     */
    private function convertDayOfWeek(string $dow): string
    {
        $parts = [];

        foreach (explode(',', $dow) as $part) {
            if (str_starts_with($part, '*/')) {
                $part = '0-6' . substr($part, 1);
            }

            if (preg_match('/^([0-7])(L|#[1-5])?$/i', $part, $m) === 1) {
                $parts[] = ((int) $m[1] % 7 + 1) . ($m[2] ?? '');
            } elseif (preg_match('/^([0-7])-([0-7])(?:\/(\d+))?$/', $part, $m) === 1) {
                // Listed day by day: 5-7 (Friday to Sunday) is no range from 1
                for ($day = (int) $m[1], $step = max(1, (int) ($m[3] ?? 1)); $day <= (int) $m[2]; $day += $step) {
                    $parts[] = $day % 7 + 1;
                }
            } else {
                $parts[] = $part;
            }
        }

        return implode(',', array_unique($parts));
    }

    /**
     * A time that has passed becomes one a few seconds ahead: like WP-Cron, overdue
     * events are to run at once, but AWS does not say what at() does with a past time.
     *
     * @return array{expression: string, type: 'at'}
     */
    private function fromDateTime(\DateTimeImmutable $dateTime): array
    {
        $utc = max($dateTime, new \DateTimeImmutable('@' . (time() + self::DUE_DELAY)))
            ->setTimezone(new \DateTimeZone('UTC'));

        return [
            'expression' => sprintf('at(%s)', $utc->format('Y-m-d\TH:i:s')),
            'type' => 'at',
        ];
    }

    private function unwrapJitter(TriggerInterface $trigger): TriggerInterface
    {
        if ($trigger instanceof JitterTrigger) {
            return $trigger->getInnerTrigger();
        }

        return $trigger;
    }
}
