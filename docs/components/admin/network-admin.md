# Network admin

English | [日本語](../../ja/components/admin/network-admin.md)

How to add a page to the network admin of a multisite. See [Admin](README.md) for how to define a page.

## Choose where the page is added

Set `scope` of `#[AsAdminPage]`. `#[AsSettingsPage]` of [Setting](../setting/README.md) accepts the same values.

| Value | Added to | Hook |
|---|---|---|
| `AdminScope::Site` (default) | The admin of the site | `admin_menu` |
| `AdminScope::Network` | The network admin | `network_admin_menu` |
| `AdminScope::Auto` | The network admin if the second argument of `register()` is `true`, the admin of the site if it is `false` (default) | The one for where it is added |

## Follow how the plugin is activated

Use `AdminScope::Auto`, and tell `register()` whether the plugin is network activated.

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
final class MyPluginPage extends AbstractAdminPage
{
    public function __invoke(): string
    {
        return '<div class="wrap"><h1>My Plugin</h1></div>';
    }
}
```

In a plugin that uses [Kernel](../kernel/README.md), pass the result of [`isNetworkActivated()`](../kernel/plugins-and-themes.md#checking-for-network-activation) in `boot()`.

```php
public function boot(Container $container): void
{
    $container->get(AdminPageRegistry::class)->register(
        $container->get(MyPluginPage::class),
        $this->isNetworkActivated(),
    );
}
```

The second argument is ignored if `scope` is `Site` or `Network`.

## Slug of the parent menu

The slug of the "Settings" menu is `options-general.php` in the admin of a site and `settings.php` in the network admin. A page whose `parent` is `options-general.php` is automatically added to `settings.php` in the network admin.
