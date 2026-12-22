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

namespace WPPack\Component\SiteHealth;

use WPPack\Component\SiteHealth\Attribute\AsDebugInfo;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\Exception\InvalidArgumentException;
use WPPack\Component\SiteHealth\Exception\LogicException;

final class SiteHealthRegistry
{
    /** @var list<array{check: HealthCheckInterface, attribute: AsHealthCheck}> */
    private array $healthChecks = [];

    /** @var list<array{section: DebugSectionInterface, attribute: AsDebugInfo}> */
    private array $debugSections = [];

    private bool $registered = false;

    public function add(HealthCheckInterface|DebugSectionInterface $object): self
    {
        if ($this->registered) {
            throw new LogicException('Cannot add after register() has been called.');
        }

        $reflection = new \ReflectionClass($object);

        if ($object instanceof HealthCheckInterface) {
            $attributes = $reflection->getAttributes(AsHealthCheck::class);

            if ($attributes === []) {
                throw new InvalidArgumentException(sprintf(
                    'Class "%s" is missing the #[AsHealthCheck] attribute.',
                    $object::class,
                ));
            }

            $this->healthChecks[] = [
                'check' => $object,
                'attribute' => $attributes[0]->newInstance(),
            ];

            return $this;
        }

        $attributes = $reflection->getAttributes(AsDebugInfo::class);

        if ($attributes === []) {
            throw new InvalidArgumentException(sprintf(
                'Class "%s" is missing the #[AsDebugInfo] attribute.',
                $object::class,
            ));
        }

        $this->debugSections[] = [
            'section' => $object,
            'attribute' => $attributes[0]->newInstance(),
        ];

        return $this;
    }

    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;

        add_filter('site_status_tests', [$this, 'onSiteStatusTests']);
        add_filter('debug_information', [$this, 'onDebugInformation']);

        foreach ($this->healthChecks as $entry) {
            if ($entry['attribute']->async) {
                // site-health.js replaces the first "_" of the ID
                $action = preg_replace('/_/', '-', $entry['attribute']->id, 1);
                add_action('wp_ajax_health-check-' . $action, fn() => $this->sendResult($entry['check'], $entry['attribute']));
            }
        }
    }

    /**
     * Answer the Site Health screen, which asks for each async check.
     */
    private function sendResult(HealthCheckInterface $check, AsHealthCheck $attribute): void
    {
        check_ajax_referer('health-check-site-status');

        if (!current_user_can('view_site_health_checks')) {
            wp_send_json_error(null, 403);
        }

        wp_send_json_success($check->run()->toArray($attribute->id, $attribute->category));
    }

    /**
     * @param array<string, array<string, mixed>> $tests
     * @return array<string, array<string, mixed>>
     */
    public function onSiteStatusTests(array $tests): array
    {
        foreach ($this->healthChecks as $entry) {
            $attribute = $entry['attribute'];
            $check = $entry['check'];

            if ($attribute->async) {
                $tests['async'][$attribute->id] = [
                    'label' => $attribute->label,
                    'test' => $attribute->id,
                    'async_direct_test' => static fn(): array => $check->run()->toArray($attribute->id, $attribute->category),
                ];
            } else {
                $tests['direct'][$attribute->id] = [
                    'label' => $attribute->label,
                    'test' => static fn(): array => $check->run()->toArray($attribute->id, $attribute->category),
                ];
            }
        }

        return $tests;
    }

    /**
     * @param array<string, array<string, mixed>> $debugInfo
     * @return array<string, array<string, mixed>>
     */
    public function onDebugInformation(array $debugInfo): array
    {
        foreach ($this->debugSections as $entry) {
            $attribute = $entry['attribute'];
            $section = $entry['section'];

            $info = [
                'label' => $attribute->label,
                'fields' => $section->getFields(),
                'private' => $attribute->private,
            ];

            if ($attribute->description !== null) {
                $info['description'] = $attribute->description;
            }

            if ($attribute->showCount) {
                $info['show_count'] = true;
            }

            $debugInfo[$attribute->section] = $info;
        }

        return $debugInfo;
    }
}
