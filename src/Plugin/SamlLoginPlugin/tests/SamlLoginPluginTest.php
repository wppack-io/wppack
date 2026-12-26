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

namespace WPPack\Plugin\SamlLoginPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Plugin\SamlLoginPlugin\Admin\SamlLoginSettingsController;
use WPPack\Plugin\SamlLoginPlugin\Admin\SamlLoginSettingsPage;
use WPPack\Plugin\SamlLoginPlugin\Configuration\SamlLoginConfiguration;
use WPPack\Plugin\SamlLoginPlugin\SamlAccountLinks;
use WPPack\Plugin\SamlLoginPlugin\SamlLoginForm;
use WPPack\Plugin\SamlLoginPlugin\SamlLoginPlugin;

#[CoversClass(SamlLoginPlugin::class)]
final class SamlLoginPluginTest extends TestCase
{
    #[Test]
    public function onActivateInvalidatesRewriteRules(): void
    {
        // WordPress activates a plugin that has not booted
        update_option('rewrite_rules', ['dummy' => 'rule']);

        (new SamlLoginPlugin(__FILE__))->onActivate();

        self::assertFalse(get_option('rewrite_rules'));
    }

    #[Test]
    public function onDeactivateInvalidatesRewriteRules(): void
    {
        update_option('rewrite_rules', ['dummy' => 'rule']);

        (new SamlLoginPlugin(__FILE__))->onDeactivate();

        self::assertFalse(get_option('rewrite_rules'));
    }

    #[Test]
    public function theRewriteRulesOfTheOtherSitesAreInvalidatedToo(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Only a network has other sites.');
        }

        // A login of the main site is handed over to a route of this one
        $blogId = (int) wpmu_create_blog('sub-' . uniqid() . '.example.com', '/', 'Sub', 1);

        try {
            foreach (['onActivate', 'onDeactivate'] as $method) {
                update_blog_option($blogId, 'rewrite_rules', ['dummy' => 'rule']);
                (new SamlLoginPlugin(__FILE__))->{$method}();
                self::assertFalse(get_blog_option($blogId, 'rewrite_rules'), $method);
            }

            update_blog_option($blogId, 'rewrite_rules', ['dummy' => 'rule']);
            $request = new \WP_REST_Request('POST');
            $request->set_header('Content-Type', 'application/json');
            $request->set_body('{}');
            (new SamlLoginSettingsController(new SamlLoginConfiguration(idpEntityId: '', idpSsoUrl: '', idpX509Cert: ''), new Sanitizer()))->saveSettings($request);
            self::assertFalse(get_blog_option($blogId, 'rewrite_rules'), 'saveSettings');
        } finally {
            wp_delete_site($blogId);
            delete_site_option('wppack_saml_login');
        }
    }

    #[Test]
    public function bootRegistersAdminPageAndRestEndpoint(): void
    {
        set_current_screen('dashboard');

        // Create a config without SAML configured (empty idpEntityId)
        $config = new SamlLoginConfiguration(
            idpEntityId: '',
            idpSsoUrl: '',
            idpX509Cert: '',
        );

        $settingsPage = new SamlLoginSettingsPage();
        $settingsController = new SamlLoginSettingsController(
            $config,
            new Sanitizer(),
        );
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(SamlLoginConfiguration::class, $config);
        $symfonyContainer->set(SamlLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(SamlLoginSettingsController::class, $settingsController);

        $container = new Container($symfonyContainer);

        $plugin = new SamlLoginPlugin(__FILE__);
        $plugin->boot($container);

        // Admin hooks should be registered
        self::assertNotFalse(has_action(is_multisite() ? 'network_admin_menu' : 'admin_menu'));
        self::assertNotFalse(has_action('rest_api_init'));

        set_current_screen('front');
        remove_all_actions('admin_menu');
        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }

    #[Test]
    public function theListenersAreOnTheirHooksOnceTheContainerIsBooted(): void
    {
        // As the kernel does, with another plugin adding the same pass
        update_site_option('wppack_saml_login', ['idpEntityId' => 'https://idp.example.com', 'idpSsoUrl' => 'https://idp.example.com/sso']);
        $builder = new ContainerBuilder();
        $builder->getSymfonyBuilder()->register(Request::class, Request::class)->setSynthetic(true)->setPublic(true);
        $plugin = new SamlLoginPlugin(__FILE__);
        $plugin->register($builder);

        foreach ([...$plugin->getCompilerPasses(), new RegisterEventListenersPass()] as $pass) {
            $builder->addCompilerPass($pass);
        }

        $hooks = ['login_init', 'login_footer', 'wp_login_errors', 'show_user_profile', 'admin_post_' . SamlAccountLinks::LINK_ACTION, 'admin_post_' . SamlAccountLinks::UNLINK_ACTION, 'admin_notices', 'wp_logout'];
        $before = array_map(static fn(string $hook): int => self::callbackCount($hook), $hooks);
        $saved = array_map(static fn(string $hook): ?\WP_Hook => isset($GLOBALS['wp_filter'][$hook]) ? clone $GLOBALS['wp_filter'][$hook] : null, $hooks);

        try {
            $container = $builder->compile();
            $builder->getSymfonyBuilder()->set(Request::class, Request::create('https://example.com/wp-login.php'));
            $container->get(EventDispatcher::class);

            $added = array_combine($hooks, array_map(static fn(string $hook, int $count): int => self::callbackCount($hook) - $count, $hooks, $before));
        } finally {
            delete_site_option('wppack_saml_login');
            // The listeners stay out of the other tests
            foreach ($hooks as $i => $hook) {
                if ($saved[$i] === null) {
                    unset($GLOBALS['wp_filter'][$hook]);
                } else {
                    $GLOBALS['wp_filter'][$hook] = $saved[$i];
                }
            }
        }

        self::assertSame([
            'login_init' => 3,
            'login_footer' => 1,
            'wp_login_errors' => 1,
            'show_user_profile' => 1,
            'admin_post_' . SamlAccountLinks::LINK_ACTION => 1,
            'admin_post_' . SamlAccountLinks::UNLINK_ACTION => 1,
            'admin_notices' => 1,
            // The SLO and forgetting the browser
            'wp_logout' => 2,
        ], $added);
    }

    private static function callbackCount(string $hook): int
    {
        $wpHook = $GLOBALS['wp_filter'][$hook] ?? null;

        return $wpHook instanceof \WP_Hook ? array_sum(array_map('count', $wpHook->callbacks)) : 0;
    }

    #[Test]
    public function onAnSsoOnlySiteNoPasswordLogsIn(): void
    {
        $login = 'sso_only_' . uniqid();
        $userId = (int) wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.com', 'user_pass' => 'right password']);
        $hooks = $GLOBALS['wp_filter'];
        foreach ($hooks as $name => $hook) {
            $hooks[$name] = clone $hook;
        }

        try {
            foreach ([false => $userId, true => null] as $ssoOnly => $expected) {
                update_site_option('wppack_saml_login', [
                    'idpEntityId' => 'https://idp.example.com',
                    'idpSsoUrl' => 'https://idp.example.com/sso',
                    'idpX509Cert' => 'MIICert',
                    'ssoOnly' => (bool) $ssoOnly,
                ]);

                $builder = new ContainerBuilder();
                $builder->getSymfonyBuilder()->register(Request::class, Request::class)->setSynthetic(true)->setPublic(true);
                $plugin = new SamlLoginPlugin(__FILE__);
                $plugin->register($builder);
                foreach ($plugin->getCompilerPasses() as $pass) {
                    $builder->addCompilerPass($pass);
                }
                $container = $builder->compile();
                $builder->getSymfonyBuilder()->set(Request::class, Request::create('https://example.com/xmlrpc.php', 'POST'));
                $plugin->boot($container);

                foreach ([$login, $login . '@example.com'] as $name) {
                    $user = wp_authenticate($name, 'right password');
                    self::assertSame($expected, $user instanceof \WP_User ? $user->ID : null);
                }
            }

            self::assertNotFalse(has_filter('authenticate', 'wp_authenticate_application_password'));
        } finally {
            $GLOBALS['wp_filter'] = $hooks;
            delete_site_option('wppack_saml_login');
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function bootSkipsSamlWhenNotConfigured(): void
    {
        $config = new SamlLoginConfiguration(
            idpEntityId: '',
            idpSsoUrl: '',
            idpX509Cert: '',
        );

        $settingsPage = new SamlLoginSettingsPage();
        $settingsController = new SamlLoginSettingsController(
            $config,
            new Sanitizer(),
        );
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(SamlLoginConfiguration::class, $config);
        $symfonyContainer->set(SamlLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(SamlLoginSettingsController::class, $settingsController);
        $router = new RouteRegistry();
        $symfonyContainer->set(RouteRegistry::class, $router);

        $container = new Container($symfonyContainer);

        $plugin = new SamlLoginPlugin(__FILE__);
        $plugin->boot($container);

        // Nothing to log in with: no routes
        self::assertSame([], $router->all());

        remove_all_actions('admin_menu');

        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }

    #[Test]
    public function getCompilerPassesReturnsAuthAndEventPasses(): void
    {
        $plugin = new SamlLoginPlugin(__FILE__);

        $passes = $plugin->getCompilerPasses();

        self::assertCount(2, $passes);

        $classes = array_map(static fn(object $p): string => $p::class, $passes);
        self::assertContains(\WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass::class, $classes);
        self::assertContains(\WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass::class, $classes);
    }

    #[Test]
    public function registerDelegatesToServiceProvider(): void
    {
        $plugin = new SamlLoginPlugin(__FILE__);
        $builder = new ContainerBuilder();

        $plugin->register($builder);

        self::assertTrue($builder->hasDefinition(SamlLoginConfiguration::class));
        self::assertTrue($builder->hasDefinition(SamlLoginSettingsController::class));
    }
}
