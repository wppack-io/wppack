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
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\Installation;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;

#[RestRoute(namespace: 'wppack/v1/scheduler')]
#[IsGranted('manage_options')]
#[Permission(callback: 'mayChangeNetworkSettings')]
final class SchedulerSettingsController extends AbstractRestController
{
    public function __construct(
        private readonly BlogContextInterface $blogContext = new BlogContext(),
    ) {}

    /**
     * Every site uses the same queue: on a multisite only a network
     * administrator may change it, not the administrator of one site.
     */
    public function mayChangeNetworkSettings(): bool
    {
        return !$this->blogContext->isMultisite() || current_user_can('manage_network_options');
    }

    #[RestRoute(route: '/settings', methods: HttpMethod::GET)]
    public function getSettings(): JsonResponse
    {
        return $this->json([
            'settings' => SchedulerConfiguration::settings(),
            'copyOf' => Installation::isCopy() ? Installation::recorded() : null,
            'site' => Installation::current(),
        ]);
    }

    /**
     * The site has moved to another address, or a copy has settings of its own.
     */
    #[RestRoute(route: '/settings/site', methods: HttpMethod::POST)]
    public function useOnThisSite(): JsonResponse
    {
        Installation::record(replace: true);

        return $this->getSettings();
    }

    #[RestRoute(route: '/settings', methods: HttpMethod::POST)]
    public function saveSettings(\WP_REST_Request $request): JsonResponse
    {
        /** @var array<string, mixed> $input */
        $input = $request->get_json_params();

        $invalid = SchedulerConfiguration::save($input);
        if ($invalid !== null) {
            return $this->json(['message' => match ($invalid) {
                'queueArn' => __('This is not the ARN of an SQS queue.', 'wppack-scheduler'),
                'roleArn' => __('This is not the ARN of an IAM role.', 'wppack-scheduler'),
                default => __('The schedule group may have up to 50 letters, digits, and the characters _ . -', 'wppack-scheduler'),
            }], 400);
        }

        return $this->getSettings();
    }
}
