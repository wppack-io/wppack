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

use Psr\Log\LoggerInterface;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleEntry;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

/**
 * The events of the current site.
 */
#[RestRoute(namespace: 'wppack/v1/scheduler')]
#[IsGranted('manage_options')]
final class ScheduledEventsController extends AbstractRestController
{
    public function __construct(
        private readonly ScheduleSynchronizer $synchronizer,
        private readonly LoggerInterface $logger,
        private readonly BlogContextInterface $blogContext = new BlogContext(),
    ) {}

    #[RestRoute(route: '/events', methods: HttpMethod::GET)]
    public function getEvents(): JsonResponse
    {
        try {
            return $this->json(['events' => $this->events()]);
        } catch (\RuntimeException $e) {
            return $this->failure($e);
        }
    }

    #[RestRoute(route: '/synchronization', methods: HttpMethod::POST)]
    public function synchronize(): JsonResponse
    {
        try {
            return $this->json(['result' => $this->synchronizer->synchronize(), 'events' => $this->events()]);
        } catch (\RuntimeException $e) {
            return $this->failure($e);
        }
    }

    /**
     * The error names the account, the role and the queue: on a multisite only
     * a network administrator may see those, as in the settings.
     */
    private function failure(\RuntimeException $e): JsonResponse
    {
        $this->logger->error('The scheduled events could not be read or synchronized: {error}', ['error' => $e->getMessage()]);

        $isVisible = !$this->blogContext->isMultisite() || current_user_can('manage_network_options');

        return $this->json(['message' => $isVisible ? $e->getMessage() : __('EventBridge could not be reached. Ask your network administrator.', 'wppack-scheduler')], 502);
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
            'args' => (string) wp_json_encode($entry->definition->args ?? [], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'recurrence' => $entry->definition?->recurrence,
            'nextRun' => $entry->definition?->nextRun !== null ? gmdate('c', $entry->definition->nextRun) : null,
            'expression' => $entry->definition?->expression,
            'error' => $entry->error,
        ], $this->synchronizer->entries());
    }
}
