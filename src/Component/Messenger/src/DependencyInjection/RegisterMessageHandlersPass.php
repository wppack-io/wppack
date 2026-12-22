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

namespace WPPack\Component\Messenger\DependencyInjection;

use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Component\Messenger\Handler\HandlerLocator;

/**
 * Registers message handlers in the HandlerLocator: services with
 * #[AsMessageHandler] on the class or on methods, and services tagged with
 * 'messenger.message_handler'.
 *
 * The type of the method's first parameter is the message it handles, unless
 * the attribute's `handles` names another.
 */
final class RegisterMessageHandlersPass implements CompilerPassInterface
{
    public const TAG = 'messenger.message_handler';

    private const REGISTERED_TAG = 'wppack.message_handlers_registered';

    public function process(ContainerBuilder $builder): void
    {
        if (!$builder->hasDefinition(HandlerLocator::class)) {
            return;
        }

        $locatorDefinition = $builder->findDefinition(HandlerLocator::class);

        // Each plugin that registers this pass runs it on the same container
        if ($locatorDefinition->hasTag(self::REGISTERED_TAG)) {
            return;
        }

        $locatorDefinition->addTag(self::REGISTERED_TAG);

        $handlers = [];

        foreach ($builder->all() as $definition) {
            $class = $definition->getClass() ?? $definition->getId();

            if (!class_exists($class)) {
                continue;
            }

            foreach ($this->findHandlers(new \ReflectionClass($class), $definition->hasTag(self::TAG)) as [$attribute, $method]) {
                $messageClass = $attribute->handles ?? $this->resolveMessageClass($method);

                if ($messageClass !== null) {
                    $handlers[$attribute->priority][] = [$messageClass, [new Reference($definition->getId()), $method->getName()]];
                }
            }
        }

        krsort($handlers);

        foreach (array_merge(...$handlers) as $arguments) {
            $locatorDefinition->addMethodCall('addHandler', $arguments);
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return list<array{AsMessageHandler, \ReflectionMethod}>
     */
    private function findHandlers(\ReflectionClass $class, bool $tagged): array
    {
        $found = [];

        foreach ($class->getAttributes(AsMessageHandler::class) as $attribute) {
            $attribute = $attribute->newInstance();
            $method = $attribute->method ?? '__invoke';

            if ($class->hasMethod($method)) {
                $found[] = [$attribute, $class->getMethod($method)];
            }
        }

        foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(AsMessageHandler::class) as $attribute) {
                $found[] = [$attribute->newInstance(), $method];
            }
        }

        if ($found === [] && $tagged && $class->hasMethod('__invoke')) {
            $found[] = [new AsMessageHandler(), $class->getMethod('__invoke')];
        }

        return $found;
    }

    private function resolveMessageClass(\ReflectionMethod $method): ?string
    {
        $type = ($method->getParameters()[0] ?? null)?->getType();

        return $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }
}
