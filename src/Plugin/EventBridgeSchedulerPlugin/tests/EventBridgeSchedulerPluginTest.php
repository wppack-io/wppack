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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Tests\FakeEventBridge;
use WPPack\Component\Scheduler\Message\WpCronMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\Installation;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;
use WPPack\Plugin\EventBridgeSchedulerPlugin\DependencyInjection\EventBridgeSchedulerPluginServiceProvider;
use WPPack\Plugin\EventBridgeSchedulerPlugin\EventBridgeSchedulerPlugin;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Lambda\KernelMessageBus;
use WPPack\Plugin\EventBridgeSchedulerPlugin\ScheduleRemoval;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SchedulerFactory;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SynchronizationTask;

#[CoversClass(EventBridgeSchedulerPlugin::class)]
#[CoversClass(EventBridgeSchedulerPluginServiceProvider::class)]
#[CoversClass(KernelMessageBus::class)]
#[CoversClass(Installation::class)]
#[CoversClass(ScheduleRemoval::class)]
#[CoversClass(SchedulerFactory::class)]
#[CoversClass(SynchronizationTask::class)]
final class EventBridgeSchedulerPluginTest extends TestCase
{
    private const HOOKS = ['pre_schedule_event', 'pre_reschedule_event', 'pre_unschedule_event', 'pre_clear_scheduled_hook', 'pre_unschedule_hook', 'pre_get_ready_cron_jobs', 'action_scheduler_stored_action'];

    /** @var array<string, \WP_Hook> */
    private array $filters;

    protected function setUp(): void
    {
        // Tests in processes of their own have changed the database
        wp_cache_flush();
        $this->filters = array_map(static fn(\WP_Hook $hook): \WP_Hook => clone $hook, $GLOBALS['wp_filter']);
        _set_cron_array([]);
        Kernel::resetInstance();
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_filter'] = $this->filters;
        delete_site_option(SchedulerConfiguration::OPTION_NAME);
        delete_site_option(Installation::OPTION_NAME);
        _set_cron_array([]);
        Kernel::resetInstance();
    }

    #[Test]
    public function withoutSettingsOnlyTheSettingsPageIsThere(): void
    {
        $plugin = $this->plugin();
        $plugin->intercept();
        foreach (self::HOOKS as $hook) {
            self::assertFalse(has_filter($hook));
        }

        $container = $this->boot($plugin);
        self::assertFalse($container->has(EventBridgeScheduler::class));
        self::assertFalse(wp_next_scheduled(SynchronizationTask::HOOK));

        $this->expectExceptionMessage('There is no message bus');
        (new KernelMessageBus())->dispatch(new WpCronMessage('x', 'y'));
    }

    #[Test]
    public function onlyTheChosenSourceIsIntercepted(): void
    {
        $this->configure(['wpCron' => false]);
        $this->plugin()->intercept();
        self::assertFalse(has_filter('pre_schedule_event'));
        self::assertTrue(has_filter('action_scheduler_stored_action'));

        remove_all_filters('action_scheduler_stored_action');
        $this->configure(['wpCron' => true, 'actionScheduler' => false]);
        $this->plugin()->intercept();
        self::assertTrue(has_filter('pre_schedule_event'));
        self::assertFalse(has_filter('action_scheduler_stored_action'));
    }

    #[Test]
    public function messageRunsItsEventOnce(): void
    {
        $this->configure();
        $container = $this->boot($this->plugin());
        self::assertSame($container->get(EventBridgeScheduler::class), $container->get(SchedulerInterface::class));
        self::assertTrue($container->has(MessageBusInterface::class));

        $at = time() - 5;
        wp_schedule_single_event($at, 'my_hook', ['a']);
        $runs = [];
        add_action('my_hook', static function (string $argument) use (&$runs): void {
            $runs[] = $argument;
        });

        $message = new WpCronMessage('my_hook', md5(serialize(['a'])), false, $at);
        (new KernelMessageBus())->dispatch($message);
        (new KernelMessageBus())->dispatch($message);

        self::assertSame(['a'], $runs);
    }

    #[Test]
    public function synchronizationIsScheduledOnce(): void
    {
        $this->configure();
        $this->boot($this->plugin());
        $next = wp_next_scheduled(SynchronizationTask::HOOK);

        self::assertEqualsWithDelta(time() + 60, $next, 2);
        self::assertSame('hourly', wp_get_schedule(SynchronizationTask::HOOK));

        $eventBridge = new FakeEventBridge();
        $task = new SynchronizationTask(SchedulerFactory::createSynchronizer(
            $eventBridge->scheduler(),
            new SchedulerConfiguration(FakeEventBridge::QUEUE, FakeEventBridge::ROLE),
            SchedulerFactory::createLogger(),
        ));
        remove_all_actions(SynchronizationTask::HOOK);
        $task->register();
        self::assertSame($next, wp_next_scheduled(SynchronizationTask::HOOK));

        do_action(SynchronizationTask::HOOK);
        self::assertSame(['wpcron_' . SynchronizationTask::HOOK . '_d751713'], array_map(
            static fn(string $id): string => substr($id, 0, -1),
            array_keys($eventBridge->schedules),
        ));
    }

    #[Test]
    public function overdueSynchronizationIsScheduledAgain(): void
    {
        // Its schedule is gone, and with it what would bring the others back
        wp_schedule_event(time() - 1200, 'hourly', SynchronizationTask::HOOK);
        $this->configure();
        $this->boot($this->plugin());

        self::assertEqualsWithDelta(time() + 60, wp_next_scheduled(SynchronizationTask::HOOK), 2);
        self::assertCount(1, array_filter(_get_cron_array(), static fn(array $hooks): bool => isset($hooks[SynchronizationTask::HOOK])));
    }

    #[Test]
    public function copyOfTheSiteDoesNotTouchTheSchedules(): void
    {
        $this->configure();
        update_site_option(Installation::OPTION_NAME, 'original.example');

        $plugin = $this->plugin();
        $plugin->intercept();
        foreach (self::HOOKS as $hook) {
            self::assertFalse(has_filter($hook));
        }
        self::assertFalse($this->boot($plugin)->has(EventBridgeScheduler::class));
        self::assertSame('original.example', Installation::recorded());

        Installation::record(replace: true);
        $this->plugin()->intercept();
        self::assertTrue(has_filter('pre_schedule_event'));
    }

    #[Test]
    public function siteIsRecordedWhenItIsFirstUsed(): void
    {
        $this->configure();
        $this->plugin()->intercept();

        self::assertSame(Installation::current(), Installation::recorded());
        self::assertStringNotContainsString('://', Installation::current());
        self::assertFalse(Installation::isCopy());
    }

    #[Test]
    public function removalDeletesTheSchedulesAndKeepsTheEvents(): void
    {
        $eventBridge = new FakeEventBridge();
        wp_schedule_event(time() + 600, 'hourly', 'my_hook');
        $this->synchronize($eventBridge);
        $eventBridge->scheduler()->createScheduleRaw('my-own-job', 'rate(1 hour)', '{}');

        $this->removal($eventBridge)->removeFromCurrentSite();

        self::assertSame(['my-own-job'], array_keys($eventBridge->schedules));
        self::assertNotFalse(wp_next_scheduled('my_hook'));
    }

    #[Test]
    public function removalDoesNotNeedAccessToEventBridge(): void
    {
        $eventBridge = new FakeEventBridge();
        $eventBridge->refuse = 'schedules';

        $this->removal($eventBridge)->removeFromCurrentSite();

        self::assertSame([], $eventBridge->changes);
    }

    #[Test]
    public function schedulesOfASiteThatIsClosedAreDeleted(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Only a multisite has more sites.');
        }

        $eventBridge = new FakeEventBridge();
        $this->removal($eventBridge)->register();

        foreach (['archive_blog', 'make_spam_blog', 'make_delete_blog'] as $action) {
            wp_schedule_event(time() + 600, 'hourly', 'my_hook');
            $this->synchronize($eventBridge);
            self::assertCount(1, $eventBridge->schedules);

            do_action($action, get_current_blog_id());
            self::assertSame([], $eventBridge->schedules);
        }
    }

    #[Test]
    public function eventsOfASiteWithoutThePluginAreLeftToWordPress(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Only a multisite has more sites.');
        }

        $this->configure();
        $this->plugin()->intercept();
        self::assertTrue(has_filter('pre_schedule_event'));

        // The plugin is active on neither, as far as the option tells
        do_action('switch_blog', 9999, get_current_blog_id(), 'switch');
        self::assertFalse(has_filter('pre_schedule_event'));
        self::assertFalse(has_filter('action_scheduler_stored_action'));

        do_action('switch_blog', get_current_blog_id(), 9999, 'restore');
        self::assertTrue(has_filter('pre_schedule_event'));
        self::assertTrue(has_filter('action_scheduler_stored_action'));
    }

    private function synchronize(FakeEventBridge $eventBridge): void
    {
        SchedulerFactory::createSynchronizer(
            $eventBridge->scheduler(),
            new SchedulerConfiguration(FakeEventBridge::QUEUE, FakeEventBridge::ROLE),
            new NullLogger(),
        )->synchronize();
    }

    private function removal(FakeEventBridge $eventBridge): ScheduleRemoval
    {
        return new ScheduleRemoval($eventBridge->scheduler(), new SchedulerConfiguration(FakeEventBridge::QUEUE, FakeEventBridge::ROLE), new NullLogger());
    }

    private function plugin(): EventBridgeSchedulerPlugin
    {
        return new EventBridgeSchedulerPlugin(\dirname(__DIR__) . '/wppack-eventbridge-scheduler.php');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function configure(array $settings = []): void
    {
        SchedulerConfiguration::save($settings + ['queueArn' => FakeEventBridge::QUEUE, 'roleArn' => FakeEventBridge::ROLE]);
    }

    private function boot(EventBridgeSchedulerPlugin $plugin): \WPPack\Component\DependencyInjection\Container
    {
        Kernel::registerPlugin($plugin);

        return Kernel::getInstance()->boot();
    }
}
