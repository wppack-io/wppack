# React screens

English | [日本語](../../ja/components/admin/react.md)

How to build an admin screen with React and WordPress packages such as DataViews and DataForm. See [Admin](README.md) for how to register the page.

A page that extends `AbstractBootAdminPage` is displayed by the script module `@wordpress/boot`, which is included in WordPress 7.2 and later. The admin menu stays in place, and navigation within the screen uses the `p` parameter (`admin.php?page=my-plugin&p=/settings`).

```mermaid
flowchart LR
    routes["routes/<br/>(JSX)"] -->|"wp-build"| build["build/"]
    build --> page["AbstractBootAdminPage"]
    page --> boot["@wordpress/boot<br/>(WordPress)"] --> screen["Screen"]
```

## Create a screen

### 1. Create a route

A screen is a route of [`@wordpress/build`](https://www.npmjs.com/package/@wordpress/build).

```
my-plugin/
├── package.json
├── routes/
│   └── settings/
│       ├── package.json       # { "route": { "path": "/", "page": "my-plugin" } }
│       └── stage.jsx          # export const stage = () => <Page …/>;
├── build/                     # Output of wp-build (commit it)
└── languages/                 # Translation files
```

`pages` in `package.json` and `page` of the route are the `slug` of `#[AsAdminPage]`.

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

The `build` script deletes the page PHP that `wp-build` generates, because `AbstractAdminPage` handles the menu, the capability check and the network admin. Do not delete `build/routes/registry.php` and `build/pages/<slug>/loader.js`: they are used.

### 2. Define the page class

`getBuildDirectory()` returns the output directory of `wp-build`.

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

    // Optional: embed the REST API responses that the first view needs
    protected function getPreloadPaths(): array
    {
        return ['/my-plugin/v1/settings'];
    }

    // Optional: data for the JavaScript
    protected function getScriptData(): array
    {
        return ['features' => ['a', 'b']];
    }
}
```

The JavaScript reads the data of `getScriptData()` like this.

```js
const data = JSON.parse(
	document.getElementById( 'wp-script-module-data-my-plugin' ).textContent
);
```

If there is no `build/routes/registry.php`, or no route whose `page` matches the `slug`, no script is loaded and the screen stays empty.

### Where the packages come from

| Package | Loaded from |
|---|---|
| Those available as `wp.*`, such as `@wordpress/components` and `@wordpress/data` | WordPress |
| `@wordpress/dataviews`, `@wordpress/admin-ui`, `@wordpress/ui` | The bundle of the route |

## Create a settings screen

The settings screens of the WPPack plugins use `@wppack/settings`, a shared package in the repository (`src/Component/Admin/packages/settings`). It needs a REST endpoint whose GET and POST return data in the same format, and the definition of the fields.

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

Create `fields` and the components for `Edit` outside the React component or with `useMemo`. If they are created on every render, the inputs lose focus.

| Export | Use |
|---|---|
| `useSettings`, `SettingsPage` | Load, edit and save the settings, and show the result |
| `section` | A card that groups fields |
| `secretControl` | An input for secrets that does not send the saved value to the browser |
| `suggestControl` | An input with suggestions |
| `collectionControl` | A list edited in a table (DataViews) and a dialog (DataForm) |
| `lockedFields`, `fieldValues` | From a response in the format `{ value, source, readonly }`, get the fields set by a constant or an environment variable, and the values |
| `definitionFields`, `definitionElements`, `definitionDefaults` | Create the fields, choices and defaults from the connection definitions in PHP (such as `AdapterDefinition`) |
| `RequestButton`, `PageNotice` | An action button for the header, and a notice with the result |

## Switch between several screens

Create a route for each screen and show the links with `navigation` of `Page`. With `Link` of `@wordpress/route`, navigation does not reload the page.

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

## Generate the translation files

With `textDomain` in `#[AsAdminPage]`, the JSON translation files are loaded from `languages/` next to `build/`. The `make-json` script generates them.

- WordPress derives the name of the JSON file from the path `build/routes/<name>/content.js`, even when it loads `content.min.js`. Keep `content.js`, and use it for `make-json`.
- `--scriptName` of `makejson` takes only one file. With more than one, all JavaScript files are processed. The script therefore runs it once per file.
- `--no-strip-unused` is required. Without it, the translations of strings that `makejson` does not find in the bundle are missing from the JSON.

## Embed in another admin screen

To show a component on a screen that does not use `AbstractBootAdminPage`, such as the user profile, build it as a classic script.

1. Set `"wpScript": true` and `"module": "src/index.jsx"` in `packages/<name>/package.json`. `index.min.js` and its `.asset.php` are written to `build/scripts/<name>/`.
2. Write the styles in `src/*.scss`. They are written to `build/styles/<name>/`, together with an RTL version.
3. Remove `build/scripts` and `build/styles` from the `rm` of the `build` script. Delete `build/scripts/registry.php` and `build/styles/registry.php` instead.
4. If you use DataViews, load its styles with `@use "pkg:@wordpress/dataviews/build-style/style.css";`. Routes do not need this, because `@wordpress/boot` of WordPress loads them.
