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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use WPPack\Component\Scheduler\Bridge\EventBridge\Tests\FakeEventBridge;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\ScheduledEventsController;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SchedulerFactory;

#[CoversClass(ScheduledEventsController::class)]
final class ScheduledEventsControllerTest extends TestCase
{
    private FakeEventBridge $eventBridge;
    private ScheduledEventsController $controller;

    protected function setUp(): void
    {
        // Tests in processes of their own have changed the database
        wp_cache_flush();
        _set_cron_array([]);
        $this->eventBridge = new FakeEventBridge();
        $this->controller = new ScheduledEventsController(SchedulerFactory::createSynchronizer(
            $this->eventBridge->scheduler(),
            new SchedulerConfiguration(FakeEventBridge::QUEUE, FakeEventBridge::ROLE),
            new NullLogger(),
        ), new NullLogger(), $this->context(false));
    }

    protected function tearDown(): void
    {
        _set_cron_array([]);
    }

    #[Test]
    public function eventsAreListedWithTheirState(): void
    {
        $at = time() + 600;
        wp_schedule_event($at, 'hourly', 'my_hook', ['a' => '日本語 /']);
        $this->eventBridge->scheduler()->createScheduleRaw('wpcron_gone_40cd750b', 'rate(1 hour)', '{}');

        $response = $this->controller->getEvents();

        self::assertSame(200, $response->statusCode);
        [$event, $leftover] = json_decode($response->content, true)['events'];
        self::assertSame(
            ['wp-cron', 'missing', 'my_hook', '{"a":"日本語 /"}', 'hourly', gmdate('c', $at), 'rate(1 hour)'],
            [$event['source'], $event['status'], $event['hook'], $event['args'], $event['recurrence'], $event['nextRun'], $event['expression']],
        );
        self::assertSame(['wpcron_gone_40cd750b', 'leftover', '', null], [$leftover['id'], $leftover['status'], $leftover['hook'], $leftover['nextRun']]);
    }

    #[Test]
    public function synchronizingReturnsTheResultAndTheNewState(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'my_hook');

        $data = json_decode($this->controller->synchronize()->content, true);

        self::assertSame(['created' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0, 'failed' => 0], $data['result']);
        self::assertSame(['registered'], array_column($data['events'], 'status'));
    }

    #[Test]
    public function errorOfEventBridgeIsReported(): void
    {
        $this->eventBridge->refuse = 'schedules';

        foreach ([$this->controller->getEvents(), $this->controller->synchronize()] as $response) {
            self::assertSame(502, $response->statusCode);
            self::assertStringContainsString('Failed to list the schedules', json_decode($response->content, true)['message']);
        }
    }

    #[Test]
    public function administratorOfOneSiteDoesNotSeeTheDetailsOfAnError(): void
    {
        wp_set_current_user(0);
        $this->eventBridge->refuse = 'schedules';
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $synchronizer = SchedulerFactory::createSynchronizer($this->eventBridge->scheduler(), new SchedulerConfiguration(FakeEventBridge::QUEUE, FakeEventBridge::ROLE), new NullLogger());

        $response = (new ScheduledEventsController($synchronizer, $logger, $this->context(true)))->getEvents();

        self::assertSame(502, $response->statusCode);
        self::assertSame('EventBridge could not be reached. Ask your network administrator.', json_decode($response->content, true)['message']);
    }

    private function context(bool $isMultisite): BlogContextInterface
    {
        $context = $this->createMock(BlogContextInterface::class);
        $context->method('isMultisite')->willReturn($isMultisite);

        return $context;
    }
}
