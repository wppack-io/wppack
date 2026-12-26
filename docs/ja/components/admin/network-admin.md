# ネットワーク管理画面

[English](../../../components/admin/network-admin.md) | 日本語

マルチサイトのネットワーク管理画面にページを登録する方法です。ページの定義は [Admin](README.md) を参照してください。

## 登録先を指定する

登録先は、`#[AsAdminPage]` の `scope` で指定します。[Setting](../setting/README.md) の `#[AsSettingsPage]` でも、同じ値を使用できます。

| 値 | 登録先 | 使用するフック |
|---|---|---|
| `AdminScope::Site`（デフォルト） | サイトの管理画面 | `admin_menu` |
| `AdminScope::Network` | ネットワーク管理画面 | `network_admin_menu` |
| `AdminScope::Auto` | `register()` の第 2 引数が `true` の場合はネットワーク管理画面、`false`（デフォルト）の場合はサイトの管理画面 | 登録先に対応するフック |

## 有効化の状態に合わせて登録する

`AdminScope::Auto` を指定し、プラグインがネットワーク有効化されているかどうかを `register()` に渡します。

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

[Kernel](../kernel/README.md) を使用するプラグインでは、`boot()` で [`isNetworkActivated()`](../kernel/plugins-and-themes.md#ネットワーク有効化を確認する) の結果を渡します。

```php
public function boot(Container $container): void
{
    $container->get(AdminPageRegistry::class)->register(
        $container->get(MyPluginPage::class),
        $this->isNetworkActivated(),
    );
}
```

`scope` が `Site` または `Network` の場合、第 2 引数は無視されます。

## 親メニューのスラッグ

「設定」メニューのスラッグは、サイトの管理画面では `options-general.php`、ネットワーク管理画面では `settings.php` です。`parent` に `options-general.php` を指定したページは、ネットワーク管理画面では自動的に `settings.php` に登録されます。
