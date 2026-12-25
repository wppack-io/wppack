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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;

#[CoversClass(SchedulerConfiguration::class)]
final class SchedulerConfigurationTest extends TestCase
{
    private const QUEUE = 'arn:aws:sqs:ap-northeast-1:123456789012:wppack';
    private const ROLE = 'arn:aws:iam::123456789012:role/service-role/EventBridgeSchedulerRole';

    protected function setUp(): void
    {
        delete_site_option(SchedulerConfiguration::OPTION_NAME);
    }

    protected function tearDown(): void
    {
        delete_site_option(SchedulerConfiguration::OPTION_NAME);
        foreach (SchedulerConfiguration::NAMES as $name) {
            unset($_ENV[$name]);
        }
    }

    #[Test]
    public function nothingIsLoadedWithoutTheQueueAndTheRole(): void
    {
        self::assertNull(SchedulerConfiguration::load());

        self::assertNull(SchedulerConfiguration::save(['queueArn' => self::QUEUE]));
        self::assertNull(SchedulerConfiguration::load());
    }

    #[Test]
    public function savedSettingsAreLoaded(): void
    {
        self::assertNull(SchedulerConfiguration::save([
            'queueArn' => ' ' . self::QUEUE . ' ',
            'roleArn' => self::ROLE,
            'group' => '',
            'actionScheduler' => false,
            'unknown' => 'x',
        ]));

        $config = SchedulerConfiguration::load();
        self::assertEquals(new SchedulerConfiguration(self::QUEUE, self::ROLE, 'wppack', true, false), $config);
        self::assertSame('ap-northeast-1', $config->region());
        self::assertArrayNotHasKey('unknown', get_site_option(SchedulerConfiguration::OPTION_NAME));
    }

    #[Test]
    public function environmentTakesPrecedenceAndIsNotOverwritten(): void
    {
        SchedulerConfiguration::save(['queueArn' => self::QUEUE, 'roleArn' => self::ROLE, 'group' => 'saved']);
        $_ENV['SCHEDULER_GROUP'] = 'fixed';
        $_ENV['SCHEDULER_WP_CRON'] = 'false';

        SchedulerConfiguration::save(['group' => 'other', 'wpCron' => true]);

        self::assertSame('fixed', SchedulerConfiguration::load()?->group);
        self::assertFalse(SchedulerConfiguration::load()?->wpCron);
        self::assertSame(['value' => 'fixed', 'source' => 'env', 'readonly' => true], SchedulerConfiguration::settings()['group']);

        unset($_ENV['SCHEDULER_GROUP']);
        self::assertSame('saved', SchedulerConfiguration::load()?->group);
    }

    #[Test]
    public function malformedSettingIsNeitherSavedNorLoaded(): void
    {
        self::assertSame('queueArn', SchedulerConfiguration::save(['queueArn' => 'https://sqs.example/queue', 'roleArn' => self::ROLE]));
        self::assertSame('roleArn', SchedulerConfiguration::save(['roleArn' => self::QUEUE]));
        self::assertSame('group', SchedulerConfiguration::save(['group' => 'a b']));
        self::assertFalse(get_site_option(SchedulerConfiguration::OPTION_NAME));

        $_ENV['SCHEDULER_QUEUE_ARN'] = 'wppack';
        $_ENV['SCHEDULER_ROLE_ARN'] = self::ROLE;
        self::assertNull(SchedulerConfiguration::load());
    }
}
