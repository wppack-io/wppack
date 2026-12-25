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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Lambda;

use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\MessageBusInterface;

/**
 * The message bus of the plugins that are active on the site of the message.
 * It is there once WordPress is loaded, which is after the Lambda function has
 * been set up.
 */
final class KernelMessageBus implements MessageBusInterface
{
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $kernel = Kernel::getInstance();
        $container = $kernel->isBooted() ? $kernel->getContainer() : null;

        if ($container === null || !$container->has(MessageBusInterface::class)) {
            throw new \RuntimeException('There is no message bus: the EventBridge Scheduler plugin is not active on this site, or not configured.');
        }

        /** @var MessageBusInterface $bus */
        $bus = $container->get(MessageBusInterface::class);

        return $bus->dispatch($message, $stamps);
    }
}
