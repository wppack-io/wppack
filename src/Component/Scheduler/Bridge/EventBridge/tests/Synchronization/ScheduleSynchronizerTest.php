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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Tests\Synchronization;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Exception\EventBridgeException;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleDefinition;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleDefinitionFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleEntry;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSource;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleStatus;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\SynchronizationResult;
use WPPack\Component\Scheduler\Bridge\EventBridge\Tests\FakeEventBridge;
use WPPack\Component\Scheduler\Message\WpCronMessage;

#[CoversClass(ScheduleSynchronizer::class)]
#[CoversClass(ScheduleDefinition::class)]
#[CoversClass(ScheduleDefinitionFactory::class)]
#[CoversClass(EventBridgeScheduler::class)]
final class ScheduleSynchronizerTest extends TestCase
{
    private FakeEventBridge $eventBridge;

    protected function setUp(): void
    {
        // Tests in processes of their own have changed the database
        wp_cache_flush();
        _set_cron_array([]);
        $this->eventBridge = new FakeEventBridge();
    }

    protected function tearDown(): void
    {
        _set_cron_array([]);
    }

    #[Test]
    public function secondRunChangesNothing(): void
    {
        $now = time();
        wp_schedule_event($now + 600, 'hourly', 'ahead', ['a']);
        wp_schedule_event($now - 5400, 'daily', 'overdue_recurring');
        wp_schedule_single_event($now + 7200, 'once');
        wp_schedule_single_event($now - 120, 'overdue_once');

        self::assertEquals(new SynchronizationResult(created: 4), $this->synchronizer()->synchronize());
        $schedules = $this->eventBridge->schedules;
        $this->eventBridge->changes = [];

        self::assertEquals(new SynchronizationResult(unchanged: 4), $this->synchronizer()->synchronize());
        self::assertSame([], $this->eventBridge->changes);
        self::assertSame($schedules, $this->eventBridge->schedules);
    }

    #[Test]
    public function schedulesOfTheInterceptorNeedNoChange(): void
    {
        $interceptor = new WpCronInterceptor($this->eventBridge->scheduler(), new EventBridgeScheduleFactory(), new SqsPayloadFactory());
        $interceptor->register();

        try {
            wp_schedule_event(time() + 600, 'hourly', 'recurring');
            wp_schedule_single_event(time() + 600, 'once', ['x' => 1]);
        } finally {
            $interceptor->unregister();
        }

        self::assertEquals(new SynchronizationResult(unchanged: 2), $this->synchronizer()->synchronize());
    }

    #[Test]
    public function runOfARecurringEventNeedsNoChange(): void
    {
        // Not in whole minutes: EventBridge runs it every two
        add_filter('cron_schedules', $schedules = static fn(array $all): array => $all + ['ninety' => ['interval' => 90, 'display' => 'x']]);
        $at = time() - 10;
        wp_schedule_event($at, 'ninety', 'job');
        $this->synchronizer()->synchronize();
        $id = array_key_first($this->eventBridge->schedules);
        $this->eventBridge->schedules[$id]['StartDate'] = $at;

        (new WpCronMessageHandler())(new WpCronMessage('job', md5(serialize([])), 'ninety', 0, gmdate('c', $at)));
        remove_filter('cron_schedules', $schedules);

        self::assertSame($at + 120, wp_next_scheduled('job'));
        self::assertEquals(new SynchronizationResult(unchanged: 1), $this->synchronizer()->synchronize());
    }

    #[Test]
    public function schedulesAreMadeToMatchTheEvents(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'changed');
        wp_schedule_event(time() + 600, 'hourly', 'disabled');
        wp_schedule_event(time() + 600, 'hourly', 'moved');
        wp_schedule_event(time() + 600, 'hourly', 'gone');
        $this->eventBridge->scheduler()->createScheduleRaw('my-own-job', 'rate(1 hour)', '{}');
        $this->synchronizer()->synchronize();

        $id = static fn(string $hook): string => (new ScheduleIdGenerator())->forWpCronEvent($hook, [], 'hourly', 0);
        $this->eventBridge->schedules[$id('changed')]['ScheduleExpression'] = 'rate(5 hours)';
        $this->eventBridge->schedules[$id('disabled')]['State'] = 'DISABLED';
        $this->eventBridge->schedules[$id('moved')]['StartDate'] += 60;
        wp_clear_scheduled_hook('gone');
        wp_schedule_single_event(time() + 600, 'new');

        self::assertEqualsCanonicalizing(
            ['disabled' => 'outdated', 'new' => 'missing', '' => 'leftover'],
            array_diff($this->statuses(), ['registered']),
        );
        self::assertEquals(
            new SynchronizationResult(created: 1, updated: 3, deleted: 1),
            $this->synchronizer()->synchronize(),
        );
        self::assertEquals(new SynchronizationResult(unchanged: 4), $this->synchronizer()->synchronize());
        self::assertArrayHasKey('my-own-job', $this->eventBridge->schedules);
    }

    #[Test]
    public function schedulesForAnotherQueueAreNotDeleted(): void
    {
        $this->eventBridge->scheduler('arn:aws:sqs:us-east-1:123456789012:staging')
            ->createScheduleRaw('wpcron_job_40cd750b', 'rate(1 hour)', '{}');

        self::assertEquals(new SynchronizationResult(), $this->synchronizer()->synchronize());
        self::assertCount(1, $this->eventBridge->schedules);
    }

    #[Test]
    public function schedulesOfASourceThatIsTurnedOffAreDeleted(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'job');
        $this->synchronizer()->synchronize();
        // Action Scheduler is not loaded here
        $this->eventBridge->scheduler()->createScheduleRaw('as_0123456789abcdef_1', 'rate(1 hour)', '{}');

        self::assertEquals(new SynchronizationResult(deleted: 1), $this->synchronizer(wpCron: false)->synchronize());
        self::assertSame(['as_0123456789abcdef_1'], array_keys($this->eventBridge->schedules));

        $this->synchronizer(wpCron: false, actionScheduler: false)->synchronize();
        self::assertSame([], $this->eventBridge->schedules);
        self::assertNotFalse(wp_next_scheduled('job'));
    }

    #[Test]
    public function failedOneTimeEventIsNotRunAgain(): void
    {
        $at = time() - 60;
        wp_schedule_single_event($at, 'failing');
        add_action('failing', $fail = static fn() => throw new \RuntimeException('Broken'));
        $message = new WpCronMessage('failing', md5(serialize([])), false, $at);

        try {
            (new WpCronMessageHandler())($message);
            self::fail('SQS is to retry');
        } catch (\RuntimeException) {
        }

        self::assertSame(['failing' => 'failed'], $this->statuses());
        self::assertEquals(new SynchronizationResult(unchanged: 1), $this->synchronizer()->synchronize());
        self::assertSame([], $this->eventBridge->schedules);

        // The retry finds it
        remove_action('failing', $fail);
        (new WpCronMessageHandler())($message);
        self::assertSame([], $this->statuses());
    }

    #[Test]
    public function failedEventCanBeScheduledAgain(): void
    {
        $interceptor = new WpCronInterceptor($this->eventBridge->scheduler(), new EventBridgeScheduleFactory(), new SqsPayloadFactory());
        $interceptor->register();
        $now = time();
        _set_cron_array([$now - 60 => ['again' => [md5(serialize([])) => ['schedule' => false, 'args' => [], 'failed' => $now]]]]);

        try {
            self::assertFalse(wp_next_scheduled('again'));
            self::assertTrue(wp_schedule_single_event($now + 5, 'again'));
            self::assertSame($now + 5, wp_next_scheduled('again'));
            self::assertFalse(wp_schedule_single_event($now + 5, 'again'));
            self::assertFalse(wp_next_scheduled('other'));

            wp_schedule_event($now + 600, 'hourly', 'recurring', ['a']);
            self::assertEquals(
                (object) ['hook' => 'recurring', 'timestamp' => $now + 600, 'schedule' => 'hourly', 'args' => ['a'], 'interval' => 3600],
                wp_get_scheduled_event('recurring', ['a']),
            );
        } finally {
            $interceptor->unregister();
        }
    }

    #[Test]
    public function oddEventKeepsNothingElseBack(): void
    {
        $at = time() + 600;
        $key = md5(serialize([]));
        _set_cron_array([$at => [
            'float' => [$key => ['schedule' => 'half', 'args' => [], 'interval' => 1800.0]],
            'string' => [$key => ['schedule' => 'text', 'args' => [], 'interval' => '3600']],
            'infinite' => ['x' => ['schedule' => false, 'args' => [\INF]]],
            'normal' => [$key => ['schedule' => false, 'args' => []]],
        ]]);

        self::assertEquals(new SynchronizationResult(created: 3, unchanged: 1), $this->synchronizer()->synchronize());
        self::assertEqualsCanonicalizing(['rate(30 minutes)', 'rate(1 hour)', gmdate('\a\t(Y-m-d\TH:i:s)', $at)], array_column($this->eventBridge->schedules, 'ScheduleExpression'));
        self::assertSame('unsupported', $this->statuses()['infinite']);
    }

    #[Test]
    public function manyLeftoversAreDeletedAndErrorsCounted(): void
    {
        for ($i = 0; $i < 120; ++$i) {
            $this->eventBridge->schedules[$id = \sprintf('wpcron_gone%03d_40cd750b', $i)] = ['Name' => $id, 'State' => 'ENABLED', 'Target' => ['Arn' => FakeEventBridge::QUEUE, 'RoleArn' => FakeEventBridge::ROLE]];
        }
        $this->eventBridge->refuse = 'gone007';

        self::assertEquals(new SynchronizationResult(deleted: 119, failed: 1), $this->synchronizer()->synchronize());
        self::assertSame(['wpcron_gone007_40cd750b'], array_keys($this->eventBridge->schedules));
    }

    #[Test]
    public function scheduleOfAnotherInstallationInTheGroupIsLeftAlone(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'shared');
        $id = (new ScheduleIdGenerator())->forWpCronEvent('shared', [], 'hourly', 0);
        $other = $this->eventBridge->scheduler('arn:aws:sqs:us-east-1:123456789012:other');
        $other->createScheduleRaw($id, 'rate(1 hour)', '{"other":1}');
        $before = $this->eventBridge->schedules;

        self::assertEquals(new SynchronizationResult(failed: 1), $this->synchronizer()->synchronize());
        try {
            $this->eventBridge->scheduler()->unschedule($id);
            self::fail('It is not ours');
        } catch (EventBridgeException $e) {
            self::assertStringContainsString('sends to another queue', $e->getMessage());
        }
        self::assertSame($before, $this->eventBridge->schedules);

        $other->unschedule($id);
        self::assertSame([], $this->eventBridge->schedules);
    }

    #[Test]
    public function argumentsThatAreNotAnArrayAreLeftToWordPress(): void
    {
        $interceptor = new WpCronInterceptor($this->eventBridge->scheduler(), new EventBridgeScheduleFactory(), new SqsPayloadFactory());
        $interceptor->register();

        try {
            wp_schedule_event(time() + 600, 'hourly', 'odd', ''); // @phpstan-ignore argument.type
            wp_schedule_event(time() + 600, 'hourly', 'normal');

            self::assertEqualsCanonicalizing(['odd' => 'unsupported', 'normal' => 'registered'], $this->statuses());
            self::assertEquals(new SynchronizationResult(unchanged: 2), $this->synchronizer()->synchronize());

            self::assertSame(1, wp_unschedule_hook('odd'));
            self::assertSame(['normal' => 'registered'], $this->statuses());
        } finally {
            $interceptor->unregister();
        }
    }

    #[Test]
    public function oldFailuresAreForgotten(): void
    {
        $now = time();
        $failed = static fn(int $days): array => [md5(serialize([])) => ['schedule' => false, 'args' => [], 'failed' => $now - $days * 86400]];
        _set_cron_array([$now - 20 * 86400 => ['old' => $failed(15), 'recent' => $failed(13)]]);

        $this->synchronizer()->synchronize();

        self::assertSame(['recent' => 'failed'], $this->statuses());
    }

    #[Test]
    public function eventThatComesBackDuringTheSynchronizationKeepsItsSchedule(): void
    {
        $id = (new ScheduleIdGenerator())->forWpCronEvent('back', [], 'hourly', 0);
        $this->eventBridge->scheduler()->createScheduleRaw($id, 'rate(1 hour)', '{}');
        wp_schedule_event(time() + 600, 'hourly', 'new');
        $this->eventBridge->onChange = static function (): void {
            wp_schedule_event(time() + 600, 'hourly', 'back');
        };

        self::assertSame(0, $this->synchronizer()->synchronize()->deleted);
        self::assertArrayHasKey($id, $this->eventBridge->schedules);
    }

    #[Test]
    public function eventsWithTheSameScheduleKeepOneOfThem(): void
    {
        $now = time();
        wp_schedule_event($now + 600, 'hourly', 'twice');
        wp_schedule_event($now + 1200, 'hourly', 'twice');
        $this->synchronizer()->synchronize();

        // The first one runs: now the other is the next
        wp_unschedule_event($now + 600, 'twice');
        wp_schedule_event($now + 4200, 'hourly', 'twice');
        $this->eventBridge->schedules[array_key_first($this->eventBridge->schedules)]['StartDate'] = $now - 3000;

        $this->synchronizer()->synchronize();
        $this->eventBridge->changes = [];
        $this->synchronizer()->synchronize();

        self::assertSame([], $this->eventBridge->changes);
    }

    #[Test]
    public function refusedRequestIsLoggedAndTheOthersGoOn(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'refused');
        wp_schedule_event(time() + 600, 'hourly', 'allowed');
        $this->eventBridge->refuse = 'refused';
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        self::assertEquals(new SynchronizationResult(created: 1, failed: 1), $this->synchronizer(logger: $logger)->synchronize());

        $this->eventBridge->refuse = null;
        self::assertEquals(new SynchronizationResult(created: 1, unchanged: 1), $this->synchronizer()->synchronize());
    }

    #[Test]
    public function nothingIsChangedWhenTheSchedulesCannotBeListed(): void
    {
        $this->eventBridge->refuse = 'schedules';

        $this->expectException(EventBridgeException::class);
        $this->synchronizer()->synchronize();
    }

    #[Test]
    public function nothingIsDeletedWhenTheEventsCannotBeRead(): void
    {
        global $wpdb;

        wp_schedule_event(time() + 600, 'hourly', 'job');
        $this->synchronizer()->synchronize();

        $options = $wpdb->options;
        $suppressed = $wpdb->suppress_errors();
        $wpdb->options = 'missing_table';
        try {
            $this->synchronizer()->synchronize();
            self::fail('The events could not be read');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('could not be read', $e->getMessage());
        } finally {
            $wpdb->options = $options;
            $wpdb->suppress_errors($suppressed);
        }

        self::assertCount(1, $this->eventBridge->schedules);
    }

    /**
     * @return array<string, string> by hook
     */
    private function statuses(): array
    {
        $entries = $this->synchronizer()->entries();
        self::assertSame([], array_filter($entries, static fn(ScheduleEntry $entry): bool => $entry->source !== ScheduleSource::WpCron));

        return array_combine(
            array_map(static fn(ScheduleEntry $entry): string => $entry->hook, $entries),
            array_map(static fn(ScheduleEntry $entry): string => $entry->status->value, $entries),
        );
    }

    private function synchronizer(bool $wpCron = true, bool $actionScheduler = true, ?LoggerInterface $logger = null): ScheduleSynchronizer
    {
        return new ScheduleSynchronizer(
            $this->eventBridge->scheduler(),
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
            $logger,
            $wpCron,
            $actionScheduler,
        );
    }
}
