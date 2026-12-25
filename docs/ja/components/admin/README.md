# Admin コンポーネント

[English](../../../components/admin/README.md) | 日本語

**パッケージ:** `wppack/admin`
**名前空間:** `WPPack\Component\Admin\`
**Category:** Admin

WordPress 管理画面のページ登録とフック管理を提供するコンポーネントです。クラスベースで管理ページを定義し、`AdminPageRegistry` で登録します。管理画面のフック用の Named Hook アトリビュートは Hook コンポーネントが提供します。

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
| `textDomain` | `?string` | `null` | `label` / `menuLabel` を翻訳するテキストドメイン（null = 翻訳しない）。`AbstractBootAdminPage` では JS の翻訳にも使用 |

> [!NOTE]
> `#[IsGranted('capability')]`（Role コンポーネント、`WPPack\Component\Role\Attribute\IsGranted`）をクラスに付与して必要な権限を指定します。複数付与した場合は先頭の 1 つが使われます。未指定時のデフォルトは `'manage_options'` です。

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

`position` を指定するとサブメニュー内の並び順を制御できます。`AdminPageRegistry` に登録した `position` 付きのページは、同じ親メニューのほかの項目の後ろに `position` の昇順で並びます。WPPack プラグインではカテゴリごとに 100 刻みで統一しています。

| position | カテゴリ | 例 |
|----------|---------|-----|
| 100 | インフラ（Cache, Storage, Mail 等） | RedisCachePlugin, S3StoragePlugin, AmazonMailerPlugin, EventBridgeSchedulerPlugin |
| 200 | 認証（SSO, OAuth 等） | SamlLoginPlugin, OAuthLoginPlugin, PasskeyLoginPlugin |
| 300 | プロビジョニング | ScimPlugin, RoleProvisioningPlugin |

同カテゴリ内の順序は 101、102 のように 1 刻みの値で指定します。同じ値のページは登録順に並びます。新カテゴリが必要な場合は 100 刻みの空き番号を割り当てます。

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
- `getBuildDirectory()` に `routes/registry.php` がない場合や、`page` が slug と一致するルートがない場合は、スクリプトは読み込まれず画面は空のままです。
- `textDomain` を指定すると、ビルドディレクトリの隣の `languages/` から翻訳 JSON を読み込みます。
- 翻訳 JSON は未圧縮の `build/routes/<name>/content.js` のパスで引かれます（WordPress は `.min.js` を `.js` に読み替えて md5 を取る）。`content.js` を消さず、`make-json` もこのファイルを対象にします。
- `makejson` は `--scriptName` を1回の呼び出しで1ファイルしか扱えません（複数渡すと全 JS が対象になる）。そのためファイルごとにループします。
- `--no-strip-unused` は必須です。付けない場合、`makejson` はバンドルを解析して見つけた文字列の訳だけを残すため、検出できなかった文字列の訳が落ちます。

複数の画面を持つページは、ルートを分けて `Page` のセクションナビゲーションでつなぎます。リンクは boot のルーター（`@wordpress/route` の `Link`）に渡すと再読み込みなしで移動します。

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

boot の外に出す UI（ユーザープロフィール画面への埋め込みなど）は、`packages/<name>/package.json` に `"wpScript": true` と `"module": "src/index.jsx"` を書くと、同じ `wp-build` で通常スクリプト（`build/scripts/<name>/index.min.js` と `.asset.php`）としてビルドされます。スタイルは `src/*.scss` に書くと `build/styles/<name>/` に出力され、RTL 版も作られます。この場合、上の `build` スクリプトの `rm` から `build/scripts` と `build/styles` を外し、不要な `build/scripts/registry.php` と `build/styles/registry.php` だけを削除します。この画面には core の `wp-editor` スタイルがないため、DataViews を使う場合は `@use "pkg:@wordpress/dataviews/build-style/style.css";` で取り込みます（ルートでは core の `@wordpress/boot` が読み込むので不要です）。

#### 設定画面

WPPack のプラグインは、共有パッケージ `@wppack/settings`（`src/Component/Admin/packages/settings`）で設定画面を組みます。GET と POST が同じ形を返す REST エンドポイントがあれば、残りはフィールドの定義です。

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

| エクスポート | 用途 |
|-------------|------|
| `useSettings` / `SettingsPage` | 読み込み、編集、保存、結果の通知 |
| `section` | カード 1 枚分のレイアウト |
| `secretControl` | 保存済みの値をブラウザに送らない秘密情報の入力欄 |
| `lockedFields` / `fieldValues` | `{ value, source, readonly }` 形式のレスポンスから、定数・環境変数で決まっている項目と値を取り出す |
| `suggestControl` | 候補を表示する入力欄 |
| `collectionControl` | 一覧（DataViews）とダイアログ（DataForm）で編集するリスト |
| `definitionFields` ほか | PHP の接続定義（`AdapterDefinition` など）からフィールドを作る |
| `RequestButton` / `PageNotice` | ヘッダーの操作ボタンと結果の通知 |

`Edit` に渡すコンポーネントはコンポーネントの外か `useMemo` で作ります。描画のたびに作り直すと入力欄のフォーカスが外れます。

### Templating 連携

`AdminPageRegistry` に `TemplateRendererInterface` を渡すと、登録時に各ページへ自動注入されます。`render()` ショートカットメソッドで `__invoke()` 内から簡潔にテンプレートを呼び出せます。レンダラーが注入されていない状態で `render()` を呼ぶと `\LogicException` がスローされます。

```php
use WPPack\Component\Admin\AdminPageRegistry;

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

DI コンテナで直接 `TemplateRendererInterface` を注入する場合は、コンストラクタインジェクションも引き続き利用できます。`AbstractAdminPage` のコンストラクタがアトリビュートを読み取るため、必ず `parent::__construct()` を呼び出してください。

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

`AdminPageRegistry` でページを登録・削除します。

```php
use WPPack\Component\Admin\AdminPageRegistry;

$registry = new AdminPageRegistry();

// 登録
$registry->register(new MyPluginPage());

// 削除はメニューの登録後に行う
add_action('admin_menu', function () use ($registry): void {
    // トップレベルメニュー削除
    $registry->unregister('my-plugin');

    // サブメニュー削除
    $registry->unregisterSubmenu('my-plugin', 'my-plugin-settings');
}, 999);
```

`register()` は `admin_menu`（または `network_admin_menu`）フックにページを登録するため、このフックより前に呼び出します。

## ネットワーク管理画面のサポート（AdminScope）

Admin コンポーネントは、`AdminScope` enum によってマルチサイト環境のネットワーク管理画面へのページ登録をサポートします。

### AdminScope enum

| 値 | 説明 |
|-------|-------------|
| `AdminScope::Site` | 常にサイト管理画面（`admin_menu`）に登録。デフォルト |
| `AdminScope::Network` | 常にネットワーク管理画面（`network_admin_menu`）に登録 |
| `AdminScope::Auto` | `register()` の第 2 引数で登録先を決定（`true` = ネットワーク管理画面、`false` = サイト管理画面） |

### 使い方

`#[AsAdminPage]` アトリビュートの `scope` パラメータで指定します。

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

### Auto の判定方法

`AdminScope::Auto` の場合、レジストリは登録時に登録先の管理画面を決定します。プラグインの `boot()` メソッドで、`AbstractPlugin::isNetworkActivated()` の結果を `AdminPageRegistry::register()` に渡します。

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $page = $container->get(MyPluginPage::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

`isNetworkActivated()` は、マルチサイトでプラグインがネットワーク有効化されている場合に `true` を、それ以外（シングルサイトを含む）では `false` を返します。レジストリはページの `setNetwork()` を呼び出しますが、効果があるのは scope が `Auto` の場合だけです。第 2 引数を省略すると `false` になります。

### 親メニューの自動調整

ネットワーク管理画面は `options-general.php` の代わりに `settings.php` を使用するため、ページをネットワーク管理画面に登録するときは、親メニュースラッグ `options-general.php` が自動的に `settings.php` に置き換えられます。この調整は `addMenuPage()` が行うため、ページクラスで違いを意識する必要はありません。

### フックの選択

決定した登録先に応じて、`AdminPageRegistry` は対応するメニューアクションにページを登録します。

| 登録先 | フック |
|------|------|
| サイト管理画面 | `admin_menu` |
| ネットワーク管理画面 | `network_admin_menu` |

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

### 必須
- **Role コンポーネント** (`wppack/role`) - `#[IsGranted]` による権限の指定
- **HttpFoundation コンポーネント** (`wppack/http-foundation`)

### 推奨
- **Templating コンポーネント** (`wppack/templating`) - `render()` によるテンプレートレンダリング
- **Setting コンポーネント** (`wppack/setting`) - 設定ページ（Settings API 統合）
- **DashboardWidget コンポーネント** (`wppack/dashboard-widget`) - ダッシュボードウィジェット
- **DependencyInjection コンポーネント** (`wppack/dependency-injection`) - サービスコンテナ
