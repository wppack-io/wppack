# Admin component

English | [日本語](../../ja/components/admin/README.md)

**Package:** `wppack/admin`
**Namespace:** `WPPack\Component\Admin\`
**Category:** Admin

This component provides page registration and hook management for the WordPress admin. You define admin pages as classes and register them with `AdminPageRegistry`. The Named Hook attributes for admin hooks are provided by the Hook component.

## Installation

```bash
composer require wppack/admin
```

## Class-based admin pages

### Basic usage

Extend `AbstractAdminPage` and declare the page settings with the `#[AsAdminPage]` attribute.

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;

#[AsAdminPage(
    slug: 'my-plugin',
    label: 'My Plugin',
    menuLabel: 'My Plugin',
    icon: 'dashicons-admin-generic',
    position: 25,
)]
class MyPluginPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap">'
            . '<h1>' . esc_html($this->label) . '</h1>'
            . '<p>Plugin content here.</p>'
            . '</div>';
    }
}
```

### AsAdminPage attribute

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `slug` | `string` | (required) | Menu slug |
| `label` | `string` | (required) | Page title |
| `menuLabel` | `string` | `''` (= label) | Name shown in the menu |
| `parent` | `?string` | `null` | Parent menu slug (null = top level) |
| `icon` | `?string` | `null` | Menu icon URL / dashicons class |
| `position` | `?int` | `null` | Position in the menu |
| `scope` | `AdminScope` | `AdminScope::Site` | Where the page is registered (Site / Network / Auto) |
| `textDomain` | `?string` | `null` | Text domain used to translate `label` / `menuLabel` (null = not translated). `AbstractBootAdminPage` also uses it for JS translations |

> [!NOTE]
> Add `#[IsGranted('capability')]` (Role component, `WPPack\Component\Role\Attribute\IsGranted`) to the class to specify the required capability. If there are several, the first one is used. The default is `'manage_options'`.

### Submenu pages

Set `parent` to register the page as a submenu.

```php
#[AsAdminPage(
    slug: 'my-plugin-settings',
    label: 'Settings',
    parent: 'my-plugin',
)]
class MyPluginSettingsPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap"><h1>Settings</h1></div>';
    }
}
```

### Submenu position

Set `position` to control the order within a submenu. Pages with a `position` that are registered in `AdminPageRegistry` are placed after the other items of the same parent menu, in ascending order of `position`. WPPack plugins use steps of 100 for each category.

| position | Category | Examples |
|----------|---------|-----|
| 100 | Infrastructure (Cache, Storage, Mail, and so on) | RedisCachePlugin, S3StoragePlugin, AmazonMailerPlugin, EventBridgeSchedulerPlugin |
| 200 | Authentication (SSO, OAuth, and so on) | SamlLoginPlugin, OAuthLoginPlugin, PasskeyLoginPlugin |
| 300 | Provisioning | ScimPlugin, RoleProvisioningPlugin |

Within a category, set the order with values in steps of 1, such as 101 and 102. Pages with the same value keep their registration order. If you need a new category, take a free multiple of 100.

### Enqueuing assets

Override `enqueue()` to load assets only on that page. The page check (based on hookSuffix) is automatic, so subclasses do not need to deal with hookSuffix.

```php
#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
class MyPluginPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap"><h1>My Plugin</h1></div>';
    }

    protected function enqueue(): void
    {
        wp_enqueue_script('my-plugin-admin', plugins_url('assets/js/admin.js', MY_PLUGIN_FILE));
        wp_enqueue_style('my-plugin-admin', plugins_url('assets/css/admin.css', MY_PLUGIN_FILE));
    }
}
```

### React admin screens (`@wordpress/boot`)

For React admin screens built with DataViews, DataForm, and so on, extend `AbstractBootAdminPage`. The screen is rendered by the `@wordpress/boot` script module that ships with WordPress 7.2+ core. The wp-admin menu stays in place, and navigation inside the screen uses the `p` query parameter (`admin.php?page=my-plugin&p=/settings`).

Write the JS as routes for [`@wordpress/build`](https://www.npmjs.com/package/@wordpress/build).

```
my-plugin/
├── package.json               # list the AsAdminPage slug in wpPlugin.pages
├── routes/
│   └── settings/
│       ├── package.json       # { "route": { "path": "/", "page": "my-plugin" } }
│       └── stage.jsx          # export const stage = () => <Page …/>;
├── build/                     # wp-build output (commit it)
└── languages/
```

```json
{
  "wpPlugin": {
    "name": "my_plugin",
    "packageNamespace": "my-plugin",
    "scriptGlobal": false,
    "pages": [ "my-plugin" ]
  },
  "scripts": {
    "build": "wp-build && rm -rf build/*.php build/modules build/scripts build/styles build/pages/*/*.php",
    "make-json": "for f in build/routes/*/content.js build/scripts/*/index.js; do [ -f \"$f\" ] || continue; makejson build languages --slug=my-plugin --no-strip-unused --scriptName \"${f#build/}\" || exit 1; done"
  }
}
```

```php
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin', parent: 'options-general.php', textDomain: 'my-plugin')]
#[IsGranted('manage_options')]
final class MyPluginSettingsPage extends AbstractBootAdminPage
{
    protected function getBuildDirectory(): string
    {
        return \dirname(MY_PLUGIN_FILE) . '/build';
    }

    // Optional: embed REST responses used by the first render in the page
    protected function getPreloadPaths(): array
    {
        return ['/my-plugin/v1/settings'];
    }

    // Optional: data passed to the JS.
    // JSON.parse(document.getElementById('wp-script-module-data-my-plugin').textContent)
    protected function getScriptData(): array
    {
        return ['features' => ['a', 'b']];
    }
}
```

- Packages exposed as `wp.*`, such as `@wordpress/components` and `@wordpress/data`, come from core. `@wordpress/dataviews`, `@wordpress/admin-ui`, and `@wordpress/ui` are included in the route bundle.
- The page PHP that `wp-build` generates (`build/pages/*/page*.php` and so on) is not used. `AbstractAdminPage` handles the menu slug, capability checks, and network admin support, so the `build` script deletes these files. `build/routes/registry.php` and `build/pages/<slug>/loader.js` are used.
- If `getBuildDirectory()` has no `routes/registry.php`, or no route has a `page` that matches the slug, no scripts are loaded and the screen stays empty.
- With `textDomain` set, translation JSON is loaded from the `languages/` directory next to the build directory.
- Translation JSON is looked up by the path of the unminified `build/routes/<name>/content.js` (WordPress reads `.min.js` as `.js` when it takes the md5). Keep `content.js`, and make `make-json` process this file as well.
- `makejson` handles only one file per call with `--scriptName` (if you pass several, it processes every JS file). That is why the script loops over the files.
- `--no-strip-unused` is required. Without it, `makejson` parses the bundle and keeps only the translations of the strings it finds, so translations of strings it cannot detect are dropped.

For a page with several screens, split the routes and connect them with the section navigation of `Page`. Pass the links to the boot router (`Link` from `@wordpress/route`) to navigate without a reload.

```jsx
import { Page } from '@wordpress/admin-ui';
import { Link } from '@wordpress/route';

function RouterLink( { href, ...props } ) {
	return <Link to={ href } { ...props } />;
}

<Page
	title="Monitoring"
	navigation={ { items: [ { label: 'Dashboard', href: '/' }, { label: 'Settings', href: '/settings' } ], currentHref: '/settings' } }
	components={ { link: RouterLink } }
>
```

For UI outside boot (such as a section embedded in the user profile screen), put `"wpScript": true` and `"module": "src/index.jsx"` in `packages/<name>/package.json`. The same `wp-build` then builds it as a classic script (`build/scripts/<name>/index.min.js` and `.asset.php`). Styles written in `src/*.scss` are output to `build/styles/<name>/`, together with an RTL version. In this case, remove `build/scripts` and `build/styles` from the `rm` in the `build` script above, and delete only the unneeded `build/scripts/registry.php` and `build/styles/registry.php`. Such a screen does not have the core `wp-editor` styles, so if you use DataViews, import them with `@use "pkg:@wordpress/dataviews/build-style/style.css";` (routes do not need this because the core `@wordpress/boot` loads them).

#### Settings screens

WPPack plugins build their settings screens with the shared package `@wppack/settings` (`src/Component/Admin/packages/settings`). Given a REST endpoint whose GET and POST return the same shape, all that is left is defining the fields.

```jsx
import { __ } from '@wordpress/i18n';
import { SettingsPage, secretControl, section, useSettings } from '@wppack/settings';

const fields = [
	{ id: 'enabled', label: __( 'Enabled', 'my-plugin' ), type: 'boolean', Edit: 'toggle' },
	{ id: 'apiKey', label: __( 'API Key', 'my-plugin' ), type: 'text', Edit: secretControl( 'my-plugin' ) },
];

const form = {
	fields: [ section( 'general', __( 'General', 'my-plugin' ), [ 'enabled', 'apiKey' ] ) ],
};

export default function App() {
	const settings = useSettings( { path: '/my-plugin/v1/settings', textDomain: 'my-plugin' } );

	return (
		<SettingsPage
			title={ __( 'My Plugin', 'my-plugin' ) }
			settings={ settings }
			fields={ fields }
			form={ form }
		/>
	);
}
```

| Export | Purpose |
|-------------|------|
| `useSettings` / `SettingsPage` | Loading, editing, saving, and reporting the result |
| `section` | Layout of one card |
| `secretControl` | Input for a secret whose stored value is never sent to the browser |
| `lockedFields` / `fieldValues` | From a response in the form `{ value, source, readonly }`, extract the fields set by constants or environment variables, and the values |
| `suggestControl` | Input that shows suggestions |
| `collectionControl` | A list edited with a table (DataViews) and a dialog (DataForm) |
| `definitionFields` and others | Create fields from PHP connection definitions (such as `AdapterDefinition`) |
| `RequestButton` / `PageNotice` | Action button in the header and notice of the result |

Create the components you pass to `Edit` outside the component or in `useMemo`. If they are recreated on every render, the input loses focus.

### Templating integration

Pass a `TemplateRendererInterface` to `AdminPageRegistry` and it is injected into each page on registration. The `render()` shortcut method then renders a template from `__invoke()`. Calling `render()` when no renderer is injected throws `\LogicException`.

```php
use WPPack\Component\Admin\AdminPageRegistry;

// Pass a TemplateRendererInterface to the registry
$registry = new AdminPageRegistry($renderer);
$registry->register(new MyPluginPage());
```

```php
#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
class MyPluginPage extends AbstractAdminPage
{
    // Use the render() shortcut
    public function __invoke(): string
    {
        return $this->render('admin/my-plugin.html.twig', [
            'label' => $this->label,
        ]);
    }
}
```

You can also use constructor injection to inject `TemplateRendererInterface` directly from the DI container. The constructor of `AbstractAdminPage` reads the attribute, so always call `parent::__construct()`.

```php
#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
class MyPluginPage extends AbstractAdminPage
{
    public function __construct(
        private readonly TemplateRendererInterface $renderer,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        return $this->renderer->render('admin/my-plugin.html.twig', [
            'label' => $this->label,
        ]);
    }
}
```

### AdminPageRegistry

`AdminPageRegistry` registers and removes pages.

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry();

// Register
$registry->register(new MyPluginPage());

// Remove pages after the menus are registered
add_action('admin_menu', function () use ($registry): void {
    // Remove a top-level menu
    $registry->unregister('my-plugin');

    // Remove a submenu
    $registry->unregisterSubmenu('my-plugin', 'my-plugin-settings');
}, 999);
```

`register()` adds the page on the `admin_menu` (or `network_admin_menu`) hook, so call it before that hook fires.

## Network admin support (AdminScope)

The Admin component supports registering pages in the network admin of multisite installations through the `AdminScope` enum.

### AdminScope enum

| Value | Description |
|-------|-------------|
| `AdminScope::Site` | Always register in the site admin (`admin_menu`). This is the default |
| `AdminScope::Network` | Always register in the network admin (`network_admin_menu`) |
| `AdminScope::Auto` | The second argument of `register()` decides where to register (`true` = network admin, `false` = site admin) |

### Usage

Specify it with the `scope` parameter of the `#[AsAdminPage]` attribute.

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Admin\Attribute\AsAdminPage;

#[AsAdminPage(
    slug: 'my-plugin',
    label: 'My Plugin',
    parent: 'options-general.php',
    scope: AdminScope::Auto,
)]
class MyPluginPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap"><h1>My Plugin</h1></div>';
    }
}
```

### How Auto is resolved

With `AdminScope::Auto`, the registry determines the target admin at registration time. In the plugin's `boot()` method, pass the result of `AbstractPlugin::isNetworkActivated()` to `AdminPageRegistry::register()`.

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $page = $container->get(MyPluginPage::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

`isNetworkActivated()` returns `true` when the plugin is network-activated on a multisite installation, and `false` otherwise (including single site). The registry calls `setNetwork()` on the page, which only takes effect when the scope is `Auto`. If you omit the second argument, it is `false`.

### Automatic parent menu adjustment

The network admin uses `settings.php` instead of `options-general.php`, so when a page is registered in the network admin, the parent menu slug `options-general.php` is replaced with `settings.php` automatically. `addMenuPage()` makes this adjustment, so page classes do not need to handle the difference.

### Hook selection

Depending on the resolved target, `AdminPageRegistry` registers the page on the matching menu action.

| Target | Hook |
|------|------|
| Site admin | `admin_menu` |
| Network admin | `network_admin_menu` |

## Named Hook attributes

→ See the [Hook component documentation](../hook/admin.md).

## Admin initialization

`admin_init` is a lifecycle hook of the admin and belongs to the Hook component. To hook into admin initialization, use `AdminInitAction` from the Hook component.

```php
use WPPack\Component\Hook\Attribute\Action\AdminInitAction;
```

## Dashboard widgets

Dashboard widgets are provided by the DashboardWidget component (`wppack/dashboard-widget`). You can define class-based widgets with `AbstractDashboardWidget` + `#[AsDashboardWidget]`.

## Placement in plugins and themes

When you create admin page classes in a plugin or theme, we recommend this directory structure.

```
src/
└── Admin/
    └── Page/
        ├── ProductsPage.php
        ├── ReportsPage.php
        └── ImportPage.php
```

> See the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md) for details.

## Dependencies

### Required
- **Role component** (`wppack/role`) - specifying the capability with `#[IsGranted]`
- **HttpFoundation component** (`wppack/http-foundation`)

### Recommended
- **Templating component** (`wppack/templating`) - template rendering with `render()`
- **Setting component** (`wppack/setting`) - settings pages (Settings API integration)
- **DashboardWidget component** (`wppack/dashboard-widget`) - dashboard widgets
- **DependencyInjection component** (`wppack/dependency-injection`) - service container
