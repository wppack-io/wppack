# Toolbar and panel renderers

English | [日本語](../../ja/components/debug/toolbar.md)

## Overview

The toolbar of the Debug component generates HTML with the following pipeline:

```mermaid
flowchart LR
    n1["DataCollector"]
    n2["Profile"]
    n1 --> n2
    n3["PanelRenderer"]
    n2 --> n3
    n4["ToolbarRenderer"]
    n3 --> n4
    n5["HTML"]
    n4 --> n5
```

1. **DataCollector** collects data while the request is handled
2. **Profile** holds the data of the collectors
3. **PanelRenderer** turns the data of each collector into an indicator and panel HTML
4. **ToolbarRenderer** combines all panels and draws the indicator bar and the sidebar

## ToolbarRenderer

`ToolbarRenderer` manages the layout of the whole toolbar.

### Indicator bar

The bar is fixed to the bottom of the page and shows the indicators in this order:

```
plugin → theme → performance → request → router → rest → ajax → http_client →
wp_error → stopwatch → memory → database → cache → event → security → logger → container →
asset → widget → shortcode → admin → mail → scheduler → translation → feed → dump
```

- WordPress icon on the far left (link to the WordPress panel)
- Environment indicator on the far right (shows the PHP version and server)
- Custom collectors that are not listed above are added at the end automatically

### Sidebar

The sidebar opens when an indicator is clicked, and arranges the panels in these groups:

| Group | Panels |
|---------|--------|
| WordPress | `wordpress`, `plugin`, `theme` |
| Performance | `performance` |
| Request & Routing | `request`, `router`, `rest`, `ajax`, `http_client`, `wp_error` |
| Performance Metrics | `stopwatch`, `memory`, `database`, `cache` |
| Events & Security | `event`, `security`, `logger`, `container` |
| Content | `asset`, `widget`, `shortcode`, `admin` |
| Communication | `mail`, `scheduler`, `translation`, `feed` |
| Environment | `environment` |
| Debug | `dump` |

Dividers separate the groups. The panels of custom collectors are added at the end, outside the groups.

### Default panel

The panel that is selected first is `wordpress` if it is available, otherwise `performance`.

### GenericPanelRenderer

Collectors without a dedicated panel renderer use `GenericPanelRenderer` as a fallback. It shows the collected data as a generic key / value table.

## RendererInterface

The interface that every panel renderer implements:

```php
interface RendererInterface
{
    public function getName(): string;
    public function isEnabled(): bool;
    public function renderPanel(): string;
    public function renderIndicator(): string;
}
```

| Method | Description |
|---------|------|
| `getName()` | Name of the panel (use the same value as `getName()` of the matching collector) |
| `isEnabled()` | Whether the panel is shown (the default in `AbstractPanelRenderer` is `true`) |
| `renderPanel()` | Returns the panel HTML shown in the sidebar |
| `renderIndicator()` | Returns the button HTML shown in the indicator bar |

## AbstractPanelRenderer

Abstract base class for panel renderers. It implements the methods of `RendererInterface` other than `getName()` and `renderPanel()`. The base class itself does not implement `RendererInterface`, so a class that you pass to `ToolbarRenderer` is declared with `extends AbstractPanelRenderer implements RendererInterface`.

### Rendering the indicator

The default implementation of `renderIndicator()` creates the indicator button from `getLabel()`, `getIndicatorValue()` and `getIndicatorColor()` of the matching collector. It returns an empty string if there is no collector.

`ToolbarRenderer` calls `renderIndicator()` of a panel renderer only for the names in the order of the indicator bar above, and for `wordpress` and `environment`. The indicators of other custom collectors are drawn in the standard form from the label, value and color of the collector.

#### Indicator colors

`AbstractPanelRenderer::getIndicatorColors()` returns the color definitions.

| Color key | Use |
|-------|------|
| `green` | Normal |
| `yellow` | Warning |
| `red` | Error / abnormal |
| `default` | Neutral (no color) |

Each color is a pair of `bg` (background) and `fg` (text) that refers to CSS custom properties such as `var(--wpd-green)`.

### Formatter methods

`getFormatters()` returns a `TemplateFormatters`. All methods except `value()` return plain text, so escape the result when you embed it in HTML.

| Method | Description |
|---------|------|
| `ms(float $ms)` | Formats milliseconds as a string (for example `"123.4 ms"`, `"1.23 s"`) |
| `bytes(int $bytes)` | Formats bytes as a string (for example `"12.5 MB"`) |
| `msCard(float $ms)` | Returns a `[value, unit]` array (for performance cards) |
| `bytesCard(int $bytes)` | Returns a `[value, unit]` array (for performance cards) |
| `relativeTime(float $absoluteTimestamp, float $requestTimeFloat)` | Time relative to the start of the request (for example `"+123 ms"`). Pass `$this->requestTimeFloat` |
| `percentage(float $value)` | Percentage (for example `"82.3%"`) |
| `methodColor(string $method)` | Badge color key for an HTTP method |
| `statusColor(int $statusCode)` | CSS class of the text color for an HTTP status |
| `paramType(mixed $value)` | Short form of the type of a value (for example `"string(7)"`) |
| `paramValue(mixed $value, int $maxLength = 80)` | Short form of a value. Long values are truncated |
| `value(mixed $value)` | Formats any value as HTML (already escaped) |

### Partial templates

`getPhpRenderer()` returns a `PhpRenderer` (Templating component) that reads from `templates/` of the Debug component. Its `render()` method can draw these partial templates:

| Template | Variables | Description |
|------------|------|------|
| `toolbar/partials/badge` | `label`, `color` | Color badge (`green` / `yellow` / `red` / `primary` / `purple` / `gray` / `rust`) |
| `toolbar/partials/table-row` | `key`, `value`, `valueClass` (optional) | Row of a key / value table. `value` is output as HTML without escaping |
| `toolbar/partials/key-value-section` | `title`, `items`, `fmt` | Key / value section with a title |
| `toolbar/partials/perf-card` | `label`, `value`, `unit`, `sub` | Performance card (large number). `value` and `sub` are output as HTML without escaping |
| `toolbar/partials/progress-bar` | `percentage`, `barColor`, `textClass`, `label` | Inline progress bar |
| `toolbar/partials/timeline-row` | `entry`, `color`, `totalTime`, `fmt`, `unmeasuredMs`, `unmeasuredPct` | Timeline bar row |
| `toolbar/partials/asset-tables` | `styleHandles`, `scriptHandles`, `allStyles`, `allScripts`, `fmt` | Tables of scripts / styles |

Pass the return value of `getFormatters()` as `fmt`.

### Data access

```php
// Get the collector data of this panel (getName() is the default)
$data = $this->getCollectorData();

// Get the data of another collector
$data = $this->getCollectorData('collector_name');
```

This gets the collector data safely from the `Profile` that DI injected into the constructor. It returns an empty array if the collector does not exist.

## `#[AsPanelRenderer]` attribute

```php
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsPanelRenderer
{
    public function __construct(
        public readonly string $name,
        public readonly int $priority = 0,
    ) {}
}
```

- `name` — name of the panel (use the same value as `getName()`)
- `priority` — registration order (higher values are registered first). `RegisterPanelRenderersPass` sorts in descending order and injects the renderers into `ToolbarRenderer`

## Built-in panel renderers

| Panel renderer | Name | Collector | Description |
|----------------|------|--------------|------|
| `RequestPanelRenderer` | request | RequestDataCollector | Request / response details |
| `DatabasePanelRenderer` | database | DatabaseDataCollector | Query list, totals per caller, duplicate / slow analysis |
| `StopwatchPanelRenderer` | stopwatch | StopwatchDataCollector | Total time, event list |
| `MemoryPanelRenderer` | memory | MemoryDataCollector | Memory snapshots |
| `CachePanelRenderer` | cache | CacheDataCollector | Hit rate, transients |
| `RouterPanelRenderer` | router | RouterDataCollector | Routing, template |
| `HttpClientPanelRenderer` | http_client | HttpClientDataCollector | Outgoing HTTP requests |
| `EventPanelRenderer` | event | EventDataCollector | Hook firings, listeners |
| `SecurityPanelRenderer` | security | SecurityDataCollector | User, roles, capabilities |
| `LoggerPanelRenderer` | logger | LoggerDataCollector | Log messages |
| `WpErrorPanelRenderer` | wp_error | WpErrorDataCollector | Contents and origin of `WP_Error` objects |
| `MailPanelRenderer` | mail | MailDataCollector | Sent emails |
| `TranslationPanelRenderer` | translation | TranslationDataCollector | Translations, missing translations |
| `DumpPanelRenderer` | dump | DumpDataCollector | Variable dumps |
| `WordPressPanelRenderer` | wordpress | WordPressDataCollector | Combines WP + Plugin + Theme |
| `PluginPanelRenderer` | plugin | PluginDataCollector | Plugin list |
| `ThemePanelRenderer` | theme | ThemeDataCollector | Theme information |
| `AdminPanelRenderer` | admin | AdminDataCollector | Admin screen |
| `RestPanelRenderer` | rest | RestDataCollector | REST API endpoints |
| `AjaxPanelRenderer` | ajax | AjaxDataCollector | AJAX requests |
| `AssetPanelRenderer` | asset | AssetDataCollector | Scripts / styles |
| `WidgetPanelRenderer` | widget | WidgetDataCollector | Widgets |
| `ShortcodePanelRenderer` | shortcode | ShortcodeDataCollector | Shortcodes |
| `ContainerPanelRenderer` | container | ContainerDataCollector | DI container |
| `SchedulerPanelRenderer` | scheduler | SchedulerDataCollector | Scheduled tasks |
| `FeedPanelRenderer` | feed | FeedDataCollector | Feeds |
| `EnvironmentPanelRenderer` | environment | EnvironmentDataCollector | Environment information (far right of the toolbar) |
| `DebugBarPanelRenderer` | debug_bar_panel | DebugBarPanelAdapter | Debug Bar panel extensions (shown only when there are panels) |
| `PerformancePanelRenderer` | performance | *(several)* | Combines time, memory, queries, cache, HTTP, hooks and more |
| `GenericPanelRenderer` | generic | *(any)* | Fallback for collectors without a dedicated renderer |

## Special panels

### PerformancePanelRenderer

A summary panel without a collector of its own. It combines the data of collectors such as Stopwatch, Memory, Database, Cache, HTTP Client, Event and Mail, and shows overview cards, a breakdown of the time and a timeline.

The indicator shows the total time. It is red if the total time is 1000ms or more, memory usage is 90% or more, or there is a slow query. It is yellow at 200ms or more, and default otherwise.

### EnvironmentPanelRenderer

A special indicator on the far right of the toolbar that shows the PHP version and the runtime (Lambda / ECS / K8s) or web server name. The tooltip also shows the WordPress version, the environment type (`local` / `development` / `staging`) and the memory limit.

### WordPressPanelRenderer

Combines the data of `WordPressDataCollector`, `PluginDataCollector` and `ThemeDataCollector` to show the whole WordPress environment in one panel.

## Creating a custom panel renderer

### Step 1: Create a DataCollector

```php
namespace App\Debug;

use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'api_calls', priority: 40)]
final class ApiCallsDataCollector extends AbstractDataCollector
{
    /** @var list<array{url: string, time: float, status: int}> */
    private array $calls = [];

    public function getName(): string
    {
        return 'api_calls';
    }

    public function trackCall(string $url, float $time, int $status): void
    {
        $this->calls[] = compact('url', 'time', 'status');
    }

    public function collect(): void
    {
        $this->data = [
            'calls' => $this->calls,
            'total_count' => count($this->calls),
            'total_time' => array_sum(array_column($this->calls, 'time')),
        ];
    }

    public function getIndicatorValue(): string
    {
        return (string) ($this->data['total_count'] ?? 0);
    }

    public function getIndicatorColor(): string
    {
        $count = $this->data['total_count'] ?? 0;

        return match (true) {
            $count < 5 => 'green',
            $count < 15 => 'yellow',
            default => 'red',
        };
    }
}
```

### Step 2: Create a PanelRenderer

```php
namespace App\Debug;

use WPPack\Component\Debug\Attribute\AsPanelRenderer;
use WPPack\Component\Debug\Toolbar\Panel\AbstractPanelRenderer;
use WPPack\Component\Debug\Toolbar\Panel\RendererInterface;

#[AsPanelRenderer(name: 'api_calls')]
final class ApiCallsPanelRenderer extends AbstractPanelRenderer implements RendererInterface
{
    public function getName(): string
    {
        return 'api_calls';
    }

    public function renderPanel(): string
    {
        $data = $this->getCollectorData();
        $calls = $data['calls'] ?? [];
        $view = $this->getPhpRenderer();
        $fmt = $this->getFormatters();

        // Performance cards
        [$timeVal, $timeUnit] = $fmt->msCard((float) ($data['total_time'] ?? 0.0));
        $html = '<div class="wpd-section"><div class="wpd-perf-cards">';
        $html .= $view->render('toolbar/partials/perf-card', [
            'label' => 'Total', 'value' => (string) count($calls), 'unit' => 'calls', 'sub' => '',
        ]);
        $html .= $view->render('toolbar/partials/perf-card', [
            'label' => 'Time', 'value' => $timeVal, 'unit' => $timeUnit, 'sub' => '',
        ]);
        $html .= '</div></div>';

        // Table of calls
        $html .= '<div class="wpd-section"><table class="wpd-table wpd-table-full"><thead><tr>';
        $html .= '<th>URL</th><th>Status</th><th>Time</th>';
        $html .= '</tr></thead><tbody>';

        foreach ($calls as $call) {
            $html .= '<tr>';
            $html .= '<td>' . esc_html($call['url']) . '</td>';
            $html .= '<td>' . $view->render('toolbar/partials/badge', [
                'label' => (string) $call['status'],
                'color' => $call['status'] >= 400 ? 'red' : 'green',
            ]) . '</td>';
            $html .= '<td>' . esc_html($fmt->ms($call['time'])) . '</td>';
            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }
}
```

`ToolbarRenderer` wraps the return value of `renderPanel()` in a `.wpd-panel-content` element. This class is used to switch between panels, so do not use it inside a panel.

### Step 3: Register with DI

```php
use App\Debug\ApiCallsDataCollector;
use App\Debug\ApiCallsPanelRenderer;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new DebugServiceProvider());

// Register the collector and renderer (the renderer receives Profile, so it needs autowire)
$builder->register(ApiCallsDataCollector::class);
$builder->register(ApiCallsPanelRenderer::class)->autowire();

// The compiler passes find #[AsDataCollector] / #[AsPanelRenderer]
$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
```

## DI integration

### RegisterPanelRenderersPass

A compiler pass that finds services that have the `#[AsPanelRenderer]` attribute or the `debug.panel_renderer` tag, and injects them into `ToolbarRenderer` in priority order.

```php
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;

$builder->addServiceProvider(new DebugServiceProvider());
$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
```
