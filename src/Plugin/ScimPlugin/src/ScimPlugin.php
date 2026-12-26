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

namespace WPPack\Plugin\ScimPlugin;

use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\ScimPlugin\Admin\ScimSettingsController;
use WPPack\Plugin\ScimPlugin\Admin\ScimSettingsPage;
use WPPack\Plugin\ScimPlugin\Configuration\ScimConfiguration;
use WPPack\Plugin\ScimPlugin\DependencyInjection\ScimPluginServiceProvider;

#[TextDomain(domain: 'wppack-scim')]
final class ScimPlugin extends AbstractPlugin
{
    private readonly ScimPluginServiceProvider $serviceProvider;

    private readonly BlogContextInterface $blogContext;

    public function __construct(
        string $pluginFile,
        ?BlogContextInterface $blogContext = null,
    ) {
        parent::__construct($pluginFile);
        $this->serviceProvider = new ScimPluginServiceProvider();
        $this->blogContext = $blogContext ?? new BlogContext();
    }

    public function register(ContainerBuilder $builder): void
    {
        if (!$this->blogContext->isMainSite()) {
            // SCIM runs on the main site, but a deactivated user may log in
            // on no site
            if (ScimConfiguration::hasToken()) {
                $this->serviceProvider->registerLoginCheck($builder);
            }

            return;
        }

        // Always register admin/settings services
        $this->serviceProvider->registerAdmin($builder);

        // Skip SCIM services if no token configured
        if (!ScimConfiguration::hasToken()) {
            return;
        }

        $config = ScimConfiguration::fromEnvironmentOrOptions();

        $builder->setParameter('scim.max_results', $config->maxResults);
        $builder->setParameter('scim.base_url', rtrim(rest_url(), '/'));
        $builder->setParameter('scim.default_role', $config->defaultRole);
        $builder->setParameter('scim.allow_group_management', $config->allowGroupManagement);
        $builder->setParameter('scim.allow_user_deletion', $config->allowUserDeletion);
        $builder->setParameter('scim.auto_provision', $config->autoProvision);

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
            new RegisterRestControllersPass(),
            new RegisterVotersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        if (!$this->blogContext->isMainSite()) {
            // Creating the dispatcher adds the listeners to their hooks
            if ($container->has(EventDispatcher::class)) {
                $container->get(EventDispatcher::class);
            }

            return;
        }

        /** @var AdminPageRegistry $pageRegistry */
        $pageRegistry = $container->get(AdminPageRegistry::class);
        /** @var ScimSettingsPage $settingsPage */
        $settingsPage = $container->get(ScimSettingsPage::class);
        $settingsPage->setPluginFile($this->getFile());
        // The settings are the network's: on a network they are changed in the
        // network admin, however the plugin is activated.
        $pageRegistry->register($settingsPage, is_multisite());

        /** @var RestRegistry $restRegistry */
        $restRegistry = $container->get(RestRegistry::class);
        $restRegistry->register($container->get(ScimSettingsController::class));

        // SCIM services (only when token is configured)
        if (!$container->has(AuthenticationManager::class)) {
            return;
        }

        /** @var AuthenticationManager $authManager */
        $authManager = $container->get(AuthenticationManager::class);
        $authManager->register();
    }
}
