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

namespace WPPack\Component\Security\DependencyInjection;

use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Security\Attribute\AsAuthenticator;
use WPPack\Component\Security\Authentication\AuthenticationManager;

final class RegisterAuthenticatorsPass implements CompilerPassInterface
{
    private const REGISTERED_TAG = 'wppack.authenticators_registered';

    public function process(ContainerBuilder $builder): void
    {
        if (!$builder->hasDefinition(AuthenticationManager::class)) {
            return;
        }

        $managerDefinition = $builder->findDefinition(AuthenticationManager::class);

        // Each plugin that registers this pass runs it on the same container
        if ($managerDefinition->hasTag(self::REGISTERED_TAG)) {
            return;
        }

        $managerDefinition->addTag(self::REGISTERED_TAG);

        $authenticators = [];

        foreach ($builder->all() as $definition) {
            $class = $definition->getClass() ?? $definition->getId();
            $attribute = class_exists($class)
                ? ((new \ReflectionClass($class))->getAttributes(AsAuthenticator::class)[0] ?? null)?->newInstance()
                : null;

            if ($attribute !== null || $definition->hasTag('security.authenticator')) {
                $authenticators[$attribute->priority ?? 0][] = $definition->getId();
            }
        }

        krsort($authenticators);

        foreach (array_merge(...$authenticators) as $serviceId) {
            $managerDefinition->addMethodCall('addAuthenticator', [new Reference($serviceId)]);
        }
    }
}
