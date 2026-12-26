# Debug toolbar

English | [日本語](../../ja/components/debug/toolbar.md)

How to add your own panel to the toolbar, and how the panels are organized. See [Debug](README.md) for how to show the toolbar.

```mermaid
flowchart LR
    collector["DataCollector<br/>collects the data"] --> profile["Profile<br/>holds the data"]
    profile --> panel["PanelRenderer<br/>creates the HTML of a panel"]
    panel --> toolbar["ToolbarRenderer<br/>outputs the whole toolbar"]
```

## Creating a custom panel renderer

A panel renderer turns the data of a [data collector](collectors.md) into HTML. The following example shows the data of the `ApiCallsDataCollector` from [Creating a custom collector](collectors.md#creating-a-custom-collector).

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

Register the collector and the renderer in the DI container. The renderer receives `Profile`, so it needs `autowire()`.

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

### AsPanelRenderer

| Argument | Type | Default | Description |
|---|---|---|---|
| `name` | `string` | (required) | Panel name. Use the same value as `getName()` |
| `priority` | `int` | `0` | Registration order. Renderers with higher values are registered first |

### RendererInterface

The interface that every panel renderer implements. `AbstractPanelRenderer` implements everything except `getName()` and `renderPanel()`. `AbstractPanelRenderer` itself does not implement `RendererInterface`, so declare your class with `extends AbstractPanelRenderer implements RendererInterface`.

| Method | Description |
|---|---|
| `getName(): string` | Returns the panel name. Use the same value as `getName()` of the matching collector |
| `isEnabled(): bool` | Returns whether the panel is shown (the default in `AbstractPanelRenderer` is `true`) |
| `renderPanel(): string` | Returns the HTML of the panel shown in the sidebar |
| `renderIndicator(): string` | Returns the HTML of the button in the indicator bar. `AbstractPanelRenderer` creates it from the label, value and color of the collector. It returns an empty string if there is no collector |

`ToolbarRenderer` calls `renderIndicator()` only for the built-in names listed in [Indicator bar](#indicator-bar). For panels with your own names, it shows the standard form with the label, value and color of the collector.

## Methods for panels

`AbstractPanelRenderer` has methods that help to create the HTML of a panel.

### Data of a collector

```php
// Get the collector data of this panel (getName() is the default)
$data = $this->getCollectorData();

// Get the data of another collector
$data = $this->getCollectorData('collector_name');
```

It returns an empty array if the collector does not exist.

### Formatting values

`getFormatters()` returns a `TemplateFormatters`. All methods except `value()` return plain text, so escape the result when you output it as HTML.

| Method | Description |
|---------|------|
| `ms(float $ms)` | Formats milliseconds as a string (for example `"123.4 ms"`, `"1.23 s"`) |
| `bytes(int $bytes)` | Formats bytes as a string (for example `"12.5 MB"`) |
| `msCard(float $ms)` | Returns a `[value, unit]` array (used with `perf-card`) |
| `bytesCard(int $bytes)` | Returns a `[value, unit]` array (used with `perf-card`) |
| `relativeTime(float $absoluteTimestamp, float $requestTimeFloat)` | Time relative to the start of the request (for example `"+123 ms"`). Pass `$this->requestTimeFloat` |
| `percentage(float $value)` | Percentage (for example `"82.3%"`) |
| `methodColor(string $method)` | Badge color key for an HTTP method |
| `statusColor(int $statusCode)` | CSS class of the text color for an HTTP status |
| `paramType(mixed $value)` | Short form of the type of a value (for example `"string(7)"`) |
| `paramValue(mixed $value, int $maxLength = 80)` | Short form of a value. Long values are truncated |
| `value(mixed $value)` | Formats any value as HTML (already escaped) |

### Partial templates

`render()` of the `PhpRenderer` returned by `getPhpRenderer()` outputs the following templates. Pass the return value of `getFormatters()` as `fmt`.

| Template | Variables | Description |
|------------|------|------|
| `toolbar/partials/badge` | `label`, `color` | Color badge (`green` / `yellow` / `red` / `primary` / `purple` / `gray` / `rust`) |
| `toolbar/partials/table-row` | `key`, `value`, `valueClass` (optional) | Row of a key / value table. `value` is output as HTML without escaping |
| `toolbar/partials/key-value-section` | `title`, `items`, `fmt` | Key / value section with a title |
| `toolbar/partials/perf-card` | `label`, `value`, `unit`, `sub` | Performance card (large number). `value` and `sub` are output as HTML without escaping |
| `toolbar/partials/progress-bar` | `percentage`, `barColor`, `textClass`, `label` | Inline progress bar |
| `toolbar/partials/timeline-row` | `entry`, `color`, `totalTime`, `fmt`, `unmeasuredMs`, `unmeasuredPct` | Timeline bar row |
| `toolbar/partials/asset-tables` | `styleHandles`, `scriptHandles`, `allStyles`, `allScripts`, `fmt` | Tables of scripts / styles |

### Colors

`AbstractPanelRenderer::getIndicatorColors()` returns `bg` (background) and `fg` (text) for each color. The values are CSS custom properties such as `var(--wpd-green)`.

| Color | Use |
|-------|------|
| `green` | Normal |
| `yellow` | Warning |
| `red` | Error / abnormal |
| `default` | Neutral (no color) |

## Showing Debug Bar extensions

Panels of extensions made for the Debug Bar plugin can be shown in the toolbar. `DebugBarPanelAdapter` gets the panels from the `debug_bar_panels` filter and combines the output of `title()` and `render()` in one panel. The output of `render()` passes through `wp_kses_post()`.

```php
add_filter('debug_bar_panels', function (array $panels): array {
    $panels[] = new My_Debug_Bar_Panel('My Panel'); // A class that extends Debug_Bar_Panel

    return $panels;
});
```

The Debug Bar plugin is not needed. Compatible `Debug_Bar` and `Debug_Bar_Panel` classes are bundled and are defined if there are no classes with those names. Nothing is shown if there are no panels.

## Layout

### Indicator bar

The bar is fixed to the bottom of the page and shows the indicators in the following order. `wordpress` is on the far left and `environment` on the far right. Your own collectors are added at the end.

```
plugin → theme → performance → request → router → rest → ajax → http_client →
wp_error → stopwatch → memory → database → cache → event → security → logger → container →
asset → widget → shortcode → admin → mail → scheduler → translation → feed → dump
```

### Sidebar

It opens when an indicator is selected. The panels are divided into the following groups. The panels of your own collectors are added after the groups.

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

The panel shown first is `wordpress`, or `performance` if it is not available.

### Styles

The CSS is limited to `#wppack-debug`, and the `z-index` is 99999. The colors are CSS custom properties defined in `CssTheme::cssVariables()`.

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

### Panels that use several collectors

- **`PerformancePanelRenderer`**: shows an overview, a breakdown of the time and a timeline from the data of Stopwatch, Memory, Database, Cache, HTTP Client, Event, Mail and others. The indicator shows the total time.
- **`EnvironmentPanelRenderer`**: the indicator shows the PHP version and the name of the runtime (Lambda, ECS, K8s) or web server. The tooltip also shows the WordPress version, the environment type and the memory limit.
- **`WordPressPanelRenderer`**: shows the data of WordPress, the plugins and the theme in one panel.

The indicator color of `PerformancePanelRenderer` depends on the following conditions.

| Color | Condition |
|---|---|
| `red` | The total time is 1000 milliseconds or more, memory usage is 90% or more, or there is a slow query |
| `yellow` | The total time is 200 milliseconds or more |
| `default` | Otherwise |
