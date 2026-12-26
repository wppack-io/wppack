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

namespace WPPack\Component\Role;

use WPPack\Component\Role\Attribute\AsRole;

final class RoleManager
{
    private const MANAGED_STATE_OPTION = 'wppack_managed_capabilities';

    /**
     * Earlier versions recorded every capability of a definition here, also
     * those the role had without us.
     */
    private const LEGACY_STATE_OPTION = 'wppack_managed_roles';

    private const BUILTIN_ROLES = [
        'administrator', 'editor', 'author', 'contributor', 'subscriber',
    ];

    /** @var array<string, RoleDefinition> */
    private array $definitions = [];

    public function __construct(
        private readonly RoleProvider $roleProvider = new RoleProvider(),
    ) {}

    public function addDefinition(RoleDefinition $definition): void
    {
        $this->definitions[$definition->name] = $definition;
    }

    /**
     * @param object|class-string $roleClass
     */
    public function add(object|string $roleClass): void
    {
        $reflection = new \ReflectionClass($roleClass);
        $attributes = $reflection->getAttributes(AsRole::class);

        if ($attributes === []) {
            throw new \LogicException(sprintf(
                'Class "%s" must have the #[AsRole] attribute.',
                is_object($roleClass) ? $roleClass::class : $roleClass,
            ));
        }

        $attr = $attributes[0]->newInstance();

        $this->addDefinition(new RoleDefinition(
            $attr->name,
            $attr->label,
            $attr->capabilities,
        ));
    }

    /**
     * Synchronize role definitions with WordPress database.
     *
     * Uses managed state tracking to safely apply differences:
     * - Adds new roles and capabilities
     * - Removes only capabilities that were previously managed by us
     * - Removes only roles that were previously managed by us
     * - Never touches capabilities or roles added by other plugins
     * - Never removes WordPress built-in roles
     */
    public function synchronize(): void
    {
        $previousState = $this->loadManagedState();
        $state = [];

        // Phase 1: Apply current definitions (add/update)
        foreach ($this->definitions as $definition) {
            $existing = $this->roleProvider->find($definition->name);
            $previousCaps = $previousState[$definition->name] ?? [];
            $addedCaps = [];

            if ($existing === null) {
                $capabilities = array_fill_keys($definition->capabilities, true);
                $this->roleProvider->add($definition->name, $definition->label, $capabilities);
                $addedCaps = $definition->capabilities;
            } else {
                // Update label if it differs
                if ($existing['name'] !== $definition->label) {
                    $this->roleProvider->updateLabel($definition->name, $definition->label);
                }

                // Add missing capabilities
                foreach ($definition->capabilities as $cap) {
                    if (!isset($existing['capabilities'][$cap]) || !$existing['capabilities'][$cap]) {
                        $this->roleProvider->addCapability($definition->name, $cap);
                        $addedCaps[] = $cap;
                    }
                }
            }

            // Phase 2: Remove orphan capabilities (managed by us before, not in current definition)
            $orphanCaps = array_diff($previousCaps, $definition->capabilities);

            foreach ($orphanCaps as $cap) {
                $this->roleProvider->removeCapability($definition->name, $cap);
            }

            // Not the capabilities the role had without us
            $state[$definition->name] = array_values(array_unique([
                ...array_intersect($previousCaps, $definition->capabilities),
                ...$addedCaps,
            ]));
        }

        // Phase 3: Remove orphan roles (managed by us before, not in current definitions)
        foreach ($previousState as $roleName => $managedCaps) {
            $existing = $this->roleProvider->find($roleName);

            if (isset($this->definitions[$roleName]) || $existing === null) {
                continue;
            }

            // A role with other capabilities is WordPress's or another
            // plugin's: only ours are removed
            $isOurs = array_diff_key(array_filter($existing['capabilities']), array_flip($managedCaps)) === [];

            if ($isOurs && !\in_array($roleName, self::BUILTIN_ROLES, true)) {
                $this->roleProvider->remove($roleName);

                continue;
            }

            foreach ($managedCaps as $cap) {
                $this->roleProvider->removeCapability($roleName, $cap);
            }
        }

        // Phase 4: Save current state
        $this->saveManagedState($state);
    }

    public function unregister(string $roleName): void
    {
        $this->roleProvider->remove($roleName);
        unset($this->definitions[$roleName]);
        $this->removeManagedRole($roleName);
    }

    /**
     * @return array<string, RoleDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return array<string, list<string>>
     */
    private function loadManagedState(): array
    {
        $state = get_option(self::MANAGED_STATE_OPTION, null);

        if (\is_array($state)) {
            return $state;
        }

        // Not for the built-in roles: administrator would lose manage_options
        return array_diff_key(get_option(self::LEGACY_STATE_OPTION, []), array_flip(self::BUILTIN_ROLES));
    }

    /**
     * @param array<string, list<string>> $state
     */
    private function saveManagedState(array $state): void
    {
        update_option(self::MANAGED_STATE_OPTION, $state, false);
        delete_option(self::LEGACY_STATE_OPTION);
    }

    private function removeManagedRole(string $roleName): void
    {
        $state = $this->loadManagedState();
        unset($state[$roleName]);
        $this->saveManagedState($state);
    }
}
