# SiteHealth Named Hook アトリビュート

[English](../../../components/hook/site-health.md) | 日本語

> Named Hook を使用するサブスクライバーの推奨配置先: `src/SiteHealth/Subscriber/`

## #[SiteHealthNavigationTabsFilter(priority?: int = 10)]

**WordPress フック:** `site_health_navigation_tabs`

サイトヘルス画面のタブを変更します。追加したタブの内容は `site_health_tab_content` アクションで出力します。

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthNavigationTabsFilter;

class SiteHealthTab
{
    #[SiteHealthNavigationTabsFilter]
    public function addTab(array $tabs): array
    {
        $tabs['my-plugin'] = __('My Plugin', 'my-plugin');

        return $tabs;
    }

    #[Action('site_health_tab_content')]
    public function renderTab(string $tab): void
    {
        if ($tab === 'my-plugin') {
            echo '<div class="health-check-body"><p>' . esc_html__('Everything is running.', 'my-plugin') . '</p></div>';
        }
    }
}
```

## #[SiteHealthTestsFilter(priority?: int = 10)]

**WordPress フック:** `site_status_tests`

テストの一覧を変更します（テストの追加・削除・変更）。

```php
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthTestsFilter;

class HealthCheckManager
{
    #[SiteHealthTestsFilter]
    public function modifyTests(array $tests): array
    {
        // 不要なコアテストを除外
        unset($tests['direct']['php_extensions']);

        return $tests;
    }
}
```

## #[Filter('site_status_test_result')]

**WordPress フック:** `site_status_test_result`

個別テストの結果を変更します。専用のアトリビュートはないため、汎用の `#[Filter]` を使用します。

```php
use WPPack\Component\Hook\Attribute\Filter;

class HealthCheckModifier
{
    #[Filter('site_status_test_result')]
    public function modifyTestResult(array $result): array
    {
        if ($result['test'] === 'php_version' && $result['status'] === 'recommended') {
            $result['actions'] .= '<p>' . __('Contact hosting provider for PHP upgrade.', 'my-plugin') . '</p>';
        }

        return $result;
    }
}
```

## #[SiteHealthDebugInfoFilter(priority?: int = 10)]

**WordPress フック:** `debug_information`

サイトヘルス情報タブのデバッグ情報を変更します。

```php
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthDebugInfoFilter;

class DebugInfoProvider
{
    #[SiteHealthDebugInfoFilter]
    public function addDebugInfo(array $info): array
    {
        $info['my-plugin'] = [
            'label' => __('My Plugin', 'my-plugin'),
            'fields' => [
                'version' => [
                    'label' => 'Version',
                    'value' => MY_PLUGIN_VERSION,
                ],
            ],
        ];

        return $info;
    }
}
```

## #[SiteHealthScheduledCheckAction(priority?: int = 10)]

**WordPress フック:** `wp_site_health_scheduled_check`

サイトヘルスの定期チェックの cron イベントで実行されます。

## クイックリファレンス

```php
// サイトヘルスナビゲーション
#[SiteHealthNavigationTabsFilter(priority?: int = 10)] // site_health_navigation_tabs — タブの変更

// テスト管理
#[SiteHealthTestsFilter(priority?: int = 10)]          // site_status_tests — テスト一覧の変更
#[Filter('site_status_test_result')]                   // テスト結果の変更（汎用アトリビュート）
#[SiteHealthScheduledCheckAction(priority?: int = 10)] // wp_site_health_scheduled_check — 定期チェック

// デバッグ情報
#[SiteHealthDebugInfoFilter(priority?: int = 10)]      // debug_information — デバッグ情報の追加
```
