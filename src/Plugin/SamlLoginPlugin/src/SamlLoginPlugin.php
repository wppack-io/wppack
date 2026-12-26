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

namespace WPPack\Plugin\SamlLoginPlugin;

use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\Bridge\SAML\SamlAcsController;
use WPPack\Component\Security\Bridge\SAML\SamlMetadataController;
use WPPack\Component\Security\Bridge\SAML\SamlSloController;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Plugin\SamlLoginPlugin\Admin\SamlLoginSettingsController;
use WPPack\Plugin\SamlLoginPlugin\Admin\SamlLoginSettingsPage;
use WPPack\Plugin\SamlLoginPlugin\Configuration\SamlLoginConfiguration;
use WPPack\Plugin\SamlLoginPlugin\DependencyInjection\SamlLoginPluginServiceProvider;

#[TextDomain(domain: 'wppack-saml-login')]
final class SamlLoginPlugin extends AbstractPlugin
{
    private readonly SamlLoginPluginServiceProvider $serviceProvider;

    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
        $this->serviceProvider = new SamlLoginPluginServiceProvider();
    }

    public function register(ContainerBuilder $builder): void
    {
        $this->serviceProvider->register($builder);
    }

    /**
     * @return CompilerPassInterface[]
     */
    public function getCompilerPasses(): array
    {
        return [
            new RegisterAuthenticatorsPass(),
            new RegisterEventListenersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        /** @var SamlLoginConfiguration $config */
        $config = $container->get(SamlLoginConfiguration::class);

        // The login form, the profile's account links and the SLO on logout
        // listen through the dispatcher (#[AsEventListener]): creating it
        // adds them to their hooks. They are defined once SAML is configured.
        if ($container->has(EventDispatcher::class)) {
            $container->get(EventDispatcher::class);
        }

        if ($config->isConfigured()) {
            /** @var AuthenticationManager $authManager */
            $authManager = $container->get(AuthenticationManager::class);
            $authManager->register();

            /** @var RouteRegistry $router */
            $router = $container->get(RouteRegistry::class);
            $router->addRoute($config->metadataPath, $container->get(SamlMetadataController::class), name: 'saml_metadata', methods: ['GET']);
            $router->addRoute($config->acsPath, $container->get(SamlAcsController::class), name: 'saml_acs', methods: ['POST']);
            $router->addRoute($config->sloPath, $container->get(SamlSloController::class), name: 'saml_slo');

            // No password logs in, by wp-login.php, XML-RPC or another form.
            // Application passwords stay, for the APIs.
            if ($config->ssoOnly) {
                remove_filter('authenticate', 'wp_authenticate_username_password', 20);
                remove_filter('authenticate', 'wp_authenticate_email_password', 20);
            }
        }

        // Admin Settings Page
        if (is_admin() || is_network_admin()) {
            /** @var SamlLoginSettingsPage $settingsPage */
            $settingsPage = $container->get(SamlLoginSettingsPage::class);
            $settingsPage->setPluginFile($this->getFile());

            /** @var AdminPageRegistry $adminRegistry */
            $adminRegistry = $container->get(AdminPageRegistry::class);
            // The settings are the network's: on a network they are changed in the
            // network admin, however the plugin is activated.
            $adminRegistry->register($settingsPage, is_multisite());
        }

        // REST API Settings Endpoint
        /** @var RestRegistry $restRegistry */
        $restRegistry = $container->get(RestRegistry::class);
        $restRegistry->register($container->get(SamlLoginSettingsController::class));
    }

    public function onActivate(): void
    {
        $this->invalidateRewriteRules();
    }

    public function onDeactivate(): void
    {
        $this->invalidateRewriteRules();
    }

    /**
     * WordPress builds the rules again on the next request. They cannot be
     * built here: the plugin has no routes yet while it is activated, and
     * still has them while it is deactivated.
     */
    private function invalidateRewriteRules(): void
    {
        (new OptionManager())->delete('rewrite_rules');
    }
}
