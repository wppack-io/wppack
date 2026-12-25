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

namespace WPPack\Component\Cache\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Cache\DropInSettings;

#[CoversClass(DropInSettings::class)]
final class DropInSettingsTest extends TestCase
{
    private const VARIABLES = ['CACHE_DSN', 'WPPACK_CACHE_PREFIX', 'WPPACK_CACHE_HASH_ALLOPTIONS', 'WPPACK_CACHE_ENABLED', 'WPPACK_CACHE_OPTIONS'];

    protected function tearDown(): void
    {
        foreach (self::VARIABLES as $name) {
            putenv($name);
            unset($_ENV[$name]);
        }

        delete_site_option(DropInSettings::OPTION_NAME);
    }

    #[Test]
    public function savedSettingsStandInForTheMissingVariables(): void
    {
        $settings = DropInSettings::resolve(static fn(): array => [
            'dsn' => 'redis://saved:6379',
            'prefix' => 'saved:',
            'maxTtl' => '600',
            'hashAlloptions' => '1',
            'compression' => 'zstd',
            'serializer' => 'igbinary',
            'clientLibrary' => 'Relay\Relay',
        ]);

        self::assertSame('redis://saved:6379', $settings->dsn);
        self::assertSame('saved:', $settings->prefix);
        self::assertSame(600, $settings->maxTtl);
        self::assertTrue($settings->hashAlloptions);
        self::assertFalse($settings->asyncFlush);
        self::assertSame('zstd', $settings->compression);
        self::assertSame('igbinary', $settings->serializer);
        self::assertSame('Relay\Relay', $settings->clientLibrary);
    }

    #[Test]
    public function aVariableComesBeforeASavedSetting(): void
    {
        putenv('WPPACK_CACHE_PREFIX=env:');
        putenv('WPPACK_CACHE_HASH_ALLOPTIONS=false');

        $settings = DropInSettings::resolve(static fn(): array => [
            'dsn' => 'redis://saved:6379',
            'prefix' => 'saved:',
            'hashAlloptions' => true,
        ]);

        self::assertSame('env:', $settings->prefix);
        self::assertFalse($settings->hashAlloptions);
    }

    #[Test]
    public function aDsnInAVariableLeavesTheSavedSettingsUnread(): void
    {
        putenv('CACHE_DSN=redis://env:6379');

        $settings = DropInSettings::resolve(static function (): array {
            self::fail('The saved settings were read.');
        });

        self::assertSame('redis://env:6379', $settings->dsn);
        self::assertSame('wp:', $settings->prefix);
    }

    #[Test]
    public function settingsSavedWithoutADsnAreLeftOut(): void
    {
        $settings = DropInSettings::resolve(static fn(): array => ['prefix' => 'saved:']);

        self::assertNull($settings->dsn);
        self::assertSame('wp:', $settings->prefix);
    }

    #[Test]
    public function theSavedSettingsAreReadFromTheDatabase(): void
    {
        global $wpdb;
        update_site_option(DropInSettings::OPTION_NAME, ['dsn' => 'redis://saved:6379', 'prefix' => 'saved:']);

        self::assertSame(['dsn' => 'redis://saved:6379', 'prefix' => 'saved:'], DropInSettings::savedIn($wpdb));
    }

    #[Test]
    public function nothingSavedReadsAsNoSettings(): void
    {
        global $wpdb;

        self::assertSame([], DropInSettings::savedIn($wpdb));
    }

    #[Test]
    public function killSwitchAndOptionsAreReadFromTheEnvironment(): void
    {
        self::assertTrue(DropInSettings::isEnabled());
        self::assertSame([], DropInSettings::options());

        putenv('WPPACK_CACHE_ENABLED=false');
        putenv('WPPACK_CACHE_OPTIONS={"timeout":5}');
        self::assertFalse(DropInSettings::isEnabled());
        self::assertSame(['timeout' => 5], DropInSettings::options());

        putenv('WPPACK_CACHE_OPTIONS=timeout');
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, \E_USER_WARNING);
        try {
            self::assertSame([], DropInSettings::options());
        } finally {
            restore_error_handler();
        }
        self::assertCount(1, $warnings);
        self::assertStringContainsString('WPPACK_CACHE_OPTIONS', $warnings[0]);
    }
}
