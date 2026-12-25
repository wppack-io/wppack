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
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\Handler\HandlerLocatorInterface;
use WPPack\Component\Messenger\MessageBusInterface;

/**
 * The message bus and the handlers of the plugins that are active on the site
 * of the message. They are there once WordPress is loaded, which is after the
 * Lambda function has been set up.
 */
final class KernelMessageBus implements MessageBusInterface, HandlerLocatorInterface
{
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        return $this->get(MessageBusInterface::class)->dispatch($message, $stamps);
    }

    public function getHandlers(object $message): iterable
    {
        return $this->get(HandlerLocator::class)->getHandlers($message);
    }

    public function handles(string $messageClass): bool
    {
        return $this->get(HandlerLocator::class)->handles($messageClass);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $service
     *
     * @return T
     */
    private function get(string $service): object
    {
        $kernel = Kernel::getInstance();
        $container = $kernel->isBooted() ? $kernel->getContainer() : null;

        if ($container === null || !$container->has($service)) {
            throw new \RuntimeException('There is no message bus: the EventBridge Scheduler plugin is not active on this site, or not configured.');
        }

        /** @var T $instance */
        $instance = $container->get($service);

        return $instance;
    }
}
