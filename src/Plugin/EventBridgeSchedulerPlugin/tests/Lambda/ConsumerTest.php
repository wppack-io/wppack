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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Lambda;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Lambda\Consumer;

#[CoversClass(Consumer::class)]
final class ConsumerTest extends TestCase
{
    private const FILE = 'bin/consumer';

    protected function tearDown(): void
    {
        unset($_ENV['WORDPRESS_PATH']);
    }

    #[Test]
    public function fileCanBeExecutedAndIsInstalledByComposer(): void
    {
        $root = \dirname(__DIR__, 2);

        self::assertTrue(is_executable($root . '/' . self::FILE));
        self::assertSame([self::FILE], json_decode((string) file_get_contents($root . '/composer.json'), true)['bin']);
    }

    #[Test]
    public function includingTheFileReturnsTheHandlerWithoutOutput(): void
    {
        $_ENV['WORDPRESS_PATH'] = '/var/task/web/wp';

        // As Bref does
        ob_start();
        $handler = require \dirname(__DIR__, 2) . '/' . self::FILE;

        self::assertSame('', ob_get_clean());
        self::assertInstanceOf(SqsEventHandler::class, $handler);
    }

    #[Test]
    public function wordPressIsFoundWhereComposerInstalledIt(): void
    {
        self::assertStringEndsWith('/web/wp', (new \ReflectionMethod(Consumer::class, 'wordpressPath'))->invoke(null));
    }
}
