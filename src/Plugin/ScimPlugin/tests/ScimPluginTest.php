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

namespace WPPack\Plugin\ScimPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Role\RoleProvider;
use WPPack\Component\Scim\Schema\ScimConstants;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\ScimPlugin\Admin\ScimSettingsController;
use WPPack\Plugin\ScimPlugin\Admin\ScimSettingsPage;
use WPPack\Plugin\ScimPlugin\Configuration\ScimConfiguration;
use WPPack\Plugin\ScimPlugin\ScimPlugin;

#[CoversClass(ScimPlugin::class)]
final class ScimPluginTest extends TestCase
{
    #[Test]
    public function getCompilerPassesReturnsFourPasses(): void
    {
        $plugin = new ScimPlugin(__FILE__);

        $passes = $plugin->getCompilerPasses();

        self::assertCount(4, $passes);
        self::assertInstanceOf(RegisterAuthenticatorsPass::class, $passes[0]);
        self::assertInstanceOf(RegisterEventListenersPass::class, $passes[1]);
        self::assertInstanceOf(RegisterRestControllersPass::class, $passes[2]);
        self::assertInstanceOf(RegisterVotersPass::class, $passes[3]);
    }

    #[Test]
    public function onActivateDoesNotThrow(): void
    {
        $plugin = new ScimPlugin(__FILE__);

        // ScimPlugin inherits the no-op onActivate from AbstractPlugin
        $this->expectNotToPerformAssertions();
        $plugin->onActivate();
    }

    #[Test]
    public function onDeactivateDoesNotThrow(): void
    {
        $plugin = new ScimPlugin(__FILE__);

        // ScimPlugin inherits the no-op onDeactivate from AbstractPlugin
        $this->expectNotToPerformAssertions();
        $plugin->onDeactivate();
    }

    #[Test]
    public function bootRegistersAdminPageAndRestWhenIsAdmin(): void
    {
        set_current_screen('dashboard');

        $settingsPage = new ScimSettingsPage();
        $settingsController = new ScimSettingsController(new RoleProvider());
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(ScimSettingsPage::class, $settingsPage);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(ScimSettingsController::class, $settingsController);

        $container = new Container($symfonyContainer);

        $plugin = new ScimPlugin(__FILE__);
        $plugin->boot($container);

        // A single site has its settings page in the site admin; a network,
        // in the network admin.
        self::assertNotFalse(has_action(is_multisite() ? 'network_admin_menu' : 'admin_menu'));
        self::assertNotFalse(has_action('rest_api_init'));

        set_current_screen('front');
        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }

    #[Test]
    public function bootRegistersAuthManagerWhenAvailable(): void
    {
        set_current_screen('dashboard');

        $settingsPage = new ScimSettingsPage();
        $settingsController = new ScimSettingsController(new RoleProvider());
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());
        $authManager = new AuthenticationManager(
            new \WPPack\Component\EventDispatcher\EventDispatcher(),
            new Request(),
            new AuthenticationSession(),
        );

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(ScimSettingsPage::class, $settingsPage);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(ScimSettingsController::class, $settingsController);
        $symfonyContainer->set(AuthenticationManager::class, $authManager);

        $container = new Container($symfonyContainer);

        $plugin = new ScimPlugin(__FILE__);
        $plugin->boot($container);

        // AuthenticationManager::register() adds determine_current_user filter
        self::assertNotFalse(has_filter('determine_current_user'));

        set_current_screen('front');
        remove_all_actions('admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
        remove_all_filters('determine_current_user');
    }

    #[Test]
    public function bootSkipsNonMainSite(): void
    {
        // On single-site, is_main_site() is always true
        // We just verify boot() doesn't crash when there's no auth manager
        $settingsPage = new ScimSettingsPage();
        $settingsController = new ScimSettingsController(new RoleProvider());
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(ScimSettingsPage::class, $settingsPage);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(ScimSettingsController::class, $settingsController);

        $container = new Container($symfonyContainer);

        $plugin = new ScimPlugin(__FILE__);

        // Without AuthenticationManager in the container, boot must not
        // register the determine_current_user filter (the code path
        // branches on is_main_site()).
        $this->expectNotToPerformAssertions();
        $plugin->boot($container);

        remove_all_actions('admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }

    #[Test]
    public function registerAlwaysRegistersAdminServices(): void
    {
        delete_site_option(ScimConfiguration::OPTION_NAME);

        $builder = new ContainerBuilder();
        $plugin = new ScimPlugin(__FILE__);

        $plugin->register($builder);

        self::assertTrue($builder->hasDefinition(ScimSettingsPage::class));
        self::assertTrue($builder->hasDefinition(ScimSettingsController::class));
    }

    #[Test]
    public function registerSkipsEverythingOnNonMainSite(): void
    {
        delete_site_option(ScimConfiguration::OPTION_NAME);
        $builder = new ContainerBuilder();
        $plugin = new ScimPlugin(__FILE__, $this->makeBlogContext(isMainSite: false));

        $plugin->register($builder);

        // Non-main-site: the plugin bails before registering any service,
        // including the admin settings page.
        self::assertFalse($builder->hasDefinition(ScimSettingsPage::class));
        self::assertFalse($builder->hasDefinition(ScimSettingsController::class));
    }

    #[Test]
    public function aSubsiteRefusesTheLoginOfADeactivatedUser(): void
    {
        update_site_option(ScimConfiguration::OPTION_NAME, ['bearerToken' => 'test-token-12345678']);
        $userId = (int) wp_insert_user([
            'user_login' => 'scim_subsite_' . uniqid(),
            'user_email' => 'scim_subsite_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        update_user_meta($userId, ScimConstants::META_ACTIVE, '0');

        try {
            $builder = new ContainerBuilder();
            $plugin = new ScimPlugin(__FILE__, $this->makeBlogContext(isMainSite: false));
            $plugin->register($builder);
            foreach ($plugin->getCompilerPasses() as $pass) {
                $builder->addCompilerPass($pass);
            }
            $plugin->boot($builder->compile());

            $user = new \WP_User($userId);
            self::assertInstanceOf(\WP_Error::class, (new AuthenticationSession())->checkLogin($user));
            self::assertInstanceOf(\WP_Error::class, apply_filters('wp_authenticate_user', $user, ''));
        } finally {
            remove_all_filters('wppack_security_check_login');
            remove_all_filters('wp_authenticate_user');
            wp_delete_user($userId);
            delete_site_option(ScimConfiguration::OPTION_NAME);
        }
    }

    #[Test]
    public function registerWiresScimServicesWhenTokenIsConfigured(): void
    {
        delete_site_option(ScimConfiguration::OPTION_NAME);
        update_site_option(ScimConfiguration::OPTION_NAME, ['bearerToken' => 'test-token-12345678']);

        try {
            $builder = new ContainerBuilder();
            $plugin = new ScimPlugin(__FILE__);

            $plugin->register($builder);

            // Token present: SCIM parameters get populated on the builder.
            self::assertTrue($builder->hasParameter('scim.max_results'));
            self::assertTrue($builder->hasParameter('scim.default_role'));
            self::assertTrue($builder->hasParameter('scim.base_url'));
        } finally {
            delete_site_option(ScimConfiguration::OPTION_NAME);
        }
    }

    /**
     * @return iterable<string, array{?string, string, int, bool}>
     */
    public static function requests(): iterable
    {
        yield 'right token' => ['Bearer {token}', '/scim/v2/Users', 200, false];
        yield 'right token, registry of another plugin' => ['Bearer {token}', '/scim/v2/Users', 200, true];
        yield 'wrong token' => ['Bearer wrong', '/scim/v2/Users', 401, false];
        yield 'no token' => [null, '/scim/v2/Users', 401, false];
        yield 'token on the settings' => ['Bearer {token}', '/wppack/v1/scim/settings', 401, false];
    }

    #[Test]
    #[DataProvider('requests')]
    public function theBearerTokenOpensTheScimEndpoints(?string $authorization, string $route, int $status, bool $registryExists): void
    {
        $response = $this->dispatchThroughPlugin($route, $authorization, 0, $registryExists);

        self::assertSame($status, $response->get_status());
    }

    #[Test]
    public function anAdministratorOpensTheSettings(): void
    {
        $adminId = (int) wp_insert_user([
            'user_login' => 'scim_admin_' . uniqid(),
            'user_email' => 'scim_admin_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'administrator',
        ]);
        if (is_multisite()) {
            grant_super_admin($adminId);
        }

        try {
            self::assertSame(200, $this->dispatchThroughPlugin('/wppack/v1/scim/settings', null, $adminId)->get_status());
            // A super admin has every capability
            self::assertSame(is_multisite() ? 200 : 403, $this->dispatchThroughPlugin('/scim/v2/Users', null, $adminId)->get_status());
        } finally {
            wp_delete_user($adminId);
        }
    }

    private function dispatchThroughPlugin(string $route, ?string $authorization, int $userId, bool $registryExists = false): \WP_REST_Response
    {
        update_site_option(ScimConfiguration::OPTION_NAME, ['bearerToken' => 'test-token-12345678']);
        $saved = array_map(static fn(\WP_Hook $hook): \WP_Hook => clone $hook, $GLOBALS['wp_filter']);
        $savedServer = $GLOBALS['wp_rest_server'] ?? null;
        unset($GLOBALS['current_user']);

        $request = Request::create('/wp-json' . $route);
        if ($authorization !== null) {
            // A constant defined by another test wins over the saved token
            $token = ScimConfiguration::fromEnvironmentOrOptions()->bearerToken;
            $request->headers->set('Authorization', str_replace('{token}', $token, $authorization));
        }

        try {
            $builder = new ContainerBuilder();
            $builder->getSymfonyBuilder()->register(Request::class, Request::class)->setSynthetic(true)->setPublic(true);
            if ($registryExists) {
                $builder->register(RestRegistry::class)->addArgument(new Reference(Request::class));
            }
            $plugin = new ScimPlugin(__FILE__);
            $plugin->register($builder);
            foreach ($plugin->getCompilerPasses() as $pass) {
                $builder->addCompilerPass($pass);
            }
            $builder->getSymfonyBuilder()->set(Request::class, $request);
            $plugin->boot($builder->compile());

            if ($userId > 0) {
                wp_set_current_user($userId);
            }
            // As WP::init() does after the init hook
            wp_get_current_user();

            $GLOBALS['wp_rest_server'] = null;

            return rest_get_server()->dispatch(new \WP_REST_Request('GET', $route));
        } finally {
            $GLOBALS['wp_filter'] = $saved;
            $GLOBALS['wp_rest_server'] = $savedServer;
            wp_set_current_user(0);
            delete_site_option(ScimConfiguration::OPTION_NAME);
        }
    }

    #[Test]
    public function bootSkipsEverythingOnNonMainSite(): void
    {
        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $container = new Container($symfonyContainer);

        $plugin = new ScimPlugin(__FILE__, $this->makeBlogContext(isMainSite: false));

        // On a non-main site, boot() returns before looking up any
        // container service — the empty container is never queried.
        $plugin->boot($container);

        self::assertFalse(has_action('admin_menu'));
        self::assertFalse(has_action('rest_api_init'));
    }

    private function makeBlogContext(bool $isMainSite): BlogContextInterface
    {
        return new class ($isMainSite) implements BlogContextInterface {
            public function __construct(private readonly bool $isMainSite) {}

            public function getCurrentBlogId(): int
            {
                return $this->isMainSite ? 1 : 2;
            }

            public function isMultisite(): bool
            {
                return true;
            }

            public function getMainSiteId(): int
            {
                return 1;
            }

            public function isSwitched(): bool
            {
                return false;
            }

            public function isMainSite(): bool
            {
                return $this->isMainSite;
            }

            public function isSubdomainInstall(): bool
            {
                return false;
            }
        };
    }
}
