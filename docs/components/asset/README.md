# Asset

English | [日本語](../../ja/components/asset/README.md)

Loads scripts and style sheets. It provides functions such as `wp_enqueue_script()` and `wp_enqueue_style()` as methods of a class, so you can inject it from the DI container.

## Where to start

| Goal | Page |
|---|---|
| Load scripts and style sheets | [Load assets](#load-assets) on this page |
| Pass data to a script, add inline code | [Add data and inline code](#add-data-and-inline-code) on this page |
| Look up the methods | [Reference](#reference) on this page |
| Change the output of the theme, such as `<script>` tags | [Theme named hook attributes](../hook/theme.md) |

## Installation

```bash
composer require wppack/asset
```

## Load assets

Load them on the `wp_enqueue_scripts` hook for the front end and on `admin_enqueue_scripts` for the admin. This example sets the hooks with the attributes of [Hook](../hook/README.md) (`wppack/hook`).

```php
use WPPack\Component\Asset\AssetManager;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

#[AsHookSubscriber]
final class AssetSubscriber
{
    public function __construct(
        private readonly AssetManager $asset,
    ) {}

    #[WpEnqueueScriptsAction]
    public function enqueueFrontendAssets(): void
    {
        $this->asset->enqueueStyle('my-theme', get_stylesheet_uri());
    }

    #[AdminEnqueueScriptsAction]
    public function enqueueAdminAssets(): void
    {
        $this->asset->enqueueScript(
            'my-admin',
            plugins_url('js/admin.js', MY_PLUGIN_FILE),
            ['jquery'],
            '1.0.0',
            true,
        );
    }
}
```

## Add data and inline code

Pass the name (handle) of an asset that is already registered or enqueued.

```php
// Pass data to the script as the JavaScript variable myData
$asset->localizeScript('my-script', 'myData', ['ajaxUrl' => admin_url('admin-ajax.php')]);

// Add code before the script (after it by default)
$asset->addInlineScript('my-script', 'var config = {};', 'before');

// Add CSS after the style sheet
$asset->addInlineStyle('my-style', '.custom { color: red; }');
```

## Check the status

```php
if ($asset->scriptIs('jquery', 'enqueued')) {
    // ...
}

if ($asset->styleIs('my-style', 'registered')) {
    // ...
}
```

## Reference

The methods of `AssetManager`. The arguments mean the same as those of the WordPress function.

### Scripts

| Method | WordPress function | Description |
|---|---|---|
| `registerScript($handle, $src, $deps = [], $ver = false, $args = []): bool` | `wp_register_script()` | Register |
| `enqueueScript($handle, $src = '', $deps = [], $ver = false, $args = []): void` | `wp_enqueue_script()` | Load |
| `dequeueScript($handle): void` | `wp_dequeue_script()` | Cancel loading |
| `deregisterScript($handle): void` | `wp_deregister_script()` | Remove the registration |
| `scriptIs($handle, $status = 'enqueued'): bool` | `wp_script_is()` | Check the status |
| `addInlineScript($handle, $data, $position = 'after'): bool` | `wp_add_inline_script()` | Add inline code |
| `localizeScript($handle, $objectName, $l10n): bool` | `wp_localize_script()` | Pass data |

### Style sheets

| Method | WordPress function | Description |
|---|---|---|
| `registerStyle($handle, $src, $deps = [], $ver = false, $media = 'all'): bool` | `wp_register_style()` | Register |
| `enqueueStyle($handle, $src = '', $deps = [], $ver = false, $media = 'all'): void` | `wp_enqueue_style()` | Load |
| `dequeueStyle($handle): void` | `wp_dequeue_style()` | Cancel loading |
| `deregisterStyle($handle): void` | `wp_deregister_style()` | Remove the registration |
| `styleIs($handle, $status = 'enqueued'): bool` | `wp_style_is()` | Check the status |
| `addInlineStyle($handle, $data): bool` | `wp_add_inline_style()` | Add inline CSS |
