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

namespace WPPack\Component\Database\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs the drop-in in a process of its own, as its settings are constants.
 */
final class DropInTest extends TestCase
{
    protected function tearDown(): void
    {
        array_map(unlink(...), glob(sys_get_temp_dir() . '/wppack-drop-in-*.db*') ?: []);
    }

    /**
     * @param array<string, scalar>            $constants
     * @param array<string, string>            $env
     * @param array{?string, ?string, ?string} $expected  the class of $wpdb, its database and DB_NAME
     */
    #[Test]
    #[DataProvider('settings')]
    public function settingsAreConstantsOrEnvironmentVariables(array $constants, array $env, array $expected): void
    {
        $settings = '[isset($wpdb) ? $wpdb::class : null, $wpdb->dbname ?? null, defined("DB_NAME") ? DB_NAME : null]';
        self::assertSame($expected, $this->runDropIn($settings, $constants, $env));
    }

    /**
     * Plugins such as Matomo and WP All Import read them.
     */
    #[Test]
    public function theConstantsOfWordPressAreThoseOfTheDsn(): void
    {
        $dsn = 'mysql://root:password@' . DB_HOST . '/wppack_test';

        self::assertSame([DB_HOST, 'root', 'password', 'wppack_test'], $this->runDropIn('[DB_HOST, DB_USER, DB_PASSWORD, DB_NAME]', [], ['DATABASE_DSN' => $dsn]));
        // Independent Analytics connects with these
        self::assertSame([DB_HOST, 'root', 'password'], $this->runDropIn('[$wpdb->dbhost, $wpdb->dbuser, $wpdb->dbpassword]', [], ['DATABASE_DSN' => $dsn]));
        self::assertSame(['mine', 'root'], $this->runDropIn('[DB_HOST, DB_USER]', ['DB_HOST' => 'mine'], ['DATABASE_DSN' => $dsn]));
    }

    #[Test]
    public function mysqlNeedsNothingForSinglePlugins(): void
    {
        $registered = "[has_action('muplugins_loaded'), has_action('activate_plugin')]";
        $sqlite = 'sqlite:///' . ltrim(sys_get_temp_dir(), '/') . '/wppack-drop-in-a.db';

        self::assertSame([false, false], $this->runDropIn($registered, [], ['DATABASE_DSN' => 'mysql://root:password@' . DB_HOST . '/wppack_test']));
        self::assertSame([true, true], $this->runDropIn($registered, [], ['DATABASE_DSN' => $sqlite]));
    }

    /**
     * @param array<string, scalar> $constants
     * @param array<string, string> $env
     */
    private function runDropIn(string $expression, array $constants, array $env): mixed
    {
        $code = '';
        foreach (['ABSPATH' => ABSPATH, ...$constants] as $name => $value) {
            $code .= \sprintf('define(%s, %s);', var_export($name, true), var_export($value, true));
        }
        $code .= \sprintf(
            'require %s; require %s; require %s; require %s; require %s; echo json_encode(%s);',
            var_export(\dirname(__DIR__, 4) . '/vendor/autoload.php', true),
            var_export(ABSPATH . 'wp-includes/plugin.php', true),
            var_export(ABSPATH . 'wp-includes/class-wp-error.php', true),
            var_export(ABSPATH . 'wp-includes/class-wpdb.php', true),
            var_export(\dirname(__DIR__) . '/drop-in/db.php', true),
            $expression,
        );

        $process = proc_open([\PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes, null, $env + ['PATH' => (string) getenv('PATH')]);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        return json_decode($output, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return iterable<string, array{array<string, scalar>, array<string, string>, array{?string, ?string, ?string}}>
     */
    public static function settings(): iterable
    {
        $wpdb = \WPPack\Component\Database\WPPackWpdb::class;
        $mysql = 'mysql://root:password@' . DB_HOST . '/wppack_test';
        $a = 'sqlite:///' . ltrim(sys_get_temp_dir(), '/') . '/wppack-drop-in-a.db';

        yield 'nothing' => [[], [], [null, null, null]];
        yield 'environment variable' => [[], ['DATABASE_DSN' => $mysql], [$wpdb, 'wppack_test', 'wppack_test']];
        yield 'constant' => [['DATABASE_DSN' => $mysql], [], [$wpdb, 'wppack_test', 'wppack_test']];
        yield 'DB_NAME is kept' => [['DB_NAME' => 'mine'], ['DATABASE_DSN' => $mysql], [$wpdb, 'wppack_test', 'mine']];
        yield 'SQLite' => [[], ['DATABASE_DSN' => $a], [$wpdb, 'main', 'main']];
        yield 'connection of WordPress' => [[], ['DATABASE_DSN' => 'wpdb://default'], [null, null, null]];
        yield 'empty constant' => [['DATABASE_DSN' => ''], ['DATABASE_DSN' => $mysql], [$wpdb, 'wppack_test', 'wppack_test']];
        yield 'constant that is false' => [['DATABASE_DSN' => false], ['DATABASE_DSN' => $mysql], [$wpdb, 'wppack_test', 'wppack_test']];
        yield 'constant before environment variable' => [['DATABASE_DSN' => $mysql], ['DATABASE_DSN' => $a], [$wpdb, 'wppack_test', 'wppack_test']];
    }
}
