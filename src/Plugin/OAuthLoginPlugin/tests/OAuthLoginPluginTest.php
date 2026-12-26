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

namespace WPPack\Plugin\OAuthLoginPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Role\RoleProvider;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\OAuth\OAuthCallbackController;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\OAuthVerifyController;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Site\BlogContext;
use WPPack\Plugin\OAuthLoginPlugin\Admin\OAuthLoginSettingsController;
use WPPack\Plugin\OAuthLoginPlugin\Admin\OAuthLoginSettingsPage;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\OAuthLoginConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\ProviderConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\OAuthAccountLinks;
use WPPack\Plugin\OAuthLoginPlugin\OAuthLoginForm;
use WPPack\Plugin\OAuthLoginPlugin\OAuthLoginPlugin;

#[CoversClass(OAuthLoginPlugin::class)]
final class OAuthLoginPluginTest extends TestCase
{
    #[Test]
    public function getCompilerPassesReturnsCorrectPasses(): void
    {
        $plugin = new OAuthLoginPlugin(__FILE__);
        $passes = $plugin->getCompilerPasses();

        self::assertCount(2, $passes);
        self::assertInstanceOf(RegisterAuthenticatorsPass::class, $passes[0]);
        self::assertInstanceOf(RegisterEventListenersPass::class, $passes[1]);

        foreach ($passes as $pass) {
            self::assertInstanceOf(CompilerPassInterface::class, $pass);
        }
    }

    #[Test]
    public function onActivateInvalidatesRewriteRules(): void
    {
        // WordPress activates a plugin that has not booted
        update_option('rewrite_rules', ['dummy' => 'rule']);

        (new OAuthLoginPlugin(__FILE__))->onActivate();

        self::assertFalse(get_option('rewrite_rules'));
    }

    #[Test]
    public function onDeactivateInvalidatesRewriteRules(): void
    {
        update_option('rewrite_rules', ['dummy' => 'rule']);

        (new OAuthLoginPlugin(__FILE__))->onDeactivate();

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
                (new OAuthLoginPlugin(__FILE__))->{$method}();
                self::assertFalse(get_blog_option($blogId, 'rewrite_rules'), $method);
            }

            update_blog_option($blogId, 'rewrite_rules', ['dummy' => 'rule']);
            $request = new \WP_REST_Request('POST');
            $request->set_header('Content-Type', 'application/json');
            $request->set_body('{}');
            (new OAuthLoginSettingsController(new OAuthLoginConfiguration(providers: []), new Sanitizer()))->saveSettings($request);
            self::assertFalse(get_blog_option($blogId, 'rewrite_rules'), 'saveSettings');
        } finally {
            wp_delete_site($blogId);
            delete_site_option('wppack_oauth_login');
        }
    }

    #[Test]
    public function bootRegistersAdminPageAndRestEndpoint(): void
    {
        set_current_screen('dashboard');

        $config = new OAuthLoginConfiguration(providers: []);
        $settingsPage = new OAuthLoginSettingsPage();
        $settingsController = new OAuthLoginSettingsController(
            $config,
            new Sanitizer(),
            new BlogContext(),
        );
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(OAuthLoginConfiguration::class, $config);
        $symfonyContainer->set(OAuthLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(OAuthLoginSettingsController::class, $settingsController);

        $container = new Container($symfonyContainer);

        $plugin = new OAuthLoginPlugin(__FILE__);
        $plugin->boot($container);

        self::assertNotFalse(has_action(is_multisite() ? 'network_admin_menu' : 'admin_menu'));
        self::assertNotFalse(has_action('rest_api_init'));

        set_current_screen('front');
        remove_all_actions('admin_menu');
        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }

    #[Test]
    public function bootSkipsOAuthWhenNoProvidersConfigured(): void
    {
        $config = new OAuthLoginConfiguration(providers: []);
        $settingsPage = new OAuthLoginSettingsPage();
        $settingsController = new OAuthLoginSettingsController(
            $config,
            new Sanitizer(),
            new BlogContext(),
        );
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(OAuthLoginConfiguration::class, $config);
        $symfonyContainer->set(OAuthLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(OAuthLoginSettingsController::class, $settingsController);
        $router = new RouteRegistry();
        $symfonyContainer->set(RouteRegistry::class, $router);

        $container = new Container($symfonyContainer);

        $plugin = new OAuthLoginPlugin(__FILE__);
        $plugin->boot($container);

        // Nothing to log in with: no routes
        self::assertSame([], $router->all());

        remove_all_actions('admin_menu');

        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }

    #[Test]
    public function bootWithProvidersRegistersAuthAndRoutes(): void
    {
        $google = new ProviderConfiguration(
            name: 'google',
            type: 'google',
            clientId: 'gid',
            clientSecret: 'gsecret',
            label: 'Google',
        );

        $config = new OAuthLoginConfiguration(providers: ['google' => $google]);
        $request = new Request();
        $authSession = new AuthenticationSession();
        $loginForm = new OAuthLoginForm([$google], $config, $authSession, $request);
        $authManager = new AuthenticationManager(new EventDispatcher(), $request, $authSession);
        $router = new RouteRegistry(optionManager: new OptionManager());
        $callbackController = new OAuthCallbackController($authManager);
        $verifyController = new OAuthVerifyController($authManager);
        $settingsPage = new OAuthLoginSettingsPage();
        $settingsController = new OAuthLoginSettingsController($config, new Sanitizer(), new BlogContext());
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry($request);

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(OAuthLoginConfiguration::class, $config);
        $symfonyContainer->set(OAuthLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(OAuthLoginSettingsController::class, $settingsController);
        $symfonyContainer->set(AuthenticationManager::class, $authManager);
        $symfonyContainer->set(Request::class, $request);
        $symfonyContainer->set(RouteRegistry::class, $router);
        $symfonyContainer->set(OAuthLoginForm::class, $loginForm);
        $symfonyContainer->set(OAuthCallbackController::class, $callbackController);
        $symfonyContainer->set(OAuthVerifyController::class, $verifyController);
        // No OAuthEntryPoint for 'google' — simulates provider without entry point

        $container = new Container($symfonyContainer);

        $plugin = new OAuthLoginPlugin(__FILE__);
        $plugin->boot($container);

        // Providers exist: their logins are handled
        self::assertNotFalse(has_filter('determine_current_user', [$authManager, 'handleStatelessAuthentication']));

        remove_all_actions('admin_menu');

        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
        remove_all_actions('login_footer');
        remove_all_actions('login_init');
        remove_all_filters('wp_login_errors');
        remove_all_filters('determine_current_user');
    }

    #[Test]
    public function bootWithSsoOnlySingleProviderSkipsEntryPointWhenNotAvailable(): void
    {
        $google = new ProviderConfiguration(
            name: 'google',
            type: 'google',
            clientId: 'gid',
            clientSecret: 'gsecret',
            label: 'Google',
        );

        $config = new OAuthLoginConfiguration(providers: ['google' => $google], ssoOnly: true);
        $request = new Request();
        $authSession = new AuthenticationSession();
        $authManager = new AuthenticationManager(new EventDispatcher(), $request, $authSession);
        $router = new RouteRegistry(optionManager: new OptionManager());
        $callbackController = new OAuthCallbackController($authManager);
        $verifyController = new OAuthVerifyController($authManager);
        $loginForm = new OAuthLoginForm([$google], $config, $authSession, $request);
        $settingsPage = new OAuthLoginSettingsPage();
        $settingsController = new OAuthLoginSettingsController($config, new Sanitizer(), new BlogContext());
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry($request);

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(OAuthLoginConfiguration::class, $config);
        $symfonyContainer->set(OAuthLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(OAuthLoginSettingsController::class, $settingsController);
        $symfonyContainer->set(AuthenticationManager::class, $authManager);
        $symfonyContainer->set(Request::class, $request);
        $symfonyContainer->set(RouteRegistry::class, $router);
        $symfonyContainer->set(OAuthLoginForm::class, $loginForm);
        $symfonyContainer->set(OAuthCallbackController::class, $callbackController);
        $symfonyContainer->set(OAuthVerifyController::class, $verifyController);

        $container = new Container($symfonyContainer);

        $plugin = new OAuthLoginPlugin(__FILE__);
        $plugin->boot($container);

        // SSO does not work: passwords still do
        self::assertNotFalse(has_filter('authenticate', 'wp_authenticate_username_password'));

        // With ssoOnly=true and one provider, no entry point in container,
        // the foreach skips it → entryPoints empty → else branch → loginForm->register()
        self::assertNotFalse(has_filter('determine_current_user', [$authManager, 'handleStatelessAuthentication']));

        remove_all_actions('admin_menu');

        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
        remove_all_filters('determine_current_user');
    }

    #[Test]
    public function registerDelegatesToServiceProvider(): void
    {
        $plugin = new OAuthLoginPlugin(__FILE__);
        $builder = new ContainerBuilder();

        $plugin->register($builder);

        // ServiceProvider wires at minimum the settings controller
        self::assertTrue($builder->hasDefinition(OAuthLoginSettingsController::class));
    }

    #[Test]
    public function bootRegistersPerProviderRoutesWhenEntryPointIsAvailable(): void
    {
        $google = new ProviderConfiguration(
            name: 'google',
            type: 'google',
            clientId: 'gid',
            clientSecret: 'gsecret',
            label: 'Google',
        );

        $config = new OAuthLoginConfiguration(providers: ['google' => $google], ssoOnly: true);
        $request = new Request();
        $authSession = new AuthenticationSession();
        $authManager = new AuthenticationManager(new EventDispatcher(), $request, $authSession);
        $router = new RouteRegistry(optionManager: new OptionManager());
        $settingsPage = new OAuthLoginSettingsPage();
        $settingsController = new OAuthLoginSettingsController($config, new Sanitizer(), new BlogContext());

        // Real OAuthEntryPoint wired for the google provider id
        $oauthConfig = new \WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration(
            clientId: 'gid',
            clientSecret: 'gsecret',
            redirectUri: 'https://example.test/callback',
        );
        $provider = new \WPPack\Component\Security\Bridge\OAuth\Provider\GoogleProvider($oauthConfig);
        $transients = new \WPPack\Component\Transient\SiteTransientManager();
        $stateStore = new \WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore($transients);
        $entryPoint = new \WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint(
            $provider,
            $oauthConfig,
            $stateStore,
            $authSession,
            $request,
        );

        $loginForm = new OAuthLoginForm([$google], $config, $authSession, $request);
        $callbackController = new OAuthCallbackController($authManager);
        $verifyController = new OAuthVerifyController($authManager);

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(OAuthLoginConfiguration::class, $config);
        $symfonyContainer->set(OAuthLoginSettingsPage::class, $settingsPage);
        $symfonyContainer->set(AdminPageRegistry::class, new AdminPageRegistry());
        $symfonyContainer->set(RestRegistry::class, new RestRegistry($request));
        $symfonyContainer->set(OAuthLoginSettingsController::class, $settingsController);
        $symfonyContainer->set(AuthenticationManager::class, $authManager);
        $symfonyContainer->set(Request::class, $request);
        $symfonyContainer->set(RouteRegistry::class, $router);
        $symfonyContainer->set(OAuthLoginForm::class, $loginForm);
        $symfonyContainer->set(OAuthCallbackController::class, $callbackController);
        $symfonyContainer->set(OAuthVerifyController::class, $verifyController);
        $symfonyContainer->set(\WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint::class . '.google', $entryPoint);

        $container = new Container($symfonyContainer);

        $plugin = new OAuthLoginPlugin(__FILE__);
        $plugin->boot($container);

        // SSO-only: no password logs in, application passwords do
        $passwords = [has_filter('authenticate', 'wp_authenticate_username_password'), has_filter('authenticate', 'wp_authenticate_email_password')];
        add_filter('authenticate', 'wp_authenticate_username_password', 20, 3);
        add_filter('authenticate', 'wp_authenticate_email_password', 20, 3);
        self::assertSame([false, false], $passwords);
        self::assertNotFalse(has_filter('authenticate', 'wp_authenticate_application_password'));

        // With a real entry point in the container, the provider branch
        // registers authorize/callback/verify routes under the provider id.
        self::assertTrue($router->has('oauth_google_authorize'));
        self::assertTrue($router->has('oauth_google_callback'));
        self::assertTrue($router->has('oauth_google_verify'));

        remove_all_actions('admin_menu');

        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
        remove_all_actions('login_footer');
        remove_all_filters('determine_current_user');
    }

    /**
     * In its own process: another test may have defined OAUTH_PROVIDERS, which
     * would add its providers to this one.
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theListenersAreOnTheirHooksOnceTheContainerIsBooted(): void
    {
        update_site_option(OAuthLoginConfiguration::OPTION_NAME, [
            'ssoOnly' => true,
            'providers' => ['github' => ['type' => 'github', 'client_id' => 'id', 'client_secret' => 'secret']],
        ]);

        $hooks = ['login_init', 'login_footer', 'wp_login_errors', 'show_user_profile', 'admin_post_' . OAuthAccountLinks::UNLINK_ACTION, 'admin_notices', 'wp_logout'];
        $before = array_map(static fn(string $hook): int => self::callbackCount($hook), $hooks);
        $saved = array_map(static fn(string $hook): ?\WP_Hook => isset($GLOBALS['wp_filter'][$hook]) ? clone $GLOBALS['wp_filter'][$hook] : null, $hooks);

        try {
            // As the kernel does, with another plugin adding the same pass
            $builder = new ContainerBuilder();
            $builder->getSymfonyBuilder()->register(Request::class, Request::class)->setSynthetic(true)->setPublic(true);
            $plugin = new OAuthLoginPlugin(__FILE__);
            $plugin->register($builder);

            foreach ([...$plugin->getCompilerPasses(), new RegisterEventListenersPass()] as $pass) {
                $builder->addCompilerPass($pass);
            }

            $container = $builder->compile();
            $builder->getSymfonyBuilder()->set(Request::class, Request::create('https://example.com/wp-login.php'));
            $container->get(EventDispatcher::class);

            $added = array_combine($hooks, array_map(static fn(string $hook, int $count): int => self::callbackCount($hook) - $count, $hooks, $before));
            $form = $container->get(OAuthLoginForm::class);
        } finally {
            delete_site_option(OAuthLoginConfiguration::OPTION_NAME);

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
            // The SSO-only redirect and sending a logged-in user on
            'login_init' => 2,
            'login_footer' => 1,
            'wp_login_errors' => 1,
            'show_user_profile' => 1,
            'admin_post_' . OAuthAccountLinks::UNLINK_ACTION => 1,
            'admin_notices' => 1,
            'wp_logout' => 1,
        ], $added);

        // SSO-only with one provider: the form sends the login page to it
        self::assertInstanceOf(OAuthLoginForm::class, $form);
        self::assertInstanceOf(OAuthEntryPoint::class, (new \ReflectionProperty($form, 'ssoOnlyEntryPoint'))->getValue($form));
    }

    private static function callbackCount(string $hook): int
    {
        $wpHook = $GLOBALS['wp_filter'][$hook] ?? null;

        return $wpHook instanceof \WP_Hook ? array_sum(array_map('count', $wpHook->callbacks)) : 0;
    }
}
