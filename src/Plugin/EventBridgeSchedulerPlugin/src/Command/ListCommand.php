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
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleEntry;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;

#[AsCommand(
    name: 'wppack scheduler list',
    description: 'List the scheduled events of the site and whether EventBridge runs them',
)]
final class ListCommand extends AbstractCommand
{
    public function __construct(
        private readonly ScheduleSynchronizer $synchronizer,
    ) {}

    protected function execute(InputInterface $input, OutputStyle $output): int
    {
        try {
            $entries = $this->synchronizer->entries(compare: true);
        } catch (\RuntimeException $e) {
            $output->error($e->getMessage());

            return self::FAILURE;
        }

        $output->table(
            ['status', 'source', 'hook', 'args', 'recurrence', 'next_run_gmt', 'schedule'],
            array_map(static fn(ScheduleEntry $entry): array => [
                $entry->status->value,
                $entry->source->value,
                $entry->hook,
                $entry->definition !== null ? (string) wp_json_encode($entry->definition->args, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) : '',
                $entry->definition->recurrence ?? '',
                $entry->definition?->nextRun !== null ? gmdate('Y-m-d H:i:s', $entry->definition->nextRun) : '',
                $entry->id,
            ], $entries),
        );

        return self::SUCCESS;
    }
}
