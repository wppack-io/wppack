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

namespace WPPack\Component\Admin;

/**
 * Admin page rendered by WordPress core's `@wordpress/boot` script module.
 *
 * The page's screens are `@wordpress/build` routes: each route's
 * `routes/<name>/package.json` declares `"page": "<slug>"` (the
 * #[AsAdminPage] slug), and `wp-build` compiles it into
 * `build/routes/<name>/content.min.js` plus `build/routes/registry.php`.
 * This class registers those bundles as script modules and starts boot
 * in single-page mode, so the screen keeps the wp-admin menu and its
 * internal navigation uses the `p` query parameter
 * (`admin.php?page=<slug>&p=/settings`).
 *
 * Only the compiled JS and `build/pages/<slug>/loader.js` are used; the
 * page PHP that `wp-build` also generates is not loaded, so menu slugs,
 * capability checks and network-admin handling stay with
 * AbstractAdminPage.
 *
 * Requires WordPress 7.2+ (core ships `@wordpress/boot` and script
 * module translations from 7.0).
 */
abstract class AbstractBootAdminPage extends AbstractAdminPage
{
    private const BOOT_MODULE = '@wordpress/boot';

    /**
     * Absolute path of the `wp-build` output directory (usually
     * `<plugin>/build`).
     */
    abstract protected function getBuildDirectory(): string;

    /**
     * Data handed to the page's JS. Core prints it as JSON in
     * `<script type="application/json" id="wp-script-module-data-<slug>">`.
     *
     * @return array<string, mixed>
     */
    protected function getScriptData(): array
    {
        return [];
    }

    /**
     * REST requests to embed in the page so routes render without a
     * loading state. Each entry is a GET path or a [path, method] pair,
     * as accepted by rest_preload_api_request().
     *
     * @return list<string|array{0: string, 1: string}>
     */
    protected function getPreloadPaths(): array
    {
        return [];
    }

    final public function __invoke(): string
    {
        $mountId = esc_attr($this->getMountId());
        $noScript = esc_html__('This screen requires JavaScript.');

        // Same critical CSS core's boot pages inline: drop the wp-admin
        // content padding so the boot layout fills the screen without a
        // layout shift, and hide notices rendered outside the app.
        return <<<HTML
            <style>
            #wpwrap { overflow-y: auto; }
            body.js { background: #fff; }
            body.js #wpcontent { padding-inline-start: 0; }
            body.js #wpbody-content { padding-bottom: 0; }
            body.js #wpbody-content > div:not(#{$mountId}):not(#screen-meta) { display: none; }
            body.js #wpfooter { display: none; }
            .a11y-speak-region { inset-inline-start: -1px; top: -1px; }
            ul#adminmenu a.wp-has-current-submenu::after,
            ul#adminmenu > li.current > a.current::after { border-inline-end-color: #fff; }
            @media (min-width: 782px) { #wpwrap { overflow-y: initial; } }
            </style>
            <div id="{$mountId}" class="boot-layout-container"></div>
            <noscript><div class="notice notice-error"><p>{$noScript}</p></div></noscript>
            HTML;
    }

    final protected function enqueue(): void
    {
        $bootAsset = $this->readAsset(ABSPATH . 'wp-includes/js/dist/script-modules/boot/index.min.asset.php');
        $registryFile = $this->getBuildDirectory() . '/routes/registry.php';

        if ($bootAsset === null || !is_file($registryFile)) {
            return;
        }

        /** @var list<array{name: string, path: string, page: string, has_route: bool, has_content: bool}> $registry */
        $registry = require $registryFile;

        $routes = [];
        $loaderDependencies = [['import' => 'static', 'id' => self::BOOT_MODULE]];
        $scriptDependencies = $bootAsset['dependencies'];

        foreach ($registry as $entry) {
            if ($entry['page'] !== $this->slug) {
                continue;
            }

            $route = ['path' => $entry['path']];

            foreach (['content' => $entry['has_content'], 'route' => $entry['has_route']] as $kind => $exists) {
                $module = $exists ? $this->registerRouteModule($entry['name'], $kind) : null;
                if ($module === null) {
                    continue;
                }

                $route[$kind . '_module'] = $module['id'];
                // Route modules hold lifecycle hooks boot needs up front;
                // content is imported when the route is first visited.
                $loaderDependencies[] = ['import' => $kind === 'route' ? 'static' : 'dynamic', 'id' => $module['id']];
                $scriptDependencies = [...$scriptDependencies, ...$module['dependencies']];
            }

            $routes[] = $route;
        }

        if ($routes === []) {
            return;
        }

        $this->preload();

        $handle = $this->slug . '-boot';
        $scriptDependencies = array_values(array_unique($scriptDependencies));

        // The classic-script handle loads every wp.* global the modules
        // import, then starts boot. The import waits for DOMContentLoaded
        // so those classic scripts have run first (core trac #65103).
        wp_register_script($handle, false, $scriptDependencies, $bootAsset['version'], true);
        $this->addDataViewsTranslations($handle);
        wp_add_inline_script($handle, sprintf(
            '((mountId, routes) => { const run = async () => { (await import(%s)).initSinglePage({ mountId, routes, initModules: [] }); }; document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", run) : run(); })(%s, %s);',
            wp_json_encode(self::BOOT_MODULE, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
            wp_json_encode($this->getMountId(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
            wp_json_encode($routes, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
        ));

        wp_register_style(
            $handle,
            false,
            array_values(array_filter($scriptDependencies, static fn(string $dep): bool => wp_style_is($dep, 'registered'))),
            $bootAsset['version'],
        );

        // An empty module whose dependency list puts boot and every route
        // module into the import map.
        wp_register_script_module(
            $this->slug,
            $this->getBuildUrl() . 'pages/' . $this->slug . '/loader.js',
            $loaderDependencies,
            $bootAsset['version'],
        );

        $data = $this->getScriptData();
        if ($data !== []) {
            add_filter('script_module_data_' . $this->slug, static fn(): array => $data);
        }

        wp_enqueue_script($handle);
        wp_enqueue_style($handle);
        wp_enqueue_script_module($this->slug);
    }

    /**
     * DOM id the boot app mounts into.
     */
    final public function getMountId(): string
    {
        return $this->slug . '-app';
    }

    /**
     * @param 'content'|'route' $kind
     *
     * @return array{id: string, dependencies: list<non-empty-string>}|null
     */
    private function registerRouteModule(string $route, string $kind): ?array
    {
        $directory = $this->getBuildDirectory() . '/routes/' . $route;
        $asset = $this->readAsset($directory . '/' . $kind . '.min.asset.php');

        if ($asset === null) {
            return null;
        }

        $id = $this->slug . '/routes/' . $route . '/' . $kind;
        $file = $kind . (\defined('SCRIPT_DEBUG') && SCRIPT_DEBUG && is_file($directory . '/' . $kind . '.js') ? '.js' : '.min.js');

        wp_register_script_module(
            $id,
            $this->getBuildUrl() . 'routes/' . $route . '/' . $file,
            $asset['module_dependencies'],
            $asset['version'],
        );

        if ($this->textDomain !== null) {
            wp_set_script_module_translations($id, $this->textDomain, \dirname($this->getBuildDirectory()) . '/languages');
        }

        return ['id' => $id, 'dependencies' => $asset['dependencies']];
    }

    /**
     * The routes bundle DataViews, whose texts are core's. Core only has their
     * translations in the file of the site editor.
     */
    private function addDataViewsTranslations(string $handle): void
    {
        $translations = wp_scripts()->print_translations('wp-edit-site', false);
        if (\is_string($translations) && $translations !== '') {
            wp_add_inline_script($handle, $translations);
        }
    }

    private function preload(): void
    {
        $paths = $this->getPreloadPaths();
        if ($paths === []) {
            return;
        }

        $preloaded = [];
        foreach ($paths as $path) {
            // The stub types $path as string; core also accepts a
            // [path, method] pair.
            $preloaded = rest_preload_api_request($preloaded, $path); // @phpstan-ignore argument.type
        }

        wp_add_inline_script(
            'wp-api-fetch',
            sprintf('wp.apiFetch.use(wp.apiFetch.createPreloadingMiddleware(%s));', wp_json_encode($preloaded, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES)),
            'after',
        );
    }

    /**
     * @return array{dependencies: list<non-empty-string>, module_dependencies: list<array{id: string, import: 'static'|'dynamic'}>, version: string}|null
     */
    private function readAsset(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        /** @var array{dependencies?: list<non-empty-string>, module_dependencies?: list<array{id: string, import: 'static'|'dynamic'}>, version?: string} $asset */
        $asset = require $file;

        return [
            'dependencies' => $asset['dependencies'] ?? [],
            'module_dependencies' => $asset['module_dependencies'] ?? [],
            'version' => $asset['version'] ?? '',
        ];
    }

    private function getBuildUrl(): string
    {
        // plugins_url() resolves relative to the directory of the file it
        // is given, which handles symlinked plugin directories.
        return plugins_url('/', $this->getBuildDirectory() . '/build.php');
    }
}
