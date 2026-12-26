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

namespace WPPack\Plugin\OAuthLoginPlugin;

use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;
use WPPack\Component\Security\Bridge\OAuth\OAuthCallbackController;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\OAuthVerifyController;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Plugin\OAuthLoginPlugin\Admin\OAuthLoginSettingsController;
use WPPack\Plugin\OAuthLoginPlugin\Admin\OAuthLoginSettingsPage;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\OAuthLoginConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\DependencyInjection\OAuthLoginPluginServiceProvider;

#[TextDomain(domain: 'wppack-oauth-login')]
class OAuthLoginPlugin extends AbstractPlugin
{
    private readonly OAuthLoginPluginServiceProvider $serviceProvider;

    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
        $this->serviceProvider = new OAuthLoginPluginServiceProvider();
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
        /** @var OAuthLoginConfiguration $config */
        $config = $container->get(OAuthLoginConfiguration::class);

        // Admin Settings Page
        if (is_admin() || is_network_admin()) {
            /** @var OAuthLoginSettingsPage $settingsPage */
            $settingsPage = $container->get(OAuthLoginSettingsPage::class);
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
        $restRegistry->register($container->get(OAuthLoginSettingsController::class));

        // Skip OAuth functionality if no providers configured
        if ($config->providers === []) {
            return;
        }

        /** @var AuthenticationManager $authManager */
        $authManager = $container->get(AuthenticationManager::class);
        $authManager->register();

        // The login form and the profile's account links listen through the
        // dispatcher (#[AsEventListener]): creating it adds them to their hooks
        if ($container->has(EventDispatcher::class)) {
            $container->get(EventDispatcher::class);
        }

        /** @var Request $request */
        $request = $container->get(Request::class);

        // Register routes
        /** @var RouteRegistry $router */
        $router = $container->get(RouteRegistry::class);

        // Per-provider routes
        foreach ($config->providers as $name => $providerConfig) {
            $entryPointId = OAuthEntryPoint::class . '.' . $name;
            if (!$container->has($entryPointId)) {
                continue;
            }
            /** @var OAuthEntryPoint $entryPoint */
            $entryPoint = $container->get($entryPointId);

            $authorizeController = new OAuthAuthorizeController($entryPoint, $request);

            $router->addRoute($config->getAuthorizePath($name), $authorizeController, name: 'oauth_' . $name . '_authorize', methods: ['GET']);
            $router->addRoute($config->getCallbackPath($name), $container->get(OAuthCallbackController::class), name: 'oauth_' . $name . '_callback', methods: ['GET', 'POST']);
            $router->addRoute($config->getVerifyPath($name), $container->get(OAuthVerifyController::class), name: 'oauth_' . $name . '_verify', methods: ['POST']);

            // No password logs in, by wp-login.php, XML-RPC or another form.
            // Application passwords stay, for the APIs.
            if ($config->ssoOnly) {
                remove_filter('authenticate', 'wp_authenticate_username_password', 20);
                remove_filter('authenticate', 'wp_authenticate_email_password', 20);
            }
        }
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
