# DashboardWidget Named Hook アトリビュート

[English](../../../components/hook/dashboard-widget.md) | 日本語

## Named Hook アトリビュート

> Named Hook を使用するサブスクライバーの推奨配置先: `src/DashboardWidget/Subscriber/`

```php
// ダッシュボードセットアップ
#[WpDashboardSetupAction(priority?: int = 10)]           // wp_dashboard_setup — ウィジェット登録
#[WpNetworkDashboardSetupAction(priority?: int = 10)]    // wp_network_dashboard_setup — ネットワークダッシュボード

// ダッシュボードウィジェット
#[DashboardGlanceItemsFilter(priority?: int = 10)]       // dashboard_glance_items — 概要アイテム
#[ActivityBoxEndAction(priority?: int = 10)]              // activity_box_end — アクティビティボックス末尾

// ユーザーオプション
#[UpdateUserOptionAction(option: string, priority?: int = 10)]  // update_user_option — ユーザーオプションの更新
```

アクションは `WPPack\Component\Hook\Attribute\DashboardWidget\Action`、フィルターは `WPPack\Component\Hook\Attribute\DashboardWidget\Filter` 名前空間にあります。

> WordPress コアは `update_user_option` を発火しません。また、`option` はプロパティとして保持されるだけで、フック名やコールバックの実行条件には影響しません。
