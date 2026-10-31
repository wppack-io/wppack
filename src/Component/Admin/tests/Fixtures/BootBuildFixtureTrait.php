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

namespace WPPack\Component\Admin\Tests\Fixtures;

/**
 * Writes a minimal `wp-build` output tree (routes/registry.php, per-route
 * asset files, pages/<slug>/loader.js) under sys_get_temp_dir() for
 * AbstractBootAdminPage tests, and resets the script / script-module
 * state those tests touch.
 */
trait BootBuildFixtureTrait
{
    protected string $bootBuildDir;

    /**
     * @param list<array{name: string, path: string, page: string, content?: list<string>, route?: bool}> $routes
     *        `content` lists the classic-script dependencies of the route's
     *        content bundle (omit for a route without content).
     */
    protected function createBootBuild(string $pageSlug, array $routes): string
    {
        $this->bootBuildDir = sys_get_temp_dir() . '/wppack-boot-test-' . uniqid() . '/build';
        mkdir($this->bootBuildDir . '/pages/' . $pageSlug, 0o777, true);
        file_put_contents($this->bootBuildDir . '/pages/' . $pageSlug . '/loader.js', '');

        $registry = [];
        foreach ($routes as $route) {
            $dir = $this->bootBuildDir . '/routes/' . $route['name'];
            mkdir($dir, 0o777, true);

            if (isset($route['content'])) {
                file_put_contents($dir . '/content.min.js', '');
                file_put_contents($dir . '/content.min.asset.php', '<?php return ' . var_export([
                    'dependencies' => $route['content'],
                    'module_dependencies' => [['id' => '@wordpress/route', 'import' => 'static']],
                    'version' => 'content-' . $route['name'],
                ], true) . ';');
            }

            if ($route['route'] ?? false) {
                file_put_contents($dir . '/route.min.js', '');
                file_put_contents($dir . '/route.min.asset.php', '<?php return ' . var_export([
                    'dependencies' => [],
                    'version' => 'route-' . $route['name'],
                ], true) . ';');
            }

            $registry[] = [
                'name' => $route['name'],
                'path' => $route['path'],
                'page' => $route['page'],
                'has_route' => $route['route'] ?? false,
                'has_content' => isset($route['content']),
            ];
        }

        file_put_contents($this->bootBuildDir . '/routes/registry.php', '<?php return ' . var_export($registry, true) . ';');

        return $this->bootBuildDir;
    }

    protected function cleanupBootBuild(): void
    {
        if (isset($this->bootBuildDir) && is_dir(\dirname($this->bootBuildDir))) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(\dirname($this->bootBuildDir), \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                \assert($file instanceof \SplFileInfo);
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir(\dirname($this->bootBuildDir));
        }
    }

    /**
     * Drops every script module and the boot classic handle a page
     * registered, so tests do not leak into each other.
     */
    protected function resetBootAssets(string $pageSlug): void
    {
        foreach (array_keys(self::registeredScriptModules()) as $id) {
            if (str_starts_with($id, $pageSlug)) {
                wp_dequeue_script_module($id);
                wp_deregister_script_module($id);
            }
        }

        wp_dequeue_script($pageSlug . '-boot');
        wp_deregister_script($pageSlug . '-boot');
        wp_dequeue_style($pageSlug . '-boot');
        wp_deregister_style($pageSlug . '-boot');
        remove_all_filters('script_module_data_' . $pageSlug);

        $apiFetch = wp_scripts()->query('wp-api-fetch');
        if ($apiFetch instanceof \_WP_Dependency) {
            unset($apiFetch->extra['after']);
        }

        // Preloading boots the REST server and fires rest_api_init once;
        // drop it so later tests that hook rest_api_init get a fresh one.
        $GLOBALS['wp_rest_server'] = null;
    }

    /**
     * @return array<string, array{src: string, version: string|false|null, dependencies: list<array{id: string, import: string}>, textdomain?: string, translations_path?: string}>
     */
    protected static function registeredScriptModules(): array
    {
        /** @var array<string, array{src: string, version: string|false|null, dependencies: list<array{id: string, import: string}>, textdomain?: string, translations_path?: string}> */
        return (new \ReflectionProperty(\WP_Script_Modules::class, 'registered'))->getValue(wp_script_modules());
    }

    /**
     * @return list<string>
     */
    protected static function queuedScriptModules(): array
    {
        /** @var list<string> */
        return array_values((new \ReflectionProperty(\WP_Script_Modules::class, 'queue'))->getValue(wp_script_modules()));
    }
}
