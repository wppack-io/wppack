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
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleEntry;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleStatus;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Component\Scheduler\Exception\SchedulerException;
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

    private function synchronizer(FakeEventBridge $eventBridge): ScheduleSynchronizer
    {
        return new ScheduleSynchronizer($eventBridge->scheduler(), new EventBridgeScheduleFactory(), new SqsPayloadFactory(), wpCron: false);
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
        // Its first run, which Action Scheduler plans from the start of the minute
        self::assertGreaterThanOrEqual($at - 60, $cron['startDate']?->getTimestamp());
        self::assertStringStartsWith('at(', $async['expression']);
        self::assertTrue($async['autoDelete']);

        // The migration of an existing site makes the same ones, once
        $eventBridge = new FakeEventBridge();
        self::assertGreaterThanOrEqual(4, $this->synchronizer($eventBridge)->synchronize()->created);
        self::assertSame([], array_diff_key($created, $eventBridge->schedules));
        self::assertSame($recurring['payload'], $eventBridge->schedules[array_search($recurring, $created, true)]['Target']['Input']);

        $eventBridge->changes = [];
        $this->synchronizer($eventBridge)->synchronize();
        self::assertSame([], $eventBridge->changes);

        as_unschedule_action('as_job', ['b']);
        self::assertSame(1, $this->synchronizer($eventBridge)->synchronize()->deleted);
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
    public function singleActionInProgressIsNotRunASecondTime(): void
    {
        $id = as_schedule_single_action(time() + 60, 'as_nested');
        $message = $this->message();
        $refused = 0;
        // The duplicate arrives while the first is still handled
        add_action('as_nested', function () use ($message, &$refused): void {
            $this->runs[] = [];
            if (\count($this->runs) > 1) {
                return;
            }
            try {
                ($this->handler)($message);
            } catch (SchedulerException) {
                ++$refused;
            }
        });

        ($this->handler)($message);

        self::assertCount(1, $this->runs);
        self::assertSame(1, $refused);
        self::assertSame('complete', \ActionScheduler::store()->get_status((string) $id));
    }

    #[Test]
    public function crashedSingleActionIsRunAgainAfterTheTimeout(): void
    {
        global $wpdb;

        $id = as_schedule_single_action(time() + 60, 'as_job');
        $message = $this->message();
        \ActionScheduler::store()->log_execution((string) $id);

        try {
            ($this->handler)($message);
            self::fail('The message is to be delivered again.');
        } catch (SchedulerException) {
            self::assertSame([], $this->runs);
        }

        $wpdb->update($wpdb->actionscheduler_actions, ['last_attempt_gmt' => gmdate('Y-m-d H:i:s', time() - 901)], ['action_id' => $id]);
        ($this->handler)($message);

        self::assertCount(1, $this->runs);
        self::assertSame('complete', \ActionScheduler::store()->get_status((string) $id));
    }

    #[Test]
    public function failureIsRecordedAndRunAgain(): void
    {
        $id = as_schedule_single_action(time() + 60, 'as_fails_once');
        $message = $this->message();
        add_action('as_fails_once', function (): void {
            $this->runs[] = [];
            \count($this->runs) === 1 && throw new \TypeError('no');
        });

        try {
            ($this->handler)($message);
            self::fail('SQS is to retry.');
        } catch (\TypeError) {
            self::assertSame('failed', \ActionScheduler::store()->get_status((string) $id));
            $logs = \ActionScheduler::logger()->get_logs((string) $id);
            self::assertStringContainsString('EventBridge: no', end($logs)->get_message());
        }

        ($this->handler)($message);
        self::assertCount(2, $this->runs);
        self::assertSame('complete', \ActionScheduler::store()->get_status((string) $id));
    }

    #[Test]
    public function eachPlannedTimeOfARecurringActionIsRunOnce(): void
    {
        $id = as_schedule_recurring_action(time() - 60, 900, 'as_job', ['x']);
        $first = $this->message(time() - 60);
        $second = $this->message(time() + 840);

        ($this->handler)($first);
        ($this->handler)($first);
        self::assertCount(1, $this->runs);
        // Not past-due in the admin
        self::assertGreaterThan(time(), \ActionScheduler::store()->get_date((string) $id)->getTimestamp());

        ($this->handler)($second);
        ($this->handler)($first);
        self::assertCount(2, $this->runs);
        self::assertSame('pending', \ActionScheduler::store()->get_status((string) $id));
    }

    #[Test]
    public function failedRunOfARecurringActionIsRunAgain(): void
    {
        $id = as_schedule_recurring_action(time() - 60, 900, 'as_fails_once');
        $message = $this->message(time() - 60);
        add_action('as_fails_once', function (): void {
            $this->runs[] = [];
            \count($this->runs) === 1 && throw new \RuntimeException('no');
        });

        try {
            ($this->handler)($message);
            self::fail('SQS is to retry.');
        } catch (\RuntimeException) {
            self::assertSame('pending', \ActionScheduler::store()->get_status((string) $id));
        }

        ($this->handler)($message);
        ($this->handler)($message);
        self::assertCount(2, $this->runs);
    }

    #[Test]
    public function actionsLeftBehindGetANewSchedule(): void
    {
        global $wpdb;

        $this->scheduler->fails = true;
        $single = as_schedule_single_action(time() - 1000, 'as_job', ['single']);
        $recurring = as_schedule_recurring_action(time() - 1000, 3600, 'as_job', ['recurring']);
        as_schedule_single_action(time() - 60, 'as_job', ['not yet']);

        do_action('action_scheduler_before_process_queue');
        self::assertSame([], $this->scheduler->schedules);

        // EventBridge answers again; the last try was a while ago
        $this->scheduler->fails = false;
        $wpdb->query("UPDATE {$wpdb->actionscheduler_actions} SET last_attempt_gmt = scheduled_date_gmt");
        do_action('action_scheduler_before_process_queue');

        $ids = implode('|', array_keys($this->scheduler->schedules)) . '|';
        self::assertCount(2, $this->scheduler->schedules);
        self::assertStringContainsString("_{$single}|", $ids);
        self::assertStringContainsString("_{$recurring}|", $ids);

        // Not again while the new ones are on their way
        $this->scheduler->schedules = [];
        do_action('action_scheduler_before_process_queue');
        self::assertSame([], $this->scheduler->schedules);
    }

    #[Test]
    public function expressionThatEventBridgeLacksKeepsNothingElseBack(): void
    {
        // With a year, as the cron library of Action Scheduler allows
        self::assertGreaterThan(0, as_schedule_cron_action(time(), '0 3 * * * 2099', 'as_job', ['year']));
        self::assertSame(['error'], $this->logger->levels);
        as_schedule_single_action(time() + 60, 'as_job', ['other']);

        $eventBridge = new FakeEventBridge();
        $entries = $this->synchronizer($eventBridge)->entries();
        self::assertCount(1, array_filter($entries, static fn(ScheduleEntry $entry): bool => $entry->status === ScheduleStatus::Unsupported && $entry->error !== ''));
        $this->synchronizer($eventBridge)->synchronize();
        self::assertStringContainsString('other', implode(array_column(array_column($eventBridge->schedules, 'Target'), 'Input')));
    }

    #[Test]
    public function actionThatCannotBeReadIsNotTakenForComplete(): void
    {
        global $wpdb;

        $id = as_schedule_single_action(time() + 60, 'as_job', ['x']);
        $message = $this->message();
        $wpdb->update($wpdb->prefix . 'actionscheduler_actions', ['schedule' => serialize(false)], ['action_id' => $id]);

        try {
            ($this->handler)($message);
            self::fail('SQS is to retry');
        } catch (SchedulerException $e) {
            self::assertStringContainsString('could not be read', $e->getMessage());
        }

        self::assertSame(\ActionScheduler_Store::STATUS_PENDING, \ActionScheduler::store()->get_status((string) $id));
        self::assertSame([], $this->runs);
    }

    #[Test]
    public function scheduleOfAnActionThatCannotBeReadIsKept(): void
    {
        global $wpdb;

        $eventBridge = new FakeEventBridge();
        $broken = as_schedule_single_action(time() + 600, 'as_job', ['broken']);
        as_schedule_single_action(time() + 600, 'as_job', ['gone']);
        $this->synchronizer($eventBridge)->synchronize();
        $count = \count($eventBridge->schedules);

        $wpdb->update($wpdb->prefix . 'actionscheduler_actions', ['schedule' => serialize(false)], ['action_id' => $broken]);
        as_unschedule_action('as_job', ['gone']);

        self::assertSame(1, $this->synchronizer($eventBridge)->synchronize()->deleted);
        self::assertCount($count - 1, $eventBridge->schedules);
        self::assertNotSame([], preg_grep("/^as_[0-9a-f]+_{$broken}$/", array_keys($eventBridge->schedules)));
    }

    #[Test]
    public function messageCannotChooseTheHookOrItsArguments(): void
    {
        $calls = 0;
        add_action('named_by_message', static function () use (&$calls): void {
            ++$calls;
        });
        $id = as_schedule_single_action(time() + 60, 'as_job', ['stored']);

        ($this->handler)(new ActionSchedulerMessage('named_by_message', ['sent'], '', 0));
        ($this->handler)(new ActionSchedulerMessage('named_by_message', ['sent'], '', $id));

        self::assertSame(0, $calls);
        self::assertSame([['stored']], $this->runs);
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
    private function message(?int $scheduledTime = null): ActionSchedulerMessage
    {
        $payload = (string) (end($this->scheduler->schedules)['payload'] ?? '');
        self::assertStringContainsString('<aws.scheduler.scheduled-time>', $payload);
        if ($scheduledTime !== null) {
            $payload = str_replace('<aws.scheduler.scheduled-time>', gmdate('Y-m-d\TH:i:s\Z', $scheduledTime), $payload);
        }
        $message = (new JsonSerializer())->decode(json_decode($payload, true, flags: \JSON_THROW_ON_ERROR))->getMessage();
        self::assertInstanceOf(ActionSchedulerMessage::class, $message);

        return $message;
    }
}
