# Admin

English | [日本語](../../ja/components/admin/README.md)

Defines admin pages as classes and registers them in the menu of WordPress. A page can return HTML or be built with React.

## Where to start

| Goal | Page |
|---|---|
| Define a page and add it to the menu | [Create your first page](#create-your-first-page) on this page |
| Add a page to a submenu, set the order | [Add a page to a submenu](#add-a-page-to-a-submenu) on this page |
| Load scripts and style sheets | [Load assets](#load-assets) on this page |
| Generate the HTML with a template | [Use templates](#use-templates) on this page |
| Add a page to the network admin of a multisite | [Network admin](network-admin.md) |
| Build a screen with React | [React screens](react.md) |
| Create a settings page with the Settings API | [Setting](../setting/README.md) |
| Add a widget to the dashboard | [DashboardWidget](../dashboard-widget/README.md) |
| Use the admin hooks | [Admin named hook attributes](../hook/admin.md). `admin_init` is a [lifecycle attribute](../hook/README.md#lifecycle) |

## Installation

```bash
composer require wppack/admin
```

## Create your first page

### 1. Define the class

Extend `AbstractAdminPage` and set the menu entry with `#[AsAdminPage]`. `__invoke()` returns the HTML of the page.

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(
    slug: 'my-plugin',
    label: 'My Plugin',
    icon: 'dashicons-admin-generic',
    position: 25,
)]
#[IsGranted('manage_options')]
final class MyPluginPage extends AbstractAdminPage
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

In a plugin, we recommend `src/Admin/Page/` for the page classes ([plugin development guide](../../guides/plugin-development.md)).

### 2. Register the page

Register it with `AdminPageRegistry` before the `admin_menu` hook.

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry();
$registry->register(new MyPluginPage());
```

## Page settings

### Arguments of AsAdminPage

| Argument | Type | Default | Description |
|---|---|---|---|
| `slug` | `string` | (required) | The slug of the menu entry |
| `label` | `string` | (required) | The title of the page |
| `menuLabel` | `string` | The value of `label` | The name in the menu |
| `parent` | `?string` | `null` | The slug of the parent menu. `null` adds a top-level menu |
| `icon` | `?string` | `null` | The icon of a top-level menu (a URL or a Dashicons class) |
| `position` | `?int` | `null` | The position in the menu |
| `scope` | `AdminScope` | `AdminScope::Site` | [Which admin the page is added to](network-admin.md) |
| `textDomain` | `?string` | `null` | The text domain that translates `label` and `menuLabel`. `null` leaves them untranslated. [React screens](react.md#generate-the-translation-files) also use it for the JavaScript translations |

Creating an instance of a class without `#[AsAdminPage]` throws a `\LogicException`.

### Set the capability

Set the capability needed to open the page with the `#[IsGranted]` attribute of [Role](../role/README.md). The default is `manage_options`. If there are several, only the first one is used.

## Add a page to a submenu

Set `parent` to the slug of the parent menu.

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;

#[AsAdminPage(
    slug: 'my-plugin-settings',
    label: 'Settings',
    parent: 'my-plugin',
    position: 101,
)]
final class MyPluginSettingsPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap"><h1>Settings</h1></div>';
    }
}
```

Pages with a `position` come after the other entries of the same parent menu, in ascending order. Pages with the same value keep the order in which they were registered.

The WPPack plugins use these values for each category. Within a category, the value goes up by one, as in 101 and 102.

| `position` | Category | Examples |
|---|---|---|
| 100 | Infrastructure (cache, storage, mail and others) | RedisCachePlugin, S3StoragePlugin, AmazonMailerPlugin, EventBridgeSchedulerPlugin |
| 200 | Authentication (SSO, OAuth and others) | SamlLoginPlugin, OAuthLoginPlugin, PasskeyLoginPlugin |
| 300 | Provisioning | ScimPlugin, RoleProvisioningPlugin |

## Load assets

Override `enqueue()`. It is called only when that page is displayed.

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;

#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
final class MyPluginPage extends AbstractAdminPage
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

## Use templates

If you pass a renderer of [Templating](../templating/README.md) (`wppack/templating`) to `AdminPageRegistry`, the pages can use `render()`.

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry($renderer); // An implementation of TemplateRendererInterface
$registry->register(new MyPluginPage());
```

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;

#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
final class MyPluginPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return $this->render('admin/my-plugin.html.twig', [
            'label' => $this->label,
        ]);
    }
}
```

Calling `render()` without a renderer throws a `\LogicException`.

## Inject services

Receive services of the DI container in the constructor. If you define a constructor, call `parent::__construct()`: the parent constructor reads the values of `#[AsAdminPage]`.

```php
use WPPack\Component\Admin\AbstractAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Templating\TemplateRendererInterface;

#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
final class MyPluginPage extends AbstractAdminPage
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

## Remove a menu entry

You can also remove the entries of other plugins and of WordPress. Use a high priority on the `admin_menu` hook, so that it runs after the menu is registered.

```php
add_action('admin_menu', static function () use ($registry): void {
    // Top-level menu
    $registry->unregister('my-plugin');

    // Submenu (the parent menu, then the entry to remove)
    $registry->unregisterSubmenu('my-plugin', 'my-plugin-settings');
}, 999);
```
