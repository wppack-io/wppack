# DashboardWidget named hook attributes

English | [日本語](../../ja/components/hook/dashboard-widget.md)

Attributes for the hooks of the dashboard. The namespaces are `WPPack\Component\Hook\Attribute\DashboardWidget\Action` and `WPPack\Component\Hook\Attribute\DashboardWidget\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpDashboardSetupAction]` | `wp_dashboard_setup` | Register dashboard widgets |
| `#[WpNetworkDashboardSetupAction]` | `wp_network_dashboard_setup` | Register widgets of the network dashboard |
| `#[ActivityBoxEndAction]` | `activity_box_end` | Output at the end of the "At a Glance" widget |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[DashboardGlanceItemsFilter]` | `dashboard_glance_items` | Add items to the "At a Glance" widget |
