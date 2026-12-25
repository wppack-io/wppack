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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Admin;

use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleEntry;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;

/**
 * The events of the current site.
 */
#[RestRoute(namespace: 'wppack/v1/scheduler')]
#[IsGranted('manage_options')]
final class ScheduledEventsController extends AbstractRestController
{
    public function __construct(
        private readonly ScheduleSynchronizer $synchronizer,
    ) {}

    #[RestRoute(route: '/events', methods: HttpMethod::GET)]
    public function getEvents(): JsonResponse
    {
        try {
            return $this->json(['events' => $this->events()]);
        } catch (\RuntimeException $e) {
            return $this->json(['message' => $e->getMessage()], 502);
        }
    }

    #[RestRoute(route: '/synchronization', methods: HttpMethod::POST)]
    public function synchronize(): JsonResponse
    {
        try {
            return $this->json(['result' => $this->synchronizer->synchronize(), 'events' => $this->events()]);
        } catch (\RuntimeException $e) {
            return $this->json(['message' => $e->getMessage()], 502);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(): array
    {
        return array_map(static fn(ScheduleEntry $entry): array => [
            'id' => $entry->id,
            'source' => $entry->source->value,
            'status' => $entry->status->value,
            'hook' => $entry->hook,
            'args' => (string) wp_json_encode($entry->definition->args ?? []),
            'recurrence' => $entry->definition?->recurrence,
            'nextRun' => $entry->definition?->nextRun !== null ? gmdate('c', $entry->definition->nextRun) : null,
            'expression' => $entry->definition?->expression,
            'error' => $entry->error,
        ], $this->synchronizer->entries());
    }
}
