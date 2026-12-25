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

namespace WPPack\Plugin\ScimPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Role\RoleProvider;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\ScimPlugin\Admin\ScimSettingsController;
use WPPack\Plugin\ScimPlugin\Configuration\ScimConfiguration;

#[CoversClass(ScimSettingsController::class)]
final class ScimSettingsControllerTest extends TestCase
{
    private ScimSettingsController $controller;

    protected function setUp(): void
    {
        delete_site_option(ScimConfiguration::OPTION_NAME);
        $this->controller = new ScimSettingsController(new RoleProvider());
    }

    protected function tearDown(): void
    {
        delete_site_option(ScimConfiguration::OPTION_NAME);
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

        self::assertArrayHasKey('settings', $data);
        self::assertArrayHasKey('baseUrl', $data);
        self::assertArrayHasKey('roles', $data);
    }

    #[Test]
    public function getSettingsReturnsDefaultValues(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('default', $data['settings']['bearerToken']['source']);
        self::assertFalse($data['settings']['bearerToken']['readonly']);

        self::assertTrue($data['settings']['autoProvision']['value']);
        self::assertSame('subscriber', $data['settings']['defaultRole']['value']);
        self::assertTrue($data['settings']['allowGroupManagement']['value']);
        self::assertFalse($data['settings']['allowUserDeletion']['value']);
        self::assertSame(100, $data['settings']['maxResults']['value']);
    }

    #[Test]
    public function getSettingsReturnsSavedValues(): void
    {
        update_site_option(ScimConfiguration::OPTION_NAME, [
            'bearerToken' => 'my-token',
            'autoProvision' => false,
            'maxResults' => 50,
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('option', $data['settings']['bearerToken']['source']);
        // Bearer token should be masked
        self::assertSame(ScimConfiguration::MASKED_VALUE, $data['settings']['bearerToken']['value']);
        self::assertFalse($data['settings']['autoProvision']['value']);
        self::assertSame(50, $data['settings']['maxResults']['value']);
    }

    #[Test]
    public function saveSettingsPersistsOptions(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'bearerToken' => 'new-token',
            'autoProvision' => true,
            'maxResults' => 200,
        ]));

        $response = $this->controller->saveSettings($request);

        self::assertSame(200, $response->statusCode);

        $saved = get_site_option(ScimConfiguration::OPTION_NAME);
        self::assertSame('new-token', $saved['bearerToken']);
        self::assertTrue($saved['autoProvision']);
        self::assertSame(200, $saved['maxResults']);
    }

    #[Test]
    public function saveSettingsSkipsMaskedBearerToken(): void
    {
        update_site_option(ScimConfiguration::OPTION_NAME, ['bearerToken' => 'original-token']);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'bearerToken' => ScimConfiguration::MASKED_VALUE,
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(ScimConfiguration::OPTION_NAME);
        self::assertSame('original-token', $saved['bearerToken']);
    }

    #[Test]
    public function saveSettingsSkipsInvalidRole(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'defaultRole' => 'nonexistent_role_xyz',
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(ScimConfiguration::OPTION_NAME);
        self::assertArrayNotHasKey('defaultRole', $saved);
    }

    #[Test]
    public function saveSettingsClampsMaxResults(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'maxResults' => 5000,
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(ScimConfiguration::OPTION_NAME);
        self::assertSame(1000, $saved['maxResults']);
    }

    #[Test]
    public function saveSettingsClampsMaxResultsMinimum(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'maxResults' => -10,
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(ScimConfiguration::OPTION_NAME);
        self::assertSame(1, $saved['maxResults']);
    }

    #[Test]
    public function getSettingsReturnsEnvSourceForEnvVariables(): void
    {
        putenv('SCIM_AUTO_PROVISION=false');

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // SCIM_BEARER_TOKEN constant may be defined from earlier tests
        // but SCIM_AUTO_PROVISION via env should show as env source
        if (!\defined('SCIM_AUTO_PROVISION')) {
            self::assertSame('env', $data['settings']['autoProvision']['source']);
            self::assertFalse($data['settings']['autoProvision']['value']);
        }

        putenv('SCIM_AUTO_PROVISION');
    }

    #[Test]
    public function saveSettingsAcceptsValidRole(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'defaultRole' => 'subscriber',
        ]));

        $this->controller->saveSettings($request);

        $saved = get_site_option(ScimConfiguration::OPTION_NAME);
        self::assertSame('subscriber', $saved['defaultRole']);
    }

    #[Test]
    public function routesAskForTheNetworkCheck(): void
    {
        $permission = (new \ReflectionClass(ScimSettingsController::class))->getAttributes(Permission::class)[0]->newInstance();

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

    private function controllerOn(bool $multisite): ScimSettingsController
    {
        $blogContext = $this->createStub(BlogContextInterface::class);
        $blogContext->method('isMultisite')->willReturn($multisite);
        $blogContext->method('getMainSiteId')->willReturn(1);

        return new ScimSettingsController(new RoleProvider(), blogContext: $blogContext);
    }

    #[Test]
    public function getSettingsReturnsTheLimitInForce(): void
    {
        putenv('SCIM_MAX_RESULTS=5000');

        try {
            $data = $this->controller->getSettings()->data;
        } finally {
            putenv('SCIM_MAX_RESULTS');
        }

        self::assertIsArray($data);
        self::assertSame(1000, $data['settings']['maxResults']['value']);
    }
}
