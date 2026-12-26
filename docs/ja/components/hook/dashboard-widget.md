# DashboardWidget Named Hook アトリビュート

[English](../../../components/hook/dashboard-widget.md) | 日本語

ダッシュボードのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\DashboardWidget\Action` と `WPPack\Component\Hook\Attribute\DashboardWidget\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpDashboardSetupAction]` | `wp_dashboard_setup` | ダッシュボードのウィジェットを登録する |
| `#[WpNetworkDashboardSetupAction]` | `wp_network_dashboard_setup` | ネットワーク管理画面のダッシュボードのウィジェットを登録する |
| `#[ActivityBoxEndAction]` | `activity_box_end` | 「概要」ウィジェットの末尾に出力する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[DashboardGlanceItemsFilter]` | `dashboard_glance_items` | 「概要」ウィジェットの項目を追加する |
