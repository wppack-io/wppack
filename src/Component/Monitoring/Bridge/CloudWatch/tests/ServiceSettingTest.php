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

namespace WPPack\Component\Monitoring\Bridge\CloudWatch\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Monitoring\Bridge\CloudWatch\ServiceSetting;

#[CoversClass(ServiceSetting::class)]
final class ServiceSettingTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('WPPACK_TEST_SETTING_A');
        unset($_ENV['WPPACK_TEST_SETTING_A'], $_ENV['WPPACK_TEST_SETTING_B']);
    }

    #[Test]
    public function readsEnvironmentVariables(): void
    {
        self::assertSame('', ServiceSetting::get('WPPACK_TEST_SETTING_A'));

        putenv('WPPACK_TEST_SETTING_A=a');
        self::assertSame('a', ServiceSetting::get('WPPACK_TEST_SETTING_A'));

        $_ENV['WPPACK_TEST_SETTING_B'] = 'b';
        self::assertSame('b', ServiceSetting::get('WPPACK_TEST_SETTING_B', 'WPPACK_TEST_SETTING_A'));
    }

    #[Test]
    public function constantComesFirst(): void
    {
        \defined('WPPACK_TEST_SETTING_CONSTANT') || \define('WPPACK_TEST_SETTING_CONSTANT', 'constant');
        $_ENV['WPPACK_TEST_SETTING_A'] = 'a';

        self::assertSame('constant', ServiceSetting::get('WPPACK_TEST_SETTING_A', 'WPPACK_TEST_SETTING_CONSTANT'));
    }
}
