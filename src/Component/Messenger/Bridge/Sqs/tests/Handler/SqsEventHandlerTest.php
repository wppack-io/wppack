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

namespace WPPack\Component\Messenger\Bridge\Sqs\Tests\Handler;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Messenger\Serializer\SerializerInterface;
use WPPack\Component\Messenger\Stamp\MultisiteStamp;
use WPPack\Component\Messenger\Stamp\ReceivedStamp;

#[CoversClass(SqsEventHandler::class)]
final class SqsEventHandlerTest extends TestCase
{
    private string $wordpressPath;

    protected function setUp(): void
    {
        // Create a temp directory with a fake wp-load.php
        $this->wordpressPath = sys_get_temp_dir() . '/wppack-test-' . uniqid();
        mkdir($this->wordpressPath, 0777, true);
        file_put_contents($this->wordpressPath . '/wp-load.php', '<?php // noop');
    }

    protected function tearDown(): void
    {
        @unlink($this->wordpressPath . '/wp-load.php');
        @rmdir($this->wordpressPath);
    }

    private static function handlers(): HandlerLocator
    {
        return new HandlerLocator([\stdClass::class => [static fn() => null]]);
    }

    #[Test]
    public function onlyClassesWithAHandlerAreDecoded(): void
    {
        $file = $this->wordpressPath . '/wp-load.php';
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::once())->method('dispatch')->willReturnCallback(Envelope::wrap(...));
        $open = ['filename' => $file, 'mode' => 'w'];

        $result = (new SqsEventHandler($this->wordpressPath, $messageBus, new JsonSerializer(), self::handlers()))(['Records' => [
            // Its constructor would empty the file
            ['messageId' => 'type', 'body' => json_encode(['headers' => ['type' => \SplFileObject::class], 'body' => json_encode($open)])],
            ['messageId' => 'none', 'body' => '{"body":"{}"}'],
            ['messageId' => 'stamp', 'body' => json_encode(['headers' => ['type' => \stdClass::class, 'stamps' => [\SplFileObject::class => [$open]]], 'body' => '{}'])],
        ]]);

        self::assertSame(['type', 'none'], array_column($result['batchItemFailures'], 'itemIdentifier'));
        self::assertNotSame('', file_get_contents($file));
    }

    #[Test]
    public function processesMessageSuccessfully(): void
    {
        $message = new \stdClass();
        $envelope = Envelope::wrap($message);

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('decode')->willReturn($envelope);

        $dispatched = [];
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::once())
            ->method('dispatch')
            ->willReturnCallback(function (object $msg, array $stamps) use (&$dispatched, $envelope) {
                $dispatched = ['message' => $msg, 'stamps' => $stamps];

                return $envelope;
            });

        $handler = new SqsEventHandler($this->wordpressPath, $messageBus, $serializer, self::handlers());

        $result = $handler([
            'Records' => [
                ['messageId' => 'msg-001', 'body' => '{"headers":{"type":"stdClass"},"body":"{}"}'],
            ],
        ]);

        self::assertSame(['batchItemFailures' => []], $result);
        self::assertInstanceOf(\stdClass::class, $dispatched['message']);

        // Should include ReceivedStamp
        $hasReceivedStamp = false;
        foreach ($dispatched['stamps'] as $stamp) {
            if ($stamp instanceof ReceivedStamp) {
                $hasReceivedStamp = true;
                self::assertSame('sqs', $stamp->transportName);
            }
        }
        self::assertTrue($hasReceivedStamp, 'Expected ReceivedStamp in dispatched stamps');
    }

    #[Test]
    public function partialBatchFailureReportsFailedMessages(): void
    {
        $message = new \stdClass();
        $envelope = Envelope::wrap($message);

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('decode')->willReturn($envelope);

        $callCount = 0;
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willReturnCallback(function () use (&$callCount, $envelope) {
                $callCount++;
                if ($callCount === 2) {
                    throw new \RuntimeException('Handler failed');
                }

                return $envelope;
            });

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $handler = new SqsEventHandler($this->wordpressPath, $messageBus, $serializer, self::handlers(), $logger);

        $result = $handler([
            'Records' => [
                ['messageId' => 'msg-001', 'body' => '{"headers":{"type":"stdClass"},"body":"{}"}'],
                ['messageId' => 'msg-002', 'body' => '{"headers":{"type":"stdClass"},"body":"{}"}'],
                ['messageId' => 'msg-003', 'body' => '{"headers":{"type":"stdClass"},"body":"{}"}'],
            ],
        ]);

        self::assertCount(1, $result['batchItemFailures']);
        self::assertSame('msg-002', $result['batchItemFailures'][0]['itemIdentifier']);
    }

    #[Test]
    public function emptyRecordsReturnsNoBatchFailures(): void
    {
        $serializer = $this->createMock(SerializerInterface::class);
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $handler = new SqsEventHandler($this->wordpressPath, $messageBus, $serializer, self::handlers());

        $result = $handler(['Records' => []]);

        self::assertSame(['batchItemFailures' => []], $result);
    }

    #[Test]
    public function missingRecordsKeyReturnsNoBatchFailures(): void
    {
        $serializer = $this->createMock(SerializerInterface::class);
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(self::never())->method('dispatch');

        $handler = new SqsEventHandler($this->wordpressPath, $messageBus, $serializer, self::handlers());

        $result = $handler([]);

        self::assertSame(['batchItemFailures' => []], $result);
    }

    #[Test]
    public function throwsWhenWordpressPathInvalid(): void
    {
        // Reset the static $booted flag so bootstrap() actually runs
        $ref = new \ReflectionClass(SqsEventHandler::class);
        $prop = $ref->getProperty('booted');
        $prop->setValue(null, false);

        $serializer = $this->createMock(SerializerInterface::class);
        $messageBus = $this->createMock(MessageBusInterface::class);

        $handler = new SqsEventHandler('/nonexistent/path', $messageBus, $serializer, self::handlers());

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('WordPress bootstrap file not found');

            $handler(['Records' => [['messageId' => 'msg-001', 'body' => '{}']]]);
        } finally {
            // Restore booted state so other tests aren't affected
            $prop->setValue(null, true);
        }
    }

    /**
     * Loads a stand-in for WordPress in a process of its own.
     *
     * @param list<int|null> $sites the site each message is for
     *
     * @return array<string, mixed>
     */
    private function handleInNewProcess(array $sites): array
    {
        file_put_contents($this->wordpressPath . '/wp-load.php', <<<'PHP'
            <?php
            final class WP_Site
            {
                public string $path = '/';

                public function __construct(public int $id, public string $domain) {}
            }
            function get_site(int $id): ?WP_Site { return $id < 9 ? new WP_Site($id, "site$id.example.com") : null; }
            function is_multisite(): bool { return true; }
            function get_current_blog_id(): int { return $GLOBALS['site']->id ?? 0; }
            $GLOBALS['site'] = $GLOBALS['wp_filter']['pre_get_site_by_path'][10][0]['function']();
            PHP);
        $records = array_map(static fn(?int $site): array => [
            'messageId' => 'for-' . ($site ?? 'none'),
            'body' => json_encode([
                'headers' => ['type' => \stdClass::class, 'stamps' => $site === null ? [] : [MultisiteStamp::class => [['blogId' => $site]]]],
                'body' => '{}',
            ], \JSON_THROW_ON_ERROR),
        ], $sites);
        file_put_contents($this->wordpressPath . '/run.php', <<<'PHP'
            <?php
            require $argv[1];
            $bus = new class implements WPPack\Component\Messenger\MessageBusInterface {
                public int $count = 0;

                public function dispatch(object $message, array $stamps = []): WPPack\Component\Messenger\Envelope
                {
                    ++$this->count;

                    return WPPack\Component\Messenger\Envelope::wrap($message, $stamps);
                }
            };
            $handler = new WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler(__DIR__, $bus, new WPPack\Component\Messenger\Serializer\JsonSerializer(), new WPPack\Component\Messenger\Handler\HandlerLocator([stdClass::class => [static fn() => null]]));
            $result = $handler(['Records' => json_decode($argv[2], true)]);
            echo json_encode([
                'site' => get_current_blog_id(),
                'host' => $_SERVER['HTTP_HOST'] ?? null,
                'cron' => defined('DOING_CRON'),
                'dispatched' => $bus->count,
                'failed' => array_column($result['batchItemFailures'], 'itemIdentifier'),
            ]);
            PHP);

        try {
            $process = proc_open([
                \PHP_BINARY,
                $this->wordpressPath . '/run.php',
                \dirname((string) (new \ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php',
                json_encode($records, \JSON_THROW_ON_ERROR),
            ], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
            self::assertIsResource($process);
            $output = (string) stream_get_contents($pipes[1]);
            proc_close($process);
        } finally {
            unlink($this->wordpressPath . '/run.php');
        }

        $result = json_decode($output, true);
        self::assertIsArray($result, $output);

        return $result;
    }

    #[Test]
    public function wordPressIsLoadedAsTheSiteOfTheMessage(): void
    {
        self::assertSame(
            ['site' => 3, 'host' => 'site3.example.com', 'cron' => true, 'dispatched' => 1, 'failed' => []],
            $this->handleInNewProcess([3]),
        );
        self::assertSame(1, $this->handleInNewProcess([null])['site']);
    }

    #[Test]
    public function messageForAnotherSiteIsDeliveredAgain(): void
    {
        $result = $this->handleInNewProcess([2, 3, 2]);

        self::assertSame(2, $result['site']);
        self::assertSame(2, $result['dispatched']);
        self::assertSame(['for-3'], $result['failed']);
    }

    #[Test]
    public function messageForASiteThatIsGoneFails(): void
    {
        self::assertSame(['for-9'], $this->handleInNewProcess([9])['failed']);
    }
}
