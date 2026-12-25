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

namespace WPPack\Plugin\PasskeyLoginPlugin\Admin;

use WPPack\Component\Env\Env;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Option\SiteOptionManager;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\PasskeyLoginPlugin\Configuration\PasskeyLoginConfiguration;

#[RestRoute(namespace: 'wppack/v1/passkey-login')]
#[IsGranted('manage_options')]
#[Permission(callback: 'mayChangeNetworkSettings')]
final class PasskeyLoginSettingsController extends AbstractRestController
{
    public function __construct(
        private readonly BlogContextInterface $blogContext = new BlogContext(),
        private readonly SiteOptionManager $siteOptions = new SiteOptionManager(),
    ) {}

    /**
     * The settings apply to the whole network: on a network only a user who
     * may manage it changes them, not the administrator of one site.
     */
    public function mayChangeNetworkSettings(): bool
    {
        return !$this->blogContext->isMultisite() || current_user_can('manage_network_options');
    }

    #[RestRoute(route: '/settings', methods: HttpMethod::GET)]
    public function getSettings(): JsonResponse
    {
        return $this->json([
            'siteUrl' => get_home_url($this->resolveMainBlogId()),
            ...$this->buildResponse(),
        ]);
    }

    #[RestRoute(route: '/settings', methods: HttpMethod::POST)]
    public function saveSettings(\WP_REST_Request $request): JsonResponse
    {
        /** @var array<string, mixed> $params */
        $params = $request->get_json_params();

        $this->persistOptions($params);

        return $this->json([
            'siteUrl' => get_home_url($this->resolveMainBlogId()),
            ...$this->buildResponse(),
        ]);
    }

    private function resolveMainBlogId(): ?int
    {
        return $this->blogContext->isMultisite() ? $this->blogContext->getMainSiteId() : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponse(): array
    {
        $raw = $this->siteOptions->get(PasskeyLoginConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $configuration = PasskeyLoginConfiguration::fromEnvironmentOrOptions();

        $settings = [];
        foreach (PasskeyLoginConfiguration::ENV_MAP as $key => $name) {
            $environmentSource = Env::source($name);

            $settings[$key] = [
                'value' => $configuration->{$key},
                'source' => $environmentSource ?? (\array_key_exists($key, $saved) ? 'option' : 'default'),
                'readonly' => $environmentSource !== null,
            ];
        }

        return [
            'settings' => $settings,
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function persistOptions(array $input): void
    {
        $raw = $this->siteOptions->get(PasskeyLoginConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $allowedUserVerification = ['preferred', 'required', 'discouraged'];
        $allowedAttestation = ['none', 'indirect', 'direct', 'enterprise'];
        $allowedAttachment = ['', 'platform', 'cross-platform'];
        $allowedResidentKey = ['required', 'preferred', 'discouraged'];
        $allowedButtonDisplay = ['icon-text', 'icon-left', 'icon-only', 'text-only'];
        $validCoseIds = [-7, -257, -8, -35, -36, -258, -259];

        foreach (PasskeyLoginConfiguration::ENV_MAP as $key => $constName) {
            if (Env::source($constName) !== null || !\array_key_exists($key, $input)) {
                continue;
            }

            // Validate requireUserVerification
            if ($key === 'requireUserVerification' && !\in_array($input[$key], $allowedUserVerification, true)) {
                continue;
            }

            // Validate algorithms
            if ($key === 'algorithms') {
                if (!\is_array($input[$key])) {
                    continue;
                }
                $algos = array_values(array_map('intval', $input[$key]));
                $invalid = array_diff($algos, $validCoseIds);
                if ($algos === [] || $invalid !== []) {
                    continue;
                }
                $saved[$key] = $algos;

                continue;
            }

            // Validate attestation
            if ($key === 'attestation' && !\in_array($input[$key], $allowedAttestation, true)) {
                continue;
            }

            // Validate authenticatorAttachment
            if ($key === 'authenticatorAttachment' && !\in_array($input[$key], $allowedAttachment, true)) {
                continue;
            }

            // Validate timeout (1000–300000 ms)
            if ($key === 'timeout') {
                $timeout = (int) $input[$key];
                if ($timeout < 1000 || $timeout > 300000) {
                    continue;
                }
                $saved[$key] = $timeout;

                continue;
            }

            // Validate residentKey
            if ($key === 'residentKey' && !\in_array($input[$key], $allowedResidentKey, true)) {
                continue;
            }

            // Validate buttonDisplay
            if ($key === 'buttonDisplay' && !\in_array($input[$key], $allowedButtonDisplay, true)) {
                continue;
            }

            // Validate maxCredentialsPerUser (1–20)
            if ($key === 'maxCredentialsPerUser') {
                $max = (int) $input[$key];
                if ($max < 1 || $max > 20) {
                    continue;
                }
                $saved[$key] = $max;

                continue;
            }

            $saved[$key] = $input[$key];
        }

        $this->siteOptions->update(PasskeyLoginConfiguration::OPTION_NAME, $saved);
    }
}
