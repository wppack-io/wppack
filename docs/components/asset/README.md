# Asset component

English | [日本語](../../ja/components/asset/README.md)

**Package:** `wppack/asset`
**Namespace:** `WPPack\Component\Asset\`
**Category:** Presentation

An object-oriented wrapper for the WordPress script and style APIs (`wp_enqueue_script()`, `wp_enqueue_style()`, and so on). It provides asset management that works with dependency injection.

## Installation

```bash
composer require wppack/asset
```

## Basic concepts

### Before (traditional WordPress)

```php
// Direct calls to global functions — hard to test and inject
wp_enqueue_script('my-script', plugins_url('js/app.js', __FILE__), ['jquery'], '1.0.0', true);
wp_add_inline_script('my-script', 'var config = {};', 'before');
wp_localize_script('my-script', 'myData', ['ajaxUrl' => admin_url('admin-ajax.php')]);

if (wp_script_is('jquery', 'enqueued')) {
    // ...
}

wp_enqueue_style('my-style', plugins_url('css/app.css', __FILE__), [], '1.0.0');
wp_add_inline_style('my-style', '.custom { color: red; }');
```

### After (WPPack)

```php
use WPPack\Component\Asset\AssetManager;

class AdminAssetSubscriber
{
    public function __construct(
        private readonly AssetManager $asset,
    ) {}

    public function enqueueScripts(): void
    {
        $this->asset->enqueueScript('my-script', plugins_url('js/app.js', __FILE__), ['jquery'], '1.0.0', true);
        $this->asset->addInlineScript('my-script', 'var config = {};', 'before');
        $this->asset->localizeScript('my-script', 'myData', ['ajaxUrl' => admin_url('admin-ajax.php')]);

        if ($this->asset->scriptIs('jquery', 'enqueued')) {
            // ...
        }

        $this->asset->enqueueStyle('my-style', plugins_url('css/app.css', __FILE__), [], '1.0.0');
        $this->asset->addInlineStyle('my-style', '.custom { color: red; }');
    }
}
```

## AssetManager

A service class that wraps the WordPress script and style functions in a type-safe way.

### Script methods

| Method | WordPress API | Description |
|---------|--------------|------|
| `registerScript(handle, src, deps, ver, args): bool` | `wp_register_script()` | Register a script |
| `enqueueScript(handle, src, deps, ver, args): void` | `wp_enqueue_script()` | Enqueue a script |
| `dequeueScript(handle): void` | `wp_dequeue_script()` | Dequeue a script |
| `deregisterScript(handle): void` | `wp_deregister_script()` | Deregister a script |
| `scriptIs(handle, status): bool` | `wp_script_is()` | Check the status of a script |
| `addInlineScript(handle, data, position): bool` | `wp_add_inline_script()` | Add an inline script |
| `localizeScript(handle, objectName, l10n): bool` | `wp_localize_script()` | Pass data to a script |

### Style methods

| Method | WordPress API | Description |
|---------|--------------|------|
| `registerStyle(handle, src, deps, ver, media): bool` | `wp_register_style()` | Register a style |
| `enqueueStyle(handle, src, deps, ver, media): void` | `wp_enqueue_style()` | Enqueue a style |
| `dequeueStyle(handle): void` | `wp_dequeue_style()` | Dequeue a style |
| `deregisterStyle(handle): void` | `wp_deregister_style()` | Deregister a style |
| `styleIs(handle, status): bool` | `wp_style_is()` | Check the status of a style |
| `addInlineStyle(handle, data): bool` | `wp_add_inline_style()` | Add an inline style |

## Quick reference

### Scripts

```php
$asset->registerScript('handle', '/js/app.js');                     // Register a script
$asset->enqueueScript('handle', '/js/app.js', ['jquery'], '1.0');   // Enqueue
$asset->dequeueScript('handle');                                     // Dequeue
$asset->deregisterScript('handle');                                  // Deregister
$asset->scriptIs('handle', 'enqueued');                              // Check the status
$asset->addInlineScript('handle', 'var x = 1;', 'before');          // Add inline code
$asset->localizeScript('handle', 'obj', ['key' => 'val']);          // Pass data
```

### Styles

```php
$asset->registerStyle('handle', '/css/app.css');                     // Register a style
$asset->enqueueStyle('handle', '/css/app.css', [], '1.0');          // Enqueue
$asset->dequeueStyle('handle');                                      // Dequeue
$asset->deregisterStyle('handle');                                   // Deregister
$asset->styleIs('handle', 'enqueued');                               // Check the status
$asset->addInlineStyle('handle', '.foo { color: red; }');           // Add inline CSS
```

## When to use this component

**Good fit:**
- Enqueuing scripts and styles in plugins and themes
- Making asset management testable through the DI container
- Loading assets conditionally when customizing the admin

**Consider an alternative:**
- Read-only introspection of the `$wp_scripts` / `$wp_styles` globals (use the Debug component)

## Named Hook attributes

Use the Asset component together with these attributes of the Hook component:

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
        $this->asset->enqueueScript('my-admin', '/js/admin.js', [], '1.0.0', true);
    }
}
```

→ See also the [Hook component documentation](../hook/).

## Dependencies

### Required
None — it uses the WordPress script and style functions directly

### Recommended
- **Hook component** — attribute-based registration of the `admin_enqueue_scripts` / `wp_enqueue_scripts` hooks
