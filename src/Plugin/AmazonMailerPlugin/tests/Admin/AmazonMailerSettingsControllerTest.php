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

namespace WPPack\Plugin\AmazonMailerPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\AmazonMailerPlugin\Admin\AmazonMailerSettingsController;
use WPPack\Plugin\AmazonMailerPlugin\Configuration\AmazonMailerConfiguration;
use WPPack\Plugin\AmazonMailerPlugin\SuppressionList;

#[CoversClass(AmazonMailerSettingsController::class)]
final class AmazonMailerSettingsControllerTest extends TestCase
{
    private AmazonMailerSettingsController $controller;

    protected function setUp(): void
    {
        delete_site_option(AmazonMailerConfiguration::OPTION_NAME);
        $this->controller = new AmazonMailerSettingsController();
    }

    protected function tearDown(): void
    {
        delete_site_option(AmazonMailerConfiguration::OPTION_NAME);
        delete_site_option('wppack_ses_suppression_list');
    }

    #[Test]
    public function extendsAbstractRestController(): void
    {
        self::assertInstanceOf(AbstractRestController::class, $this->controller);
    }

    #[Test]
    public function getSettingsReturnsJsonResponse(): void
    {
        $response = $this->controller->getSettings();

        self::assertSame(200, $response->statusCode);

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('dsn', $data);
        self::assertArrayHasKey('source', $data);
        self::assertArrayHasKey('readonly', $data);
        self::assertArrayHasKey('definitions', $data);
        self::assertArrayHasKey('suppression', $data);
        self::assertArrayHasKey('awsRegion', $data);
    }

    #[Test]
    public function getSettingsReturnsDefaultSourceWhenEmpty(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('default', $data['source']);
        self::assertFalse($data['readonly']);
        self::assertSame('', $data['dsn']);
    }

    #[Test]
    public function getSettingsReturnsOptionSourceWithMaskedPassword(): void
    {
        update_site_option(AmazonMailerConfiguration::OPTION_NAME, [
            'dsn' => 'ses+api://KEY:SECRET@default?region=us-east-1',
            'provider' => 'ses+api',
            'fields' => ['accessKey' => 'KEY', 'secretKey' => 'SECRET', 'region' => 'us-east-1'],
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('option', $data['source']);
        self::assertStringContainsString(AmazonMailerConfiguration::MASKED_VALUE, $data['dsn']);
        self::assertStringNotContainsString('SECRET', $data['dsn']);
    }

    #[Test]
    public function getSettingsReturnsConstantSourceWhenEnvSet(): void
    {
        // If MAILER_DSN constant is already defined from another test, this tests line 85-87
        // Otherwise test the env branch (lines 88-90)
        if (!\defined('MAILER_DSN')) {
            putenv('MAILER_DSN=ses+api://default?region=us-east-1');
        }

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame(\defined('MAILER_DSN') ? 'constant' : 'env', $data['source']);
        self::assertTrue($data['readonly']);
        self::assertSame(AmazonMailerConfiguration::MASKED_VALUE, $data['dsn']);

        putenv('MAILER_DSN');
    }

    #[Test]
    public function getSettingsReturnsTransportDefinitions(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // Should have at least ses+api, native, smtp and dsn
        self::assertArrayHasKey('ses+api', $data['definitions']);
        self::assertArrayHasKey('native', $data['definitions']);
        self::assertArrayHasKey('dsn', $data['definitions']);

        // DSN direct input
        self::assertSame('DSN (Direct Input)', $data['definitions']['dsn']['label']);
    }

    #[Test]
    public function getSettingsReturnsSuppression(): void
    {
        update_site_option('wppack_ses_suppression_list', json_encode([
            ['email' => 'bounced@example.com', 'reason' => 'bounce'],
        ]));

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertCount(1, $data['suppression']);
        self::assertSame('bounced@example.com', $data['suppression'][0]['email']);
    }

    #[Test]
    public function saveSettingsPersistsDsnProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'dsn',
            'fields' => ['dsn' => 'ses+api://KEY:SECRET@default?region=us-east-1'],
        ]));

        $response = $this->controller->saveSettings($request);

        self::assertSame(200, $response->statusCode);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertSame('ses+api://KEY:SECRET@default?region=us-east-1', $saved['dsn']);
        self::assertSame('dsn', $saved['provider']);
    }

    #[Test]
    public function saveSettingsRejectsAnInvalidDsnInTheLanguageOfTheUser(): void
    {
        $translate = static fn(string $translation, string $text, string $domain): string => $domain === 'wppack-mailer' && $text === 'Invalid DSN format.' ? 'translated' : $translation;
        add_filter('gettext', $translate, 10, 3);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) json_encode(['provider' => 'dsn', 'fields' => ['dsn' => 'not a DSN']]));

        try {
            $response = $this->controller->saveSettings($request);
        } finally {
            remove_filter('gettext', $translate);
        }

        self::assertSame(400, $response->statusCode);
        self::assertSame(['error' => 'translated'], json_decode($response->content, true));
    }

    #[Test]
    public function saveSettingsSkipsMaskedDsn(): void
    {
        update_site_option(AmazonMailerConfiguration::OPTION_NAME, [
            'dsn' => 'original-dsn',
            'provider' => 'dsn',
            'fields' => ['dsn' => 'original-dsn'],
        ]);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'dsn',
            'fields' => ['dsn' => AmazonMailerConfiguration::MASKED_VALUE],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertSame('original-dsn', $saved['dsn']);
    }

    #[Test]
    public function saveSettingsBuildsDsnFromProviderFields(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'native',
            'fields' => [],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertStringStartsWith('native://', $saved['dsn']);
    }

    #[Test]
    public function sendTestEmailReturnsResult(): void
    {
        $response = $this->controller->sendTestEmail();

        self::assertSame(200, $response->statusCode);

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('success', $data);
        self::assertArrayHasKey('to', $data);
    }

    #[Test]
    public function getSettingsReturnsDefinitionFields(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        $sesDef = $data['definitions']['ses+api'];
        self::assertNotEmpty($sesDef['fields']);

        $fieldNames = array_column($sesDef['fields'], 'name');
        self::assertContains('region', $fieldNames);
    }

    #[Test]
    public function saveSettingsBuildsDsnFromSesFields(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'ses+api',
            'fields' => ['accessKey' => 'KEY', 'secretKey' => 'SECRET', 'region' => 'ap-northeast-1'],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertStringStartsWith('ses+api://', $saved['dsn']);
        self::assertStringContainsString('ap-northeast-1', $saved['dsn']);
    }

    #[Test]
    public function saveSettingsRestoresMaskedPasswordInFields(): void
    {
        update_site_option(AmazonMailerConfiguration::OPTION_NAME, [
            'dsn' => 'ses+api://KEY:SECRET@default?region=us-east-1',
            'provider' => 'ses+api',
            'fields' => ['accessKey' => 'KEY', 'secretKey' => 'SECRET', 'region' => 'us-east-1'],
        ]);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'ses+api',
            'fields' => ['accessKey' => 'KEY', 'secretKey' => AmazonMailerConfiguration::MASKED_VALUE, 'region' => 'us-east-1'],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertSame('SECRET', $saved['fields']['secretKey']);
    }

    #[Test]
    public function getSettingsMasksSecretsOfSavedFields(): void
    {
        update_site_option(AmazonMailerConfiguration::OPTION_NAME, [
            'dsn' => 'ses+api://KEY:SECRET@default?region=us-east-1',
            'provider' => 'ses+api',
            'fields' => ['accessKey' => 'KEY', 'secretKey' => 'SECRET', 'region' => 'us-east-1'],
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame(
            ['accessKey' => 'KEY', 'secretKey' => AmazonMailerConfiguration::MASKED_VALUE, 'region' => 'us-east-1'],
            $data['fields'],
        );
    }

    #[Test]
    public function saveSettingsHandlesUnknownProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'unknown-transport',
            'fields' => [],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertSame('unknown-transport', $saved['provider']);
    }

    #[Test]
    public function saveSettingsDoesNotPersistWhenConstantDefined(): void
    {
        // MAILER_DSN constant is defined from AmazonMailerConfigurationTest
        if (!\defined('MAILER_DSN')) {
            self::markTestSkipped('MAILER_DSN constant not defined in this run.');
        }

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'dsn',
            'fields' => ['dsn' => 'native://default'],
        ]));

        $this->controller->saveSettings($request);

        // persistOptions returns early, so no option is saved
        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME, []);
        self::assertEmpty($saved);
    }

    #[Test]
    public function saveSettingsHandlesEmptyProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => '',
            'fields' => [],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertSame('', $saved['provider']);
    }

    #[Test]
    public function getSettingsReturnsSmtpDefinition(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('smtp', $data['definitions']);
        self::assertSame('SMTP', $data['definitions']['smtp']['label']);
    }

    #[Test]
    public function saveSettingsBuildsDsnFromSmtpFields(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'smtp',
            'fields' => ['host' => 'smtp.example.com', 'port' => '587', 'username' => 'user', 'password' => 'pass'],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(AmazonMailerConfiguration::OPTION_NAME);
        self::assertStringStartsWith('smtp://', $saved['dsn']);
        self::assertStringContainsString('smtp.example.com', $saved['dsn']);
    }

    #[Test]
    public function getSettingsMasksSecretsInTheQueryOfTheDsn(): void
    {
        update_site_option(AmazonMailerConfiguration::OPTION_NAME, ['dsn' => 'ses+api://default?region=us-east-1&token=s3cret']);

        $response = $this->controller->getSettings();

        /** @var array{dsn: string} $data */
        $data = json_decode($response->content, true);

        self::assertSame(AmazonMailerConfiguration::MASKED_VALUE, $data['dsn']);
        self::assertStringNotContainsString('s3cret', $response->content);
    }

    #[Test]
    public function routesAskForTheNetworkCheck(): void
    {
        $permission = (new \ReflectionClass(AmazonMailerSettingsController::class))->getAttributes(Permission::class)[0]->newInstance();

        self::assertSame('mayChangeNetworkSettings', $permission->callback);
    }

    #[Test]
    public function onANetworkASiteAdministratorMayNotChangeTheSettings(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'site-admin-' . uniqid(),
            'user_pass' => wp_generate_password(),
            'user_email' => uniqid() . '@example.com',
            'role' => 'administrator',
        ]);
        self::assertIsInt($userId);
        $previous = get_current_user_id();
        wp_set_current_user($userId);

        try {
            self::assertTrue($this->controllerOn(multisite: false)->mayChangeNetworkSettings());
            self::assertFalse($this->controllerOn(multisite: true)->mayChangeNetworkSettings());

            (new \WP_User($userId))->add_cap('manage_network_options');
            // The current user is cached by ID: load it again.
            wp_set_current_user(0);
            wp_set_current_user($userId);
            self::assertTrue($this->controllerOn(multisite: true)->mayChangeNetworkSettings());
        } finally {
            wp_set_current_user($previous);
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($userId);
        }
    }

    private function controllerOn(bool $multisite): AmazonMailerSettingsController
    {
        $blogContext = $this->createStub(BlogContextInterface::class);
        $blogContext->method('isMultisite')->willReturn($multisite);

        return new AmazonMailerSettingsController($blogContext);
    }

    #[Test]
    public function theRestRouteRemovesASuppressedAddress(): void
    {
        (new SuppressionList())->add(['a+b@example.com']);
        $admin = (int) wp_insert_user(['user_login' => 'mailer_' . uniqid(), 'user_pass' => wp_generate_password(), 'role' => 'administrator']);
        grant_super_admin($admin);
        wp_set_current_user($admin);

        $GLOBALS['wp_rest_server'] = null;
        (new RestRegistry(new Request()))->register(new AmazonMailerSettingsController());
        $server = rest_get_server();

        // As the settings page asks for it
        $path = '/wppack/v1/mailer/suppression/' . rawurlencode('a+b@example.com');

        self::assertSame(200, $server->dispatch(new \WP_REST_Request('DELETE', $path))->get_status());
        self::assertSame(404, $server->dispatch(new \WP_REST_Request('DELETE', $path))->get_status());
        self::assertSame('[]', get_site_option(SuppressionList::OPTION_KEY));

        $GLOBALS['wp_rest_server'] = null;
        wp_set_current_user(0);
        revoke_super_admin($admin);
        wp_delete_user($admin);
        delete_site_option(SuppressionList::OPTION_KEY);
    }
}
