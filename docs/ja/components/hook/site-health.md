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

テストとデバッグ情報のフック（`site_status_tests`、`site_status_test_result`、`debug_information`）には専用のアトリビュートがないため、汎用の `#[Filter]` を使用します。

## #[Filter('site_status_tests')]

**WordPress フック:** `site_status_tests`

テストの一覧を変更します（テストの追加・削除・変更）。

```php
use WPPack\Component\Hook\Attribute\Filter;

class HealthCheckManager
{
    #[Filter('site_status_tests')]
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

個別テストの結果を変更します。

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

## #[Filter('debug_information')]

**WordPress フック:** `debug_information`

サイトヘルス情報タブのデバッグ情報を変更します。

```php
use WPPack\Component\Hook\Attribute\Filter;

class DebugInfoProvider
{
    #[Filter('debug_information')]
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

## コアが発火しないフック

次のアトリビュートのフックは WordPress コアが発火しません。アトリビュートを付けたメソッドは、ほかのコードがこれらのフックを発火した場合にだけ実行されます。

| アトリビュート | WordPress フック |
|--------------|----------------|
| `SiteHealthCheckCompleteAction` | `site_health_check_complete` |
| `SiteHealthScheduledCheckAction` | `site_health_scheduled_check` |
| `PreSiteHealthCheckFilter` | `pre_site_health_check` |
| `SiteHealthCronScheduleFilter` | `site_health_cron_schedule` |
| `SiteHealthDebugInfoFilter` | `site_health_debug_info` |
| `SiteHealthHttpsStatusTestFilter` | `site_health_https_status_test` |
| `SiteHealthPhpVersionTestFilter` | `site_health_php_version_test` |
| `SiteHealthSqlServerTestFilter` | `site_health_sql_server_test` |
| `SiteHealthStatusFilter` | `site_health_status` |
| `SiteHealthTestsFilter` | `site_health_tests` |

コアの定期チェックの cron イベントは `wp_site_health_scheduled_check` で、汎用の `#[Action('wp_site_health_scheduled_check')]` で購読できます。

## クイックリファレンス

```php
// サイトヘルスナビゲーション
#[SiteHealthNavigationTabsFilter(priority?: int = 10)] // site_health_navigation_tabs — タブの変更

// テスト管理（汎用アトリビュート）
#[Filter('site_status_tests')]                         // テスト一覧の変更
#[Filter('site_status_test_result')]                   // テスト結果の変更

// デバッグ情報（汎用アトリビュート）
#[Filter('debug_information')]                         // デバッグ情報の追加
```
