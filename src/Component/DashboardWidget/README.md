# WPPack DashboardWidget

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=dashboard_widget)](https://codecov.io/github/wppack-io/wppack)

Dashboard widget for WordPress. Provides `AbstractDashboardWidget` and the `#[AsDashboardWidget]` attribute for widget definition.

## Installation

```bash
composer require wppack/dashboard-widget
```

## Usage

### Dashboard Widget Definition

```php
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsDashboardWidget(
    id: 'site_stats_widget',
    label: 'Site Statistics',
    context: 'normal',
    priority: 'high',
)]
#[IsGranted('manage_options')]
class SiteStatsWidget extends AbstractDashboardWidget
{
    public function __invoke(): string
    {
        return '<p>Total Posts: ' . wp_count_posts()->publish . '</p>';
    }

    // Optional: enables the settings panel of the widget
    public function configure(): string
    {
        return '<p><label>Limit <input type="number" name="limit"></label></p>';
    }
}
```

### DashboardWidgetRegistry

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

add_action('wp_dashboard_setup', function (): void {
    $registry = new DashboardWidgetRegistry();
    $registry->register(new SiteStatsWidget());
    $registry->unregister('dashboard_activity'); // Widgets in the 'normal' context
});
```

### Named Hook Attributes

Provided by `wppack/hook`:

```php
use WPPack\Component\Hook\Attribute\DashboardWidget\Action\WpDashboardSetupAction;
use WPPack\Component\Hook\Attribute\DashboardWidget\Action\ActivityBoxEndAction;
use WPPack\Component\Hook\Attribute\DashboardWidget\Filter\DashboardGlanceItemsFilter;

final class DashboardHooks
{
    #[WpDashboardSetupAction]
    public function registerWidgets(): void
    {
        // Register dashboard widgets
    }

    #[ActivityBoxEndAction]
    public function addActivityContent(): void
    {
        // Add content at the end of the activity box
    }

    #[DashboardGlanceItemsFilter(priority: 5)]
    public function filterGlanceItems(array $items): array
    {
        return $items;
    }
}
```

**Action Attributes:**
- `#[WpDashboardSetupAction]` — `wp_dashboard_setup`
- `#[WpNetworkDashboardSetupAction]` — `wp_network_dashboard_setup`
- `#[ActivityBoxEndAction]` — `activity_box_end`

**Filter Attributes:**
- `#[DashboardGlanceItemsFilter]` — `dashboard_glance_items`

## Documentation

See [docs/components/dashboard-widget/](../../../docs/components/dashboard-widget/) for full documentation.

## License

MIT
