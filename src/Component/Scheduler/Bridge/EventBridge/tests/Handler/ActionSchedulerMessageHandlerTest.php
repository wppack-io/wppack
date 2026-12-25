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
    public function hookOfAMessageDoesNotRunWithoutItsAction(): void
    {
        if (class_exists(\ActionScheduler::class)) {
            self::markTestSkipped('This test requires Action Scheduler to NOT be available.');
        }

        $calls = 0;
        $callback = static function () use (&$calls): void {
            ++$calls;
        };
        add_action('named_by_message', $callback);

        try {
            foreach ([0, 1] as $actionId) {
                ($this->handler)(new ActionSchedulerMessage('named_by_message', [], '', $actionId));
            }
        } finally {
            remove_action('named_by_message', $callback);
        }

        self::assertSame(0, $calls);
    }

    #[Test]
    public function handlerHasAsMessageHandlerAttribute(): void
    {
        $ref = new \ReflectionClass(ActionSchedulerMessageHandler::class);
        $attributes = $ref->getAttributes(\WPPack\Component\Messenger\Attribute\AsMessageHandler::class);

        self::assertCount(1, $attributes);
    }
}
