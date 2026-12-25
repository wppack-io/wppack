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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\SchedulerSettingsController;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\Installation;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;

#[CoversClass(SchedulerSettingsController::class)]
final class SchedulerSettingsControllerTest extends TestCase
{
    protected function setUp(): void
    {
        delete_site_option(SchedulerConfiguration::OPTION_NAME);
    }

    protected function tearDown(): void
    {
        delete_site_option(Installation::OPTION_NAME);
        delete_site_option(SchedulerConfiguration::OPTION_NAME);
    }

    #[Test]
    public function savedSettingsAreReturned(): void
    {
        $response = (new SchedulerSettingsController())->saveSettings($this->request(['group' => 'shop', 'wpCron' => false]));

        self::assertSame(200, $response->statusCode);
        $settings = json_decode($response->content, true)['settings'];
        self::assertSame(['value' => 'shop', 'source' => 'option', 'readonly' => false], $settings['group']);
        self::assertFalse($settings['wpCron']['value']);
        self::assertSame('default', $settings['queueArn']['source']);
    }

    #[Test]
    public function malformedValueIsRefusedWithAMessage(): void
    {
        foreach (['queueArn', 'roleArn', 'group'] as $name) {
            $response = (new SchedulerSettingsController())->saveSettings($this->request([$name => 'not valid']));

            self::assertSame(400, $response->statusCode);
            self::assertNotSame('', json_decode($response->content, true)['message']);
        }
    }

    #[Test]
    public function copyIsToldAndCanBeGivenTheSettings(): void
    {
        update_site_option(Installation::OPTION_NAME, 'original.example');
        $controller = new SchedulerSettingsController();

        $data = json_decode($controller->getSettings()->content, true);
        self::assertSame(['original.example', Installation::current()], [$data['copyOf'], $data['site']]);

        self::assertNull(json_decode($controller->useOnThisSite()->content, true)['copyOf']);
        self::assertSame(Installation::current(), Installation::recorded());
    }

    #[Test]
    public function onANetworkOnlyItsAdministratorsMayChangeThem(): void
    {
        $context = $this->createMock(BlogContextInterface::class);
        $context->method('isMultisite')->willReturn(true);
        wp_set_current_user(0);

        self::assertFalse((new SchedulerSettingsController($context))->mayChangeNetworkSettings());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function request(array $data): \WP_REST_Request
    {
        $request = new \WP_REST_Request('POST', '/wppack/v1/scheduler/settings');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) json_encode($data));

        return $request;
    }
}
