# React の画面

[English](../../../components/admin/react.md) | 日本語

DataViews や DataForm などの WordPress のパッケージを使用して、React の管理画面を作成する方法です。ページの登録は [Admin](README.md) を参照してください。

`AbstractBootAdminPage` を継承したページは、WordPress 7.2 以降に含まれるスクリプトモジュール `@wordpress/boot` で表示されます。管理画面のメニューは残り、画面内の移動には `p` パラメータを使用します（`admin.php?page=my-plugin&p=/settings`）。

```mermaid
flowchart LR
    routes["routes/<br/>（JSX）"] -->|"wp-build"| build["build/"]
    build --> page["AbstractBootAdminPage"]
    page --> boot["@wordpress/boot<br/>（WordPress）"] --> screen["画面"]
```

## 画面を作成する

### 1. ルートを作成する

画面は、[`@wordpress/build`](https://www.npmjs.com/package/@wordpress/build) のルートとして作成します。

```
my-plugin/
├── package.json
├── routes/
│   └── settings/
│       ├── package.json       # { "route": { "path": "/", "page": "my-plugin" } }
│       └── stage.jsx          # export const stage = () => <Page …/>;
├── build/                     # wp-build の出力（コミットする）
└── languages/                 # 翻訳ファイル
```

`package.json` の `pages` と、ルートの `page` には、`#[AsAdminPage]` の `slug` を指定します。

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

`build` スクリプトは、`wp-build` が生成するページ用の PHP を削除します。メニュー、権限の確認、ネットワーク管理画面への対応は、`AbstractAdminPage` が行うためです。`build/routes/registry.php` と `build/pages/<slug>/loader.js` は使用するため、削除しないでください。

### 2. ページのクラスを定義する

`getBuildDirectory()` で、`wp-build` の出力先を返します。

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

    // 省略可: 最初の表示に使用する REST API のレスポンスを、ページに埋め込む
    protected function getPreloadPaths(): array
    {
        return ['/my-plugin/v1/settings'];
    }

    // 省略可: JavaScript に渡すデータ
    protected function getScriptData(): array
    {
        return ['features' => ['a', 'b']];
    }
}
```

`getScriptData()` のデータは、JavaScript で次のように取得します。

```js
const data = JSON.parse(
	document.getElementById( 'wp-script-module-data-my-plugin' ).textContent
);
```

`build/routes/registry.php` がない場合と、`page` が `slug` と一致するルートがない場合は、スクリプトが読み込まれず、画面には何も表示されません。

### パッケージの読み込み元

| パッケージ | 読み込み元 |
|---|---|
| `@wordpress/components`、`@wordpress/data` など、`wp.*` として提供されるもの | WordPress |
| `@wordpress/dataviews`、`@wordpress/admin-ui`、`@wordpress/ui` | ルートのバンドル |

## 設定画面を作成する

WPPack のプラグインの設定画面では、リポジトリ内の共有パッケージ `@wppack/settings`（`src/Component/Admin/packages/settings`）を使用します。GET と POST が同じ形式のデータを返す REST エンドポイントを用意し、フィールドを定義します。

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

`fields` と、`Edit` に指定するコンポーネントは、React コンポーネントの外側か `useMemo` で作成します。描画のたびに作成すると、入力欄のフォーカスが失われます。

| エクスポート | 用途 |
|---|---|
| `useSettings`、`SettingsPage` | 設定の読み込み、編集、保存と、結果の通知 |
| `section` | フィールドをまとめるカード |
| `secretControl` | 保存済みの値をブラウザに送信しない、秘密情報の入力欄 |
| `suggestControl` | 候補を表示する入力欄 |
| `collectionControl` | 一覧（DataViews）とダイアログ（DataForm）で編集するリスト |
| `lockedFields`、`fieldValues` | `{ value, source, readonly }` 形式のレスポンスから、定数または環境変数で設定された項目と、値を取り出す |
| `definitionFields`、`definitionElements`、`definitionDefaults` | PHP の接続定義（`AdapterDefinition` など）から、フィールド、選択肢、デフォルト値を作成する |
| `RequestButton`、`PageNotice` | ヘッダーの操作ボタンと、結果の通知 |

## 複数の画面を切り替える

画面ごとにルートを作成し、`Page` の `navigation` でリンクを表示します。リンクに `@wordpress/route` の `Link` を使用すると、ページを再読み込みせずに移動します。

```jsx
import { Page } from '@wordpress/admin-ui';
import { Link } from '@wordpress/route';

function RouterLink( { href, ...props } ) {
	return <Link to={ href } { ...props } />;
}

export function MonitoringPage( { children } ) {
	return (
		<Page
			title="Monitoring"
			navigation={ {
				items: [
					{ label: 'Dashboard', href: '/' },
					{ label: 'Settings', href: '/settings' },
				],
				currentHref: '/settings',
			} }
			components={ { link: RouterLink } }
		>
			{ children }
		</Page>
	);
}
```

## 翻訳ファイルを生成する

`#[AsAdminPage]` の `textDomain` を指定すると、`build/` と同じ階層の `languages/` から、翻訳の JSON ファイルを読み込みます。ファイルは、`make-json` スクリプトで生成します。

- WordPress は、`build/routes/<name>/content.js` のパスから JSON のファイル名を決定します。`content.min.js` を読み込む場合も同じです。そのため、`content.js` を削除せず、`make-json` の対象にも `content.js` を指定します。
- `makejson` の `--scriptName` に指定できるファイルは 1 つだけです。複数指定すると、すべての JavaScript が対象になります。そのため、スクリプトではファイルごとに実行しています。
- `--no-strip-unused` は省略できません。省略すると、バンドルから検出できなかった文字列の翻訳が、JSON に含まれません。

## ほかの管理画面に埋め込む

ユーザーのプロフィールなど、`AbstractBootAdminPage` を使用しない画面に表示する場合は、通常のスクリプトとしてビルドします。

1. `packages/<name>/package.json` に、`"wpScript": true` と `"module": "src/index.jsx"` を指定します。`build/scripts/<name>/` に、`index.min.js` と `.asset.php` が出力されます。
2. スタイルは `src/*.scss` に記述します。`build/styles/<name>/` に、RTL 版とともに出力されます。
3. `build` スクリプトの `rm` から、`build/scripts` と `build/styles` を外します。代わりに、`build/scripts/registry.php` と `build/styles/registry.php` を削除します。
4. DataViews を使用する場合は、`@use "pkg:@wordpress/dataviews/build-style/style.css";` でスタイルを読み込みます。ルートでは、WordPress の `@wordpress/boot` が読み込むため不要です。
