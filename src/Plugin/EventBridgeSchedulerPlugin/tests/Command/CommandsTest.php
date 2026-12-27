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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use WPPack\Component\Console\AbstractCommand;
use WPPack\Component\Console\Input\ArrayInput;
use WPPack\Component\Console\Output\BufferedOutput;
use WPPack\Component\Console\Output\OutputStyle;
use WPPack\Component\Scheduler\Bridge\EventBridge\Tests\FakeEventBridge;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Command\ListCommand;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Command\SynchronizeCommand;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SchedulerFactory;

#[CoversClass(ListCommand::class)]
#[CoversClass(SynchronizeCommand::class)]
final class CommandsTest extends TestCase
{
    private FakeEventBridge $eventBridge;

    protected function setUp(): void
    {
        // Tests in processes of their own have changed the database
        wp_cache_flush();
        _set_cron_array([]);
        $this->eventBridge = new FakeEventBridge();
    }

    protected function tearDown(): void
    {
        _set_cron_array([]);
    }

    #[Test]
    public function synchronizedEventsAreListedAsRegistered(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'my_hook', ['日本語 /']);

        self::assertStringContainsString("missing\twp-cron\tmy_hook\t[\"日本語 /\"]\thourly", $this->runCommand(ListCommand::class, 0));
        self::assertStringContainsString('1 created, 0 updated, 0 deleted, 0 unchanged, 0 failed.', $this->runCommand(SynchronizeCommand::class, 0));
        self::assertStringContainsString("registered\twp-cron\tmy_hook", $this->runCommand(ListCommand::class, 0));
        self::assertStringContainsString('0 created, 0 updated, 0 deleted, 1 unchanged, 0 failed.', $this->runCommand(SynchronizeCommand::class, 0));
    }

    #[Test]
    public function failuresAreToldByTheExitCode(): void
    {
        wp_schedule_event(time() + 600, 'hourly', 'my_hook');
        $this->eventBridge->refuse = 'my_hook';
        self::assertStringContainsString('1 failed', $this->runCommand(SynchronizeCommand::class, 1));

        $this->eventBridge->refuse = 'schedules';
        self::assertStringContainsString('Failed to list', $this->runCommand(SynchronizeCommand::class, 1));
        self::assertStringContainsString('Failed to list', $this->runCommand(ListCommand::class, 1));
    }

    /**
     * @param class-string<ListCommand|SynchronizeCommand> $class
     */
    private function runCommand(string $class, int $exitCode): string
    {
        $command = new $class(SchedulerFactory::createSynchronizer(
            $this->eventBridge->scheduler(),
            new SchedulerConfiguration(FakeEventBridge::QUEUE, FakeEventBridge::ROLE),
            new NullLogger(),
        ));
        self::assertInstanceOf(AbstractCommand::class, $command);
        $output = new BufferedOutput();
        self::assertSame($exitCode, $command->run(new ArrayInput(), new OutputStyle($output)));

        return $output->getBuffer();
    }
}
