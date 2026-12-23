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
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;

final class ActionSchedulerMessageHandlerTest extends TestCase
{
    private ActionSchedulerMessageHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new ActionSchedulerMessageHandler();
    }

    #[Test]
    public function invokeCallsDoActionRefArray(): void
    {
        $called = false;
        $receivedArgs = [];

        $callback = static function () use (&$called, &$receivedArgs): void {
            $called = true;
            $receivedArgs = \func_get_args();
        };

        add_action('test_as_handler_hook', $callback, 10, 2);

        try {
            $message = new ActionSchedulerMessage(
                hook: 'test_as_handler_hook',
                args: ['value1', 'value2'],
                group: 'test-group',
                actionId: 0,
            );

            ($this->handler)($message);

            self::assertTrue($called, 'do_action_ref_array should have called the hook callback');
            self::assertSame(['value1', 'value2'], $receivedArgs);
        } finally {
            remove_action('test_as_handler_hook', $callback, 10);
        }
    }

    #[Test]
    public function invokeDoesNotFailWithZeroActionId(): void
    {
        $message = new ActionSchedulerMessage(
            hook: 'test_as_handler_noop_hook',
            args: [],
            group: '',
            actionId: 0,
        );

        // Should not throw
        ($this->handler)($message);

        self::assertTrue(true);
    }

    #[Test]
    public function handlerHasAsMessageHandlerAttribute(): void
    {
        $ref = new \ReflectionClass(ActionSchedulerMessageHandler::class);
        $attributes = $ref->getAttributes(\WPPack\Component\Messenger\Attribute\AsMessageHandler::class);

        self::assertCount(1, $attributes);
    }
}
