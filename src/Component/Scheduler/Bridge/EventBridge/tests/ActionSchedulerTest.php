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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\ScheduledMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * With the real Action Scheduler, loaded only in the processes of these tests:
 * others need it to be missing.
 */
#[CoversClass(ActionSchedulerInterceptor::class)]
#[CoversClass(ActionSchedulerMessageHandler::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ActionSchedulerTest extends TestCase
{
    /** @var SchedulerInterface&object{schedules: array<string, array{expression: string, payload: string, autoDelete: bool, startDate: ?\DateTimeImmutable}>, fails: bool} */
    private SchedulerInterface $scheduler;

    /** @var AbstractLogger&object{levels: list<mixed>} */
    private AbstractLogger $logger;

    private ActionSchedulerInterceptor $interceptor;
    private ActionSchedulerMessageHandler $handler;

    /** @var list<list<mixed>> */
    private array $runs = [];

    protected function setUp(): void
    {
        $plugin = \dirname(__DIR__, 6) . '/web/wp-content/plugins/action-scheduler/action-scheduler.php';
        if (!is_file($plugin)) {
            self::markTestSkipped('Action Scheduler is not installed.');
        }

        // Action Scheduler stores serialized objects, whose NUL bytes these
        // engines do not take in its INSERT ... SELECT
        $dsn = $_SERVER['DATABASE_DSN'] ?? $_ENV['DATABASE_DSN'] ?? '';
        if (preg_match('/^(sqlite|pgsql):/', (string) $dsn) === 1) {
            self::markTestSkipped('Action Scheduler cannot store actions in SQLite or PostgreSQL.');
        }

        // As on a site in use: the database store alone, without the one
        // that also reads the posts of Action Scheduler 2
        update_option('action_scheduler_migration_status', 'complete');
        require_once $plugin;
        self::assertInstanceOf(\ActionScheduler_DBStore::class, \ActionScheduler::store());

        $this->scheduler = new class implements SchedulerInterface {
            /** @var array<string, array{expression: string, payload: string, autoDelete: bool, startDate: ?\DateTimeImmutable}> */
            public array $schedules = [];
            public bool $fails = false;

            public function schedule(string $scheduleId, ScheduledMessage $message): void {}

            public function unschedule(string $scheduleId): void
            {
                $this->fails && throw new \RuntimeException('EventBridge API error');
                unset($this->schedules[$scheduleId]);
            }

            public function has(string $scheduleId): bool
            {
                return isset($this->schedules[$scheduleId]);
            }

            public function getNextRunDate(string $scheduleId): ?\DateTimeImmutable
            {
                return null;
            }

            public function createScheduleRaw(string $scheduleId, string $expression, string $payload, bool $autoDelete = false, ?\DateTimeImmutable $startDate = null): void
            {
                $this->fails && throw new \RuntimeException('EventBridge API error');
                $this->schedules[$scheduleId] = compact('expression', 'payload', 'autoDelete', 'startDate');
            }
        };
        $this->logger = new class extends AbstractLogger {
            /** @var list<mixed> */
            public array $levels = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->levels[] = $level;
            }
        };
        $this->interceptor = new ActionSchedulerInterceptor(
            $this->scheduler,
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
            $this->logger,
        );
        $this->interceptor->register();
        $this->handler = new ActionSchedulerMessageHandler($this->logger, $this->scheduler);

        add_action('as_job', function (mixed ...$args): void {
            $this->runs[] = $args;
        }, 10, 5);
    }

    protected function tearDown(): void
    {
        global $wpdb;

        delete_option('action_scheduler_migration_status');
        foreach (['actions', 'claims', 'groups', 'logs'] as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}actionscheduler_{$table}");
        }
        foreach (['store', 'logger'] as $schema) {
            delete_option('schema-ActionScheduler_' . ucfirst($schema) . 'Schema');
        }
    }

    #[Test]
    public function storedActionsGetSchedulesOfTheirType(): void
    {
        $at = time() + 3600;
        as_schedule_single_action($at, 'as_job', ['a']);
        as_schedule_recurring_action($at, 900, 'as_job', ['b']);
        as_schedule_cron_action($at, '*/15 * * * *', 'as_job', ['c']);
        as_enqueue_async_action('as_job', ['d']);

        $created = $this->scheduler->schedules;
        [$single, $recurring, $cron, $async] = array_values($created);
        self::assertSame([gmdate('\a\t(Y-m-d\TH:i:s)', $at), true], [$single['expression'], $single['autoDelete']]);
        self::assertSame(['rate(15 minutes)', false], [$recurring['expression'], $recurring['autoDelete']]);
        self::assertSame($at, $recurring['startDate']?->getTimestamp());
        self::assertSame(['cron(*/15 * * * ? *)', false], [$cron['expression'], $cron['autoDelete']]);
        self::assertStringStartsWith('at(', $async['expression']);
        self::assertTrue($async['autoDelete']);

        // The migration of an existing site makes the same ones
        $this->scheduler->schedules = [];
        self::assertGreaterThanOrEqual(4, $this->interceptor->synchronize());
        self::assertSame([], array_diff_key($created, $this->scheduler->schedules));
    }

    #[Test]
    public function cancellingRemovesTheSchedules(): void
    {
        as_schedule_recurring_action(time() + 60, 900, 'as_job', ['one']);
        as_unschedule_action('as_job', ['one']);
        self::assertSame([], $this->scheduler->schedules);

        // By hook alone and by group, Action Scheduler reports them together
        as_schedule_recurring_action(time() + 60, 900, 'as_job', ['one'], 'g1');
        as_schedule_single_action(time() + 60, 'as_job', ['two'], 'g1');
        as_schedule_recurring_action(time() + 60, 900, 'as_other', [], 'g2');
        as_schedule_recurring_action(time() + 60, 900, 'as_kept', [], 'g3');
        self::assertCount(4, $this->scheduler->schedules);

        as_unschedule_all_actions('as_job');
        self::assertCount(2, $this->scheduler->schedules);

        as_unschedule_all_actions('', [], 'g2');
        self::assertStringContainsString('as_kept', implode(array_column($this->scheduler->schedules, 'payload')));
        self::assertCount(1, $this->scheduler->schedules);
    }

    #[Test]
    public function singleActionRunsOnceHoweverOftenItsMessageArrives(): void
    {
        $id = as_schedule_single_action(time() + 60, 'as_job', ['日本語', ['n' => 1]]);
        $message = $this->message();

        ($this->handler)($message);
        ($this->handler)($message);

        self::assertSame([['日本語', ['n' => 1]]], $this->runs);
        self::assertSame('complete', \ActionScheduler::store()->get_status((string) $id));
    }

    #[Test]
    public function recurringActionStaysPendingAndKeepsItsSchedule(): void
    {
        as_schedule_recurring_action(time() + 60, 900, 'as_job', ['x']);
        $message = $this->message();

        ($this->handler)($message);
        ($this->handler)($message);

        self::assertCount(2, $this->runs);
        self::assertTrue(as_has_scheduled_action('as_job', ['x']));
        self::assertCount(1, $this->scheduler->schedules);
    }

    #[Test]
    public function endedActionIsNotRunAndItsScheduleIsRemoved(): void
    {
        $cancelled = as_schedule_recurring_action(time() + 60, 900, 'as_job', ['cancelled']);
        $cancelledMessage = $this->message();
        $schedules = $this->scheduler->schedules;
        as_unschedule_all_actions('as_job');

        // As if EventBridge had failed at the time
        $this->scheduler->schedules = $schedules;
        ($this->handler)($cancelledMessage);
        self::assertSame([], $this->scheduler->schedules);
        self::assertSame('canceled', \ActionScheduler::store()->get_status((string) $cancelled));

        $deleted = as_schedule_recurring_action(time() + 60, 900, 'as_job', ['deleted']);
        $deletedMessage = $this->message();
        \ActionScheduler::store()->delete_action((string) $deleted);
        ($this->handler)($deletedMessage);
        self::assertSame([], $this->scheduler->schedules);

        self::assertSame([], $this->runs);
        self::assertSame([], $this->logger->levels);
    }

    #[Test]
    public function failedStatusQueryIsNotTakenForADeletedAction(): void
    {
        global $wpdb;

        as_schedule_recurring_action(time() + 60, 900, 'as_job');
        $message = $this->message();
        $table = $wpdb->actionscheduler_actions;
        $wpdb->actionscheduler_actions = 'no_such_table';
        $wpdb->suppress_errors();

        try {
            ($this->handler)($message);
            self::fail('The message is to be retried.');
        } catch (\InvalidArgumentException) {
            self::assertCount(1, $this->scheduler->schedules);
            self::assertSame([], $this->runs);
        } finally {
            $wpdb->actionscheduler_actions = $table;
            $wpdb->suppress_errors(false);
        }
    }

    #[Test]
    public function runByHandLeavesNoScheduleOfThatRun(): void
    {
        $single = as_schedule_single_action(time() + 3600, 'as_job');
        \ActionScheduler::runner()->process_action($single, 'Admin List Table');
        self::assertCount(1, $this->runs);
        self::assertSame([], $this->scheduler->schedules);

        // A failed one is not run again either
        add_action('as_fails', static fn() => throw new \RuntimeException('no'));
        \ActionScheduler::runner()->process_action(as_schedule_single_action(time() + 3600, 'as_fails'), 'Admin List Table');
        self::assertSame([], $this->scheduler->schedules);

        // A recurring one goes on as a new action
        $recurring = as_schedule_recurring_action(time() + 3600, 900, 'as_job');
        \ActionScheduler::runner()->process_action($recurring, 'Admin List Table');
        self::assertCount(1, $this->scheduler->schedules);
        self::assertStringNotContainsString('_' . $recurring . '|', implode('|', array_keys($this->scheduler->schedules)) . '|');
    }

    #[Test]
    public function failuresOfEventBridgeAreLogged(): void
    {
        $this->scheduler->fails = true;

        $id = as_schedule_single_action(time() + 3600, 'as_job');
        self::assertSame(['error'], $this->logger->levels);

        \ActionScheduler::store()->cancel_action((string) $id);
        self::assertSame(['error', 'error'], $this->logger->levels);
    }

    /**
     * What EventBridge sends for the last schedule, as the consumer reads it.
     */
    private function message(): ActionSchedulerMessage
    {
        $payload = (string) (end($this->scheduler->schedules)['payload'] ?? '');
        $message = (new JsonSerializer())->decode(json_decode($payload, true, flags: \JSON_THROW_ON_ERROR))->getMessage();
        self::assertInstanceOf(ActionSchedulerMessage::class, $message);

        return $message;
    }
}
