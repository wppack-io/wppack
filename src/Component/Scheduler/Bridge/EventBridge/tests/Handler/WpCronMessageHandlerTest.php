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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Tests\Handler;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\CronArrayHelper;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

final class WpCronMessageHandlerTest extends TestCase
{
    private const HOOK = 'wppack_test_task';

    private WpCronMessageHandler $handler;

    /** @var list<array<mixed>> the arguments of each run */
    private array $runs = [];

    protected function setUp(): void
    {
        _set_cron_array([]);
        $this->handler = new WpCronMessageHandler();
        add_action(self::HOOK, function (mixed ...$args): void {
            $this->runs[] = $args;
        }, 10, 5);
    }

    protected function tearDown(): void
    {
        remove_all_actions(self::HOOK);
        _set_cron_array([]);
    }

    /**
     * @param array<mixed> $args
     */
    private static function single(int $timestamp, array $args = []): WpCronMessage
    {
        return new WpCronMessage(self::HOOK, CronArrayHelper::key($args), false, $timestamp);
    }

    private static function hourly(int $first, ?int $planned = null): WpCronMessage
    {
        return new WpCronMessage(
            self::HOOK,
            CronArrayHelper::key([]),
            'hourly',
            $first,
            $planned === null ? '' : gmdate('Y-m-d\TH:i:s\Z', $planned),
            'the-schedule',
        );
    }

    /**
     * @return list<int>
     */
    private static function times(): array
    {
        return array_keys(array_filter(_get_cron_array(), static fn(array $hooks): bool => isset($hooks[self::HOOK])));
    }

    #[Test]
    public function handlerHasAsMessageHandlerAttribute(): void
    {
        self::assertCount(1, (new \ReflectionClass(WpCronMessageHandler::class))->getAttributes(AsMessageHandler::class));
    }

    #[Test]
    public function singleEventRunsOnceWithItsArgumentsHoweverOftenItIsDelivered(): void
    {
        $at = time();
        $post = new \WP_Post((object) ['ID' => 7]);
        CronArrayHelper::addEntry($at, self::HOOK, [$post, 'b'], false, 0);

        ($this->handler)(self::single($at, [$post, 'b']));
        ($this->handler)(self::single($at, [$post, 'b']));

        self::assertCount(1, $this->runs);
        self::assertInstanceOf(\WP_Post::class, $this->runs[0][0]);
        self::assertSame(7, $this->runs[0][0]->ID);
        self::assertSame('b', $this->runs[0][1]);
        self::assertSame([], self::times());
    }

    #[Test]
    public function eventIsOffTheListWhileItRuns(): void
    {
        $at = time();
        CronArrayHelper::addEntry($at, self::HOOK, [], false, 0);
        $during = null;
        add_action(self::HOOK, static function () use (&$during): void {
            $during = self::times();
        });

        ($this->handler)(self::single($at));

        self::assertSame([], $during);
    }

    #[Test]
    public function unscheduledEventDoesNotRun(): void
    {
        ($this->handler)(self::single(time()));

        self::assertSame([], $this->runs);
    }

    #[Test]
    public function failedEventIsPutBackForTheRetry(): void
    {
        $at = time();
        $failures = 1;
        add_action(self::HOOK, static function () use (&$failures): void {
            if ($failures-- > 0) {
                throw new \RuntimeException('Not now');
            }
        }, 5);

        foreach ([[self::single($at), false], [self::hourly($at, $at), 'hourly']] as [$message, $schedule]) {
            $failures = 1;
            $this->runs = [];
            CronArrayHelper::addEntry($at, self::HOOK, [], $schedule, 3600);

            try {
                ($this->handler)($message);
                self::fail('The exception was swallowed.');
            } catch (\RuntimeException $e) {
                self::assertSame('Not now', $e->getMessage());
            }
            self::assertSame([$at], self::times());

            ($this->handler)($message);
            self::assertCount(1, $this->runs);
            self::assertSame($schedule === false ? [] : [$at + 3600], self::times());
        }
    }

    #[Test]
    public function recurringEventGoesOnInItsRhythm(): void
    {
        // The payload has the first time on every run
        $first = time() - 3 * 3600;
        $planned = $first + 3 * 3600;
        CronArrayHelper::addEntry($planned, self::HOOK, [], 'hourly', 3600);

        ($this->handler)(self::hourly($first, $planned));

        self::assertCount(1, $this->runs);
        self::assertSame([$planned + 3600], self::times());
    }

    #[Test]
    public function runOfARecurringEventIsMadeOnce(): void
    {
        $planned = time();
        CronArrayHelper::addEntry($planned, self::HOOK, [], 'hourly', 3600);

        ($this->handler)(self::hourly($planned, $planned));
        ($this->handler)(self::hourly($planned, $planned));

        self::assertCount(1, $this->runs);
        self::assertSame([$planned + 3600], self::times());
    }

    #[Test]
    public function overdueRecurringEventIsNextRunInTheFuture(): void
    {
        $planned = time() - 86400 - 60;
        CronArrayHelper::addEntry($planned, self::HOOK, [], 'hourly', 3600);

        ($this->handler)(self::hourly($planned));

        self::assertCount(1, $this->runs);
        self::assertSame([$planned + 25 * 3600], self::times());
    }

    #[Test]
    public function changesTheHookMakesAreKept(): void
    {
        $at = time();
        CronArrayHelper::addEntry($at, self::HOOK, [], 'hourly', 3600);
        add_action(self::HOOK, static function () use ($at): void {
            CronArrayHelper::removeEntry($at + 3600, self::HOOK, []);
            CronArrayHelper::addEntry($at + 5000, self::HOOK, ['successor'], false, 0);

            throw new \RuntimeException('After it has unscheduled itself');
        });

        try {
            ($this->handler)(self::hourly($at, $at));
        } catch (\RuntimeException) {
        }

        self::assertSame([$at + 5000], self::times());
    }

    #[Test]
    public function scheduleOfARecurringEventThatIsGoneIsDeleted(): void
    {
        $scheduler = $this->createMock(SchedulerInterface::class);
        $scheduler->expects(self::once())->method('unschedule')->with('the-schedule');

        (new WpCronMessageHandler(scheduler: $scheduler))(self::hourly(time()));

        self::assertSame([], $this->runs);
    }

    #[Test]
    public function failureToDeleteAScheduleIsLogged(): void
    {
        $scheduler = $this->createStub(SchedulerInterface::class);
        $scheduler->method('unschedule')->willThrowException(new \RuntimeException('Access denied'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        (new WpCronMessageHandler($logger, $scheduler))(self::hourly(time()));
    }
}
