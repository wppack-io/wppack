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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Command;

use WPPack\Component\Console\AbstractCommand;
use WPPack\Component\Console\Attribute\AsCommand;
use WPPack\Component\Console\Input\InputInterface;
use WPPack\Component\Console\Output\OutputStyle;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;

#[AsCommand(
    name: 'wppack scheduler sync',
    description: 'Make the schedules in EventBridge match the scheduled events of the site',
)]
final class SynchronizeCommand extends AbstractCommand
{
    public function __construct(
        private readonly ScheduleSynchronizer $synchronizer,
    ) {}

    protected function execute(InputInterface $input, OutputStyle $output): int
    {
        try {
            $result = $this->synchronizer->synchronize();
        } catch (\RuntimeException $e) {
            $output->error($e->getMessage());

            return self::FAILURE;
        }

        $summary = \sprintf(
            '%d created, %d updated, %d deleted, %d unchanged, %d failed.',
            $result->created,
            $result->updated,
            $result->deleted,
            $result->unchanged,
            $result->failed,
        );

        if ($result->failed > 0) {
            $output->error($summary . ' See the error log.');

            return self::FAILURE;
        }

        $output->success($summary);

        return self::SUCCESS;
    }
}
