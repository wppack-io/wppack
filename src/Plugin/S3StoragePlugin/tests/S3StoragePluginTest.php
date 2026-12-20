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

namespace WPPack\Plugin\S3StoragePlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\PluginInterface;
use WPPack\Component\Messenger\DependencyInjection\RegisterMessageHandlersPass;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;
use WPPack\Plugin\S3StoragePlugin\Admin\S3StorageSettingsController;
use WPPack\Plugin\S3StoragePlugin\Admin\S3StorageSettingsPage;
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;
use WPPack\Plugin\S3StoragePlugin\S3StoragePlugin;

#[CoversClass(S3StoragePlugin::class)]
final class S3StoragePluginTest extends TestCase
{
    private S3StoragePlugin $plugin;

    protected function setUp(): void
    {
        $this->plugin = new S3StoragePlugin('/path/to/plugin.php');
    }

    protected function tearDown(): void
    {
        delete_site_option(S3StorageConfiguration::OPTION_NAME);
    }

    #[Test]
    public function implementsPluginInterface(): void
    {
        self::assertInstanceOf(PluginInterface::class, $this->plugin);
    }

    #[Test]
    public function getCompilerPassesReturnsHookAndRestPasses(): void
    {
        $passes = $this->plugin->getCompilerPasses();

        self::assertCount(4, $passes);

        $classes = array_map(static fn(object $pass): string => $pass::class, $passes);

        self::assertContains(RegisterMessageHandlersPass::class, $classes);
        self::assertContains(RegisterHookSubscribersPass::class, $classes);
        self::assertContains(RegisterRestControllersPass::class, $classes);
        self::assertContains(RegisterEventListenersPass::class, $classes);
    }

    #[Test]
    public function onceConfiguredTheUploadsGoToTheBucket(): void
    {
        update_site_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => ['s3://test-bucket' => ['dsn' => 's3://test-bucket?region=us-east-1']],
            'primary' => 's3://test-bucket',
        ]);

        // As the kernel does, with S3 Storage alone
        $builder = new ContainerBuilder();
        $builder->getSymfonyBuilder()->register(Request::class, Request::class)->setSynthetic(true)->setPublic(true);
        $this->plugin->register($builder);

        foreach ($this->plugin->getCompilerPasses() as $pass) {
            $builder->addCompilerPass($pass);
        }

        // The media subscribers stay out of the other tests
        $saved = array_map(static fn(\WP_Hook $hook): \WP_Hook => clone $hook, $GLOBALS['wp_filter']);

        try {
            $container = $builder->compile();
            $builder->getSymfonyBuilder()->set(Request::class, Request::create('https://example.com/'));
            $this->plugin->boot($container);

            $wrapped = \in_array('s3', stream_get_wrappers(), true);
            $basedir = wp_upload_dir(null, false)['basedir'];
        } finally {
            $GLOBALS['wp_filter'] = $saved;
            StorageStreamWrapper::unregister('s3');
        }

        self::assertTrue($wrapped, 'the s3:// wrapper is registered');
        self::assertStringStartsWith('s3://test-bucket', $basedir);
    }

    #[Test]
    public function registerAlwaysRegistersAdminServices(): void
    {
        $builder = new ContainerBuilder();

        $this->plugin->register($builder);

        // Admin services are always registered regardless of configuration
        self::assertTrue($builder->hasDefinition(AdminPageRegistry::class));
        self::assertTrue($builder->hasDefinition(S3StorageSettingsPage::class));
        self::assertTrue($builder->hasDefinition(S3StorageSettingsController::class));
    }

    #[Test]
    public function registerDelegatesToServiceProviderWhenConfigured(): void
    {
        // Set up wp_options configuration so hasConfiguration() returns true
        update_site_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://test-bucket?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://test-bucket',
        ]);

        $builder = new ContainerBuilder();

        $this->plugin->register($builder);

        // Verify key services are registered (proves delegation to ServiceProvider)
        self::assertTrue($builder->hasDefinition(\AsyncAws\S3\S3Client::class));
        self::assertTrue($builder->hasDefinition(\WPPack\Plugin\S3StoragePlugin\Attachment\AttachmentRegistrar::class));
        self::assertTrue($builder->hasDefinition(\WPPack\Plugin\S3StoragePlugin\Attachment\RegisterAttachmentController::class));
        self::assertTrue($builder->hasDefinition(\WPPack\Plugin\S3StoragePlugin\Subscriber\AdminAssetSubscriber::class));
    }

    #[Test]
    public function registerSkipsStorageServicesWithoutConfiguration(): void
    {
        $builder = new ContainerBuilder();

        $this->plugin->register($builder);

        // Without configuration, storage services should not be registered
        self::assertFalse($builder->hasDefinition(\AsyncAws\S3\S3Client::class));
    }

    #[Test]
    public function extendsAbstractPlugin(): void
    {
        self::assertInstanceOf(AbstractPlugin::class, $this->plugin);
    }

    #[Test]
    public function bootRegistersAdminPageAndRestController(): void
    {
        set_current_screen('dashboard');

        $settingsPage = new S3StorageSettingsPage();
        $settingsController = new S3StorageSettingsController();
        $adminRegistry = new AdminPageRegistry();
        $restRegistry = new RestRegistry(new Request());

        $symfonyContainer = new \Symfony\Component\DependencyInjection\Container();
        $symfonyContainer->set(AdminPageRegistry::class, $adminRegistry);
        $symfonyContainer->set(S3StorageSettingsPage::class, $settingsPage);
        $symfonyContainer->set(RestRegistry::class, $restRegistry);
        $symfonyContainer->set(S3StorageSettingsController::class, $settingsController);

        $container = new Container($symfonyContainer);

        $this->plugin->boot($container);

        self::assertNotFalse(has_action(is_multisite() ? 'network_admin_menu' : 'admin_menu'));
        self::assertNotFalse(has_action('rest_api_init'));

        set_current_screen('front');
        remove_all_actions('admin_menu');
        remove_all_actions('network_admin_menu');
        remove_all_actions('admin_enqueue_scripts');
        remove_all_actions('rest_api_init');
    }
}
