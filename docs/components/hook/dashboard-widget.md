# DashboardWidget named hook attributes

English | [日本語](../../ja/components/hook/dashboard-widget.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/DashboardWidget/Subscriber/`

```php
// Dashboard setup
#[WpDashboardSetupAction(priority?: int = 10)]           // wp_dashboard_setup — Register widgets
#[WpNetworkDashboardSetupAction(priority?: int = 10)]    // wp_network_dashboard_setup — Network dashboard

// Dashboard widgets
#[DashboardGlanceItemsFilter(priority?: int = 10)]       // dashboard_glance_items — "At a Glance" items
#[ActivityBoxEndAction(priority?: int = 10)]              // activity_box_end — End of the activity box

// User options
#[UpdateUserOptionAction(option: string, priority?: int = 10)]  // update_user_option — User option update
```

The actions are in the `WPPack\Component\Hook\Attribute\DashboardWidget\Action` namespace, and the filter is in the `WPPack\Component\Hook\Attribute\DashboardWidget\Filter` namespace.

> WordPress core does not fire `update_user_option`. Also, `option` is only stored as a property. It does not affect the hook name or when the callback runs.
