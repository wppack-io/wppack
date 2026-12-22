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
use WPPack\Component\Security\Attribute\AsVoter;
use WPPack\Component\Security\Authorization\Voter\AccessDecisionManager;

/**
 * Adds the services with #[AsVoter] or the 'security.voter' tag to the
 * AccessDecisionManager.
 */
final class RegisterVotersPass implements CompilerPassInterface
{
    private const REGISTERED_TAG = 'wppack.voters_registered';

    public function process(ContainerBuilder $builder): void
    {
        if (!$builder->hasDefinition(AccessDecisionManager::class)) {
            return;
        }

        $managerDefinition = $builder->findDefinition(AccessDecisionManager::class);

        // Each plugin that registers this pass runs it on the same container
        if ($managerDefinition->hasTag(self::REGISTERED_TAG)) {
            return;
        }

        $managerDefinition->addTag(self::REGISTERED_TAG);

        $voters = [];

        foreach ($builder->all() as $definition) {
            $class = $definition->getClass() ?? $definition->getId();
            $attribute = class_exists($class)
                ? ((new \ReflectionClass($class))->getAttributes(AsVoter::class)[0] ?? null)?->newInstance()
                : null;

            if ($attribute !== null || $definition->hasTag('security.voter')) {
                $voters[$attribute->priority ?? 0][] = $definition->getId();
            }
        }

        krsort($voters);

        foreach (array_merge(...$voters) as $serviceId) {
            $managerDefinition->addMethodCall('addVoter', [new Reference($serviceId)]);
        }
    }
}
