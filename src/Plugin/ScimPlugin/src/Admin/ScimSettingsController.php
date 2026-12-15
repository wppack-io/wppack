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

namespace WPPack\Plugin\ScimPlugin\Admin;

use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Role\RoleProvider;
use WPPack\Component\Secret\SecretSettings;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\ScimPlugin\Configuration\ScimConfiguration;

#[RestRoute(namespace: 'wppack/v1/scim')]
#[IsGranted('manage_options')]
final class ScimSettingsController extends AbstractRestController
{
    public function __construct(
        private readonly RoleProvider $roleProvider,
        private readonly BlogContextInterface $blogContext = new BlogContext(),
        private readonly OptionManager $optionManager = new OptionManager(),
    ) {}

    #[RestRoute(route: '/settings', methods: HttpMethod::GET)]
    public function getSettings(): JsonResponse
    {
        return $this->json($this->buildResponse());
    }

    #[RestRoute(route: '/settings', methods: HttpMethod::POST)]
    public function saveSettings(\WP_REST_Request $request): JsonResponse
    {
        /** @var array<string, mixed> $params */
        $params = $request->get_json_params();

        $this->persistOptions($params);

        $this->optionManager->delete('rewrite_rules');

        return $this->json($this->buildResponse());
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponse(): array
    {
        $raw = $this->optionManager->get(ScimConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $fields = [
            'bearerToken' => ['const' => 'SCIM_BEARER_TOKEN', 'default' => '', 'sensitive' => true],
            'autoProvision' => ['const' => 'SCIM_AUTO_PROVISION', 'default' => true],
            'defaultRole' => ['const' => 'SCIM_DEFAULT_ROLE', 'default' => 'subscriber'],
            'allowGroupManagement' => ['const' => 'SCIM_ALLOW_GROUP_MANAGEMENT', 'default' => true],
            'allowUserDeletion' => ['const' => 'SCIM_ALLOW_USER_DELETION', 'default' => false],
            'maxResults' => ['const' => 'SCIM_MAX_RESULTS', 'default' => 100],
        ];

        $settings = [];
        foreach ($fields as $key => $meta) {
            $source = 'default';
            $value = $meta['default'];

            if (\defined($meta['const'])) {
                $source = 'constant';
                $value = \constant($meta['const']);
            } elseif (getenv($meta['const']) !== false) {
                $source = 'constant';
                $value = getenv($meta['const']);
            } elseif (\array_key_exists($key, $saved)) {
                $source = 'option';
                $value = $saved[$key];
            }

            // Mask sensitive fields
            if (isset($meta['sensitive']) && $value !== '' && $value !== false) {
                $value = SecretSettings::MASK;
            }

            // Cast booleans
            if (\is_bool($meta['default'])) {
                $value = filter_var($value, \FILTER_VALIDATE_BOOLEAN);
            }

            // Cast integers
            if (\is_int($meta['default'])) {
                $value = (int) $value;
            }

            $settings[$key] = [
                'value' => $value,
                'source' => $source,
                'readonly' => $source === 'constant',
            ];
        }

        $blogId = $this->blogContext->isMultisite() ? $this->blogContext->getMainSiteId() : null;

        return [
            'settings' => $settings,
            'baseUrl' => rtrim(get_rest_url($blogId), '/'),
            'roles' => $this->roleProvider->getNames(),
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function persistOptions(array $input): void
    {
        $raw = $this->optionManager->get(ScimConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $fieldMap = [
            'bearerToken' => 'SCIM_BEARER_TOKEN',
            'autoProvision' => 'SCIM_AUTO_PROVISION',
            'defaultRole' => 'SCIM_DEFAULT_ROLE',
            'allowGroupManagement' => 'SCIM_ALLOW_GROUP_MANAGEMENT',
            'allowUserDeletion' => 'SCIM_ALLOW_USER_DELETION',
            'maxResults' => 'SCIM_MAX_RESULTS',
        ];

        $input = SecretSettings::keep($input, $saved, ['bearerToken']);

        foreach ($fieldMap as $key => $constName) {
            if (\defined($constName) || !\array_key_exists($key, $input)) {
                continue;
            }

            // Validate role
            if ($key === 'defaultRole' && \is_string($input[$key])) {
                $roles = $this->roleProvider->getNames();
                if (!isset($roles[$input[$key]])) {
                    continue;
                }
            }

            // Validate maxResults
            if ($key === 'maxResults') {
                $input[$key] = max(1, min(1000, (int) $input[$key]));
            }

            $saved[$key] = $input[$key];
        }

        if (\is_string($saved['bearerToken'] ?? null)) {
            $saved['bearerToken'] = SecretSettings::fromEnvironment(ScimConfiguration::OPTION_NAME)->encrypt($saved['bearerToken'], 'bearerToken');
        }

        $this->optionManager->update(ScimConfiguration::OPTION_NAME, $saved);
    }
}
