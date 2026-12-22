# Admin コンポーネント

**パッケージ:** `wppack/admin`
**名前空間:** `WPPack\Component\Admin\`
**Category:** Admin

WordPress 管理画面のページ登録とフック管理を提供するコンポーネントです。クラスベースの管理ページ定義と、Named Hook アトリビュートによる型安全なフック登録の 2 つのアプローチをサポートします。

## インストール

```bash
composer require wppack/admin
```

## クラスベース管理ページ

### 基本的な使い方

`AbstractAdminPage` を継承し、`#[AsAdminPage]` アトリビュートでページ設定を宣言します。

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

### AsAdminPage アトリビュート

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `slug` | `string` | （必須） | メニュースラッグ |
| `label` | `string` | （必須） | ページタイトル |
| `menuLabel` | `string` | `''`（= label） | メニュー表示名 |
| `parent` | `?string` | `null` | 親メニュースラッグ（null = トップレベル） |
| `icon` | `?string` | `null` | メニューアイコン URL / dashicons クラス |
| `position` | `?int` | `null` | メニュー表示位置 |
| `scope` | `AdminScope` | `AdminScope::Site` | 登録先スコープ（Site / Network / Auto） |

> [!NOTE]
> `#[IsGranted('capability')]`（Security コンポーネント）をクラスに付与して必要な権限を指定します。未指定時のデフォルトは `'manage_options'` です。

### サブメニューページ

`parent` を指定するとサブメニューとして登録されます。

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

### サブメニューの表示位置

`position` を指定するとサブメニュー内の並び順を制御できます。WPPack プラグインではカテゴリごとに 100 刻みで統一しています。

| position | カテゴリ | 例 |
|----------|---------|-----|
| 100 | インフラ（Cache, Storage, Mail 等） | RedisCachePlugin, S3StoragePlugin, AmazonMailerPlugin |
| 200 | 認証（SSO, OAuth 等） | SamlLoginPlugin, OAuthLoginPlugin |
| 300 | プロビジョニング | ScimPlugin |

同カテゴリ内の順序は WordPress の登録順に従います。新カテゴリが必要な場合は 100 刻みの空き番号を割り当てます。

### アセットのエンキュー

`enqueue()` をオーバーライドすると、そのページでのみアセットがロードされます。ページスコーピング（hookSuffix による判定）は自動で行われるため、サブクラスは hookSuffix を意識する必要はありません。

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

### React 管理画面（`@wordpress/boot`）

DataViews / DataForm などで組む React の管理画面は `AbstractBootAdminPage` を継承します。WordPress 7.2+ の core が持つ `@wordpress/boot` script module で描画され、wp-admin のメニューを残したまま、画面内の移動は `p` クエリ（`admin.php?page=my-plugin&p=/settings`）で行います。

JS は [`@wordpress/build`](https://www.npmjs.com/package/@wordpress/build) のルートとして書きます。

```
my-plugin/
├── package.json               # wpPlugin.pages に AsAdminPage の slug を書く
├── routes/
│   └── settings/
│       ├── package.json       # { "route": { "path": "/", "page": "my-plugin" } }
│       └── stage.jsx          # export const stage = () => <Page …/>;
├── build/                     # wp-build の出力（コミットする）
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
#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin', parent: 'options-general.php', textDomain: 'my-plugin')]
#[IsGranted('manage_options')]
final class MyPluginSettingsPage extends AbstractBootAdminPage
{
    protected function getBuildDirectory(): string
    {
        return \dirname(MY_PLUGIN_FILE) . '/build';
    }

    // 任意: 初回表示で使う REST レスポンスをページに埋め込む
    protected function getPreloadPaths(): array
    {
        return ['/my-plugin/v1/settings'];
    }

    // 任意: JS に渡すデータ。
    // JSON.parse(document.getElementById('wp-script-module-data-my-plugin').textContent)
    protected function getScriptData(): array
    {
        return ['features' => ['a', 'b']];
    }
}
```

- `@wordpress/components` / `@wordpress/data` など `wp.*` を持つパッケージは core のものが使われます。`@wordpress/dataviews` / `@wordpress/admin-ui` / `@wordpress/ui` はルートのバンドルに含まれます。
- `wp-build` が生成するページ用 PHP（`build/pages/*/page*.php` など）は使いません。メニュー slug、権限チェック、Network Admin 対応は `AbstractAdminPage` 側で行うため、`build` スクリプトで削除します。`build/routes/registry.php` と `build/pages/<slug>/loader.js` は使います。
- 翻訳 JSON は未圧縮の `build/routes/<name>/content.js` のパスで引かれます（WordPress は `.min.js` を `.js` に読み替えて md5 を取る）。`content.js` を消さず、`make-json` もこのファイルを対象にします。
- `makejson` は `--scriptName` を1回の呼び出しで1ファイルしか扱えません（複数渡すと全 JS が対象になる）。そのためファイルごとにループします。
- `--no-strip-unused` は必須です。ルートのバンドルは非 ASCII 文字を `…` のようにエスケープして出力するため、文字列照合で絞り込むと `…` や `—` を含む訳が落ちます。

複数の画面を持つページは、ルートを分けて `Page` のセクションナビゲーションでつなぎます。リンクは boot のルーター（`@wordpress/route` の `Link`）に渡すと再読み込みなしで移動します。

```jsx
function RouterLink( { href, ...props } ) {
	return <Link to={ href } { ...props } />;
}

<Page
	title="Monitoring"
	navigation={ { items: [ { label: 'Dashboard', href: '/' }, { label: 'Settings', href: '/settings' } ], currentHref: '/settings' } }
	components={ { link: RouterLink } }
>
```

boot の外に出す UI（ユーザープロフィール画面への埋め込みなど）は、`packages/<name>/package.json` に `"wpScript": true` と `"module": "src/index.jsx"` を書くと、同じ `wp-build` で通常スクリプト（`build/scripts/<name>/index.min.js` と `.asset.php`）としてビルドされます。スタイルは `src/*.scss` に書くと `build/styles/<name>/` に出力され、RTL 版も作られます。この画面には core の `wp-editor` スタイルがないため、DataViews を使う場合は `@use "pkg:@wordpress/dataviews/build-style/style.css";` で取り込みます（ルートでは core の `@wordpress/boot` が読み込むので不要です）。

#### 設定画面

WPPack のプラグインは、共有パッケージ `@wppack/settings`（`src/Component/Admin/packages/settings`）で設定画面を組みます。GET と POST が同じ形を返す REST エンドポイントがあれば、残りはフィールドの定義です。

```jsx
import { SettingsPage, secretControl, section, useSettings } from '@wppack/settings';

const fields = [
	{ id: 'enabled', label: __( 'Enabled', 'my-plugin' ), type: 'boolean', Edit: 'toggle' },
	{ id: 'apiKey', label: __( 'API Key', 'my-plugin' ), type: 'text', Edit: secretControl( 'my-plugin' ) },
];
```

| エクスポート | 用途 |
|-------------|------|
| `useSettings` / `SettingsPage` | 読み込み、編集、保存、結果の通知 |
| `section` | カード 1 枚分のレイアウト |
| `secretControl` | 保存済みの値をブラウザに送らない秘密情報の入力欄 |
| `lockedFields` | 定数・環境変数で決まっている項目の表示 |
| `collectionControl` | 一覧（DataViews）とダイアログ（DataForm）で編集するリスト |
| `definitionFields` ほか | PHP の接続定義（`AdapterDefinition` など）からフィールドを作る |
| `RequestButton` / `PageNotice` | ヘッダーの操作ボタンと結果の通知 |

`Edit` に渡すコンポーネントはコンポーネントの外か `useMemo` で作ります。描画のたびに作り直すと入力欄のフォーカスが外れます。

### Templating 連携

`AdminPageRegistry` に `TemplateRendererInterface` を渡すと、登録時に各ページへ自動注入されます。`render()` ショートカットメソッドで `__invoke()` 内から簡潔にテンプレートを呼び出せます。

```php
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\Templating\TemplateRendererInterface;

// Registry に TemplateRendererInterface を渡す
$registry = new AdminPageRegistry($renderer);
$registry->register(new MyPluginPage());
```

```php
#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
class MyPluginPage extends AbstractAdminPage
{
    // render() ショートカットを使用
    public function __invoke(): string
    {
        return $this->render('admin/my-plugin.html.twig', [
            'label' => $this->label,
        ]);
    }
}
```

DI コンテナで直接 `TemplateRendererInterface` を注入する場合は、コンストラクタインジェクションも引き続き利用できます。

```php
#[AsAdminPage(slug: 'my-plugin', label: 'My Plugin')]
class MyPluginPage extends AbstractAdminPage
{
    public function __construct(
        private readonly TemplateRendererInterface $renderer,
    ) {}

    public function __invoke(): string
    {
        return $this->renderer->render('admin/my-plugin.html.twig', [
            'label' => $this->label,
        ]);
    }
}
```

### AdminPageRegistry

`AdminPageRegistry` でページを登録・削除します。

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry();

// 登録
$registry->register(new MyPluginPage());

// トップレベルメニュー削除
$registry->unregister('my-plugin');

// サブメニュー削除
$registry->unregisterSubmenu('my-plugin', 'my-plugin-settings');
```

## Network Admin Support (AdminScope)

The Admin component supports registering pages in the network admin for multisite environments via the `AdminScope` enum.

### AdminScope Enum

| Value | Description |
|-------|-------------|
| `AdminScope::Site` | Always register in the site admin (`admin_menu`). This is the default. |
| `AdminScope::Network` | Always register in the network admin (`network_admin_menu`). |
| `AdminScope::Auto` | Auto-detect based on whether the plugin is network-activated. |

### Usage

Specify the `scope` parameter on the `#[AsAdminPage]` attribute:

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

### How Auto-Detection Works

When `AdminScope::Auto` is used, the registry determines the target admin screen at registration time. In the plugin's `boot()` method, pass the result of `AbstractPlugin::isNetworkActivated()` to `AdminPageRegistry::register()`:

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $page = $container->get(MyPluginPage::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

`isNetworkActivated()` returns `true` when the plugin is network-activated on a multisite installation, and `false` otherwise (including single-site). The registry calls `setNetwork()` on the page, which only takes effect when the scope is `Auto`.

### Parent Menu Auto-Adjustment

When a page is registered in network admin mode, the parent menu slug `options-general.php` is automatically adjusted to `settings.php`, because the network admin uses `settings.php` instead of `options-general.php`. This adjustment happens transparently in `addMenuPage()`, so page classes do not need to handle this difference.

### Hook Selection

Based on the resolved network flag, `AdminPageRegistry` hooks the page into the appropriate menu action:

| Mode | Hook |
|------|------|
| Site admin | `admin_menu` |
| Network admin | `network_admin_menu` |

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/admin.md) を参照してください。

## 管理画面初期化について

`admin_init` フックは管理画面のライフサイクルフックであり、Hook コンポーネントが所有しています。管理画面初期化時のフックには Hook コンポーネントの `AdminInitAction` を使用してください。

```php
use WPPack\Component\Hook\Attribute\Action\AdminInitAction;
```

## ダッシュボードウィジェットについて

ダッシュボードウィジェット機能は DashboardWidget コンポーネント（`wppack/dashboard-widget`）が提供しています。`AbstractDashboardWidget` + `#[AsDashboardWidget]` でクラスベースのウィジェット定義が可能です。

## プラグイン / テーマでの配置

プラグインやテーマで管理ページクラスを作成する場合、以下のディレクトリ構成を推奨します。

```
src/
└── Admin/
    └── Page/
        ├── ProductsPage.php
        ├── ReportsPage.php
        └── ImportPage.php
```

> 詳細は[プラグイン開発ガイド](../../guides/plugin-development.md)、[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。

## 依存関係

### 推奨
- **Setting コンポーネント** (`wppack/setting`) - 設定ページ（Settings API 統合）
- **DashboardWidget コンポーネント** (`wppack/dashboard-widget`) - ダッシュボードウィジェット
- **DependencyInjection コンポーネント** (`wppack/dependency-injection`) - サービスコンテナ
