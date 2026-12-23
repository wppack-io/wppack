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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Tests\Interceptor;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

final class ActionSchedulerInterceptorTest extends TestCase
{
    private ActionSchedulerInterceptor $interceptor;
    private SpyScheduler $scheduler;

    protected function setUp(): void
    {
        $this->scheduler = new SpyScheduler();
        $this->interceptor = new ActionSchedulerInterceptor(
            $this->scheduler,
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
        );
    }

    protected function tearDown(): void
    {
        $this->interceptor->unregister();
    }

    #[Test]
    public function registerAddsAllHooks(): void
    {
        $this->interceptor->register();

        self::assertIsInt(has_action('action_scheduler_stored_action', [$this->interceptor, 'onStoredAction']));
        self::assertIsInt(has_action('action_scheduler_canceled_action', [$this->interceptor, 'onCanceledAction']));
        self::assertIsInt(has_action('action_scheduler_bulk_cancel_actions', [$this->interceptor, 'onBulkCanceledActions']));
        self::assertIsInt(has_action('action_scheduler_begin_execute', [$this->interceptor, 'onBeginExecute']));
        self::assertIsInt(has_filter('action_scheduler_queue_runner_concurrent_batches', [$this->interceptor, 'onConcurrentBatches']));
    }

    #[Test]
    public function unregisterRemovesAllHooks(): void
    {
        $this->interceptor->register();
        $this->interceptor->unregister();

        self::assertFalse(has_action('action_scheduler_stored_action', [$this->interceptor, 'onStoredAction']));
        self::assertFalse(has_action('action_scheduler_canceled_action', [$this->interceptor, 'onCanceledAction']));
        self::assertFalse(has_action('action_scheduler_bulk_cancel_actions', [$this->interceptor, 'onBulkCanceledActions']));
        self::assertFalse(has_action('action_scheduler_begin_execute', [$this->interceptor, 'onBeginExecute']));
        self::assertFalse(has_filter('action_scheduler_queue_runner_concurrent_batches', [$this->interceptor, 'onConcurrentBatches']));
    }

    #[Test]
    public function onConcurrentBatchesReturnsZero(): void
    {
        self::assertSame(0, $this->interceptor->onConcurrentBatches(5));
    }

    #[Test]
    public function onConcurrentBatchesReturnsZeroForNullInput(): void
    {
        self::assertSame(0, $this->interceptor->onConcurrentBatches(null));
    }

    #[Test]
    public function onStoredActionReturnsEarlyWhenActionSchedulerNotAvailable(): void
    {
        if (class_exists(\ActionScheduler::class)) {
            self::markTestSkipped('This test requires Action Scheduler to NOT be available.');
        }

        // Should return early without calling scheduler
        $this->interceptor->onStoredAction(123);

        self::assertCount(0, $this->scheduler->createScheduleRawCalls);
    }

    #[Test]
    public function onCanceledActionReturnsEarlyWhenActionSchedulerNotAvailable(): void
    {
        if (class_exists(\ActionScheduler::class)) {
            self::markTestSkipped('This test requires Action Scheduler to NOT be available.');
        }

        // Should return early without calling scheduler
        $this->interceptor->onCanceledAction(456);

        self::assertCount(0, $this->scheduler->unscheduleCalls);
    }

    #[Test]
    public function synchronizeReturnsZeroWhenActionSchedulerNotAvailable(): void
    {
        if (class_exists(\ActionScheduler::class)) {
            self::markTestSkipped('This test requires Action Scheduler to NOT be available.');
        }

        $count = $this->interceptor->synchronize();

        self::assertSame(0, $count);
        self::assertCount(0, $this->scheduler->createScheduleRawCalls);
    }
}
