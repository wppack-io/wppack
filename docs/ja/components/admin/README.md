# Admin

[English](../../../components/admin/README.md) | 日本語

管理画面のページをクラスとして定義し、WordPress のメニューに登録するコンポーネントです。HTML を返すページと、React で作成したページに対応しています。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ページを定義し、メニューに登録する | このページの[最初のページを作成する](#最初のページを作成する) |
| サブメニューに登録する、並び順を指定する | このページの[サブメニューに登録する](#サブメニューに登録する) |
| スクリプトとスタイルシートを読み込む | このページの[アセットを読み込む](#アセットを読み込む) |
| テンプレートで HTML を生成する | このページの[テンプレートを使用する](#テンプレートを使用する) |
| マルチサイトのネットワーク管理画面に登録する | [ネットワーク管理画面](network-admin.md) |
| React で画面を作成する | [React の画面](react.md) |
| Settings API で設定ページを作成する | [Setting](../setting/README.md) |
| ダッシュボードにウィジェットを追加する | [DashboardWidget](../dashboard-widget/README.md) |
| 管理画面のフックを使用する | [Admin Named Hook アトリビュート](../hook/admin.md)。`admin_init` は[ライフサイクルのアトリビュート](../hook/README.md#ライフサイクル) |

## インストール

```bash
composer require wppack/admin
```

## 最初のページを作成する

### 1. クラスを定義する

`AbstractAdminPage` を継承し、`#[AsAdminPage]` でメニューの設定を指定します。`__invoke()` は、ページの HTML を返します。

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

プラグインでは、ページのクラスを `src/Admin/Page/` に配置することを推奨します（[プラグイン開発ガイド](../../guides/plugin-development.md)）。

### 2. ページを登録する

`admin_menu` フックより前に、`AdminPageRegistry` に登録します。

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry();
$registry->register(new MyPluginPage());
```

## ページの設定

### AsAdminPage の引数

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `slug` | `string` | （必須） | メニューのスラッグ |
| `label` | `string` | （必須） | ページのタイトル |
| `menuLabel` | `string` | `label` の値 | メニューに表示する名前 |
| `parent` | `?string` | `null` | 親メニューのスラッグ。`null` の場合は、トップレベルのメニューに登録する |
| `icon` | `?string` | `null` | トップレベルのメニューのアイコン（URL または Dashicons のクラス名） |
| `position` | `?int` | `null` | メニュー内の位置 |
| `scope` | `AdminScope` | `AdminScope::Site` | [登録先の管理画面](network-admin.md) |
| `textDomain` | `?string` | `null` | `label` と `menuLabel` の翻訳に使用するテキストドメイン。`null` の場合は翻訳しない。[React の画面](react.md#翻訳ファイルを生成する)では、JavaScript の翻訳にも使用する |

`#[AsAdminPage]` がないクラスのインスタンスを作成すると、`\LogicException` がスローされます。

### 権限を指定する

ページの表示に必要な権限は、[Role](../role/README.md) の `#[IsGranted]` で指定します。指定しない場合は `manage_options` です。複数指定した場合は、最初の 1 つだけを使用します。

## サブメニューに登録する

`parent` に、親メニューのスラッグを指定します。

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

`position` を指定したページは、同じ親メニューのほかの項目の後ろに、値の小さい順に並びます。値が同じ場合は、登録した順に並びます。

WPPack のプラグインでは、カテゴリごとに次の値を使用しています。同じカテゴリでは、101、102 のように 1 ずつ増やします。

| `position` | カテゴリ | 例 |
|---|---|---|
| 100 | インフラストラクチャ（キャッシュ、ストレージ、メールなど） | RedisCachePlugin、S3StoragePlugin、AmazonMailerPlugin、EventBridgeSchedulerPlugin |
| 200 | 認証（SSO、OAuth など） | SamlLoginPlugin、OAuthLoginPlugin、PasskeyLoginPlugin |
| 300 | プロビジョニング | ScimPlugin、RoleProvisioningPlugin |

## アセットを読み込む

`enqueue()` をオーバーライドすると、そのページを表示したときだけ呼び出されます。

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

## テンプレートを使用する

[Templating](../templating/README.md)（`wppack/templating`）のレンダラーを `AdminPageRegistry` に渡すと、ページで `render()` を使用できます。

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry($renderer); // TemplateRendererInterface の実装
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

レンダラーを渡していない場合に `render()` を呼び出すと、`\LogicException` がスローされます。

## サービスを注入する

DI コンテナのサービスは、コンストラクタで受け取ります。コンストラクタを定義する場合は、`parent::__construct()` を呼び出してください。`#[AsAdminPage]` の値は、親クラスのコンストラクタで読み取られます。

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

## メニューを削除する

ほかのプラグインや WordPress のメニューも削除できます。メニューの登録後に実行するため、`admin_menu` フックで大きい優先度を指定します。

```php
add_action('admin_menu', static function () use ($registry): void {
    // トップレベルのメニュー
    $registry->unregister('my-plugin');

    // サブメニュー（親メニュー、削除する項目の順）
    $registry->unregisterSubmenu('my-plugin', 'my-plugin-settings');
}, 999);
```
