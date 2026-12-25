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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Handler;

use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\CronArrayHelper;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * Handles WP-Cron messages dispatched via EventBridge → SQS → Lambda.
 *
 * As in wp-cron.php, an event is taken off the list, or moved to its next
 * time, before its hook runs. A message that SQS delivers again finds no event
 * then, nor does one for an event that was unscheduled meanwhile. When the hook
 * throws, the event is put back, for SQS to retry. A one-time event is marked
 * as failed then, for the synchronizer not to run it again without end.
 *
 * @phpstan-import-type Event from CronArrayHelper
 */
#[AsMessageHandler]
final class WpCronMessageHandler
{
    /** Seconds by which the time in the list may be ahead of the one EventBridge planned */
    private const TOLERANCE = 30;

    /**
     * @param SchedulerInterface|null $scheduler deletes the schedule of a recurring event that is gone
     */
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private readonly ?SchedulerInterface $scheduler = null,
    ) {}

    public function __invoke(WpCronMessage $message): void
    {
        [$event, $previous, $next] = $message->schedule === false ? $this->takeSingle($message) : $this->takeRecurring($message);
        if ($event === null) {
            return;
        }

        try {
            // Identical to wp-cron.php, which passes string-keyed args through
            // as they were scheduled
            // @phpstan-ignore argument.type
            do_action_ref_array($message->hook, $event['args']);
        } catch (\Throwable $e) {
            CronArrayHelper::update(static function (array $crons) use ($message, $event, $previous, $next): array {
                if ($next !== null) {
                    // Unless the hook has unscheduled it
                    if (!isset($crons[$next][$message->hook][$message->key])) {
                        return $crons;
                    }
                    $crons = CronArrayHelper::without($crons, $next, $message->hook, $message->key);
                } else {
                    $event['failed'] = time();
                }
                $crons[$previous][$message->hook][$message->key] ??= $event;

                return $crons;
            });

            throw $e;
        }
    }

    /**
     * @return array{Event|null, int, null}
     */
    private function takeSingle(WpCronMessage $message): array
    {
        $event = null;
        $this->save(static function (array $crons) use ($message, &$event): array {
            $event = $crons[$message->timestamp][$message->hook][$message->key] ?? null;

            return CronArrayHelper::without($crons, $message->timestamp, $message->hook, $message->key);
        });

        return [$event, $message->timestamp, null];
    }

    /**
     * @return array{Event|null, int, int}
     */
    private function takeRecurring(WpCronMessage $message): array
    {
        $planned = strtotime($message->scheduledTime);
        $event = $previous = $next = null;
        $this->save(static function (array $crons) use ($message, $planned, &$event, &$previous, &$next): array {
            $event = $next = null;
            $previous = CronArrayHelper::findRecurring($crons, $message->hook, $message->key);
            // Planned for later: this run has been made
            if ($previous === null || ($planned !== false && $previous > $planned + self::TOLERANCE)) {
                return $crons;
            }

            $event = $crons[$previous][$message->hook][$message->key];
            $next = self::nextRun($planned !== false ? $planned : $previous, $event['interval'] ?? (int) (wp_get_schedules()[$message->schedule]['interval'] ?? 0));
            $crons = CronArrayHelper::without($crons, $previous, $message->hook, $message->key);
            $crons[$next][$message->hook][$message->key] = $event;

            return $crons;
        });

        if ($previous === null) {
            $this->deleteSchedule($message);
        }

        return [$event, (int) $previous, (int) $next];
    }

    /**
     * EventBridge goes on from the planned time, in its own interval.
     */
    private static function nextRun(int $planned, int $interval): int
    {
        $interval = EventBridgeScheduleFactory::rateInSeconds($interval);
        $passed = max(0, time() - $planned);

        return $planned + (intdiv($passed, $interval) + 1) * $interval;
    }

    /**
     * @param callable(array<mixed>): array<mixed> $change
     */
    private function save(callable $change): void
    {
        // SQS is to deliver the message again
        if (!CronArrayHelper::update($change)) {
            throw new \RuntimeException('The events of WP-Cron could not be saved.');
        }
    }

    private function deleteSchedule(WpCronMessage $message): void
    {
        try {
            $this->scheduler?->unschedule($message->scheduleId);
        } catch (\Throwable $e) {
            $this->logger?->error('Failed to delete EventBridge schedule for WP-Cron event "{hook}": {error}', [
                'hook' => $message->hook,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
