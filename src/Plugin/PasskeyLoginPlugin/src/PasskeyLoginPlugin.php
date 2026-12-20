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

namespace WPPack\Plugin\PasskeyLoginPlugin;

use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\Database\SchemaManager;
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Security\Bridge\Passkey\Controller\AuthenticationController;
use WPPack\Component\Security\Bridge\Passkey\Controller\CredentialController;
use WPPack\Component\Security\Bridge\Passkey\Controller\RegistrationController;
use WPPack\Plugin\PasskeyLoginPlugin\Activation\PasskeyActivationController;
use WPPack\Plugin\PasskeyLoginPlugin\Admin\PasskeyLoginSettingsController;
use WPPack\Plugin\PasskeyLoginPlugin\Admin\PasskeyLoginSettingsPage;
use WPPack\Plugin\PasskeyLoginPlugin\Configuration\PasskeyLoginConfiguration;
use WPPack\Plugin\PasskeyLoginPlugin\DependencyInjection\PasskeyLoginPluginServiceProvider;
use WPPack\Plugin\PasskeyLoginPlugin\Profile\PasskeyProfileSection;

#[TextDomain(domain: 'wppack-passkey-login')]
final class PasskeyLoginPlugin extends AbstractPlugin
{
    private const SCHEMA_VERSION = 1;
    private const SCHEMA_VERSION_OPTION = 'wppack_passkey_login_schema_version';

    private readonly PasskeyLoginPluginServiceProvider $serviceProvider;
    private ?SchemaManager $schemaManager = null;

    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
        $this->serviceProvider = new PasskeyLoginPluginServiceProvider();
    }

    public function register(ContainerBuilder $builder): void
    {
        // Always register admin/settings services
        $this->serviceProvider->registerAdmin($builder);

        $this->serviceProvider->register($builder);
    }

    /**
     * @return CompilerPassInterface[]
     */
    public function getCompilerPasses(): array
    {
        return [new RegisterEventListenersPass()];
    }

    public function boot(Container $container): void
    {
        /** @var SchemaManager $schemaManager */
        $schemaManager = $container->get(SchemaManager::class);
        $this->schemaManager = $schemaManager;

        // Auto-migrate schema if version mismatch (handles deployment without re-activation)
        $currentVersion = (int) get_site_option(self::SCHEMA_VERSION_OPTION, 0);
        if ($currentVersion < self::SCHEMA_VERSION) {
            $schemaManager->updateSchema();
            update_site_option(self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION);
        }

        /** @var AdminPageRegistry $pageRegistry */
        $pageRegistry = $container->get(AdminPageRegistry::class);
        /** @var PasskeyLoginSettingsPage $settingsPage */
        $settingsPage = $container->get(PasskeyLoginSettingsPage::class);
        $settingsPage->setPluginFile($this->getFile());
        // The settings are the network's: on a network they are changed in the
        // network admin, however the plugin is activated.
        $pageRegistry->register($settingsPage, is_multisite());

        /** @var RestRegistry $restRegistry */
        $restRegistry = $container->get(RestRegistry::class);
        $restRegistry->register($container->get(PasskeyLoginSettingsController::class));

        // Profile passkey management section
        /** @var PasskeyProfileSection $profileSection */
        $profileSection = $container->get(PasskeyProfileSection::class);
        $profileSection->setPluginFile($this->getFile());

        // The login form, the profile section and the activation prompt listen
        // through the dispatcher (#[AsEventListener]), each while it is on:
        // creating it adds them to their hooks
        if ($container->has(EventDispatcher::class)) {
            $container->get(EventDispatcher::class);
        }

        /** @var PasskeyLoginConfiguration $config */
        $config = $container->get(PasskeyLoginConfiguration::class);

        if (!$config->enabled) {
            return;
        }

        // REST API controllers (passkey ceremony endpoints)
        /** @var RestRegistry $restRegistry */
        $restRegistry = $container->get(RestRegistry::class);
        $restRegistry->register($container->get(AuthenticationController::class));
        $restRegistry->register($container->get(RegistrationController::class));
        $restRegistry->register($container->get(CredentialController::class));

        // Passkey setup on wp-activate.php
        if ($config->allowSignup) {
            $restRegistry->register($container->get(PasskeyActivationController::class));
        }
    }

    public function onActivate(): void
    {
        $this->schemaManager?->updateSchema();
    }
}
